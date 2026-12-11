<?php
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Device-Key');
header('Cache-Control: no-store, no-cache, must-revalidate');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
ini_set('display_errors', '0'); ini_set('log_errors', '1');

function json_out($data, $code = 200) { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function read_json_body() { $raw = file_get_contents('php://input'); if (!$raw) return []; $decoded = json_decode($raw, true); return is_array($decoded) ? $decoded : []; }
function generate_pairing_code() {
    $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ'; $digits = '23456789'; $code = '';
    for ($i = 0; $i < 3; $i++) $code .= $letters[random_int(0, strlen($letters) - 1)];
    $code .= '-';
    for ($i = 0; $i < 3; $i++) $code .= $digits[random_int(0, strlen($digits) - 1)];
    return $code;
}
function is_valid_device_id($id) { return is_string($id) && strlen($id) >= 4 && strlen($id) <= 64 && preg_match('/^[A-Za-z0-9_\-]+$/', $id); }
function rate_limit($bucket, $max = 60) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; $key = preg_replace('/[^a-zA-Z0-9]/', '_', $bucket . '_' . $ip);
    $dir = sys_get_temp_dir() . '/ifuelmo_rl'; if (!is_dir($dir)) @mkdir($dir, 0777, true);
    $file = $dir . '/' . $key . '.json'; $now = time(); $data = ['count' => 0, 'reset' => $now + 60];
    if (file_exists($file)) { $json = @file_get_contents($file); if ($json) { $tmp = json_decode($json, true); if (is_array($tmp) && isset($tmp['reset']) && $tmp['reset'] > $now) $data = $tmp; } }
    $data['count']++; @file_put_contents($file, json_encode($data));
    if ($data['count'] > $max) json_out(['success' => false, 'message' => 'Too many requests. Slow down.'], 429);
}