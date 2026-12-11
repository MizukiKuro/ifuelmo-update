<?php
// File: BackEnd/api/admin/sync_online_prices.php
// Hybrid Online Baseline Fuel Price Preview & Sync with Manual Override Protection
require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/ml_client.php';

$method = $_SERVER['REQUEST_METHOD'];

function check_sync_csrf(): void
{
    $sentToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ($_GET['csrf_token'] ?? ''));
    if (!empty($_SESSION['admin_csrf']) && !empty($sentToken)) {
        if (!hash_equals($_SESSION['admin_csrf'], $sentToken)) {
            admin_json(['success' => false, 'message' => 'CSRF token invalid.'], 419);
        }
    }
}

try {
    ensure_ifuelmo_schema_integrity($pdo);

    if ($method === 'GET') {
        $fuelTypes = $pdo->query(
            "SELECT id, key_name, display_name FROM fuel_types WHERE is_active = 1 ORDER BY sort_order, id"
        )->fetchAll(PDO::FETCH_ASSOC);

        $market = ml_fetch_ph_market_prices($pdo);
        $onlinePrices = is_array($market['prices'] ?? null) ? $market['prices'] : [];
        $localAvgs = is_array($market['local_averages'] ?? null) ? $market['local_averages'] : [];

        $mergedTypes = [];
        foreach ($fuelTypes as $ft) {
            $k = strtolower((string)$ft['key_name']);
            $onlineVal = isset($onlinePrices[$k]) ? round((float)$onlinePrices[$k], 2) : null;
            $localVal = isset($localAvgs[$k]) ? round((float)$localAvgs[$k], 2) : null;
            $mergedTypes[] = [
                'id'              => (int)$ft['id'],
                'key_name'        => $ft['key_name'],
                'display_name'    => $ft['display_name'],
                'online_price'    => $onlineVal,
                'local_average'   => $localVal,
                'suggested_price' => $onlineVal ?? $localVal,
            ];
        }

        $activeStations = (int)$pdo->query("SELECT COUNT(*) FROM stations WHERE status = 'active'")->fetchColumn();
        $totalRows = (int)$pdo->query(
            "SELECT COUNT(*) FROM fuel_prices fp
               JOIN stations s ON s.id = fp.station_id
              WHERE s.status = 'active' AND fp.price > 0"
        )->fetchColumn();
        $manualOverrides = (int)$pdo->query(
            "SELECT COUNT(*) FROM fuel_prices fp
               JOIN stations s ON s.id = fp.station_id
              WHERE s.status = 'active' AND fp.price > 0 AND fp.is_manual_override = 1"
        )->fetchColumn();
        $onlineSynced = (int)$pdo->query(
            "SELECT COUNT(*) FROM fuel_prices fp
               JOIN stations s ON s.id = fp.station_id
              WHERE s.status = 'active' AND fp.price > 0 AND fp.is_manual_override = 0"
        )->fetchColumn();
        $expectedPairs = $activeStations * count($fuelTypes);

        admin_json([
            'success'           => true,
            'online_available'  => (bool)($market['online_available'] ?? false),
            'source'            => $market['source'] ?? 'unavailable',
            'fetched_at_utc'    => $market['fetched_at_utc'] ?? null,
            'market_pct_change' => $market['market_pct_change'] ?? null,
            'error'             => $market['error'] ?? null,
            'fuel_types'        => $mergedTypes,
            'stats'             => [
                'active_stations'    => $activeStations,
                'total_rows'         => $totalRows,
                'manual_overrides'   => $manualOverrides,
                'online_synced_rows' => $onlineSynced,
                'missing_pairs'      => max(0, $expectedPairs - $totalRows),
            ],
        ]);
    }

    if ($method === 'POST') {
        check_sync_csrf();
        $b = body();
        $mode = (string)($b['mode'] ?? 'fill_missing');
        if (!in_array($mode, ['fill_missing', 'update_unlocked', 'overwrite_all'], true)) {
            admin_json(['success' => false, 'message' => 'Invalid sync mode'], 422);
        }

        $rawPrices = $b['prices'] ?? [];
        if (!is_array($rawPrices) || empty($rawPrices)) {
            admin_json(['success' => false, 'message' => 'No benchmark prices supplied'], 422);
        }

        $fuelTypes = $pdo->query(
            "SELECT id, key_name FROM fuel_types WHERE is_active = 1"
        )->fetchAll(PDO::FETCH_ASSOC);

        $idByKey = [];
        $validIds = [];
        foreach ($fuelTypes as $ft) {
            $fid = (int)$ft['id'];
            $validIds[$fid] = true;
            $idByKey[strtolower((string)$ft['key_name'])] = $fid;
        }

        $priceByTypeId = [];
        foreach ($rawPrices as $k => $val) {
            if ($val === '' || $val === null) {
                continue;
            }
            $num = round((float)$val, 2);
            if ($num < 10.0 || $num > 500.0) {
                continue;
            }
            $fid = is_numeric($k) ? (int)$k : ($idByKey[strtolower((string)$k)] ?? 0);
            if ($fid > 0 && isset($validIds[$fid])) {
                $priceByTypeId[$fid] = $num;
            }
        }

        if (empty($priceByTypeId)) {
            admin_json(['success' => false, 'message' => 'Please enter at least one valid fuel price (₱10–₱500).'], 422);
        }

        $stationIds = $pdo->query(
            "SELECT id FROM stations WHERE status = 'active' ORDER BY id ASC"
        )->fetchAll(PDO::FETCH_COLUMN);

        if (empty($stationIds)) {
            admin_json(['success' => false, 'message' => 'No active stations found to sync.'], 404);
        }

        $existingRows = $pdo->query(
            "SELECT station_id, fuel_type_id, price, price_source, is_manual_override FROM fuel_prices"
        )->fetchAll(PDO::FETCH_ASSOC);

        $existingMap = [];
        foreach ($existingRows as $r) {
            $existingMap[(int)$r['station_id'] . ':' . (int)$r['fuel_type_id']] = [
                'price'              => (float)$r['price'],
                'price_source'       => (string)($r['price_source'] ?? 'admin_manual'),
                'is_manual_override' => (int)($r['is_manual_override'] ?? 1),
            ];
        }

        $inserted = 0;
        $updated = 0;
        $skippedManual = 0;
        $skippedExisting = 0;
        $unchanged = 0;

        $pdo->beginTransaction();

        $insStmt = $pdo->prepare("
            INSERT INTO fuel_prices (station_id, fuel_type_id, price, price_source, is_manual_override, updated_by)
            VALUES (?, ?, ?, 'online_sync', 0, ?)
            ON DUPLICATE KEY UPDATE
                price = VALUES(price),
                price_source = 'online_sync',
                is_manual_override = 0,
                updated_by = VALUES(updated_by)
        ");
        $histStmt = $pdo->prepare("
            INSERT INTO fuel_price_history
                (station_id, fuel_type_id, old_price, new_price, changed_by, change_source)
            VALUES (?, ?, ?, ?, ?, 'online_sync')
        ");

        foreach ($stationIds as $sidRaw) {
            $sid = (int)$sidRaw;
            if ($sid <= 0) {
                continue;
            }
            foreach ($priceByTypeId as $fid => $newPrice) {
                $key = $sid . ':' . $fid;
                $existing = $existingMap[$key] ?? null;

                if ($existing === null) {
                    $insStmt->execute([$sid, $fid, $newPrice, $adminId]);
                    $histStmt->execute([$sid, $fid, null, $newPrice, $adminId]);
                    $inserted++;
                    continue;
                }

                if ($mode === 'fill_missing') {
                    $skippedExisting++;
                    continue;
                }

                if ($mode === 'update_unlocked' && $existing['is_manual_override'] === 1) {
                    $skippedManual++;
                    continue;
                }

                $priceChanged = abs($existing['price'] - $newPrice) > 0.001;
                $wasLockedOrOther = ($existing['is_manual_override'] !== 0 || $existing['price_source'] !== 'online_sync');

                if (!$priceChanged && !$wasLockedOrOther) {
                    $unchanged++;
                    continue;
                }

                $insStmt->execute([$sid, $fid, $newPrice, $adminId]);
                if ($priceChanged) {
                    $histStmt->execute([$sid, $fid, $existing['price'], $newPrice, $adminId]);
                }
                $updated++;
            }
        }

        $pdo->commit();

        $sourceNote = substr(trim((string)($b['source_note'] ?? 'online_benchmark')), 0, 80);
        audit_log($pdo, $adminId, 'price.online_sync', 'fuel_prices', null, [
            'mode'             => $mode,
            'source'           => $sourceNote,
            'inserted'         => $inserted,
            'updated'          => $updated,
            'skipped_manual'   => $skippedManual,
            'skipped_existing' => $skippedExisting,
            'unchanged'        => $unchanged,
        ]);

        admin_json([
            'success'          => true,
            'mode'             => $mode,
            'inserted'         => $inserted,
            'updated'          => $updated,
            'skipped_manual'   => $skippedManual,
            'skipped_existing' => $skippedExisting,
            'unchanged'        => $unchanged,
            'message'          => "Synced: {$inserted} added, {$updated} updated, {$skippedManual} manual overrides protected.",
        ]);
    }

    admin_json(['success' => false, 'message' => 'Method not allowed'], 405);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    admin_json(['success' => false, 'message' => 'Sync error: ' . $e->getMessage()], 500);
}
