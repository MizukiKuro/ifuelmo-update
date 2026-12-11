<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/csrf.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Login required']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required']);
    exit;
}

// CSRF Check
$sentToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!csrf_verify('user', $sentToken)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Invalid session. Refresh the page.']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true) ?: [];
$userId = (int)$_SESSION['user_id'];

$brand        = trim($body['brand'] ?? '');
$model        = trim($body['model'] ?? '');
$yearModel    = (int)($body['yearModel'] ?? 0);
$tankCapacity = (float)($body['tankCapacity'] ?? 0);
$plateNumber  = strtoupper(trim($body['plateNumber'] ?? ''));
$fuelType     = $body['fuelType'] ?? '';

if ($brand === '' || $model === '' || $yearModel < 1900 || $tankCapacity <= 0 || $plateNumber === '') {
    echo json_encode(['success' => false, 'message' => 'Please fill out all fields correctly.']);
    exit;
}

if (!in_array($fuelType, ['Regular', 'Premium', 'Diesel'], true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid fuel type.']);
    exit;
}

try {
    $isUpdate = !empty($body['update']);
    $chk = $pdo->prepare("SELECT motorcycleID FROM motorcycles WHERE userID = ? LIMIT 1");
    $chk->execute([$userId]);
    $existingId = $chk->fetchColumn();

    if ($existingId && !$isUpdate) {
        echo json_encode(['success' => false, 'message' => 'You can only register one motorcycle.']);
        exit;
    }

    // Check plate number uniqueness (excluding user's own motorcycle when updating)
    $chkPlate = $pdo->prepare("SELECT motorcycleID FROM motorcycles WHERE plateNumber = ? AND userID != ? LIMIT 1");
    $chkPlate->execute([$plateNumber, $userId]);
    if ($chkPlate->fetch()) {
        echo json_encode(['success' => false, 'message' => 'This plate number is already registered.']);
        exit;
    }

    if ($existingId && $isUpdate) {
        $stmt = $pdo->prepare("
            UPDATE motorcycles
            SET brand = ?, model = ?, yearModel = ?, tankCapacity = ?, plateNumber = ?, fuelType = ?
            WHERE motorcycleID = ? AND userID = ?
        ");
        $stmt->execute([$brand, $model, $yearModel, $tankCapacity, $plateNumber, $fuelType, (int)$existingId, $userId]);
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO motorcycles (userID, brand, model, yearModel, tankCapacity, plateNumber, fuelType)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $brand, $model, $yearModel, $tankCapacity, $plateNumber, $fuelType]);
    }

    echo json_encode(['success' => true]);

} catch (Throwable $e) {
    error_log('register_motorcycle.php: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error.']);
}