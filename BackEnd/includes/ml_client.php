<?php
// ============================================================
// File: includes/ml_client.php
// HTTP client & data helpers for the Render Python FastAPI ML service
// ============================================================
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/schema_repair.php';

function ml_api_base_url(): string
{
    $url = defined('ML_API_URL') ? trim((string)ML_API_URL) : '';
    if ($url === '') {
        $env = getenv('IFUELMO_ML_API_URL');
        if ($env !== false) $url = trim($env);
    }
    return rtrim($url, '/');
}

function ml_api_key(): string
{
    $key = defined('ML_API_KEY') ? trim((string)ML_API_KEY) : '';
    if ($key === '') {
        $env = getenv('IFUELMO_ML_API_KEY');
        if ($env !== false) $key = trim($env);
    }
    return $key;
}

function ml_api_is_configured(): bool
{
    return ml_api_base_url() !== '' && function_exists('curl_init');
}

/**
 * Sends a POST JSON request to the Render FastAPI ML service.
 * Returns decoded associative array on HTTP 200, or null on failure.
 */
function ml_api_post(string $path, array $payload, int $timeoutSec = 45, ?string &$errorOut = null): ?array
{
    $base = ml_api_base_url();
    if ($base === '') {
        $errorOut = 'ML_API_URL is not configured in config.php.';
        return null;
    }
    if (!function_exists('curl_init')) {
        $errorOut = 'PHP cURL extension is unavailable.';
        return null;
    }

    $url = $base . '/' . ltrim($path, '/');
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    $key = ml_api_key();
    if ($key !== '') {
        $headers[] = 'X-API-Key: ' . $key;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_CONNECTTIMEOUT => min(15, $timeoutSec),
        CURLOPT_TIMEOUT        => $timeoutSec,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErrNo = curl_errno($ch);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        if ($curlErrNo === CURLE_OPERATION_TIMEDOUT) {
            $errorOut = 'ML server on Render is waking up or timed out (' . $timeoutSec . 's). Please wait ~15 seconds and try again.';
        } else {
            $errorOut = 'ML API request failed: ' . ($curlErr ?: 'network error');
        }
        return null;
    }

    $decoded = json_decode($raw, true);
    if ($httpCode < 200 || $httpCode >= 300 || !is_array($decoded)) {
        $detail = is_array($decoded) ? ($decoded['detail'] ?? $decoded['message'] ?? '') : '';
        $errorOut = 'ML API HTTP ' . $httpCode . ($detail ? ': ' . $detail : '');
        return null;
    }

    return $decoded;
}

/**
 * Builds combined training samples from fuel_reading_history (simulated/logged)
 * and trip_segments (real GPS segments with derived speed).
 */
function ml_build_training_rows(PDO $pdo, int $userId, int $deviceId, float $tankLiters): array
{
    $rows = [];
    $avgSpeed = ml_user_avg_riding_speed_kmh($pdo, $userId, $deviceId);

    try {
        $stmtA = $pdo->prepare("
            SELECT fuel_percentage, segment_distance_km AS distance_km,
                   average_speed_kmh, stop_count, consumption_rate, reading_source
            FROM fuel_reading_history
            WHERE user_id = ? AND device_id = ?
              AND segment_distance_km > 0 AND consumption_rate > 0
            ORDER BY id DESC LIMIT 300
        ");
        $stmtA->execute([$userId, $deviceId]);
        foreach (array_reverse($stmtA->fetchAll(PDO::FETCH_ASSOC)) as $r) {
            $src = strtoupper(trim((string)($r['reading_source'] ?? 'SIMULATED')));
            $rows[] = [
                'fuel_percentage'   => (float)$r['fuel_percentage'],
                'distance_km'       => (float)$r['distance_km'],
                'average_speed_kmh' => (float)$r['average_speed_kmh'],
                'stop_count'        => (int)$r['stop_count'],
                'consumption_rate'  => (float)$r['consumption_rate'],
                'source'            => ($src === 'SENSOR') ? 'SENSOR' : 'SIMULATED',
            ];
        }
    } catch (Throwable $e) { /* table optional */ }

    try {
        $stmtB = $pdo->prepare("
            SELECT fuel_percentage, distance_km, consumption_pct_per_km, created_at
            FROM trip_segments
            WHERE user_id = ? AND device_id = ?
              AND distance_km IS NOT NULL AND distance_km >= 0.05
              AND consumption_pct_per_km IS NOT NULL AND consumption_pct_per_km > 0
            ORDER BY created_at DESC, id DESC LIMIT 300
        ");
        $stmtB->execute([$userId, $deviceId]);
        $segRows = array_reverse($stmtB->fetchAll(PDO::FETCH_ASSOC));

        $prevTs = null;
        foreach ($segRows as $s) {
            $ts = strtotime($s['created_at']);
            $dist = (float)$s['distance_km'];
            $speed = $avgSpeed;
            if ($prevTs !== null && $ts > $prevTs) {
                $dtSec = $ts - $prevTs;
                // Only derive speed within the same riding session (<= 30 min gap)
                if ($dtSec <= 1800) {
                    $dtHours = $dtSec / 3600.0;
                    $speed = min(120.0, max(1.0, $dist / $dtHours));
                }
            }
            $prevTs = $ts;

            $rateLPerKm = ((float)$s['consumption_pct_per_km'] / 100.0) * $tankLiters;
            if ($rateLPerKm >= 0.010 && $rateLPerKm <= 0.080) {
                $rows[] = [
                    'fuel_percentage'   => max(0.0, min(100.0, (float)$s['fuel_percentage'])),
                    'distance_km'       => round($dist, 4),
                    'average_speed_kmh' => round($speed, 2),
                    'stop_count'        => ($speed < 10.0) ? 1 : 0,
                    'consumption_rate'  => round($rateLPerKm, 5),
                    'source'            => 'SENSOR',
                ];
            }
        }
    } catch (Throwable $e) { /* ignore */ }

    return $rows;
}

/**
 * Estimates the rider's typical cruising speed (km/h) from recent trip_segments.
 * Falls back to 28.0 km/h when insufficient moving segments exist.
 */
function ml_user_avg_riding_speed_kmh(PDO $pdo, int $userId, int $deviceId): float
{
    $fallback = 28.0;
    try {
        $stmt = $pdo->prepare("
            SELECT distance_km, created_at
            FROM trip_segments
            WHERE user_id = ? AND device_id = ?
            ORDER BY created_at DESC, id DESC
            LIMIT 80
        ");
        $stmt->execute([$userId, $deviceId]);
        $rows = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));

        $sumKm = 0.0;
        $sumHrs = 0.0;
        $prevTs = null;
        foreach ($rows as $r) {
            $ts = strtotime((string)$r['created_at']);
            $dist = $r['distance_km'] !== null ? (float)$r['distance_km'] : 0.0;
            if ($prevTs !== null && $ts > $prevTs && $dist >= 0.015) {
                $dtSec = $ts - $prevTs;
                if ($dtSec <= 1800) {
                    $dtHrs = $dtSec / 3600.0;
                    $spd = $dist / $dtHrs;
                    if ($spd >= 8.0 && $spd <= 100.0) {
                        $sumKm += $dist;
                        $sumHrs += $dtHrs;
                    }
                }
            }
            $prevTs = $ts;
        }

        if ($sumKm >= 0.25 && $sumHrs > 0.0) {
            return round(max(12.0, min(75.0, $sumKm / $sumHrs)), 1);
        }
    } catch (Throwable $e) {
        // Fallback silently
    }
    return $fallback;
}

/**
 * Compares an ML prediction against recent baseline segments and logs an anomaly notification if >= 25% off.
 */
function ml_check_prediction_anomaly(PDO $pdo, int $userId, int $deviceId, int $predictionId, float $predictedRateLPerKm, float $tankLiters): array
{
    $B_T = 10; $MIN_T = 3; $DEV = 25.0;
    $minPctPerKm = (0.010 / max(1.0, $tankLiters)) * 100.0;
    $maxPctPerKm = (0.080 / max(1.0, $tankLiters)) * 100.0;

    $baseStmt = $pdo->prepare("
        SELECT COUNT(*) AS n, COALESCE(AVG(consumption_pct_per_km), 0) AS avg_rate
        FROM (
            SELECT consumption_pct_per_km FROM trip_segments
            WHERE device_id = ?
              AND consumption_pct_per_km BETWEEN ? AND ?
              AND distance_km >= 0.010
            ORDER BY created_at DESC, id DESC LIMIT ?
        ) t
    ");
    $baseStmt->execute([$deviceId, $minPctPerKm, $maxPctPerKm, $B_T * 20]);
    $base = $baseStmt->fetch(PDO::FETCH_ASSOC);

    $n = (int)($base['n'] ?? 0);
    $baselinePctPerKm = (float)($base['avg_rate'] ?? 0.0);

    if ($n < $MIN_T || $baselinePctPerKm <= 0) {
        return ['success' => true, 'created' => 0, 'reason' => 'insufficient_baseline', 'n' => $n];
    }

    $mlPctPerKm = ($predictedRateLPerKm / max(0.5, $tankLiters)) * 100.0;
    $deviationPct = (($mlPctPerKm - $baselinePctPerKm) / $baselinePctPerKm) * 100.0;
    $absDev = abs($deviationPct);

    if ($absDev < $DEV) {
        return [
            'success'       => true,
            'created'       => 0,
            'reason'        => 'within_threshold',
            'deviation_pct' => round($deviationPct, 1),
        ];
    }

    $type  = $deviationPct > 0 ? 'CONSUMPTION_HIGH' : 'CONSUMPTION_LOW';
    $dirW  = $deviationPct > 0 ? 'higher' : 'lower';
    $title = $deviationPct > 0 ? 'Fuel consumption increased' : 'Fuel consumption decreased';
    $msg   = sprintf(
        'Latest ML prediction is %.1f%% %s than your recent average. Predicted: %.4f L/km (~%.2f%%/km). Recent average: %.2f%%/km over %d segments.',
        $absDev, $dirW, $predictedRateLPerKm, $mlPctPerKm, $baselinePctPerKm, $n
    );

    $anomalyKey = 'ml_' . $predictionId;
    $contextJson = json_encode([
        'ml_prediction_id'        => $predictionId,
        'predicted_rate_l_per_km' => round($predictedRateLPerKm, 5),
        'ml_pct_per_km'           => round($mlPctPerKm, 3),
        'baseline_pct_per_km'     => round($baselinePctPerKm, 3),
        'deviation_pct'           => round($deviationPct, 1),
        'baseline_segments'       => $n,
    ], JSON_UNESCAPED_UNICODE);

    try {
        $ins = $pdo->prepare("
            INSERT INTO notifications
                (user_id, device_id, type, title, body, message, context_json, anomaly_key, is_read)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)
        ");
        $ins->execute([$userId, $deviceId, $type, $title, $msg, $msg, $contextJson, $anomalyKey]);
        $created = $ins->rowCount();
    } catch (PDOException $e) {
        $created = 0; // duplicate anomaly_key
    }

    return [
        'success'             => true,
        'created'             => $created,
        'type'                => $type,
        'deviation_pct'       => round($deviationPct, 1),
        'baseline_pct_per_km' => round($baselinePctPerKm, 3),
        'ml_pct_per_km'       => round($mlPctPerKm, 3),
    ];
}

/**
 * Runs Random Forest prediction on Render, saves ml_predictions row, and checks prediction anomaly.
 */
function ml_generate_and_save_prediction(PDO &$pdo, int $userId, array $device, ?float $fuelPctOverride = null, int $timeoutSec = 45): array
{
    if (!ml_api_is_configured()) {
        return ['success' => false, 'status' => 503, 'message' => 'ML_API_URL is not configured yet in config.php.'];
    }
    ensure_ifuelmo_schema_integrity($pdo);

    $deviceId = (int)$device['id'];
    $tankLiters = user_tank_liters($pdo, $userId);
    $fuelPct = $fuelPctOverride;

    if ($fuelPct === null && !empty($device['data_channel_id']) && !empty($device['data_read_key'])) {
        $ts = thingspeak_fetch_last((string)$device['data_channel_id'], (string)$device['data_read_key'], 5, true);
        if (is_array($ts) && isset($ts['field1']) && is_numeric($ts['field1'])) {
            $fuelPct = max(0.0, min(100.0, (float)$ts['field1']));
        }
    }

    if ($fuelPct === null) {
        $segFuel = $pdo->prepare("SELECT fuel_percentage FROM trip_segments WHERE device_id = ? ORDER BY created_at DESC, id DESC LIMIT 1");
        $segFuel->execute([$deviceId]);
        $val = $segFuel->fetchColumn();
        $fuelPct = $val !== false ? max(0.0, min(100.0, (float)$val)) : 50.0;
    }

    $currentLiters = ($fuelPct / 100.0) * $tankLiters;
    $trainingRows = ml_build_training_rows($pdo, $userId, $deviceId, $tankLiters);

    $realCountStmt = $pdo->prepare("
        SELECT COUNT(*) FROM trip_segments
        WHERE user_id = ? AND device_id = ?
          AND distance_km >= 0.05 AND consumption_pct_per_km IS NOT NULL
    ");
    $realCountStmt->execute([$userId, $deviceId]);
    $realTripSamples = (int)$realCountStmt->fetchColumn();
    $hasSensorRows = $realTripSamples > 0;

    $avgSpeed = ml_user_avg_riding_speed_kmh($pdo, $userId, $deviceId);
    $latestRow = !empty($trainingRows) ? end($trainingRows) : null;
    $payload = [
        'current_fuel_liters' => round($currentLiters, 3),
        'tank_liters'         => $tankLiters,
        'current_fuel_pct'    => round($fuelPct, 2),
        'recent_distance_km'  => $latestRow ? $latestRow['distance_km'] : 5.0,
        'recent_speed_kmh'    => $latestRow ? $latestRow['average_speed_kmh'] : $avgSpeed,
        'recent_stop_count'   => $latestRow ? $latestRow['stop_count'] : 1,
        'training_rows'       => $trainingRows,
    ];

    $err = null;
    $mlRes = ml_api_post('/predict/consumption', $payload, $timeoutSec, $err);
    db_ensure_alive($pdo);
    if (!$mlRes || empty($mlRes['success'])) {
        return ['success' => false, 'status' => 502, 'message' => $err ?: 'Failed to reach Render ML API.'];
    }

    $rate = (float)$mlRes['predicted_consumption_rate'];
    $estRange = (float)$mlRes['estimated_range_km'];
    $modelName = (string)($mlRes['model_name'] ?? 'Random Forest Regression');
    $sensorSamplesUsed = (int)($mlRes['sensor_samples'] ?? 0);
    $allTrainingSensor = !empty($trainingRows) && ($sensorSamplesUsed >= count($trainingRows));
    $source = ($sensorSamplesUsed >= 10 || ($hasSensorRows && $allTrainingSensor)) ? 'SENSOR' : 'SIMULATED';

    $ins = $pdo->prepare("
        INSERT INTO ml_predictions (
            user_id, device_id,
            predicted_consumption_rate,
            current_fuel_liters,
            estimated_range_km,
            model_name, data_source
        ) VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $ins->execute([
        $userId, $deviceId, $rate, round($currentLiters, 3), $estRange, $modelName, $source
    ]);

    $predId = (int)$pdo->lastInsertId();
    if ($predId > 0) {
        try {
            ml_check_prediction_anomaly($pdo, $userId, $deviceId, $predId, $rate, $tankLiters);
        } catch (Throwable $anErr) {
            error_log('Auto ml_check_prediction_anomaly: ' . $anErr->getMessage());
        }
    }

    $lowConfidence = ($realTripSamples < 10) || ($source !== 'SENSOR');
    $confidenceNote = $lowConfidence
        ? "Insufficient real travel data ({$realTripSamples}/10 consumption readings). Prediction may be off until more rides with IoT ON are recorded."
        : null;

    $estRideTimeMin = ($avgSpeed > 0 && $estRange > 0) ? (int)round(($estRange / $avgSpeed) * 60) : 0;

    return [
        'success'                    => true,
        'status'                     => 200,
        'id'                         => $predId,
        'mode'                       => $mlRes['mode'] ?? 'random_forest',
        'model_name'                 => $modelName,
        'training_samples'           => (int)($mlRes['training_samples'] ?? count($trainingRows)),
        'real_trip_samples'          => $realTripSamples,
        'low_confidence'             => $lowConfidence,
        'confidence_note'            => $confidenceNote,
        'predicted_consumption_rate' => $rate,
        'current_fuel_liters'        => round($currentLiters, 3),
        'estimated_range_km'         => $estRange,
        'avg_speed_kmh'              => $avgSpeed,
        'estimated_ride_time_min'    => $estRideTimeMin,
        'data_source'                => $source,
    ];
}

/**
 * Checks whether stored fuel_forecasts rows are missing or stale.
 */
function ml_price_forecast_status(PDO $pdo, int $maxAgeHours = 6): array
{
    $groups = ['gasoline', 'diesel', 'kerosene'];
    $rows = [];
    try {
        $stmt = $pdo->query("
            SELECT fuel_group, trend, effective_date, is_active, updated_at
            FROM fuel_forecasts
        ");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[strtolower((string)($r['fuel_group'] ?? ''))] = $r;
        }
    } catch (Throwable $e) {
        return ['needs_refresh' => true, 'reason' => 'table_unavailable', 'latest_updated_at' => null];
    }

    $today = date('Y-m-d');
    $staleCutoff = time() - (max(1, $maxAgeHours) * 3600);
    $latestTs = null;
    $latestUpdatedAt = null;
    $needsRefresh = false;
    $reason = 'fresh';

    foreach ($groups as $g) {
        if (empty($rows[$g])) {
            $needsRefresh = true;
            $reason = 'missing_group';
            break;
        }
        $row = $rows[$g];
        $ts = !empty($row['updated_at']) ? strtotime((string)$row['updated_at']) : false;
        if ($ts !== false && ($latestTs === null || $ts > $latestTs)) {
            $latestTs = $ts;
            $latestUpdatedAt = (string)$row['updated_at'];
        }
        if ((int)($row['is_active'] ?? 0) !== 1) {
            $needsRefresh = true;
            $reason = 'inactive_group';
        }
        $eff = (string)($row['effective_date'] ?? '');
        if ($eff !== '' && $eff < $today && ($ts === false || date('Y-m-d', $ts) < $today)) {
            $needsRefresh = true;
            $reason = 'expired_effective_date';
        }
    }

    if (!$needsRefresh && ($latestTs === null || $latestTs < $staleCutoff)) {
        $needsRefresh = true;
        $reason = 'stale';
    }

    return [
        'needs_refresh'     => $needsRefresh,
        'reason'            => $reason,
        'latest_updated_at' => $latestUpdatedAt,
    ];
}

/**
 * Ensures fuel_forecasts has fresh ARIMA results by automatically calling
 * Render's /predict/price-trend endpoint whenever stored forecasts are missing or stale.
 * Uses a short attempt cooldown in settings so temporary Render cold starts never stall requests repeatedly.
 */
function ml_ensure_fresh_price_forecast(
    PDO &$pdo,
    int $maxAgeHours = 6,
    int $timeoutSec = 20,
    ?int $updatedByUserId = null,
    bool $respectCooldown = true
): array {
    $status = ml_price_forecast_status($pdo, $maxAgeHours);
    if (empty($status['needs_refresh'])) {
        return [
            'auto_ran'          => false,
            'success'           => true,
            'needs_refresh'     => false,
            'reason'            => 'fresh',
            'latest_updated_at' => $status['latest_updated_at'],
        ];
    }

    if (!ml_api_is_configured()) {
        return [
            'auto_ran'          => false,
            'success'           => false,
            'needs_refresh'     => true,
            'reason'            => 'ml_not_configured',
            'latest_updated_at' => $status['latest_updated_at'],
        ];
    }

    if ($respectCooldown) {
        try {
            $lastAttempt = $pdo->query(
                "SELECT value FROM settings WHERE key_name = 'arima_last_auto_attempt' LIMIT 1"
            )->fetchColumn();
            if ($lastAttempt !== false && (time() - (int)$lastAttempt) < 180) {
                return [
                    'auto_ran'          => false,
                    'success'           => false,
                    'needs_refresh'     => true,
                    'reason'            => 'cooldown',
                    'latest_updated_at' => $status['latest_updated_at'],
                ];
            }
            $up = $pdo->prepare("
                INSERT INTO settings (key_name, value) VALUES ('arima_last_auto_attempt', ?)
                ON DUPLICATE KEY UPDATE value = VALUES(value)
            ");
            $up->execute([(string)time()]);
        } catch (Throwable $ignore) {
            // Proceed even if settings cooldown record is unavailable
        }
    }

    $run = ml_run_and_save_price_forecast($pdo, $updatedByUserId, $timeoutSec);
    return [
        'auto_ran'          => true,
        'success'           => !empty($run['success']),
        'needs_refresh'     => empty($run['success']),
        'reason'            => !empty($run['success']) ? 'auto_updated' : 'ml_error',
        'message'           => $run['message'] ?? '',
        'latest_updated_at' => !empty($run['success']) ? date('Y-m-d H:i:s') : $status['latest_updated_at'],
    ];
}

/**
 * Fetches baseline station prices & history, runs ARIMA on Render,
 * and saves the resulting forecasts into fuel_forecasts + fuel_price_trends.
 */
function ml_run_and_save_price_forecast(PDO &$pdo, ?int $updatedByUserId = null, int $timeoutSec = 45): array
{
    if (!ml_api_is_configured()) {
        return ['success' => false, 'status' => 503, 'message' => 'ML_API_URL is not configured yet in config.php.'];
    }

    $avgStmt = $pdo->query("
        SELECT LOWER(ft.key_name) AS fuel_key, AVG(fp.price) AS avg_price
        FROM fuel_prices fp
        JOIN fuel_types ft ON ft.id = fp.fuel_type_id
        JOIN stations s ON s.id = fp.station_id
        WHERE s.status = 'active' AND fp.price > 0
        GROUP BY LOWER(ft.key_name)
    ");
    $avgs = [];
    foreach ($avgStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $avgs[$r['fuel_key']] = (float)$r['avg_price'];
    }

    $gasBase = $avgs['regular'] ?? $avgs['premium'] ?? $avgs['gasoline'] ?? 65.0;
    $dieselBase = $avgs['diesel'] ?? 58.0;
    $keroBase = $avgs['kerosene'] ?? 75.0;

    // Aggregate daily average for Regular gasoline (most recent 60 days in chronological order)
    // so cross-station & cross-grade edits do not create artificial oscillation in ARIMA.
    $histStmt = $pdo->query("
        SELECT DATE(fph.changed_at) AS day_date, AVG(fph.new_price) AS avg_price
        FROM fuel_price_history fph
        JOIN fuel_types ft ON ft.id = fph.fuel_type_id
        WHERE LOWER(ft.key_name) = 'regular'
          AND fph.new_price > 0
        GROUP BY DATE(fph.changed_at)
        ORDER BY day_date DESC
        LIMIT 60
    ");
    $localPrices = array_reverse(array_map('floatval', $histStmt->fetchAll(PDO::FETCH_COLUMN, 1)));
    if (count($localPrices) < 10) {
        $histFallback = $pdo->query("
            SELECT DATE(fph.changed_at) AS day_date, AVG(fph.new_price) AS avg_price
            FROM fuel_price_history fph
            JOIN fuel_types ft ON ft.id = fph.fuel_type_id
            WHERE LOWER(ft.key_name) IN ('premium', 'gasoline')
              AND fph.new_price > 0
            GROUP BY DATE(fph.changed_at)
            ORDER BY day_date DESC
            LIMIT 60
        ");
        $fallbackPrices = array_reverse(array_map('floatval', $histFallback->fetchAll(PDO::FETCH_COLUMN, 1)));
        if (count($fallbackPrices) > count($localPrices)) {
            $localPrices = $fallbackPrices;
        }
    }

    $err = null;
    $mlRes = ml_api_post('/predict/price-trend', [
        'gasoline_base_price'  => round($gasBase, 2),
        'diesel_base_price'    => round($dieselBase, 2),
        'kerosene_base_price'  => round($keroBase, 2),
        'local_history_prices' => $localPrices,
    ], max(5, $timeoutSec), $err);
    db_ensure_alive($pdo);

    if (!$mlRes || empty($mlRes['success']) || empty($mlRes['forecasts'])) {
        return ['success' => false, 'status' => 502, 'message' => $err ?: 'Failed to run ARIMA forecast on Render.'];
    }

    $pdo->beginTransaction();
    $sql = "
        INSERT INTO fuel_forecasts (fuel_group, trend, amount, effective_date, is_active, updated_by)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            trend = VALUES(trend),
            amount = VALUES(amount),
            effective_date = VALUES(effective_date),
            is_active = VALUES(is_active),
            updated_by = VALUES(updated_by)
    ";
    $stmt = $pdo->prepare($sql);
    foreach ($mlRes['forecasts'] as $f) {
        $stmt->execute([
            $f['fuel_group'],
            $f['trend'],
            number_format((float)$f['amount'], 2, '.', ''),
            $f['effective_date'],
            (int)($f['is_active'] ?? 1),
            $updatedByUserId,
        ]);
    }
    $pdo->commit();

    try {
        $gasForecast = null;
        foreach ($mlRes['forecasts'] as $f) {
            if ($f['fuel_group'] === 'gasoline') { $gasForecast = $f; break; }
        }
        if ($gasForecast) {
            $fpRows = $pdo->query("
                SELECT fp.station_id, fp.fuel_type_id, fp.price, LOWER(ft.key_name) AS fuel_key
                FROM fuel_prices fp
                JOIN fuel_types ft ON ft.id = fp.fuel_type_id
                WHERE fp.price > 0
            ")->fetchAll(PDO::FETCH_ASSOC);

            $byGroup = [];
            foreach ($mlRes['forecasts'] as $f) { $byGroup[$f['fuel_group']] = $f; }

            $upTrend = $pdo->prepare("
                INSERT INTO fuel_price_trends (station_id, fuel_type_id, trend, predicted_price)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE trend = VALUES(trend), predicted_price = VALUES(predicted_price)
            ");
            foreach ($fpRows as $row) {
                $gk = in_array($row['fuel_key'], ['diesel', 'kerosene'], true) ? $row['fuel_key'] : 'gasoline';
                $gf = $byGroup[$gk] ?? $gasForecast;
                $delta = ($gf['trend'] === 'INCREASE') ? (float)$gf['amount'] : (($gf['trend'] === 'DECREASE') ? -(float)$gf['amount'] : 0.0);
                $predPrice = max(0.01, round((float)$row['price'] + $delta, 2));
                $upTrend->execute([(int)$row['station_id'], (int)$row['fuel_type_id'], $gf['trend'], $predPrice]);
            }
        }
    } catch (Throwable $trendErr) {
        // Optional table — ignore if not present
    }

    return [
        'success'     => true,
        'status'      => 200,
        'message'     => 'ARIMA forecast updated from ' . ($mlRes['data_source'] ?? 'online market data') . '.',
        'algorithm'   => $mlRes['algorithm'] ?? 'ARIMA',
        'data_source' => $mlRes['data_source'] ?? 'internet',
        'forecasts'   => $mlRes['forecasts'],
    ];
}

/**
 * Fetch current online Philippines fuel benchmark prices (PHP/L) via Render ML service,
 * passing local Cebu DB averages as baseline context for Brent/FX fallback.
 */
function ml_fetch_ph_market_prices(PDO &$pdo): array
{
    $localAverages = [];
    try {
        $rows = $pdo->query(
            "SELECT ft.key_name, ROUND(AVG(fp.price), 2) AS avg_price
               FROM fuel_prices fp
               JOIN fuel_types ft ON ft.id = fp.fuel_type_id
              WHERE fp.price > 0
              GROUP BY ft.key_name"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            if (!empty($row['key_name']) && $row['avg_price'] !== null) {
                $localAverages[strtolower((string)$row['key_name'])] = (float)$row['avg_price'];
            }
        }
    } catch (Throwable $e) {
        // Proceed without local averages
    }

    if (!ml_api_is_configured()) {
        return [
            'success'          => false,
            'online_available' => false,
            'source'           => 'ml_not_configured',
            'fetched_at_utc'   => null,
            'market_pct_change'=> null,
            'prices'           => [],
            'local_averages'   => $localAverages,
            'error'            => 'ML API URL or key is not configured.',
        ];
    }

    $mlErr = null;
    $res = ml_api_post(
        '/market/ph-prices',
        ['local_averages' => $localAverages],
        45,
        $mlErr
    );
    db_ensure_alive($pdo);

    if (!is_array($res) || empty($res['prices'])) {
        return [
            'success'          => false,
            'online_available' => false,
            'source'           => $res['source'] ?? 'unavailable',
            'fetched_at_utc'   => $res['fetched_at_utc'] ?? null,
            'market_pct_change'=> $res['market_pct_change'] ?? null,
            'prices'           => [],
            'local_averages'   => $localAverages,
            'error'            => $mlErr ?: 'Could not retrieve online Philippines fuel benchmark prices.',
        ];
    }

    $res['local_averages'] = $localAverages;
    return $res;
}
