<?php
// ============================================================
// File: api/cron_price_forecast.php
// Automated endpoint for scheduled ARIMA forecast updates
// (e.g. via cron-job.org) so forecasts update without admin login.
// Call: GET or POST api/cron_price_forecast.php?key=YOUR_ML_API_KEY
// ============================================================
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../BackEnd/includes/ml_client.php';

$expectedKey = ml_api_key();
$providedKey = trim((string)($_GET['key'] ?? ($_SERVER['HTTP_X_API_KEY'] ?? '')));

if ($expectedKey === '' || $providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    $result = ml_run_and_save_price_forecast($pdo, null);
    http_response_code((int)($result['status'] ?? 200));
    unset($result['status']);
    echo json_encode($result);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('cron_price_forecast.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to run scheduled ARIMA forecast.']);
}
