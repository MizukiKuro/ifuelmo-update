<?php
session_start();
require_once __DIR__ . '/../../../BackEnd/api/_bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['success' => false, 'message' => 'POST only'], 405);
if (!isset($_SESSION['user_id'])) json_out(['success' => false, 'message' => 'Not logged in'], 401);
rate_limit('pair', 20);

$body = read_json_body(); 
$deviceId = trim((string)($body['deviceID'] ?? ''));
$pairingCode = trim((string)($body['pairingCode'] ?? ''));

if ($deviceId === '' || $pairingCode === '') {
    json_out(['success' => false, 'message' => 'Device ID and Pairing Code are required'], 400);
}

$userId = (int)$_SESSION['user_id'];

try {
    $pdo->beginTransaction();
    
    // 1. Check if this user already has a device paired
    $check = $pdo->prepare("SELECT id FROM devices WHERE owner_id = ? LIMIT 1");
    $check->execute([$userId]);
    if ($check->fetch()) {
        $pdo->rollBack();
        json_out(['success' => false, 'message' => 'Your account already has a registered device.'], 400);
    }

    // 2. Find the device (allow checking even if it's 'unclaimed' or just not found)
    $stmt = $pdo->prepare("SELECT id, pairing_code_hash, data_channel_id, data_read_key FROM devices WHERE device_id = ? LIMIT 1 FOR UPDATE");
    $stmt->execute([$deviceId]); 
    $dev = $stmt->fetch();
    
    if (!$dev) { 
        $pdo->rollBack(); 
        json_out(['success' => false, 'message' => 'Device not found. Please check the Device ID.'], 404); 
    }

    // 3. Check if ESP32 is actually ON (sending data to ThingSpeak)
    $tsData = thingspeak_fetch_last((string)$dev['data_channel_id'], (string)$dev['data_read_key'], 5, false);
    if ($tsData === null) {
        $pdo->rollBack();
        json_out(['success' => false, 'message' => 'Could not reach the device server. Check your internet.'], 500);
    }

    $isOnline = false;
    if (!empty($tsData['created_at'])) {
        $lastUpdate = strtotime($tsData['created_at']);
        if ($lastUpdate !== false && (time() - $lastUpdate) < 90) {
            $isOnline = true;
        }
    }

    if (!$isOnline) {
        $pdo->rollBack();
        json_out(['success' => false, 'message' => 'ESP32 is not ON. Please turn on your device and try again.'], 400);
    }
    
    // 4. Verify the Pairing Code
    if (!password_verify($pairingCode, $dev['pairing_code_hash'])) {
        $pdo->rollBack();
        json_out(['success' => false, 'message' => 'Incorrect Pairing Code'], 401);
    }
    
    // 5. Claim the device
    $update = $pdo->prepare("UPDATE devices SET owner_id = ?, status = 'registered', registered_at = NOW() WHERE id = ? AND owner_id IS NULL");
    $update->execute([$userId, $dev['id']]);
    
    if ($update->rowCount() !== 1) {
        $pdo->rollBack();
        json_out(['success' => false, 'message' => 'Device was already claimed by someone else'], 409);
    }
    
    $pdo->commit();
    json_out(['success' => true, 'deviceID' => $deviceId]);
} catch (Throwable $e) { 
    if ($pdo->inTransaction()) $pdo->rollBack(); 
    json_out(['success' => false, 'message' => 'Database error during pairing'], 500); 
}