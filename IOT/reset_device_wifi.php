<?php
// File: reset_device_wifi.php
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/../BackEnd/config.php';
require_once __DIR__ . '/../BackEnd/config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in.']);
    exit;
}

if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['device_csrf'] ?? '', $_POST['csrf_token'])) {
    echo json_encode(['success' => false, 'message' => 'Security verification failed.']);
    exit;
}

try {
    $deviceId = $_POST['device_id'] ?? '';

    // Verify device ownership
    $stmt = $pdo->prepare("
        SELECT data_channel_id, command_channel_id, command_write_key
        FROM devices
        WHERE id = :device_id AND owner_id = :owner_id AND status = 'registered'
        LIMIT 1
    ");
    $stmt->execute([':device_id' => $deviceId, ':owner_id' => $_SESSION['user_id']]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$device) {
        echo json_encode(['success' => false, 'message' => 'Device not found or does not belong to you.']);
        exit;
    }

    $channelId = trim((string)($device['command_channel_id'] ?? ''));
    $writeKey  = trim((string)($device['command_write_key'] ?? ''));

    // Fallback to config.php command channel credentials when DB fields are empty
    // and this device uses the configured primary data channel (or has no custom command channel)
    $dataCh = trim((string)($device['data_channel_id'] ?? ''));
    $isPrimaryDevice = ($dataCh === '' || !defined('CHANNEL_ID') || $dataCh === CHANNEL_ID);
    if ($isPrimaryDevice) {
        if ($channelId === '' && defined('CONTROL_CHANNEL_ID')) {
            $channelId = trim((string)CONTROL_CHANNEL_ID);
        }
        if ($writeKey === '' && defined('CONTROL_WRITE_API_KEY')) {
            $writeKey = trim((string)CONTROL_WRITE_API_KEY);
        }
    }

    if ($channelId === '' || $writeKey === '') {
        echo json_encode([
            'success' => false,
            'message' => 'Command channel credentials are missing. Add Command Channel ID and Command Write Key in Admin → IoT Devices.'
        ]);
        exit;
    }

    // Send command to ThingSpeak (prefer cURL on InfinityFree, fallback to stream context)
    $url = "https://api.thingspeak.com/update";
    $postBody = http_build_query(['api_key' => $writeKey, 'field1' => 1]);
    $response = false;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_POSTFIELDS     => $postBody,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
    } else {
        $options = [
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content'       => $postBody,
                'timeout'       => 20,
                'ignore_errors' => true
            ]
        ];
        $response = @file_get_contents($url, false, stream_context_create($options));
    }

    if ($response === false) {
        echo json_encode(['success' => false, 'message' => 'Connection error to ThingSpeak.']);
        exit;
    }

    $entryId = (int) trim((string)$response);

    if ($entryId > 0) {
        echo json_encode(['success' => true, 'message' => 'WiFi Disconnect command sent! ESP32 will reset within ~10s when online.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'ThingSpeak rejected the command (wait 15s between commands or check Command Write API Key).']);
    }

} catch (Throwable $e) {
    error_log("Wi-Fi reset error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error while sending command.']);
}
?>