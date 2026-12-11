<?php
// ============================================================
// File: clear_notifications.php
// POST { csrf_token, mode: 'delete'|'read' }
// ============================================================
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required']);
    exit;
}

$token = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['device_csrf']) || !hash_equals($_SESSION['device_csrf'], $token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid request token']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$mode   = $_POST['mode'] ?? 'delete';

try {
    if ($mode === 'read') {
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    } else {
        $stmt = $pdo->prepare("DELETE FROM notifications WHERE user_id = ?");
    }
    $stmt->execute([$userId]);
    echo json_encode(['success' => true, 'affected' => $stmt->rowCount()]);
} catch (Throwable $e) {
    error_log('clear_notifications.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
}