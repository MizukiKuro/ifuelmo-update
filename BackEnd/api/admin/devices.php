<?php
// ============================================================
// File: api/admin/devices.php — V4 (Fixed for Admin Panel)
// ============================================================
require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();
require_once __DIR__ . '/../../includes/csrf.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Flexible CSRF Check
function check_admin_csrf() {
    $sentToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ($_GET['csrf_token'] ?? ''));
    if (!empty($_SESSION['admin_csrf']) && !empty($sentToken)) {
        if (!hash_equals($_SESSION['admin_csrf'], $sentToken)) {
            admin_json(['success' => false, 'message' => 'CSRF token invalid.'], 419);
        }
    }
}

try {
    // ============================================================
    // GET REQUESTS (List & Telemetry)
    // ============================================================
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';

        // ----- TELEMETRY -----
        if ($action === 'telemetry') {
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) admin_json(['success' => false, 'message' => 'id required'], 422);

            $stmt = $pdo->prepare("
                SELECT d.*, u.name AS owner_name, s.name AS station_name
                FROM devices d
                LEFT JOIN users u    ON u.id = d.owner_id
                LEFT JOIN stations s ON s.id = d.station_id
                WHERE d.id = ?
            ");
            $stmt->execute([$id]);
            $device = $stmt->fetch();
            if (!$device) admin_json(['success' => false, 'message' => 'Device not found'], 404);

            // Fetch live reading from ThingSpeak
            $live = null;
            if (!empty($device['data_channel_id']) && !empty($device['data_read_key'])) {
                $url = 'https://api.thingspeak.com/channels/' . rawurlencode($device['data_channel_id']) . '/fields/1/last.json?api_key=' . rawurlencode($device['data_read_key']);
                $ctx = stream_context_create(['http' => ['timeout' => 4]]);
                $raw = @file_get_contents($url, false, $ctx);
                if ($raw) $live = json_decode($raw, true);
            }

            // We no longer query the legacy `fuel_readings` table. 
            // We return an empty array for recent readings to prevent DB errors.
            $readings = [];

            admin_json(['success' => true, 'device' => $device, 'readings' => $readings, 'live' => $live]);
        }

        // ----- SINGLE DEVICE FETCH (For Edit Modal) -----
        if ($action === 'get' || (isset($_GET['id']) && $action === 'list')) {
            $id = (int)($_GET['id'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare("
                    SELECT d.*, u.name AS owner_name, s.name AS station_name
                    FROM devices d
                    LEFT JOIN users u    ON u.id = d.owner_id
                    LEFT JOIN stations s ON s.id = d.station_id
                    WHERE d.id = ?
                ");
                $stmt->execute([$id]);
                $d = $stmt->fetch();
                if (!$d) admin_json(['success' => false, 'message' => 'Device not found'], 404);
                admin_json(['success' => true, 'device' => $d]);
            }
        }

        // ----- LIST -----
        $q      = trim((string)($_GET['q'] ?? ''));
        $status = $_GET['status'] ?? 'all';
        $page   = (int)($_GET['page'] ?? 1);
        $limit  = (int)($_GET['limit'] ?? 20);

        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = '(d.device_id LIKE ? OR u.name LIKE ? OR u.email LIKE ?)';
            $like = "%$q%";
            array_push($params, $like, $like, $like);
        }
        if (in_array($status, ['unclaimed','registered','disabled'], true)) {
            $where[] = 'd.status = ?';
            $params[] = $status;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $pageData = pager(
            $pdo,
            "SELECT COUNT(*) FROM devices d LEFT JOIN users u ON u.id = d.owner_id $whereSql",
            "SELECT d.id, d.device_id, d.status, d.owner_id, d.station_id,
                    d.registered_at, d.created_at, d.last_seen_at, d.notes,
                    d.data_channel_id, d.data_read_key, d.data_write_key,
                    d.command_channel_id, d.command_read_key, d.command_write_key,
                    u.name AS owner_name, u.email AS owner_email,
                    s.name AS station_name
             FROM devices d
             LEFT JOIN users u    ON u.id = d.owner_id
             LEFT JOIN stations s ON s.id = d.station_id
             $whereSql
             ORDER BY d.id DESC",
            $params,
            $page,
            $limit
        );

        $stations = $pdo->query("SELECT id, name FROM stations WHERE status='active' ORDER BY name")->fetchAll();
        $pageData['stations'] = $stations;

        admin_json(['success' => true] + $pageData);
    }

    // ============================================================
    // POST REQUESTS (Update, Force Unpair, Delete)
    // ============================================================
    if ($method === 'POST') {
        check_admin_csrf();
        $b = body();
        $action = $b['action'] ?? 'update';
        $id     = (int)($b['id'] ?? 0);
        
        if ($id <= 0) admin_json(['success' => false, 'message' => 'id required'], 422);

        // Verify device exists
        $chk = $pdo->prepare("SELECT id, device_id FROM devices WHERE id = ?");
        $chk->execute([$id]);
        $existing = $chk->fetch();
        if (!$existing) admin_json(['success' => false, 'message' => 'Device not found'], 404);

        // --- 1. UPDATE ---
        if ($action === 'update') {
            $stationId = isset($b['station_id']) && $b['station_id'] !== '' ? (int)$b['station_id'] : null;
            $notes     = trim((string)($b['notes'] ?? ''));

            $pdo->prepare("
                UPDATE devices
                SET station_id = ?, notes = ?,
                    data_channel_id    = ?, data_read_key    = ?, data_write_key    = ?,
                    command_channel_id = ?, command_read_key = ?, command_write_key = ?
                WHERE id = ?
            ")->execute([
                $stationId,
                $notes ?: null,
                s((string)($b['data_channel_id']    ?? ''), 30),
                s((string)($b['data_read_key']      ?? ''), 255),
                s((string)($b['data_write_key']     ?? ''), 255),
                s((string)($b['command_channel_id'] ?? ''), 30),
                s((string)($b['command_read_key']   ?? ''), 255),
                s((string)($b['command_write_key']  ?? ''), 255),
                $id,
            ]);

            audit_log($pdo, $adminId, 'device.update', 'device', $id, ['device_id' => $existing['device_id']]);
            admin_json(['success' => true]);
        }

        // --- 2. FORCE UNPAIR ---
        if ($action === 'force_unpair') {
            $pdo->prepare("
                UPDATE devices
                SET owner_id = NULL, status = 'unclaimed', registered_at = NULL
                WHERE id = ?
            ")->execute([$id]);
            
            audit_log($pdo, $adminId, 'device.force_unpair', 'device', $id, ['device_id' => $existing['device_id']]);
            admin_json(['success' => true]);
        }

        // --- 3. DELETE ---
        if ($action === 'delete') {
            $pdo->prepare("DELETE FROM devices WHERE id = ?")->execute([$id]);
            audit_log($pdo, $adminId, 'device.delete', 'device', $id, ['device_id' => $existing['device_id']]);
            admin_json(['success' => true]);
        }

        admin_json(['success' => false, 'message' => 'Unknown action'], 400);
    }

    admin_json(['success' => false, 'message' => 'Method not allowed'], 405);

} catch (Throwable $e) {
    error_log('admin/devices.php: ' . $e->getMessage());
    admin_json(['success' => false, 'message' => 'Database error: ' . $e->getMessage()], 500);
}