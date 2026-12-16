<?php
// ============================================================
// File: live_estimate.php
// Rolling fuel-consumption estimate (GPS-derived) — tank from settings
// ============================================================
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

$userId = (int)$_SESSION['user_id'];

try {
    $devStmt = $pdo->prepare("
        SELECT id, device_id FROM devices
        WHERE owner_id = ? AND status = 'registered'
        LIMIT 1
    ");
    $devStmt->execute([$userId]);
    $device = $devStmt->fetch(PDO::FETCH_ASSOC);

    if (!$device) {
        http_response_code(404);
        echo json_encode(['error' => 'No registered device']);
        exit;
    }

    $devicePk    = (int)$device['id'];
    $tankLiters  = user_tank_liters($pdo, $userId);
    // Physical motorcycle consumption bounds (12.5 - 100 km/L -> 0.010 - 0.080 L/km)
    $minPctPerKm = (0.010 / max(1.0, $tankLiters)) * 100.0;
    $maxPctPerKm = (0.080 / max(1.0, $tankLiters)) * 100.0;

    $sumStmt = $pdo->prepare("
        SELECT
            (SELECT COUNT(*) FROM (
                SELECT id FROM trip_segments
                WHERE device_id = ? AND distance_km IS NOT NULL
                ORDER BY created_at DESC, id DESC LIMIT 20
            ) t_cnt) AS segments,
            (SELECT COALESCE(SUM(distance_km), 0) FROM (
                SELECT distance_km FROM trip_segments
                WHERE device_id = ? AND distance_km IS NOT NULL
                ORDER BY created_at DESC, id DESC LIMIT 20
            ) t_dist) AS total_km,
            (SELECT COALESCE(AVG(consumption_pct_per_km), 0) FROM (
                SELECT consumption_pct_per_km FROM trip_segments
                WHERE device_id = ?
                  AND consumption_pct_per_km BETWEEN ? AND ?
                ORDER BY created_at DESC, id DESC LIMIT 20
            ) t_rate) AS avg_pct_per_km
    ");
    $sumStmt->execute([$devicePk, $devicePk, $devicePk, $minPctPerKm, $maxPctPerKm]);
    $summary = $sumStmt->fetch(PDO::FETCH_ASSOC);

    $lastStmt = $pdo->prepare("
        SELECT id, fuel_percentage, distance_km, gps_lat, gps_lng, created_at
        FROM trip_segments
        WHERE device_id = ?
        ORDER BY created_at DESC, id DESC
        LIMIT 1
    ");
    $lastStmt->execute([$devicePk]);
    $last = $lastStmt->fetch(PDO::FETCH_ASSOC);

    $cntStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_rows,
            SUM(CASE WHEN distance_km >= 0.010 THEN 1 ELSE 0 END) AS valid_rows
        FROM trip_segments
        WHERE device_id = ?
    ");
    $cntStmt->execute([$devicePk]);
    $cnt = $cntStmt->fetch(PDO::FETCH_ASSOC) ?: ['total_rows' => 0, 'valid_rows' => 0];

    $avgPctPerKm = (float)$summary['avg_pct_per_km'];
    $currentFuel = $last ? (float)$last['fuel_percentage'] : null;
    $segments    = (int)$summary['segments'];
    $totalKm     = (float)$summary['total_km'];

    // km per 1% of tank
    $kmPer1Pct = ($avgPctPerKm > 0) ? (1.0 / $avgPctPerKm) : null;
    $rangeKm   = ($currentFuel !== null && $kmPer1Pct !== null)
                 ? ($currentFuel * $kmPer1Pct) : null;

    echo json_encode([
        'device_pk'           => $devicePk,
        'device_id'           => $device['device_id'],
        'tank_liters'         => $tankLiters,
        'total_db_rows'       => (int)($cnt['total_rows'] ?? 0),
        'valid_distance_rows' => (int)($cnt['valid_rows'] ?? 0),
        'segments'            => $segments,
        'total_tracked_km'    => round($totalKm, 3),
        'avg_pct_per_km'      => $avgPctPerKm > 0 ? round($avgPctPerKm, 4) : null,
        'km_per_1_percent'    => $kmPer1Pct !== null ? round($kmPer1Pct, 3) : null,
        'current_fuel_pct'    => $currentFuel !== null ? round($currentFuel, 2) : null,
        'estimated_range_km'  => $rangeKm !== null ? round($rangeKm, 1) : null,
        'last_segment_id'     => $last ? (int)$last['id'] : null,
        'last_distance_km'    => ($last && $last['distance_km'] !== null) ? round((float)$last['distance_km'], 4) : null,
        'last_lat'            => ($last && $last['gps_lat'] !== null) ? (float)$last['gps_lat'] : null,
        'last_lng'            => ($last && $last['gps_lng'] !== null) ? (float)$last['gps_lng'] : null,
        'last_segment_at'     => $last['created_at'] ?? null,
    ]);

} catch (Throwable $e) {
    error_log('live_estimate.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
}