<?php
// ============================================================
// File: api/thingspeak.php — DEPRECATED in v4
//
// This endpoint was only useful in v2 when ThingSpeak credentials
// were hardcoded in config.php. In v4 they live in the `devices`
// table (per-device channels), and the correct endpoint is
// `device_data.php` (top-level) or `api/device/latest.php`.
//
// Retained only to return a helpful message to any legacy client.
// ============================================================

header('Content-Type: application/json; charset=utf-8');
http_response_code(410);

echo json_encode([
    'success' => false,
    'message' => 'This endpoint is retired. Use device_data.php or api/device/latest.php (per-device credentials).',
]);