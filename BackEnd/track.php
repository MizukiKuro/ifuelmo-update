<?php
// ============================================================
// File: track.php — V4 (with Live Anomaly Detection)
// ============================================================
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/includes/ml_client.php';
require_once __DIR__ . '/includes/trip_repair.php';

// === TEST MODE ===
define('FUEL_TEST_MODE',        false);
define('FUEL_TEST_START_PCT',   90.00);
define('FUEL_TEST_PCT_PER_KM',  2.00);

// === GPS PLAUSIBILITY ===
define('MAX_SEGMENT_KM',       10.0);
define('MAX_SPEED_KMH',        120.0);
define('MIN_RIDING_SPEED_KMH', 7.0);
// =======================

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST required']);
    exit;
}

$userId = (int)$_SESSION['user_id'];

$deviceId        = filter_input(INPUT_POST, 'device_id',        FILTER_VALIDATE_INT);
$fuelPctIn       = filter_input(INPUT_POST, 'fuel_percentage',  FILTER_VALIDATE_FLOAT);
$gpsLat          = filter_input(INPUT_POST, 'gps_lat',          FILTER_VALIDATE_FLOAT);
$gpsLng          = filter_input(INPUT_POST, 'gps_lng',          FILTER_VALIDATE_FLOAT);
$reportedSpeed   = filter_input(INPUT_POST, 'gps_speed_kmh',    FILTER_VALIDATE_FLOAT);
$clientTsIn      = filter_input(INPUT_POST, 'client_ts',        FILTER_VALIDATE_INT);
$segmentDtSecIn  = filter_input(INPUT_POST, 'segment_dt_sec',   FILTER_VALIDATE_INT);
$isAnchor        = (($_POST['is_anchor'] ?? '') === '1');
$isArrival       = (($_POST['is_arrival'] ?? '') === '1');

if (!$deviceId ||
    $gpsLat === null || $gpsLat === false ||
    $gpsLng === null || $gpsLng === false) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing or invalid fields']);
    exit;
}
if ($gpsLat < -90 || $gpsLat > 90 || $gpsLng < -180 || $gpsLng > 180) {
    http_response_code(400);
    echo json_encode(['error' => 'GPS out of range']);
    exit;
}

try {
    ensure_trip_segments_integrity($pdo);

    $check = $pdo->prepare("
        SELECT id, data_channel_id, data_read_key FROM devices
        WHERE id = ? AND owner_id = ? AND status = 'registered'
        LIMIT 1
    ");
    $check->execute([$deviceId, $userId]);
    $deviceRow = $check->fetch(PDO::FETCH_ASSOC);
    if (!$deviceRow) {
        http_response_code(403);
        echo json_encode(['error' => 'Device not found for this user']);
        exit;
    }

    // Only record trips when the ESP32 IoT device is actively online (<= 90s old)
    if (!FUEL_TEST_MODE) {
        $chId = trim((string)($deviceRow['data_channel_id'] ?? ''));
        $rKey = trim((string)($deviceRow['data_read_key'] ?? ''));
        $tsData = thingspeak_fetch_last($chId, $rKey, 5, true);
        $tsTime = ($tsData && !empty($tsData['created_at'])) ? strtotime($tsData['created_at']) : false;
        if (!$tsData || !$tsTime || (time() - $tsTime) > 90) {
            echo json_encode(['status' => 'skipped', 'reason' => 'device_offline']);
            exit;
        }
        if (isset($tsData['field1']) && is_numeric($tsData['field1'])) {
            $fuelPctIn = (float)$tsData['field1'];
        }
    }

    $prevStmt = $pdo->prepare("
        SELECT gps_lat, gps_lng, fuel_percentage, created_at
        FROM trip_segments
        WHERE device_id = ?
        ORDER BY created_at DESC, id DESC
        LIMIT 1
    ");
    $prevStmt->execute([$deviceId]);
    $prev = $prevStmt->fetch(PDO::FETCH_ASSOC);

    $distanceKm = null;
    $dtHours    = null;
    $impliedSpeedKmh = null;

    if ($prev) {
        $prevTs   = strtotime($prev['created_at']);
        $nowTs    = ($clientTsIn && $clientTsIn <= time() && $clientTsIn >= (time() - 1800)) ? (int)$clientTsIn : time();
        $gapSec   = max(0, $nowTs - $prevTs);
        $reportedDtSec = ($segmentDtSecIn && $segmentDtSecIn > 0 && $segmentDtSecIn <= 1800) ? (int)$segmentDtSecIn : 0;

        // If > 30 minutes since last point, start a fresh trip anchor instead of jumping from old location
        if ((time() - $prevTs) > 1800) {
            $prev = null;
        } else {
            $R    = 6371.0;
            $lat1 = deg2rad((float)$prev['gps_lat']);
            $lat2 = deg2rad($gpsLat);
            $dLat = $lat2 - $lat1;
            $dLng = deg2rad($gpsLng - (float)$prev['gps_lng']);
            $a    = sin($dLat/2)**2 + cos($lat1)*cos($lat2)*sin($dLng/2)**2;
            $c    = 2 * atan2(sqrt($a), sqrt(1-$a));
            $distanceKm = $R * $c;

            // Use real elapsed segment duration when departure anchor and destination arrive back-to-back
            $effectiveGapSec = max(1, $gapSec, $reportedDtSec);
            $dtHours = $effectiveGapSec / 3600.0;
            $impliedSpeedKmh = $distanceKm / $dtHours;
        }
    }

    // === GPS JUMP & WALKING GUARD ===
    if ($distanceKm !== null) {
        if ($distanceKm > MAX_SEGMENT_KM) {
            echo json_encode(['status' => 'skipped', 'reason' => 'segment_too_long']);
            exit;
        }
        if ($impliedSpeedKmh !== null && $impliedSpeedKmh > MAX_SPEED_KMH) {
            echo json_encode(['status' => 'skipped', 'reason' => 'implausible_speed']);
            exit;
        }
        if (!$isAnchor && !$isArrival && $reportedSpeed !== null && $reportedSpeed !== false && $reportedSpeed < MIN_RIDING_SPEED_KMH) {
            echo json_encode(['status' => 'skipped', 'reason' => 'walking_or_idle']);
            exit;
        }
    }
    // =======================

    // === FUEL source ===
    if (FUEL_TEST_MODE) {
        if ($prev) {
            $prevFuel = (float)$prev['fuel_percentage'];
            $drop     = ($distanceKm ?? 0) * FUEL_TEST_PCT_PER_KM;
            $fuelPct  = max(0, $prevFuel - $drop);
        } else {
            $fuelPct = FUEL_TEST_START_PCT;
        }
    } else {
        $fuelPct = ($fuelPctIn !== null && $fuelPctIn !== false)
            ? max(0.0, min(100.0, (float)$fuelPctIn))
            : null;
    }

    if ($fuelPct === null) {
        http_response_code(400);
        echo json_encode(['error' => 'No fuel value available']);
        exit;
    }

    $tankLiters  = user_tank_liters($pdo, $userId);
    // Physical motorcycle fuel rate bounds (12.5 - 100 km/L -> 0.010 - 0.080 L/km)
    $minPctPerKm = (0.010 / max(1.0, $tankLiters)) * 100.0;
    $maxPctPerKm = (0.080 / max(1.0, $tankLiters)) * 100.0;

    // Preserve real departure timestamp when an offline/anchor point is queued slightly before arrival
    $recordTs = time();
    if ($clientTsIn && $clientTsIn <= time() && $clientTsIn >= (time() - 1800)) {
        if (!$prev || $clientTsIn >= strtotime($prev['created_at'])) {
            $recordTs = (int)$clientTsIn;
        }
    }
    $recordCreatedAt = date('Y-m-d H:i:s', $recordTs);

    // Anchor-based consumption calculation: accumulates trip distance from the last valid anchor
    // (or trip start) so slosh dips over < 1 km never produce inflated L/km spikes.
    $consumption = null;
    if ($prev && $distanceKm !== null) {
        $accumulatedKm = $distanceKm;
        $anchorFuelPct = (float)$prev['fuel_percentage'];
        $laterFuelPct  = $fuelPct;

        $anchorStmt = $pdo->prepare("
            SELECT fuel_percentage, distance_km, consumption_pct_per_km, created_at
            FROM trip_segments
            WHERE device_id = ?
            ORDER BY created_at DESC, id DESC
            LIMIT 100
        ");
        $anchorStmt->execute([$deviceId]);
        $lastTs = $recordTs;
        foreach ($anchorStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rowTs = strtotime($row['created_at']);
            if (($lastTs - $rowTs) > 1800) break; // Stop at trip boundary
            $rowFuel = (float)$row['fuel_percentage'];

            // Stop at a refueling jump (>= +8% going forward in time) so post-refuel starts clean
            if (($laterFuelPct - $rowFuel) >= 8.0) {
                break;
            }

            if ($row['consumption_pct_per_km'] !== null) {
                $anchorFuelPct = $rowFuel;
                break; // Previous recorded anchor already accounts for earlier distance
            }

            $anchorFuelPct = $rowFuel;
            if ($row['distance_km'] !== null) {
                $accumulatedKm += (float)$row['distance_km'];
            }
            $laterFuelPct = $rowFuel;
            $lastTs = $rowTs;
        }

        $fuelDrop = $anchorFuelPct - $fuelPct;
        if ($fuelDrop >= 0.5 && $accumulatedKm >= 1.0) {
            $rawPctPerKm = $fuelDrop / $accumulatedKm;
            if ($rawPctPerKm >= $minPctPerKm && $rawPctPerKm <= $maxPctPerKm) {
                $consumption = $rawPctPerKm;
            }
        }
    }

    $insert = $pdo->prepare("
        INSERT INTO trip_segments
            (user_id, device_id, gps_lat, gps_lng,
             fuel_percentage, distance_km, consumption_pct_per_km, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $insert->execute([
        $userId,
        $deviceId,
        $gpsLat,
        $gpsLng,
        $fuelPct,
        $distanceKm !== null ? round($distanceKm, 4) : null,
        $consumption !== null ? round($consumption, 4) : null,
        $recordCreatedAt,
    ]);

    $newId = (int)$pdo->lastInsertId();

    // ============================================================
    // 🔔 LIVE ANOMALY DETECTION (Isolation Forest + Rolling Fallback)
    // ============================================================
    if ($prev) {
        try {
            $fuelDropPct = max(0.0, (float)$prev['fuel_percentage'] - (float)$fuelPct);
            $anomalyType = null;
            $anomalyTitle = '';
            $anomalyMsg = '';
            $usedMl = false;

            if (ml_api_is_configured() && ($fuelDropPct > 0 || ($consumption !== null && $consumption > 0))) {
                $histStmt = $pdo->prepare("
                    SELECT fuel_percentage, distance_km, consumption_pct_per_km, created_at
                    FROM trip_segments
                    WHERE device_id = ? AND id != ?
                      AND distance_km IS NOT NULL
                    ORDER BY created_at DESC, id DESC LIMIT 40
                ");
                $histStmt->execute([$deviceId, $newId]);
                $histRows = array_reverse($histStmt->fetchAll(PDO::FETCH_ASSOC));

                $mlHistory = [];
                $prevH = null;
                foreach ($histRows as $hr) {
                    if ($prevH !== null) {
                        $hDt = (float)(strtotime($hr['created_at']) - strtotime($prevH['created_at']));
                        $hDist = (float)$hr['distance_km'];
                        // Skip multi-trip gaps (> 30 min) so huge dt_seconds does not distort Isolation Forest
                        if ($hDt >= 1.0 && $hDt <= 1800.0 && $hDist > 0.0) {
                            $hSpeed = min(120.0, ($hDist / ($hDt / 3600.0)));
                            $mlHistory[] = [
                                'fuel_drop_pct'          => max(0.0, (float)$prevH['fuel_percentage'] - (float)$hr['fuel_percentage']),
                                'distance_km'            => $hDist,
                                'speed_kmh'              => round($hSpeed, 2),
                                'consumption_pct_per_km' => (float)($hr['consumption_pct_per_km'] ?? 0.0),
                                'dt_seconds'             => $hDt,
                            ];
                        }
                    }
                    $prevH = $hr;
                }

                $curDtSec = max(1.0, min(1800.0, (float)($recordTs - strtotime($prev['created_at'])), (float)($reportedDtSec ?? 0)));
                $mlResp = ml_api_post('/detect/anomaly', [
                    'history' => $mlHistory,
                    'current' => [
                        'fuel_drop_pct'          => round($fuelDropPct, 3),
                        'distance_km'            => round((float)($distanceKm ?? 0.0), 4),
                        'speed_kmh'              => round((float)($impliedSpeedKmh ?? 0.0), 2),
                        'consumption_pct_per_km' => round((float)($consumption ?? 0.0), 4),
                        'dt_seconds'             => $curDtSec,
                    ],
                ], 8);
                db_ensure_alive($pdo);

                if (is_array($mlResp) && !empty($mlResp['success'])) {
                    $usedMl = true;
                    if (!empty($mlResp['is_anomaly']) && !empty($mlResp['anomaly_type'])) {
                        $anomalyType  = $mlResp['anomaly_type'];
                        $anomalyTitle = $anomalyType === 'CONSUMPTION_HIGH'
                            ? 'Unusual Fuel Reading Detected (High)'
                            : 'Unusual Fuel Reading Detected (Low)';
                        $anomalyMsg   = (string)($mlResp['message'] ?? 'Unusual fuel pattern detected.');
                    }
                }
            }

            if (!$usedMl && $consumption !== null && $consumption > 0) {
                $baseStmt = $pdo->prepare("
                    SELECT AVG(consumption_pct_per_km) AS avg_rate, COUNT(*) AS n
                    FROM (
                        SELECT consumption_pct_per_km FROM trip_segments
                        WHERE device_id = ?
                          AND consumption_pct_per_km BETWEEN ? AND ?
                          AND distance_km >= 0.010
                          AND id != ?
                        ORDER BY created_at DESC, id DESC LIMIT 30
                    ) t
                ");
                $baseStmt->execute([$deviceId, $minPctPerKm, $maxPctPerKm, $newId]);
                $base = $baseStmt->fetch(PDO::FETCH_ASSOC);

                $n = (int)$base['n'];
                $baseline = (float)$base['avg_rate'];

                if ($n >= 5 && $baseline > 0) {
                    $deviationPct = (($consumption - $baseline) / $baseline) * 100.0;
                    $absDev = abs($deviationPct);
                    if ($absDev >= 30.0) {
                        $anomalyType  = $deviationPct > 0 ? 'CONSUMPTION_HIGH' : 'CONSUMPTION_LOW';
                        $dirW         = $deviationPct > 0 ? 'higher' : 'lower';
                        $anomalyTitle = $deviationPct > 0 ? 'Abnormal Fuel Consumption (High)' : 'Abnormal Fuel Consumption (Low)';
                        $anomalyMsg   = sprintf(
                            'Your recent trip used %.1f%% %s fuel per km than usual. Trip: %.2f%%/km. Average: %.2f%%/km over %d trips.',
                            $absDev, $dirW, $consumption, $baseline, $n
                        );
                    }
                }
            }

            if ($anomalyType !== null) {
                $recentCheck = $pdo->prepare("
                    SELECT id FROM notifications 
                    WHERE user_id = ? AND type = ? AND created_at > NOW() - INTERVAL 2 HOUR
                    LIMIT 1
                ");
                $recentCheck->execute([$userId, $anomalyType]);

                if (!$recentCheck->fetch()) {
                    $ins = $pdo->prepare("
                        INSERT INTO notifications
                            (user_id, device_id, type, title, body, message, is_read)
                        VALUES (?, ?, ?, ?, ?, ?, 0)
                    ");
                    $ins->execute([$userId, $deviceId, $anomalyType, $anomalyTitle, $anomalyMsg, $anomalyMsg]);
                }
            }
        } catch (Throwable $e) {
            error_log('Live anomaly check failed: ' . $e->getMessage());
        }
    }
    // ============================================================

    // Auto-refresh Random Forest prediction when a real consumption drop is saved (throttled every 5 min)
    $autoMlSummary = null;
    if ($consumption !== null && ml_api_is_configured()) {
        try {
            $lastMlStmt = $pdo->prepare("
                SELECT created_at FROM ml_predictions
                WHERE user_id = ? AND device_id = ?
                ORDER BY created_at DESC, id DESC LIMIT 1
            ");
            $lastMlStmt->execute([$userId, $deviceId]);
            $lastMlAt = $lastMlStmt->fetchColumn();
            $mlAgeSec = $lastMlAt ? (time() - strtotime((string)$lastMlAt)) : 9999;
            if ($mlAgeSec >= 300) {
                $autoMlSummary = ml_generate_and_save_prediction($pdo, $userId, $deviceRow, (float)$fuelPct, 15);
            }
        } catch (Throwable $mlErr) {
            error_log('Auto ML prediction failed: ' . $mlErr->getMessage());
        }
    }

    // Rolling summary for the response (filters slosh outliers outside realistic motorcycle bounds)
    $sumStmt = $pdo->prepare("
        SELECT
            (SELECT COUNT(*) FROM (
                SELECT id FROM trip_segments
                WHERE device_id = ? AND distance_km IS NOT NULL
                ORDER BY created_at DESC, id DESC LIMIT 20
            ) s_cnt) AS segments,
            (SELECT COALESCE(AVG(consumption_pct_per_km), 0) FROM (
                SELECT consumption_pct_per_km FROM trip_segments
                WHERE device_id = ?
                  AND consumption_pct_per_km BETWEEN ? AND ?
                ORDER BY created_at DESC, id DESC LIMIT 20
            ) s_avg) AS avg_pct_per_km
    ");
    $sumStmt->execute([$deviceId, $deviceId, $minPctPerKm, $maxPctPerKm]);
    $summary = $sumStmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'status'                 => 'ok',
        'id'                     => $newId,
        'fuel_percentage'        => round((float)$fuelPct, 2),
        'distance_km'            => $distanceKm !== null ? round($distanceKm, 4) : null,
        'consumption_pct_per_km' => $consumption !== null ? round($consumption, 4) : null,
        'recent_segments'        => (int)$summary['segments'],
        'recent_avg_pct_per_km'  => round((float)$summary['avg_pct_per_km'], 4),
    ]);

} catch (Throwable $e) {
    error_log('track.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
}