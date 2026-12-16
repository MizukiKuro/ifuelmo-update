
<?php
// ============================================================
// iFuel-Mo V4
// File: api/admin/forecasts.php
// Purpose: Admin Price Forecast Management
// ============================================================

session_start();

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/admin_helpers.php';
require_once __DIR__ . '/../../includes/ml_client.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function respond($success, $message = '', $extra = [], $status = 200) {
    http_response_code($status);

    echo json_encode(array_merge([
        'success' => $success,
        'message' => $message
    ], $extra));

    exit;
}

// Admin authentication
if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'admin'
) {
    respond(false, 'Admin access required.', [], 403);
}

$method = $_SERVER['REQUEST_METHOD'];

// GET: Retrieve forecasts
if ($method === 'GET') {
    try {
        $stmt = $pdo->query("
            SELECT
                fuel_group,
                trend,
                amount,
                effective_date,
                is_active,
                updated_at
            FROM fuel_forecasts
            ORDER BY FIELD(
                fuel_group,
                'gasoline',
                'diesel',
                'kerosene'
            )
        ");

        $forecasts = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $forecastByGroup = [];
        foreach ($forecasts as $fc) {
            $gKey = strtolower((string)($fc['fuel_group'] ?? ''));
            $amt = (float)($fc['amount'] ?? 0);
            $tr = strtoupper((string)($fc['trend'] ?? 'STABLE'));
            $active = (int)($fc['is_active'] ?? 0) === 1;
            $delta = 0.0;
            if ($active) {
                if ($tr === 'INCREASE') {
                    $delta = round($amt, 2);
                } elseif ($tr === 'DECREASE') {
                    $delta = round(-$amt, 2);
                }
            }
            $forecastByGroup[$gKey] = [
                'trend'          => $active ? $tr : 'STABLE',
                'amount'         => round($amt, 2),
                'delta'          => $delta,
                'effective_date' => $fc['effective_date'] ?? null,
                'is_active'      => $active ? 1 : 0,
            ];
        }

        $groupForKey = static function (string $keyName): string {
            $k = strtolower($keyName);
            if ($k === 'diesel') {
                return 'diesel';
            }
            if ($k === 'kerosene') {
                return 'kerosene';
            }
            return 'gasoline';
        };

        $fuelTypes = $pdo->query("
            SELECT id, key_name, display_name
            FROM fuel_types
            WHERE is_active = 1
            ORDER BY sort_order, id
        ")->fetchAll(PDO::FETCH_ASSOC);

        $stations = $pdo->query("
            SELECT id, name, brand, address
            FROM stations
            WHERE status = 'active'
            ORDER BY name ASC, id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $priceMap = [];
        $priceRows = $pdo->query("SELECT station_id, fuel_type_id, price, is_manual_override FROM fuel_prices")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($priceRows as $pr) {
            $p = round((float)$pr['price'], 2);
            if ($p <= 0) {
                continue;
            }
            $priceMap[(int)$pr['station_id']][(int)$pr['fuel_type_id']] = [
                'price'              => $p,
                'is_manual_override' => (int)($pr['is_manual_override'] ?? 1),
            ];
        }

        $trendMap = [];
        try {
            $trendRows = $pdo->query("SELECT station_id, fuel_type_id, trend, predicted_price FROM fuel_price_trends")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($trendRows as $trRow) {
                $trendMap[(int)$trRow['station_id']][(int)$trRow['fuel_type_id']] = [
                    'trend'           => (string)($trRow['trend'] ?? 'STABLE'),
                    'predicted_price' => $trRow['predicted_price'] !== null ? round((float)$trRow['predicted_price'], 2) : null,
                ];
            }
        } catch (Throwable $ignore) {
        }

        $brandBuckets = [];
        $branchForecasts = [];
        $areasSet = [];

        foreach ($stations as $st) {
            $sid = (int)$st['id'];
            $name = (string)$st['name'];
            $brand = ifuelmo_normalize_station_brand($st['brand'] ?? null, $name);
            $area = ifuelmo_extract_station_area($st['address'] ?? null, $name);
            $areasSet[$area] = true;

            if (!isset($brandBuckets[$brand])) {
                $brandBuckets[$brand] = [
                    'brand'         => $brand,
                    'station_count' => 0,
                    'areas'         => [],
                    'cur_sums'      => [],
                    'cur_counts'    => [],
                    'fc_sums'       => [],
                    'fc_counts'     => [],
                ];
            }
            $brandBuckets[$brand]['station_count']++;
            $brandBuckets[$brand]['areas'][$area] = true;

            $fuelsForBranch = [];
            foreach ($fuelTypes as $ft) {
                $fid = (int)$ft['id'];
                $keyName = (string)$ft['key_name'];
                $fGroup = $groupForKey($keyName);
                $fcMeta = $forecastByGroup[$fGroup] ?? ['trend' => 'STABLE', 'delta' => 0.0, 'effective_date' => null];
                $delta = (float)$fcMeta['delta'];

                $existing = $priceMap[$sid][$fid] ?? null;
                $curPrice = $existing ? $existing['price'] : null;
                $forecasted = $curPrice !== null
                    ? round(max(10.0, min(500.0, $curPrice + $delta)), 2)
                    : null;

                if ($curPrice !== null) {
                    $brandBuckets[$brand]['cur_sums'][$fid] = ($brandBuckets[$brand]['cur_sums'][$fid] ?? 0.0) + $curPrice;
                    $brandBuckets[$brand]['cur_counts'][$fid] = ($brandBuckets[$brand]['cur_counts'][$fid] ?? 0) + 1;
                    $brandBuckets[$brand]['fc_sums'][$fid] = ($brandBuckets[$brand]['fc_sums'][$fid] ?? 0.0) + $forecasted;
                    $brandBuckets[$brand]['fc_counts'][$fid] = ($brandBuckets[$brand]['fc_counts'][$fid] ?? 0) + 1;
                }

                $mlTrend = $trendMap[$sid][$fid] ?? null;
                $fuelsForBranch[(string)$fid] = [
                    'fuel_type_id'       => $fid,
                    'key_name'           => $keyName,
                    'fuel_group'         => $fGroup,
                    'current_price'      => $curPrice,
                    'forecasted_price'   => $forecasted,
                    'delta'              => $delta,
                    'trend'              => $fcMeta['trend'],
                    'ml_predicted_price' => $mlTrend['predicted_price'] ?? null,
                    'is_manual_override' => $existing ? $existing['is_manual_override'] : null,
                ];
            }

            $branchForecasts[] = [
                'id'      => $sid,
                'name'    => $name,
                'brand'   => $brand,
                'area'    => $area,
                'address' => $st['address'] ?? '',
                'fuels'   => $fuelsForBranch,
            ];
        }

        ksort($brandBuckets, SORT_NATURAL | SORT_FLAG_CASE);
        $brandForecasts = [];
        foreach ($brandBuckets as $brandName => $bucket) {
            $areasForBrand = array_keys($bucket['areas']);
            sort($areasForBrand, SORT_NATURAL | SORT_FLAG_CASE);
            $brandFuels = [];

            foreach ($fuelTypes as $ft) {
                $fid = (int)$ft['id'];
                $keyName = (string)$ft['key_name'];
                $fGroup = $groupForKey($keyName);
                $fcMeta = $forecastByGroup[$fGroup] ?? ['trend' => 'STABLE', 'delta' => 0.0];
                $cnt = (int)($bucket['cur_counts'][$fid] ?? 0);
                $avgCur = $cnt > 0 ? round($bucket['cur_sums'][$fid] / $cnt, 2) : null;
                $avgFc = $cnt > 0 ? round($bucket['fc_sums'][$fid] / $cnt, 2) : null;

                $brandFuels[(string)$fid] = [
                    'fuel_type_id'     => $fid,
                    'key_name'         => $keyName,
                    'display_name'     => $ft['display_name'],
                    'avg_current'      => $avgCur,
                    'avg_forecasted'   => $avgFc,
                    'delta'            => (float)$fcMeta['delta'],
                    'trend'            => $fcMeta['trend'],
                ];
            }

            $brandForecasts[] = [
                'brand'         => $brandName,
                'station_count' => $bucket['station_count'],
                'areas'         => $areasForBrand,
                'fuels'         => $brandFuels,
            ];
        }

        $areasList = array_keys($areasSet);
        sort($areasList, SORT_NATURAL | SORT_FLAG_CASE);

        $displayMode = 'direction_only';
        $freshness = ml_price_forecast_status($pdo, 6);

        respond(true, 'Forecasts loaded.', [
            'forecasts'          => $forecasts,
            'display_mode'       => $displayMode,
            'needs_auto_refresh' => !empty($freshness['needs_refresh']),
            'refresh_reason'     => $freshness['reason'] ?? 'fresh',
            'latest_updated_at'  => $freshness['latest_updated_at'] ?? null,
            'fuel_types'         => array_map(static fn($ft) => [
                'id'           => (int)$ft['id'],
                'key_name'     => $ft['key_name'],
                'display_name' => $ft['display_name'],
            ], $fuelTypes),
            'areas'              => $areasList,
            'brand_forecasts'    => $brandForecasts,
            'branch_forecasts'   => $branchForecasts,
        ]);

    } catch (Throwable $e) {
        error_log('Admin forecasts GET: ' . $e->getMessage());

        respond(false, 'Unable to load forecasts.', [], 500);
    }
}

// Only GET and POST are supported
if ($method !== 'POST') {
    respond(false, 'Method not allowed.', [], 405);
}

// CSRF validation
$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

if (
    empty($_SESSION['admin_csrf']) ||
    $csrf === '' ||
    !hash_equals($_SESSION['admin_csrf'], $csrf)
) {
    respond(false, 'Invalid security token. Refresh the page.', [], 403);
}

// Read JSON
$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input) || !isset($input['forecasts']) || !is_array($input['forecasts'])) {
    respond(false, 'Invalid forecast data.', [], 400);
}

$allowedGroups = [
    'gasoline',
    'diesel',
    'kerosene'
];

$allowedTrends = [
    'DECREASE',
    'INCREASE',
    'STABLE'
];

$submitted = [];

foreach ($input['forecasts'] as $forecast) {

    if (!is_array($forecast)) {
        respond(false, 'Invalid forecast entry.', [], 400);
    }

    $group = $forecast['fuel_group'] ?? '';
    $trend = $forecast['trend'] ?? '';
    $amount = $forecast['amount'] ?? null;
    $date = $forecast['effective_date'] ?? '';
    $active = $forecast['is_active'] ?? null;

    if (
        !in_array($group, $allowedGroups, true) ||
        !in_array($trend, $allowedTrends, true)
    ) {
        respond(false, 'Invalid fuel type or forecast direction.', [], 400);
    }

    if (isset($submitted[$group])) {
        respond(false, 'Duplicate fuel forecast.', [], 400);
    }

    if (
        !is_numeric($amount) ||
        !is_finite((float)$amount) ||
        (float)$amount < 0 ||
        (float)$amount > 999999.99
    ) {
        respond(false, 'Invalid forecast amount for ' . $group . '.', [], 400);
    }

    if (
        !is_string($date) ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
    ) {
        respond(false, 'Invalid effective date.', [], 400);
    }

    $dateObj = DateTime::createFromFormat('!Y-m-d', $date);

    if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
        respond(false, 'Invalid effective date.', [], 400);
    }

    if (!in_array($active, [0, 1, '0', '1', true, false], true)) {
        respond(false, 'Invalid forecast status.', [], 400);
    }

    if ($trend === 'STABLE' && (float)$amount != 0) {
        respond(false, 'Stable forecasts must have a zero amount.', [], 400);
    }

    $submitted[$group] = [
        'fuel_group' => $group,
        'trend' => $trend,
        'amount' => number_format((float)$amount, 2, '.', ''),
        'effective_date' => $date,
        'is_active' => (int)$active
    ];
}

// Require all three fuel groups
if (count($submitted) !== 3) {
    respond(false, 'Please submit Gasoline, Diesel, and Kerosene.', [], 400);
}

try {

    $pdo->beginTransaction();

    $sql = "
        INSERT INTO fuel_forecasts (
            fuel_group,
            trend,
            amount,
            effective_date,
            is_active,
            updated_by
        )
        VALUES (?, ?, ?, ?, ?, ?)

        ON DUPLICATE KEY UPDATE
            trend = VALUES(trend),
            amount = VALUES(amount),
            effective_date = VALUES(effective_date),
            is_active = VALUES(is_active),
            updated_by = VALUES(updated_by)
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($submitted as $forecast) {
        $stmt->execute([
            $forecast['fuel_group'],
            $forecast['trend'],
            $forecast['amount'],
            $forecast['effective_date'],
            $forecast['is_active'],
            $_SESSION['user_id']
        ]);
    }

    $pdo->commit();

    // Refresh per-station forecasted prices in fuel_price_trends so station pages reflect weekly forecasts
    try {
        $trendMap = [
            'gasoline' => ['regular', 'premium'],
            'diesel'   => ['diesel'],
            'kerosene' => ['kerosene'],
        ];
        $ftStmt = $pdo->query("SELECT id, key_name FROM fuel_types WHERE is_active = 1");
        $ftByKey = [];
        foreach ($ftStmt->fetchAll(PDO::FETCH_ASSOC) as $ftRow) {
            $ftByKey[strtolower((string)$ftRow['key_name'])] = (int)$ftRow['id'];
        }

        $upTrend = $pdo->prepare("
            INSERT INTO fuel_price_trends (station_id, fuel_type_id, trend, predicted_price)
            SELECT fp.station_id, fp.fuel_type_id, ?, GREATEST(10.00, LEAST(500.00, ROUND(fp.price + ?, 2)))
            FROM fuel_prices fp
            JOIN stations s ON s.id = fp.station_id
            WHERE s.status = 'active' AND fp.fuel_type_id = ? AND fp.price > 0
            ON DUPLICATE KEY UPDATE
                trend = VALUES(trend),
                predicted_price = VALUES(predicted_price)
        ");

        foreach ($trendMap as $groupName => $keys) {
            if (!isset($submitted[$groupName])) {
                continue;
            }
            $fc = $submitted[$groupName];
            $isActiveFc = (int)$fc['is_active'] === 1;
            $trVal = $isActiveFc ? $fc['trend'] : 'STABLE';
            $delta = 0.0;
            if ($isActiveFc) {
                if ($fc['trend'] === 'INCREASE') {
                    $delta = round((float)$fc['amount'], 2);
                } elseif ($fc['trend'] === 'DECREASE') {
                    $delta = round(-(float)$fc['amount'], 2);
                }
            }
            foreach ($keys as $fKey) {
                if (isset($ftByKey[$fKey])) {
                    $upTrend->execute([$trVal, $delta, $ftByKey[$fKey]]);
                }
            }
        }
    } catch (Throwable $trendErr) {
        error_log('Forecast trends sync note: ' . $trendErr->getMessage());
    }

    // Persist direction-only display mode for price forecasts
    $savedDisplayMode = 'direction_only';
    try {
        $modeUpsert = $pdo->prepare("
            INSERT INTO settings (key_name, value) VALUES ('forecast_display_mode', ?)
            ON DUPLICATE KEY UPDATE value = VALUES(value)
        ");
        $modeUpsert->execute([$savedDisplayMode]);
    } catch (Throwable $modeErr) {
        error_log('Forecast display mode save error: ' . $modeErr->getMessage());
    }

    // Record the admin action when audit logging is available.
    try {
        $details = json_encode(
            ['forecasts' => array_values($submitted), 'display_mode' => $savedDisplayMode],
            JSON_UNESCAPED_UNICODE
        );

        $audit = $pdo->prepare("
            INSERT INTO admin_audit_log (
                admin_id,
                action,
                target_type,
                target_id,
                details_json,
                ip_address
            )
            VALUES (?, ?, ?, NULL, ?, ?)
        ");

        $audit->execute([
            $_SESSION['user_id'],
            'forecast.update',
            'fuel_forecast',
            $details,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

    } catch (Throwable $auditError) {
        error_log('Forecast audit error: ' . $auditError->getMessage());
    }

    respond(true, 'All fuel forecasts saved successfully.');

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Admin forecasts SAVE: ' . $e->getMessage());

    respond(false, 'Unable to save forecasts.', [], 500);
}
