<?php
// ============================================================
// File: delete_history.php
// Deletes trip_segments rows for the logged-in user's device.
// Requires POST + device_csrf token.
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

$sentToken = $_POST['csrf_token'] ?? '';
$sessToken = $_SESSION['device_csrf'] ?? '';
if (!$sessToken || !hash_equals($sessToken, $sentToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid request token']);
    exit;
}

$userId = (int)$_SESSION['user_id'];

try {
    $devStmt = $pdo->prepare("
        SELECT id FROM devices
        WHERE owner_id = ? AND status = 'registered'
        LIMIT 1
    ");
    $devStmt->execute([$userId]);
    $device = $devStmt->fetch(PDO::FETCH_ASSOC);

    if (!$device) {
        echo json_encode(['success' => false, 'message' => 'No registered device found']);
        exit;
    }

    $devicePk = (int)$device['id'];

    $del = $pdo->prepare("
        DELETE FROM trip_segments
        WHERE user_id = ? AND device_id = ?
    ");
    $del->execute([$userId, $devicePk]);
    $deleted = $del->rowCount();

    echo json_encode([
        'success' => true,
        'deleted' => $deleted,
        'message' => "Deleted {$deleted} trip segment(s)."
    ]);

} catch (Throwable $e) {
    error_log('delete_history.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
}