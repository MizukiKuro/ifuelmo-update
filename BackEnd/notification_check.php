<?php
// ============================================================
// File: notification_check.php
// Standalone endpoint — compares latest ML prediction to rolling
// avg of recent trips. Fires an anomaly notification.
// (Also exposed via api/notifications.php?action=check_anomaly)
// ============================================================
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/includes/ml_client.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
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
        echo json_encode(['success' => false, 'message' => 'No device']);
        exit;
    }
    $deviceId = (int)$device['id'];
    $tank     = user_tank_liters($pdo, $userId);

    $mlStmt = $pdo->prepare("
        SELECT id, predicted_consumption_rate
        FROM ml_predictions
        WHERE user_id = ? AND device_id = ?
        ORDER BY created_at DESC, id DESC LIMIT 1
    ");
    $mlStmt->execute([$userId, $deviceId]);
    $ml = $mlStmt->fetch(PDO::FETCH_ASSOC);
    if (!$ml) {
        echo json_encode(['success' => true, 'created' => 0, 'reason' => 'no_ml_prediction']);
        exit;
    }

    $result = ml_check_prediction_anomaly(
        $pdo,
        $userId,
        $deviceId,
        (int)$ml['id'],
        (float)$ml['predicted_consumption_rate'],
        $tank
    );
    echo json_encode($result);
} catch (Throwable $e) {
    error_log('notification_check.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
}