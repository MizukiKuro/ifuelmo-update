<?php
// ============================================================
// File: api/admin/stations.php — V4
// Adds ?id=<n> single fetch (used by admin.js openStationModal)
// ============================================================
require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();
require_once __DIR__ . '/../../includes/csrf.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function check_admin_csrf() {
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ($_GET['csrf_token'] ?? ''));
    if (!empty($_SESSION['admin_csrf']) && !empty($sent)) {
        if (!hash_equals($_SESSION['admin_csrf'], $sent)) {
            admin_json(['success' => false, 'message' => 'CSRF token invalid.'], 419);
        }
    }
}

function attach_prices(PDO $pdo, array &$rows): void {
    if (empty($rows)) return;
    $ids = array_values(array_unique(array_map('intval', array_column($rows, 'id'))));
    $ids = array_values(array_filter($ids, fn($id) => $id > 0));
    if (empty($ids)) {
        foreach ($rows as &$row) {
            $row['prices'] = [];
            $row['fuel_count'] = 0;
        }
        unset($row);
        return;
    }
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("
        SELECT fp.station_id,
               fp.fuel_type_id,
               COALESCE(ft.key_name, CONCAT('fuel_', fp.fuel_type_id)) AS fuel,
               COALESCE(ft.display_name, CONCAT('Fuel #', fp.fuel_type_id)) AS display_name,
               fp.price,
               fp.updated_at
        FROM fuel_prices fp
        LEFT JOIN fuel_types ft ON ft.id = fp.fuel_type_id
        WHERE fp.station_id IN ($in)
          AND fp.price > 0
        ORDER BY COALESCE(ft.sort_order, fp.fuel_type_id), fp.price ASC
    ");
    $stmt->execute($ids);
    $byStation = [];
    foreach ($stmt->fetchAll() as $r) {
        $byStation[(int)$r['station_id']][] = $r;
    }
    foreach ($rows as &$row) {
        $row['prices'] = $byStation[(int)$row['id']] ?? [];
        $row['fuel_count'] = count($row['prices']);
    }
    unset($row);
}

try {
    ensure_ifuelmo_schema_integrity($pdo);

    // ---------- GET ----------
    if ($method === 'GET') {

        // Single station
        if (isset($_GET['id'])) {
            $id = (int)$_GET['id'];
            if ($id <= 0) admin_json(['success' => false, 'message' => 'Invalid id'], 422);

            $stmt = $pdo->prepare("SELECT * FROM stations WHERE id = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) admin_json(['success' => false, 'message' => 'Station not found'], 404);

            $rows = [$row];
            attach_prices($pdo, $rows);
            admin_json(['success' => true, 'rows' => $rows, 'station' => $rows[0]]);
        }

        // List
        $search = trim((string)($_GET['q'] ?? ''));
        $status = $_GET['status'] ?? 'all';
        $page   = (int)($_GET['page'] ?? 1);
        $limit  = (int)($_GET['limit'] ?? 20);

        $where = [];
        $params = [];
        if ($search !== '') {
            $where[] = "(name LIKE ? OR address LIKE ? OR brand LIKE ?)";
            $like = "%$search%";
            array_push($params, $like, $like, $like);
        }
        if (in_array($status, ['active','inactive','archived'], true)) {
            $where[] = "status = ?";
            $params[] = $status;
        } else {
            $where[] = "status != 'archived'";
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $pageData = pager(
            $pdo,
            "SELECT COUNT(*) FROM stations $whereSql",
            "SELECT * FROM stations $whereSql ORDER BY name ASC",
            $params,
            $page,
            $limit
        );
        attach_prices($pdo, $pageData['rows']);
        admin_json(['success' => true] + $pageData);
    }

    // ---------- POST (create) ----------
    if ($method === 'POST') {
        check_admin_csrf();
        $b = body();

        $name    = trim((string)($b['name']    ?? ''));
        $brand   = trim((string)($b['brand']   ?? ''));
        $address = trim((string)($b['address'] ?? ''));
        $desc    = trim((string)($b['description'] ?? ''));
        $lat     = (float)($b['lat'] ?? 0);
        $lng     = (float)($b['lng'] ?? 0);

        if ($name === '' || $address === '' || $lat == 0 || $lng == 0) {
            admin_json(['success' => false, 'message' => 'Name, address, and valid lat/lng are required.'], 422);
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("
            INSERT INTO stations (name, brand, address, description, lat, lng, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, 'active', ?)
        ");
        $stmt->execute([$name, $brand ?: null, $address, $desc ?: null, $lat, $lng, $adminId]);
        $id = (int)$pdo->lastInsertId();
        if ($id <= 0) {
            throw new RuntimeException('Failed to create station ID.');
        }

        if (!empty($b['prices']) && is_array($b['prices'])) {
            $ins = $pdo->prepare("
                INSERT INTO fuel_prices (station_id, fuel_type_id, price, price_source, is_manual_override, updated_by)
                VALUES (?, ?, ?, 'admin_manual', 1, ?)
                ON DUPLICATE KEY UPDATE
                    price = VALUES(price),
                    price_source = 'admin_manual',
                    is_manual_override = 1,
                    updated_by = VALUES(updated_by)
            ");
            $hist = $pdo->prepare("
                INSERT INTO fuel_price_history
                    (station_id, fuel_type_id, old_price, new_price, changed_by, change_source)
                VALUES (?, ?, NULL, ?, ?, 'admin_direct')
            ");
            foreach ($b['prices'] as $fuelId => $priceVal) {
                $fid = (int)$fuelId;
                if ($fid > 0 && is_numeric($priceVal) && (float)$priceVal > 0) {
                    $newPrice = round((float)$priceVal, 2);
                    $ins->execute([$id, $fid, $newPrice, $adminId]);
                    $hist->execute([$id, $fid, $newPrice, $adminId]);
                }
            }
        }
        $pdo->commit();

        audit_log($pdo, $adminId, 'station.create', 'station', $id, ['name' => $name]);
        admin_json(['success' => true, 'id' => $id]);
    }

    // ---------- PUT (update) ----------
    if ($method === 'PUT') {
        check_admin_csrf();
        $b  = body();
        $id = (int)($b['id'] ?? 0);
        if ($id <= 0) admin_json(['success' => false, 'message' => 'id required'], 422);

        $name    = trim((string)($b['name']    ?? ''));
        $brand   = trim((string)($b['brand']   ?? ''));
        $address = trim((string)($b['address'] ?? ''));
        $desc    = trim((string)($b['description'] ?? ''));
        $lat     = (float)($b['lat'] ?? 0);
        $lng     = (float)($b['lng'] ?? 0);
        $status  = in_array($b['status'] ?? '', ['active','inactive','archived'], true)
                   ? $b['status'] : 'active';

        if ($name === '' || $address === '' || $lat == 0 || $lng == 0) {
            admin_json(['success' => false, 'message' => 'Invalid fields'], 422);
        }

        $pdo->beginTransaction();
        $pdo->prepare("
            UPDATE stations
            SET name=?, brand=?, address=?, description=?, lat=?, lng=?, status=?
            WHERE id=?
        ")->execute([$name, $brand ?: null, $address, $desc ?: null, $lat, $lng, $status, $id]);

        if (!empty($b['prices']) && is_array($b['prices'])) {
            $oldStmt = $pdo->prepare("SELECT price FROM fuel_prices WHERE station_id=? AND fuel_type_id=? LIMIT 1");
            $ins = $pdo->prepare("
                INSERT INTO fuel_prices (station_id, fuel_type_id, price, price_source, is_manual_override, updated_by)
                VALUES (?, ?, ?, 'admin_manual', 1, ?)
                ON DUPLICATE KEY UPDATE
                    price = VALUES(price),
                    price_source = 'admin_manual',
                    is_manual_override = 1,
                    updated_by = VALUES(updated_by)
            ");
            $hist = $pdo->prepare("
                INSERT INTO fuel_price_history
                    (station_id, fuel_type_id, old_price, new_price, changed_by, change_source)
                VALUES (?, ?, ?, ?, ?, 'admin_direct')
            ");
            foreach ($b['prices'] as $fuelId => $priceVal) {
                $fid = (int)$fuelId;
                if ($fid > 0 && is_numeric($priceVal) && (float)$priceVal > 0) {
                    $newPrice = round((float)$priceVal, 2);
                    $oldStmt->execute([$id, $fid]);
                    $oldRaw = $oldStmt->fetchColumn();
                    $oldPrice = $oldRaw !== false ? (float)$oldRaw : null;

                    $ins->execute([$id, $fid, $newPrice, $adminId]);
                    if ($oldPrice === null || abs($oldPrice - $newPrice) > 0.001) {
                        $hist->execute([$id, $fid, $oldPrice, $newPrice, $adminId]);
                    }
                }
            }
        }
        $pdo->commit();

        audit_log($pdo, $adminId, 'station.update', 'station', $id, ['name' => $name]);
        admin_json(['success' => true]);
    }

    // ---------- DELETE (archive) ----------
    if ($method === 'DELETE') {
        check_admin_csrf();
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) admin_json(['success' => false, 'message' => 'id required'], 422);

        $pdo->prepare("UPDATE stations SET status='archived' WHERE id=?")->execute([$id]);
        audit_log($pdo, $adminId, 'station.archive', 'station', $id);
        admin_json(['success' => true]);
    }

    admin_json(['success' => false, 'message' => 'Method not allowed'], 405);

} catch (Throwable $e) {
    error_log('admin/stations.php: ' . $e->getMessage());
    admin_json(['success' => false, 'message' => 'Database error'], 500);
}