<?php
// File: api/admin/dashboard_stats.php
require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();

try {
    $stats = [];

    $stats['total_users']        = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='user' AND status='active'")->fetchColumn();
    $stats['total_stations']     = (int)$pdo->query("SELECT COUNT(*) FROM stations WHERE status='active'")->fetchColumn();
    $stats['total_devices']      = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status='registered'")->fetchColumn();
    $stats['pending_requests']   = (int)$pdo->query("SELECT COUNT(*) FROM fuel_price_requests WHERE status='pending'")->fetchColumn();
    $stats['approved_requests']  = (int)$pdo->query("SELECT COUNT(*) FROM fuel_price_requests WHERE status='approved'")->fetchColumn();
    $stats['declined_requests']  = (int)$pdo->query("SELECT COUNT(*) FROM fuel_price_requests WHERE status='declined'")->fetchColumn();

    // 7-day series
    $days = [];
    for ($i = 6; $i >= 0; $i--) {
        $days[date('Y-m-d', strtotime("-$i days"))] = [
            'date' => date('Y-m-d', strtotime("-$i days")),
            'users'    => 0,
            'stations' => 0,
            'requests' => 0,
        ];
    }
    $stmt = $pdo->query("SELECT DATE(created_at) d, COUNT(*) c FROM users WHERE created_at >= CURDATE() - INTERVAL 6 DAY GROUP BY d");
    foreach ($stmt->fetchAll() as $r) if (isset($days[$r['d']])) $days[$r['d']]['users'] = (int)$r['c'];
    $stmt = $pdo->query("SELECT DATE(created_at) d, COUNT(*) c FROM stations WHERE created_at >= CURDATE() - INTERVAL 6 DAY GROUP BY d");
    foreach ($stmt->fetchAll() as $r) if (isset($days[$r['d']])) $days[$r['d']]['stations'] = (int)$r['c'];
    $stmt = $pdo->query("SELECT DATE(created_at) d, COUNT(*) c FROM fuel_price_requests WHERE created_at >= CURDATE() - INTERVAL 6 DAY GROUP BY d");
    foreach ($stmt->fetchAll() as $r) if (isset($days[$r['d']])) $days[$r['d']]['requests'] = (int)$r['c'];

    $stats['chart'] = array_values($days);

    // Recent activity (last 10 audit entries)
    $stats['recent_activity'] = $pdo->query("
        SELECT l.*, u.name AS admin_name
        FROM admin_audit_log l
        LEFT JOIN users u ON u.id = l.admin_id
        ORDER BY l.id DESC
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);

    admin_json(['success' => true, 'stats' => $stats]);

} catch (Throwable $e) {
    error_log('admin/dashboard_stats.php: ' . $e->getMessage());
    admin_json(['success' => false, 'message' => 'Server error'], 500);
}