<?php
// File: v5/api/price_trend.php
session_start();
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Login required']);
    exit;
}

$stationId = filter_input(INPUT_GET, 'station_id', FILTER_VALIDATE_INT);
$fuelTypeId = filter_input(INPUT_GET, 'fuel_type_id', FILTER_VALIDATE_INT);

if (!$stationId || !$fuelTypeId) {
    echo json_encode(['success' => false, 'message' => 'station_id and fuel_type_id required']);
    exit;
}

try {
    // Reads the pre-calculated ARIMA trend from the database
    $stmt = $pdo->prepare("SELECT trend, predicted_price FROM fuel_price_trends WHERE station_id = ? AND fuel_type_id = ?");
    $stmt->execute([$stationId, $fuelTypeId]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($result) {
        echo json_encode(['success' => true, 'trend_data' => $result]);
    } else {
        echo json_encode(['success' => false, 'message' => 'No trend data available yet.']);
    }
} catch (Throwable $e) {
    error_log('price_trend.php: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error']);
}