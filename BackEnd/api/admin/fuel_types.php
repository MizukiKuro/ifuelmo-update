<?php
// File: api/admin/fuel_types.php
// GET  → all fuel types
// POST → create { key_name, display_name, sort_order }

require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();
require_once __DIR__ . '/../../includes/csrf.php';

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $rows = $pdo->query("SELECT * FROM fuel_types ORDER BY sort_order, id")->fetchAll();
        admin_json(['success' => true, 'fuel_types' => $rows]);
    }

    if ($method === 'POST') {
        csrf_require('admin');
        $b = body();
        $key    = strtolower(preg_replace('/[^a-z0-9_]/', '', (string)($b['key_name'] ?? '')));
        $disp   = s((string)($b['display_name'] ?? ''), 50);
        $order  = (int)($b['sort_order'] ?? 0);
        if ($key === '' || $disp === '') {
            admin_json(['success' => false, 'message' => 'key and display name required'], 422);
        }
        $pdo->prepare("
            INSERT INTO fuel_types (key_name, display_name, sort_order)
            VALUES (?, ?, ?)
        ")->execute([$key, $disp, $order]);
        $id = (int)$pdo->lastInsertId();
        audit_log($pdo, $adminId, 'fuel_type.create', 'fuel_type', $id, ['key' => $key]);
        admin_json(['success' => true, 'id' => $id]);
    }

    admin_json(['success' => false, 'message' => 'Method not allowed'], 405);
} catch (Throwable $e) {
    error_log('admin/fuel_types.php: ' . $e->getMessage());
    admin_json(['success' => false, 'message' => 'Server error'], 500);
}