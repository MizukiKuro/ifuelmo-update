<?php
// ============================================================
// File: device_data.php
// Returns ThingSpeak latest reading + device + threshold
// Tank capacity now read from settings.default_tank_liters
// ============================================================
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/../BackEnd/config/database.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT id, device_id, data_channel_id, data_read_key,
               COALESCE(alert_threshold_pct, 25.00) AS alert_threshold_pct
        FROM devices
        WHERE owner_id = ? AND status = 'registered'
        LIMIT 1
    ");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$device) {
        http_response_code(404);
        echo json_encode(['error' => 'No registered device found']);
        exit;
    }

    // Get tank capacity from user's registered motorcycle
    $tankLiters = user_tank_liters($pdo, (int)$_SESSION['user_id']);

    $url = 'https://api.thingspeak.com/channels/'
         . rawurlencode($device['data_channel_id'])
         . '/fields/1/last.json?api_key='
         . rawurlencode($device['data_read_key']);

    if (!function_exists('curl_init')) {
        throw new Exception('PHP cURL extension is unavailable.');
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $response  = curl_exec($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($response === false || $httpCode !== 200) {
        throw new Exception('ThingSpeak request failed: ' . $curlError);
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        throw new Exception('Invalid ThingSpeak response.');
    }

    $alertMode = 'hybrid';
    try {
        $modeStmt = $pdo->prepare("SELECT value FROM settings WHERE key_name = ? LIMIT 1");
        $modeStmt->execute(['alert_mode_u' . (int)$_SESSION['user_id']]);
        $mv = strtolower(trim((string)($modeStmt->fetchColumn() ?: 'hybrid')));
        if (in_array($mv, ['hybrid', 'auto', 'manual'], true)) {
            $alertMode = $mv;
        }
    } catch (Throwable $ignore) {
    }

    // Augment with our metadata
    $data['_device'] = [
        'id'                  => (int)$device['id'],
        'device_id'           => $device['device_id'],
        'channel_id'          => $device['data_channel_id'],
        'alert_threshold_pct' => (float)$device['alert_threshold_pct'],
        'alert_mode'          => $alertMode,
        'tank_liters'         => $tankLiters,
    ];

    echo json_encode($data);

} catch (Throwable $e) {
    error_log('device_data.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Unable to retrieve device fuel data.']);
}