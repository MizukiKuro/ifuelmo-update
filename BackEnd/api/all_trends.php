<?php
// File: api/all_trends.php
session_start();
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Login required']);
    exit;
}

try {
    // Fetch all active stations with their current cheapest price and matching fuel trend (one row per station)
    $stmt = $pdo->query("
        SELECT s.id, s.name, s.brand,
               cp.price AS current_price,
               cp.display_name AS fuel_name,
               t.trend, t.predicted_price
        FROM stations s
        LEFT JOIN (
            SELECT fp1.station_id, fp1.fuel_type_id, fp1.price, ft.display_name
            FROM fuel_prices fp1
            JOIN fuel_types ft ON ft.id = fp1.fuel_type_id
            WHERE fp1.price > 0
              AND fp1.fuel_type_id = (
                  SELECT fp2.fuel_type_id
                  FROM fuel_prices fp2
                  WHERE fp2.station_id = fp1.station_id AND fp2.price > 0
                  ORDER BY fp2.price ASC, fp2.fuel_type_id ASC
                  LIMIT 1
              )
        ) cp ON cp.station_id = s.id
        LEFT JOIN fuel_price_trends t ON t.station_id = s.id AND t.fuel_type_id = cp.fuel_type_id
        WHERE s.status = 'active'
        ORDER BY s.name ASC
    ");
    $stations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'stations' => $stations]);

} catch (Throwable $e) {
    error_log('all_trends.php: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error']);
}