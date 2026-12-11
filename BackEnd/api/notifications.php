<?php
// ============================================================
// File: api/notifications.php — V4
// GET  → list user notifications
// POST → { action: 'mark_read' [, id] }
// POST → ?action=check_anomaly   (merged from V2 notification_check.php)
// ============================================================
session_start();
require_once __DIR__ . '/../includes/ml_client.php';
require_once __DIR__ . '/../includes/admin_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Login required']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {

    // ---------- ANOMALY CHECK ----------
    if ($action === 'check_anomaly' && $method === 'POST') {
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

        $mlStmt = $pdo->prepare("
            SELECT id, predicted_consumption_rate FROM ml_predictions
            WHERE user_id = ? AND device_id = ?
            ORDER BY created_at DESC, id DESC LIMIT 1
        ");
        $mlStmt->execute([$userId, $deviceId]);
        $ml = $mlStmt->fetch(PDO::FETCH_ASSOC);
        if (!$ml) {
            echo json_encode(['success' => true, 'created' => 0, 'reason' => 'no_ml_prediction']);
            exit;
        }

        $tank = user_tank_liters($pdo, $userId);
        echo json_encode(ml_check_prediction_anomaly(
            $pdo,
            $userId,
            $deviceId,
            (int)$ml['id'],
            (float)$ml['predicted_consumption_rate'],
            $tank
        ));
        exit;
    }

    // ---------- LIST ----------
    if ($method === 'GET') {
        $stmt = $pdo->prepare("
            SELECT id, device_id, type, title, body, message, link, context_json, is_read, created_at
            FROM notifications
            WHERE user_id = ?
            ORDER BY id DESC
            LIMIT 30
        ");
        $stmt->execute([$userId]);
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $unreadStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $unreadStmt->execute([$userId]);
        $unreadCount = (int)$unreadStmt->fetchColumn();

        echo json_encode([
            'success'       => true,
            'notifications' => $notifications,
            'unread_count'  => $unreadCount,
        ]);
        exit;
    }

    // ---------- MARK READ ----------
    if ($method === 'POST') {
        $input  = json_decode(file_get_contents('php://input'), true) ?: [];
        $act    = $input['action'] ?? '';

        if ($act === 'mark_read') {
            if (!empty($input['id'])) {
                $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
                $stmt->execute([(int)$input['id'], $userId]);
            } else {
                $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
                $stmt->execute([$userId]);
            }
            echo json_encode(['success' => true]);
            exit;
        }
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        exit;
    }

    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);

} catch (Throwable $e) {
    error_log('api/notifications.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
}