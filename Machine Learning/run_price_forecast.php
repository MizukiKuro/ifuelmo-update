<?php
// ============================================================
// File: api/admin/run_price_forecast.php
// Calls the Render Python FastAPI /predict/price-trend endpoint
// (ARIMA + online market data) and saves results into fuel_forecasts.
// ============================================================
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../BackEnd/includes/ml_client.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required']);
    exit;
}

if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Admin access required.']);
    exit;
}

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['admin_csrf']) || $csrf === '' || !hash_equals($_SESSION['admin_csrf'], $csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
    exit;
}

try {
    $result = ml_run_and_save_price_forecast($pdo, (int)$_SESSION['user_id']);
    http_response_code((int)($result['status'] ?? 200));
    unset($result['status']);
    echo json_encode($result);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('run_price_forecast.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to save ARIMA forecast.']);
}
