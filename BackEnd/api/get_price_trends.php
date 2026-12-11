<?php
// ============================================================
// File: api/get_price_trends.php — (Brand Level Trends)
// Returns the average fuel price history for a specific brand.
// ============================================================
session_start();
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Login required']);
    exit;
}

$brand = trim($_GET['brand'] ?? '');
if ($brand === '') {
    echo json_encode(['success' => false, 'message' => 'Invalid brand.']);
    exit;
}

try {
    // 1. Determine the most common fuel type for this brand (to display in the chart title)
    $fuelStmt = $pdo->prepare("
        SELECT ft.display_name, COUNT(*) as cnt
        FROM fuel_prices fp
        JOIN fuel_types ft ON ft.id = fp.fuel_type_id
        JOIN stations s ON s.id = fp.station_id
        WHERE s.brand = ?
        GROUP BY ft.id
        ORDER BY cnt DESC LIMIT 1
    ");
    $fuelStmt->execute([$brand]);
    $fuelName = $fuelStmt->fetchColumn() ?: 'Fuel';

    // 2. Get the average price history for all stations of this brand over the last 30 days
    $stmt = $pdo->prepare("
        SELECT DATE(fph.changed_at) AS changed_at, AVG(fph.new_price) AS price
        FROM fuel_price_history fph
        JOIN stations s ON s.id = fph.station_id
        WHERE s.brand = ?
          AND fph.changed_at >= NOW() - INTERVAL 30 DAY
        GROUP BY DATE(fph.changed_at)
        ORDER BY changed_at ASC
    ");
    $stmt->execute([$brand]);
    $trends = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Fallback: If no history in last 30 days, get the last 5 recorded changes
    if (empty($trends)) {
        $stmt = $pdo->prepare("
            SELECT fph.changed_at, fph.new_price AS price
            FROM fuel_price_history fph
            JOIN stations s ON s.id = fph.station_id
            WHERE s.brand = ?
            ORDER BY fph.changed_at DESC
            LIMIT 5
        ");
        $stmt->execute([$brand]);
        $trends = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    echo json_encode([
        'success' => true,
        'fuel_name' => $fuelName,
        'trends' => $trends
    ]);

} catch (Throwable $e) {
    error_log('get_price_trends.php: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error']);
}