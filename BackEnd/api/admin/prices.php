<?php
// File: api/admin/prices.php
require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();
require_once __DIR__ . '/../../includes/csrf.php';

$method = $_SERVER['REQUEST_METHOD'];

// Flexible CSRF Check for API requests
function check_price_csrf() {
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
        $stationId = (int)($_GET['station_id'] ?? 0);
        $fuelTypes = $pdo->query("SELECT id, key_name, display_name FROM fuel_types WHERE is_active=1 ORDER BY sort_order")->fetchAll();

        if ($stationId > 0) {
            $stmt = $pdo->prepare("
                SELECT fp.*, ft.key_name, ft.display_name
                FROM fuel_prices fp
                JOIN fuel_types ft ON ft.id = fp.fuel_type_id
                WHERE fp.station_id = ?
            ");
            $stmt->execute([$stationId]);
            $current = [];
            foreach ($stmt->fetchAll() as $r) {
                $current[$r['fuel_type_id']] = $r;
            }

            $merged = [];
            foreach ($fuelTypes as $ft) {
                $row = $current[$ft['id']] ?? null;
                $merged[] = [
                    'fuel_type_id'       => (int)$ft['id'],
                    'fuel_key'           => $ft['key_name'],
                    'display_name'       => $ft['display_name'],
                    'price'              => $row !== null ? (float)$row['price'] : null,
                    'price_source'       => $row['price_source'] ?? null,
                    'is_manual_override' => $row !== null ? (int)($row['is_manual_override'] ?? 1) : 0,
                    'updated_at'         => $row['updated_at'] ?? null,
                    'updated_by'         => $row['updated_by'] ?? null,
                ];
            }
            admin_json(['success' => true, 'fuel_types' => $fuelTypes, 'prices' => $merged]);
        }

        // All stations' current prices summary
        $rows = $pdo->query("
            SELECT s.id AS station_id, s.name AS station_name, s.brand,
                   ft.id AS fuel_type_id, ft.key_name, ft.display_name,
                   fp.price, fp.price_source, fp.is_manual_override, fp.updated_at
            FROM stations s
            LEFT JOIN fuel_prices fp ON fp.station_id = s.id
            LEFT JOIN fuel_types ft ON ft.id = fp.fuel_type_id
            WHERE s.status = 'active'
            ORDER BY s.name, ft.sort_order
        ")->fetchAll();
        admin_json(['success' => true, 'fuel_types' => $fuelTypes, 'prices' => $rows]);
    }

    if ($method === 'POST') {
        check_price_csrf();
        $b = body();
        $stationId      = (int)($b['station_id']   ?? 0);
        $fuelTypeId     = (int)($b['fuel_type_id'] ?? 0);
        $unlockOverride = !empty($b['unlock_override']);
        $price          = (float)($b['price']      ?? 0);

        if ($unlockOverride) {
            if ($stationId <= 0 || $fuelTypeId <= 0) {
                admin_json(['success' => false, 'message' => 'station_id and fuel_type_id are required'], 422);
            }
            $upd = $pdo->prepare("
                UPDATE fuel_prices
                   SET price_source = 'online_sync',
                       is_manual_override = 0,
                       updated_by = ?
                 WHERE station_id = ? AND fuel_type_id = ?
            ");
            $upd->execute([$adminId, $stationId, $fuelTypeId]);
            if ($upd->rowCount() === 0) {
                $chk = $pdo->prepare("SELECT 1 FROM fuel_prices WHERE station_id=? AND fuel_type_id=?");
                $chk->execute([$stationId, $fuelTypeId]);
                if (!$chk->fetch()) {
                    admin_json(['success' => false, 'message' => 'No existing price row to unlock'], 404);
                }
            }
            admin_json(['success' => true, 'unlocked' => true, 'is_manual_override' => 0]);
        }

        if ($stationId <= 0 || $fuelTypeId <= 0 || $price <= 0) {
            admin_json(['success' => false, 'message' => 'station_id, fuel_type_id, valid price are required'], 422);
        }

        // Ensure station + fuel type exist
        $chk = $pdo->prepare("SELECT 1 FROM stations WHERE id=? AND status!='archived'");
        $chk->execute([$stationId]);
        if (!$chk->fetch()) admin_json(['success' => false, 'message' => 'Station not found or archived'], 404);

        $chk = $pdo->prepare("SELECT 1 FROM fuel_types WHERE id=? AND is_active=1");
        $chk->execute([$fuelTypeId]);
        if (!$chk->fetch()) admin_json(['success' => false, 'message' => 'Fuel type invalid'], 404);

        // Read old price for history
        $oldStmt = $pdo->prepare("SELECT price FROM fuel_prices WHERE station_id=? AND fuel_type_id=?");
        $oldStmt->execute([$stationId, $fuelTypeId]);
        $oldPrice = $oldStmt->fetchColumn();
        $oldPrice = $oldPrice !== false ? (float)$oldPrice : null;

        $pdo->beginTransaction();
        // Upsert with manual override protection
        $pdo->prepare("
            INSERT INTO fuel_prices (station_id, fuel_type_id, price, price_source, is_manual_override, updated_by)
            VALUES (?, ?, ?, 'admin_manual', 1, ?)
            ON DUPLICATE KEY UPDATE
                price = VALUES(price),
                price_source = 'admin_manual',
                is_manual_override = 1,
                updated_by = VALUES(updated_by)
        ")->execute([$stationId, $fuelTypeId, $price, $adminId]);

        // History
        if ($oldPrice === null || abs($oldPrice - $price) > 0.001) {
            $pdo->prepare("
                INSERT INTO fuel_price_history
                    (station_id, fuel_type_id, old_price, new_price, changed_by, change_source)
                VALUES (?, ?, ?, ?, ?, 'admin_direct')
            ")->execute([$stationId, $fuelTypeId, $oldPrice, $price, $adminId]);
        }
        $pdo->commit();

        admin_json(['success' => true, 'old_price' => $oldPrice, 'new_price' => $price]);
    }

    if ($method === 'DELETE') {
        check_price_csrf();
        $stationId  = (int)($_GET['station_id']   ?? 0);
        $fuelTypeId = (int)($_GET['fuel_type_id'] ?? 0);
        if ($stationId <= 0 || $fuelTypeId <= 0) {
            admin_json(['success' => false, 'message' => 'station_id and fuel_type_id required'], 422);
        }

        $oldStmt = $pdo->prepare("SELECT price FROM fuel_prices WHERE station_id=? AND fuel_type_id=?");
        $oldStmt->execute([$stationId, $fuelTypeId]);
        $oldPrice = $oldStmt->fetchColumn();
        if ($oldPrice === false) admin_json(['success' => false, 'message' => 'Price not found'], 404);

        $pdo->prepare("DELETE FROM fuel_prices WHERE station_id=? AND fuel_type_id=?")->execute([$stationId, $fuelTypeId]);
        $pdo->prepare("
            INSERT INTO fuel_price_history
                (station_id, fuel_type_id, old_price, new_price, changed_by, change_source)
            VALUES (?, ?, ?, 0, ?, 'admin_direct')
        ")->execute([$stationId, $fuelTypeId, $oldPrice, $adminId]);

        admin_json(['success' => true]);
    }

    admin_json(['success' => false, 'message' => 'Method not allowed'], 405);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('admin/prices.php: ' . $e->getMessage());
    admin_json(['success' => false, 'message' => 'Database error: ' . $e->getMessage()], 500);
}