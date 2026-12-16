<?php
// ============================================================
// File: api/device/latest.php — V4 (Accurate Time Check)
// ============================================================
session_start();
require_once __DIR__ . '/../../../BackEnd/api/_bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') json_out(['success' => false, 'message' => 'GET only'], 405);
if (!isset($_SESSION['user_id'])) json_out(['success' => false, 'message' => 'Not logged in'], 401);

try {
    $stmt = $pdo->prepare("
        SELECT id, device_id, data_channel_id, data_read_key,
               COALESCE(alert_threshold_pct, 25.00) AS alert_threshold_pct
        FROM devices
        WHERE owner_id = ? AND status = 'registered'
        LIMIT 1
    ");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $device = $stmt->fetch();

    if (!$device) {
        json_out(['success' => false, 'paired' => false, 'message' => 'No device paired']);
    }

    // Dynamic Tank Capacity
    $tankLiters = user_tank_liters($pdo, (int)$_SESSION['user_id']);

    // Fetch from ThingSpeak (via shared cURL helper)
    $tsData = thingspeak_fetch_last((string)$device['data_channel_id'], (string)$device['data_read_key'], 5, true);

    $reading = null;
    if ($tsData && isset($tsData['field1']) && is_numeric($tsData['field1'])) {
        $percent = max(0, min(100, (float)$tsData['field1']));
        $liters  = ($percent / 100) * $tankLiters;

        // Calculate seconds ago
        $secondsAgo = 9999;
        if (!empty($tsData['created_at'])) {
            $tsTime = strtotime($tsData['created_at']);
            $secondsAgo = max(0, time() - $tsTime);
        }

        $reading = [
            'fuelPercent' => $percent,
            'fuelLiters'  => $liters,
            'rawADC'      => null,
            'created_at'  => $tsData['created_at'] ?? null,
            'seconds_ago' => $secondsAgo
        ];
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

    json_out([
        'success' => true,
        'paired'  => true,
        'device'  => [
            'deviceID'          => $device['device_id'],
            'tankLiters'        => $tankLiters,
            'lastSeen'          => date('Y-m-d H:i:s'),
            'alertThresholdPct' => (float)$device['alert_threshold_pct'],
            'alertMode'         => $alertMode,
        ],
        'reading' => $reading,
    ]);

} catch (Throwable $e) {
    error_log('api/device/latest.php: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Failed to load reading'], 500);
}