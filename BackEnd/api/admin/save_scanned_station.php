<?php
// File: api/admin/save_scanned_station.php
require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();
require_once __DIR__ . '/../../includes/csrf.php';

try {
    ensure_ifuelmo_schema_integrity($pdo);

    // Check CSRF flexibly
    $sentToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (!empty($_SESSION['admin_csrf']) && !empty($sentToken)) {
        if (!hash_equals($_SESSION['admin_csrf'], $sentToken)) {
            admin_json(['success' => false, 'message' => 'CSRF token invalid.'], 419);
        }
    }

    $b = body();

    $name    = trim((string)($b['name'] ?? ''));
    $brand   = trim((string)($b['brand'] ?? ''));
    $address = trim((string)($b['address'] ?? ''));
    $lat     = (float)($b['lat'] ?? 0);
    $lng     = (float)($b['lng'] ?? 0);
    $prices  = $b['prices'] ?? []; // Array of fuel_type_id => price

    if ($name === '' || $lat == 0 || $lng == 0) {
        admin_json(['success' => false, 'message' => 'Name and location are required.'], 422);
    }

    $pdo->beginTransaction();

    // 1. Check if station already exists (within ~10m & matching name) to prevent duplicates
    $chk = $pdo->prepare("
        SELECT id FROM stations
        WHERE LOWER(TRIM(name)) = LOWER(TRIM(?))
          AND ABS(lat - ?) < 0.0001
          AND ABS(lng - ?) < 0.0001
          AND status != 'archived'
        LIMIT 1
    ");
    $chk->execute([$name, $lat, $lng]);
    $existingId = $chk->fetchColumn();

    if ($existingId && (int)$existingId > 0) {
        $stationId = (int)$existingId;
        $pdo->prepare("UPDATE stations SET brand=?, address=?, status='active' WHERE id=?")
            ->execute([$brand ?: null, $address ?: null, $stationId]);
    } else {
        $pdo->prepare("
            INSERT INTO stations (name, brand, address, lat, lng, status, created_by)
            VALUES (?, ?, ?, ?, ?, 'active', ?)
        ")->execute([$name, $brand ?: null, $address ?: null, $lat, $lng, $adminId]);
        $stationId = (int)$pdo->lastInsertId();
    }

    if ($stationId <= 0) {
        throw new RuntimeException('Failed to resolve valid station ID.');
    }

    // 2. Save Prices cleanly with accurate price history
    $oldStmt = $pdo->prepare("SELECT price FROM fuel_prices WHERE station_id=? AND fuel_type_id=? LIMIT 1");
    $insPrice = $pdo->prepare("
        INSERT INTO fuel_prices (station_id, fuel_type_id, price, price_source, is_manual_override, updated_by)
        VALUES (?, ?, ?, 'admin_manual', 1, ?)
        ON DUPLICATE KEY UPDATE
            price = VALUES(price),
            price_source = 'admin_manual',
            is_manual_override = 1,
            updated_by = VALUES(updated_by)
    ");
    $history = $pdo->prepare("
        INSERT INTO fuel_price_history (station_id, fuel_type_id, old_price, new_price, changed_by, change_source)
        VALUES (?, ?, ?, ?, ?, 'admin_direct')
    ");

    foreach ($prices as $fuelId => $priceVal) {
        $fid = (int)$fuelId;
        if ($fid > 0 && is_numeric($priceVal) && (float)$priceVal > 0) {
            $newPrice = round((float)$priceVal, 2);
            $oldStmt->execute([$stationId, $fid]);
            $oldRaw = $oldStmt->fetchColumn();
            $oldPrice = $oldRaw !== false ? (float)$oldRaw : null;

            $insPrice->execute([$stationId, $fid, $newPrice, $adminId]);
            if ($oldPrice === null || abs($oldPrice - $newPrice) > 0.001) {
                $history->execute([$stationId, $fid, $oldPrice, $newPrice, $adminId]);
            }
        }
    }

    $pdo->commit();
    admin_json(['success' => true, 'station_id' => $stationId]);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('save_scanned_station: ' . $e->getMessage());
    admin_json(['success' => false, 'message' => 'Database error: ' . $e->getMessage()], 500);
}