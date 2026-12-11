
<?php
session_start();

require_once __DIR__ . '/../BackEnd/config/database.php';

// Check login
if (!isset($_SESSION['user_id'])) {
    die('ERROR: User session not found. Please log in again.');
}

$userId = (int) $_SESSION['user_id'];

// Check database connection
if (!isset($pdo)) {
    die('ERROR: PDO connection variable $pdo not found.');
}

if (!$pdo instanceof PDO) {
    die('ERROR: Database connection is invalid.');
}

// Get device ID
$deviceId = filter_input(
    INPUT_GET,
    'device_id',
    FILTER_VALIDATE_INT
);

if (!$deviceId || $deviceId <= 0) {
    die('ERROR: Invalid device ID in URL.');
}

try {

    // Verify device ownership
    $check = $pdo->prepare("
        SELECT id, device_id
        FROM devices
        WHERE id = ?
          AND owner_id = ?
        LIMIT 1
    ");

    $check->execute([$deviceId, $userId]);

    $device = $check->fetch(PDO::FETCH_ASSOC);

    if (!$device) {
        die('ERROR: Device not found or does not belong to your account.');
    }

    // Retrieve fuel history
    $stmt = $pdo->prepare("
        SELECT
            user_id,
            device_id,
            trip_id,
            fuel_percentage,
            fuel_liters,
            distance_km,
            segment_distance_km,
            average_speed_kmh,
            stop_count,
            consumption_rate,
            reading_source,
            created_at
        FROM fuel_reading_history
        WHERE user_id = ?
          AND device_id = ?
        ORDER BY id ASC
    ");

    $stmt->execute([$userId, $deviceId]);

    $readings = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($readings)) {
        die('ERROR: No fuel readings found for this device.');
    }

    // Clear accidental buffered output
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    // Generate CSV
    header('Content-Type: text/csv; charset=utf-8');

    header(
        'Content-Disposition: attachment; filename="ifuelmo_fuel_history.csv"'
    );

    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'w');

    if (!$output) {
        die('ERROR: Unable to create CSV output.');
    }

    // CSV headings
    fputcsv($output, array_keys($readings[0]));

    // CSV data
    foreach ($readings as $reading) {
        fputcsv($output, $reading);
    }

    fclose($output);
    exit;

} catch (PDOException $e) {

    http_response_code(500);

    die(
        'DATABASE ERROR: ' .
        htmlspecialchars($e->getMessage())
    );
}
