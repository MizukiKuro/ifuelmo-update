<?php
// ============================================================
// File: ml_export_all.php
// Exports combined training data:
//   • SIMULATED rows from fuel_reading_history
//   • SENSOR rows from trip_segments (real GPS + derived fuel%)
// Output: one CSV compatible with train_ifuelmo.py
// ============================================================
session_start();
require_once __DIR__ . '/../BackEnd/config/database.php';

if (!isset($_SESSION['user_id'])) {
    die('ERROR: Not logged in. Please log in first.');
}

$userId   = (int)$_SESSION['user_id'];
$deviceId = filter_input(INPUT_GET, 'device_id', FILTER_VALIDATE_INT);

if (!$deviceId || $deviceId <= 0) {
    die('ERROR: Invalid device_id in URL.');
}

$check = $pdo->prepare("SELECT id FROM devices WHERE id = ? AND owner_id = ? LIMIT 1");
$check->execute([$deviceId, $userId]);
if (!$check->fetch()) {
    die('ERROR: Device not found or does not belong to your account.');
}

$tank = user_tank_liters($pdo, $userId);

try {
    // ---------- SIMULATED ----------
    $stmtA = $pdo->prepare("
        SELECT
            user_id, device_id,
            fuel_percentage, fuel_liters,
            distance_km, segment_distance_km,
            average_speed_kmh, stop_count,
            consumption_rate, reading_source, created_at
        FROM fuel_reading_history
        WHERE user_id = ? AND device_id = ?
        ORDER BY id ASC
    ");
    $stmtA->execute([$userId, $deviceId]);
    $simRows = $stmtA->fetchAll(PDO::FETCH_ASSOC);

    // ---------- SENSOR ----------
    $stmtB = $pdo->prepare("
        SELECT
            user_id, device_id,
            fuel_percentage,
            ROUND(fuel_percentage / 100 * ?, 3) AS fuel_liters,
            COALESCE(distance_km, 0) AS distance_km,
            COALESCE(distance_km, 0) AS segment_distance_km,
            30.0 AS average_speed_kmh,
            0 AS stop_count,
            ROUND(COALESCE(consumption_pct_per_km, 0) / 100 * ?, 5) AS consumption_rate,
            'SENSOR' AS reading_source,
            created_at
        FROM trip_segments
        WHERE user_id = ? AND device_id = ?
          AND distance_km IS NOT NULL
          AND distance_km > 0
          AND consumption_pct_per_km IS NOT NULL
        ORDER BY id ASC
    ");
    $stmtB->execute([$tank, $tank, $userId, $deviceId]);
    $realRows = $stmtB->fetchAll(PDO::FETCH_ASSOC);

    if (empty($simRows) && empty($realRows)) {
        die('ERROR: No rows to export for this device.');
    }

    while (ob_get_level() > 0) ob_end_clean();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ifuelmo_training_data.csv"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $out = fopen('php://output', 'w');
    if (!$out) die('ERROR: Unable to create CSV output.');

    $columns = [
        'user_id','device_id','fuel_percentage','fuel_liters',
        'distance_km','segment_distance_km','average_speed_kmh',
        'stop_count','consumption_rate','reading_source','created_at'
    ];
    fputcsv($out, $columns);

    foreach ($simRows as $row) {
        $line = [];
        foreach ($columns as $c) $line[] = $row[$c] ?? '';
        fputcsv($out, $line);
    }
    foreach ($realRows as $row) {
        $line = [];
        foreach ($columns as $c) $line[] = $row[$c] ?? '';
        fputcsv($out, $line);
    }

    fclose($out);
    exit;

} catch (PDOException $e) {
    http_response_code(500);
    die('DATABASE ERROR: ' . htmlspecialchars($e->getMessage()));
}