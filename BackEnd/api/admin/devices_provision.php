<?php
// File: api/admin/devices_provision.php
// POST { device_id, pairing_code, data_channel_id, data_read_key, data_write_key,
//        command_channel_id, command_read_key, command_write_key, station_id? }

require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();
require_once __DIR__ . '/../../includes/csrf.php';
csrf_require('admin');

try {
    $b = body();

    $deviceId  = s((string)($b['device_id'] ?? ''), 100);
    $pairCode  = trim((string)($b['pairing_code'] ?? ''));

    if ($deviceId === '' || $pairCode === '') {
        admin_json(['success' => false, 'message' => 'device_id and pairing_code required'], 422);
    }
    if (!preg_match('/^[A-Za-z0-9_\-]+$/', $deviceId)) {
        admin_json(['success' => false, 'message' => 'device_id must be alphanumeric/underscore/dash'], 422);
    }

    // Uniqueness
    $chk = $pdo->prepare("SELECT id FROM devices WHERE device_id = ?");
    $chk->execute([$deviceId]);
    if ($chk->fetch()) {
        admin_json(['success' => false, 'message' => 'Device ID already exists'], 409);
    }

    $pairHash = password_hash($pairCode, PASSWORD_DEFAULT);
    $stationId = isset($b['station_id']) && $b['station_id'] !== '' ? (int)$b['station_id'] : null;

    $pdo->prepare("
        INSERT INTO devices (
            device_id, owner_id, station_id, pairing_code_hash,
            data_channel_id, data_read_key, data_write_key,
            command_channel_id, command_read_key, command_write_key,
            status
        ) VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, 'unclaimed')
    ")->execute([
        $deviceId,
        $stationId,
        $pairHash,
        s((string)($b['data_channel_id'] ?? ''), 30),
        s((string)($b['data_read_key'] ?? ''), 255),
        s((string)($b['data_write_key'] ?? ''), 255),
        s((string)($b['command_channel_id'] ?? ''), 30),
        s((string)($b['command_read_key'] ?? ''), 255),
        s((string)($b['command_write_key'] ?? ''), 255),
    ]);

    $id = (int)$pdo->lastInsertId();
    audit_log($pdo, $adminId, 'device.provision', 'device', $id, ['device_id' => $deviceId]);
    admin_json(['success' => true, 'id' => $id]);
} catch (Throwable $e) {
    error_log('admin/devices_provision.php: ' . $e->getMessage());
    admin_json(['success' => false, 'message' => 'Server error'], 500);
}