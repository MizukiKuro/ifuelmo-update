<?php
// ============================================================
// File: api/system_status.php
// Public endpoint (no auth) — used by index.php to gate the
// login form when maintenance_mode is on, and to read UI config.
// ============================================================
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../config/database.php';

try {
    echo json_encode([
        'success'          => true,
        'maintenance_mode' => db_setting($pdo, 'maintenance_mode', '0') === '1',
        'currency_symbol'  => db_setting($pdo, 'currency_symbol', '₱'),
        'tank_liters'      => (float) db_setting($pdo, 'default_tank_liters', 4.2),
        'maintenance_message' => db_setting($pdo, 'maintenance_message', 'The system is under maintenance.'),
    ]);
} catch (Throwable $e) {
    error_log('api/system_status.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
}