<?php
// File: api/export_prices.php
session_start();
require_once __DIR__ . '/../config/database.php';

// Optional: Protect this so only you can access it. 
// If you want to test without logging in, comment out the next 3 lines.
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    die("Login required to export data.");
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="fuel_price_history.csv"');

$output = fopen('php://output', 'w');

// Add the CSV headers
fputcsv($output, ['id', 'station_id', 'fuel_type_id', 'old_price', 'new_price', 'changed_at']);

// Fetch all price history
try {
    $stmt = $pdo->query("SELECT id, station_id, fuel_type_id, old_price, new_price, changed_at FROM fuel_price_history ORDER BY changed_at ASC");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, $row);
    }
} catch (Throwable $e) {
    die("Database error: " . $e->getMessage());
}

fclose($output);
exit;