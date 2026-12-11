<?php
// ============================================================
// File: save_threshold.php
// Saves user's alert_threshold_pct on their registered device.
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

$userId    = (int)$_SESSION['user_id'];
$threshold = filter_input(INPUT_POST, 'alert_threshold_pct', FILTER_VALIDATE_FLOAT);

if ($threshold === null || $threshold === false || $threshold < 0 || $threshold > 100) {
    echo json_encode(['success' => false, 'message' => 'Threshold must be between 0 and 100.']);
    exit;
}

try {
    $devStmt = $pdo->prepare("
        SELECT id FROM devices
        WHERE owner_id = ? AND status = 'registered'
        LIMIT 1
    ");
    $devStmt->execute([$userId]);
    $device = $devStmt->fetch(PDO::FETCH_ASSOC);

    if (!$device) {
        echo json_encode(['success' => false, 'message' => 'No registered device.']);
        exit;
    }

    $upd = $pdo->prepare("UPDATE devices SET alert_threshold_pct = ? WHERE id = ?");
    $upd->execute([round($threshold, 2), (int)$device['id']]);

    echo json_encode(['success' => true, 'message' => 'Alert threshold saved.']);

} catch (Throwable $e) {
    error_log('save_threshold.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error.']);
}