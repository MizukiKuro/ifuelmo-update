<?php
// ============================================================
// File: ml_run_prediction.php
// Calls the Render Python FastAPI /predict/consumption endpoint
// (Random Forest Regressor) and saves the result to ml_predictions.
// ============================================================
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../BackEnd/includes/ml_client.php';
require_once __DIR__ . '/../BackEnd/includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required']);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

csrf_require('user');

$userId = (int)$_SESSION['user_id'];

try {
    $devStmt = $pdo->prepare("
        SELECT id, device_id, data_channel_id, data_read_key
        FROM devices
        WHERE owner_id = ? AND status = 'registered'
        LIMIT 1
    ");
    $devStmt->execute([$userId]);
    $device = $devStmt->fetch(PDO::FETCH_ASSOC);

    if (!$device) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'No registered device paired.']);
        exit;
    }

    $result = ml_generate_and_save_prediction($pdo, $userId, $device, null, 45);
    http_response_code((int)($result['status'] ?? 200));
    unset($result['status']);
    echo json_encode($result);
} catch (Throwable $e) {
    error_log('ml_run_prediction.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error running ML prediction.']);
}
