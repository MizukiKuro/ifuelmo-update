<?php
// File: api/admin/price_requests.php
require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();
require_once __DIR__ . '/../../includes/csrf.php';

$method = $_SERVER['REQUEST_METHOD'];

try {
    ensure_ifuelmo_schema_integrity($pdo);

    if ($method === 'GET') {
        $status = in_array($_GET['status'] ?? '', ['pending','approved','declined'], true) ? $_GET['status'] : 'pending';
        $page  = (int)($_GET['page'] ?? 1);
        $limit = (int)($_GET['limit'] ?? 20);

        $sqlBase = "
            SELECT r.*,
                   COALESCE(u.name, CONCAT('User #', r.user_id)) AS user_name,
                   COALESCE(u.email, '') AS user_email,
                   COALESCE(s.name, CONCAT('Station #', r.station_id)) AS station_name,
                   s.brand,
                   COALESCE(ft.display_name, CONCAT('Fuel #', r.fuel_type_id)) AS fuel_name
            FROM fuel_price_requests r
            LEFT JOIN users u       ON u.id = r.user_id
            LEFT JOIN stations s    ON s.id = r.station_id
            LEFT JOIN fuel_types ft ON ft.id = r.fuel_type_id
            WHERE r.status = ?
            ORDER BY r.created_at DESC, r.id DESC
        ";
        $countSql = "SELECT COUNT(*) FROM fuel_price_requests WHERE status = ?";

        $pageData = pager($pdo, $countSql, $sqlBase, [$status], $page, $limit);
        admin_json(['success' => true] + $pageData);
    }

    if ($method === 'POST') {
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ($_GET['csrf_token'] ?? ''));
        if (!empty($_SESSION['admin_csrf']) && !empty($sent) && !hash_equals($_SESSION['admin_csrf'], $sent)) {
            admin_json(['success' => false, 'message' => 'CSRF token invalid.'], 419);
        }

        $b = body();
        $id = (int)($b['id'] ?? 0);
        $action = $_GET['action'] ?? '';

        if ($id <= 0) admin_json(['success' => false, 'message' => 'id required'], 422);

        $stmt = $pdo->prepare("SELECT * FROM fuel_price_requests WHERE id=? AND status='pending'");
        $stmt->execute([$id]);
        $req = $stmt->fetch();
        if (!$req) admin_json(['success' => false, 'message' => 'Request not found or already reviewed'], 404);

        $stationId = (int)$req['station_id'];
        $fuelTypeId = (int)$req['fuel_type_id'];

        if ($action === 'approve') {
            if ($stationId <= 0 || $fuelTypeId <= 0) {
                admin_json(['success' => false, 'message' => 'Invalid station or fuel type on request'], 422);
            }
            $stChk = $pdo->prepare("SELECT name FROM stations WHERE id=? LIMIT 1");
            $stChk->execute([$stationId]);
            $stName = $stChk->fetchColumn();
            if ($stName === false) {
                admin_json(['success' => false, 'message' => 'Referenced station does not exist'], 404);
            }

            $pdo->beginTransaction();
            $cur = $pdo->prepare("SELECT price FROM fuel_prices WHERE station_id=? AND fuel_type_id=?");
            $cur->execute([$stationId, $fuelTypeId]);
            $oldPrice = $cur->fetchColumn();
            $oldPrice = $oldPrice !== false ? (float)$oldPrice : null;

            $newPrice = round((float)$req['suggested_price'], 2);
            $pdo->prepare("
                INSERT INTO fuel_prices (station_id, fuel_type_id, price, price_source, is_manual_override, updated_by)
                VALUES (?, ?, ?, 'request_approved', 1, ?)
                ON DUPLICATE KEY UPDATE
                    price = VALUES(price),
                    price_source = 'request_approved',
                    is_manual_override = 1,
                    updated_by = VALUES(updated_by)
            ")->execute([$stationId, $fuelTypeId, $newPrice, $adminId]);

            $pdo->prepare("
                INSERT INTO fuel_price_history
                    (station_id, fuel_type_id, old_price, new_price, changed_by, change_source, request_id)
                VALUES (?, ?, ?, ?, ?, 'request_approved', ?)
            ")->execute([$stationId, $fuelTypeId, $oldPrice, $newPrice, $adminId, $id]);

            $pdo->prepare("UPDATE fuel_price_requests SET status='approved', reviewed_by=?, reviewed_at=NOW() WHERE id=?")->execute([$adminId, $id]);

            $pdo->commit();

            push_notification(
                $pdo,
                (int)$req['user_id'],
                'request_approved',
                'Price Suggestion Approved',
                "Your price suggestion for {$stName} (₱" . number_format($newPrice, 2) . ") was approved!",
                'index.php'
            );
            audit_log($pdo, $adminId, 'price_request.approve', 'request', $id, ['station_id' => $stationId, 'suggested_price' => $newPrice]);

            admin_json(['success' => true]);
        }

        if ($action === 'decline') {
            $reason = trim((string)($b['reason'] ?? ''));
            if ($reason === '') admin_json(['success' => false, 'message' => 'Reason required'], 422);

            $pdo->beginTransaction();
            $pdo->prepare("UPDATE fuel_price_requests SET status='declined', reviewed_by=?, reviewed_at=NOW(), decline_reason=? WHERE id=?")->execute([$adminId, $reason, $id]);
            $pdo->commit();

            push_notification(
                $pdo,
                (int)$req['user_id'],
                'request_declined',
                'Price Suggestion Declined',
                'Reason: ' . $reason,
                'index.php'
            );
            audit_log($pdo, $adminId, 'price_request.decline', 'request', $id, ['station_id' => $stationId, 'reason' => $reason]);

            admin_json(['success' => true]);
        }

        admin_json(['success' => false, 'message' => 'Unknown action'], 400);
    }

    admin_json(['success' => false, 'message' => 'Method not allowed'], 405);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('admin/price_requests.php: ' . $e->getMessage());
    admin_json(['success' => false, 'message' => 'Database error: ' . $e->getMessage()], 500);
}