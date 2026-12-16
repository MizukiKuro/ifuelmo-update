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
$alertMode = strtolower(trim((string)($_POST['alert_mode'] ?? 'hybrid')));
if (!in_array($alertMode, ['hybrid', 'auto', 'manual'], true)) {
    $alertMode = 'hybrid';
}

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

    $roundedThreshold = round($threshold, 2);
    $upd = $pdo->prepare("UPDATE devices SET alert_threshold_pct = ? WHERE id = ?");
    $upd->execute([$roundedThreshold, (int)$device['id']]);

    try {
        $modeKey = 'alert_mode_u' . $userId;
        $modeStmt = $pdo->prepare("
            INSERT INTO settings (key_name, value) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE value = VALUES(value)
        ");
        $modeStmt->execute([$modeKey, $alertMode]);
    } catch (Throwable $modeErr) {
        error_log('save_threshold mode error: ' . $modeErr->getMessage());
    }

    echo json_encode([
        'success'             => true,
        'alert_threshold_pct' => $roundedThreshold,
        'alert_mode'          => $alertMode,
        'message'             => 'Alert threshold settings saved.',
    ]);

} catch (Throwable $e) {
    error_log('save_threshold.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error.']);
}