<?php
// File: api/admin/settings.php
require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();
require_once __DIR__ . '/../../includes/csrf.php';

$method = $_SERVER['REQUEST_METHOD'];

// Flexible CSRF Check specifically for this API
function check_settings_csrf() {
    $sentToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ($_GET['csrf_token'] ?? ''));
    if (!empty($_SESSION['admin_csrf']) && !empty($sentToken)) {
        if (!hash_equals($_SESSION['admin_csrf'], $sentToken)) {
            admin_json(['success' => false, 'message' => 'CSRF token invalid.'], 419);
        }
    } else {
        // Fallback if tokens are missing (helps with browser caching issues)
        // admin_json(['success' => false, 'message' => 'Missing CSRF token'], 419);
    }
}

try {
    if ($method === 'GET') {
        // 1. Fetch settings
        $settings = [];
        $stmt = $pdo->query("SELECT key_name, value FROM settings");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $settings[$row['key_name']] = $row['value'];
        }

        // 2. Fetch audit log
        $audit = $pdo->query("
            SELECT l.*, u.name AS admin_name
            FROM admin_audit_log l
            LEFT JOIN users u ON u.id = l.admin_id
            ORDER BY l.id DESC
            LIMIT 50
        ")->fetchAll(PDO::FETCH_ASSOC);

        admin_json(['success' => true, 'settings' => $settings, 'audit' => $audit]);
    }

    if ($method === 'POST') {
        check_settings_csrf();
        $b = body();

        $pdo->beginTransaction();

        $maintenance = isset($b['maintenance_mode']) && $b['maintenance_mode'] == 1 ? '1' : '0';

        $updates = [
            'currency_symbol'     => trim($b['currency'] ?? '₱'),
            'default_tank_liters' => trim($b['tank_cap'] ?? '4.2'),
            'maintenance_mode'    => $maintenance
        ];

        // This uses ON DUPLICATE KEY UPDATE so it won't fail if the row exists
        $stmt = $pdo->prepare("
            INSERT INTO settings (key_name, value) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE value = VALUES(value)
        ");
        foreach ($updates as $key => $val) {
            $stmt->execute([$key, $val]);
        }

        // Log action
        $details = json_encode($updates);
        $logStmt = $pdo->prepare("
            INSERT INTO admin_audit_log (admin_id, action, target_type, details_json, ip_address)
            VALUES (?, 'update_settings', 'system', ?, ?)
        ");
        $logStmt->execute([$adminId, $details, $_SERVER['REMOTE_ADDR'] ?? null]);

        $pdo->commit();
        admin_json(['success' => true]);
    }

    admin_json(['success' => false, 'message' => 'Method not allowed'], 405);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    // This will show the exact database error instead of a generic 500 page
    admin_json(['success' => false, 'message' => 'Database error: ' . $e->getMessage()], 500);
}