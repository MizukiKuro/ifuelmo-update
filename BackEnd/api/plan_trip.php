<?php
// ============================================================
// File: BackEnd/api/plan_trip.php
// Smart, Fuel-Aware Route Recommendation (All Route Stations)
// ============================================================
session_start();
require_once __DIR__ . '/../includes/ml_client.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Login required']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$input = json_decode(file_get_contents('php://input'), true);
$routeCoords = $input['route'] ?? []; // Array of [lat, lng]
$reqCorridor = isset($input['corridor_km']) && is_numeric($input['corridor_km']) ? (float)$input['corridor_km'] : 0.2;
$detourRadiusKm = max(0.05, min(1.5, $reqCorridor)); // Default 200 m strictly along planned route

if (empty($routeCoords) || count($routeCoords) < 2) {
    echo json_encode(['success' => false, 'message' => 'Invalid route data.']);
    exit;
}

try {
    // ============================================================
    // 1. GET SMART FUEL DATA (Live Fuel + ML Rate + Motorcycle Fuel)
    // ============================================================
    $devStmt = $pdo->prepare("SELECT id, data_channel_id, data_read_key FROM devices WHERE owner_id = ? AND status = 'registered' LIMIT 1");
    $devStmt->execute([$userId]);
    $device = $devStmt->fetch(PDO::FETCH_ASSOC);

    $currentFuelPct = null;
    $fuelIsLive = false;

    if ($device && !empty($device['data_channel_id']) && !empty($device['data_read_key'])) {
        $tsData = thingspeak_fetch_last((string)$device['data_channel_id'], (string)$device['data_read_key'], 5, true);
        if (is_array($tsData) && isset($tsData['field1']) && is_numeric($tsData['field1'])) {
            $currentFuelPct = max(0.0, min(100.0, (float)$tsData['field1']));
            $tsTime = !empty($tsData['created_at']) ? strtotime($tsData['created_at']) : false;
            $fuelIsLive = ($tsTime !== false && (time() - $tsTime) <= 90);
        }
    }

    if ($currentFuelPct === null && $device) {
        $segStmt = $pdo->prepare("SELECT fuel_percentage FROM trip_segments WHERE device_id = ? ORDER BY created_at DESC, id DESC LIMIT 1");
        $segStmt->execute([(int)$device['id']]);
        $lastSegFuel = $segStmt->fetchColumn();
        if ($lastSegFuel !== false && is_numeric($lastSegFuel)) {
            $currentFuelPct = max(0.0, min(100.0, (float)$lastSegFuel));
        }
    }
    if ($currentFuelPct === null) {
        $currentFuelPct = 50.0;
    }

    // B. Get ML predicted rate (filtered by active device when paired; fallback 0.025 L/km)
    if ($device) {
        $mlStmt = $pdo->prepare("SELECT predicted_consumption_rate FROM ml_predictions WHERE user_id = ? AND device_id = ? ORDER BY created_at DESC, id DESC LIMIT 1");
        $mlStmt->execute([$userId, (int)$device['id']]);
    } else {
        $mlStmt = $pdo->prepare("SELECT predicted_consumption_rate FROM ml_predictions WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 1");
        $mlStmt->execute([$userId]);
    }
    $mlRateRaw = $mlStmt->fetchColumn();
    $mlAvailable = ($mlRateRaw !== false && (float)$mlRateRaw > 0);
    $mlRate = $mlAvailable ? (float)$mlRateRaw : 0.025;

    // C. Get Motorcycle Tank Capacity + Preferred Fuel Type
    $tankCapacity = user_tank_liters($pdo, $userId);
    $motoFuelType = '';
    try {
        $mStmt = $pdo->prepare("SELECT fuelType FROM motorcycles WHERE userID = ? LIMIT 1");
        $mStmt->execute([$userId]);
        $motoFuelType = strtolower(trim((string)($mStmt->fetchColumn() ?: '')));
    } catch (Throwable $e) {
        $motoFuelType = '';
    }

    // D. Calculate Safe Range & Predictive Riding Time (Keep 15% reserve fuel)
    $currentLiters = ($currentFuelPct / 100.0) * $tankCapacity;
    $safeLiters = $currentLiters * 0.85;
    $maxSafeRangeKm = $safeLiters / max(0.005, $mlRate);
    $avgSpeedKmh = $device ? ml_user_avg_riding_speed_kmh($pdo, $userId, (int)$device['id']) : 28.0;
    $safeRideTimeMin = (int)round(($maxSafeRangeKm / max(1.0, $avgSpeedKmh)) * 60);

    // ============================================================
    // 2. FETCH ALL ACTIVE STATIONS + PRICES
    // ============================================================
    $stmt = $pdo->query("
        SELECT s.id, s.name, s.brand, s.address, s.lat, s.lng
        FROM stations s
        WHERE s.status = 'active'
    ");
    $stations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $pricesByStation = [];
    if (!empty($stations)) {
        $pStmt = $pdo->query("
            SELECT fp.station_id, LOWER(ft.key_name) AS fuel_key, ft.display_name, fp.price
            FROM fuel_prices fp
            JOIN fuel_types ft ON ft.id = fp.fuel_type_id
            WHERE fp.price > 0
            ORDER BY fp.price ASC
        ");
        foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
            $pricesByStation[(int)$pr['station_id']][] = $pr;
        }
    }

    $cumulativeDistances = [0.0];
    $totalDist = 0.0;
    for ($i = 0; $i < count($routeCoords) - 1; $i++) {
        $totalDist += haversine($routeCoords[$i][0], $routeCoords[$i][1], $routeCoords[$i + 1][0], $routeCoords[$i + 1][1]);
        $cumulativeDistances[] = $totalDist;
    }

    $lastSegIdx = max(0, count($routeCoords) - 2);

    $stationsAlongRoute = [];
    foreach ($stations as $station) {
        $sid = (int)$station['id'];
        $sLat = (float)$station['lat'];
        $sLng = (float)$station['lng'];

        $routeData = getRouteDistanceAndProgress($sLat, $sLng, $routeCoords, $cumulativeDistances);
        $isBehindStart = ($routeData['seg_index'] === 0 && $routeData['t'] <= 0.0001 && $routeData['detour_km'] > 0.06);
        $isPastEnd     = ($routeData['seg_index'] === $lastSegIdx && $routeData['t'] >= 0.9999 && $routeData['detour_km'] > 0.06);

        // Only include stations strictly along the planned route (exclude stations behind start or past destination)
        if (!$isBehindStart && !$isPastEnd && $routeData['detour_km'] <= $detourRadiusKm) {
            $distFromStart = $routeData['distance_from_start'];

            $stationPrices = $pricesByStation[$sid] ?? [];
            $selectedPrice = null;
            $selectedFuelName = null;
            if (!empty($stationPrices)) {
                if ($motoFuelType !== '') {
                    foreach ($stationPrices as $sp) {
                        if (strpos($sp['fuel_key'], $motoFuelType) !== false || strpos(strtolower($sp['display_name']), $motoFuelType) !== false) {
                            $selectedPrice = (float)$sp['price'];
                            $selectedFuelName = $sp['display_name'];
                            break;
                        }
                    }
                }
                if ($selectedPrice === null) {
                    $selectedPrice = (float)$stationPrices[0]['price'];
                    $selectedFuelName = $stationPrices[0]['display_name'];
                }
            }

            $station['id'] = $sid;
            $station['lat'] = $sLat;
            $station['lng'] = $sLng;
            $station['cheapest_price'] = $selectedPrice;
            $station['fuel_name'] = $selectedFuelName;
            $station['all_prices'] = array_map(fn($p) => [
                'label' => $p['display_name'],
                'price' => (float)$p['price'],
            ], $stationPrices);
            $station['distance_from_start'] = round($distFromStart, 2);
            $station['distance_from_route'] = round($routeData['detour_km'], 3);
            $station['eta_minutes'] = max(1, (int)round(($distFromStart / max(1.0, $avgSpeedKmh)) * 60));
            $station['reachable'] = ($distFromStart <= $maxSafeRangeKm);
            $stationsAlongRoute[] = $station;
        }
    }

    // Order all stations naturally along the route (start -> destination)
    usort($stationsAlongRoute, function ($a, $b) {
        return $a['distance_from_start'] <=> $b['distance_from_start'];
    });

    // ============================================================
    // 3. RECOMMENDATIONS (Nearest, Cheapest, Best Overall)
    // ============================================================
    $nearestStation = null;
    $cheapestStation = null;
    $bestValueStation = null;

    if (!empty($stationsAlongRoute)) {
        $reachable = array_values(array_filter($stationsAlongRoute, fn($s) => !empty($s['reachable'])));
        $pool = !empty($reachable) ? $reachable : $stationsAlongRoute;

        // A. Nearest along route
        $nearestList = $pool;
        usort($nearestList, fn($a, $b) => $a['distance_from_start'] <=> $b['distance_from_start']);
        $nearestStation = $nearestList[0];

        // B. Cheapest valid price along route
        $pricedStations = array_values(array_filter($pool, fn($s) => $s['cheapest_price'] !== null && (float)$s['cheapest_price'] > 0));
        if (!empty($pricedStations)) {
            usort($pricedStations, function ($a, $b) {
                $priceCmp = (float)$a['cheapest_price'] <=> (float)$b['cheapest_price'];
                if ($priceCmp !== 0) return $priceCmp;
                return $a['distance_from_start'] <=> $b['distance_from_start'];
            });
            $cheapestStation = $pricedStations[0];

            // C. Best Overall (Fill cost + round-trip detour fuel cost + slight preference for direct route convenience)
            $litersToFill = max(0.5, $tankCapacity * (1.0 - ($currentFuelPct / 100.0)));
            usort($pricedStations, function ($a, $b) use ($litersToFill, $mlRate) {
                $costA = ($litersToFill + ($a['distance_from_route'] * 2.0 * $mlRate)) * (float)$a['cheapest_price'];
                $costB = ($litersToFill + ($b['distance_from_route'] * 2.0 * $mlRate)) * (float)$b['cheapest_price'];
                $cmp = $costA <=> $costB;
                if (abs($costA - $costB) < 1.0) {
                    return $a['distance_from_route'] <=> $b['distance_from_route'];
                }
                return $cmp;
            });
            $bestValueStation = $pricedStations[0];
        } else {
            $bestValueStation = $nearestStation;
        }
    }

    echo json_encode([
        'success' => true,
        'smart_data' => [
            'current_fuel_pct'   => round($currentFuelPct, 1),
            'fuel_is_live'       => $fuelIsLive,
            'max_safe_range_km'  => round($maxSafeRangeKm, 1),
            'total_route_km'     => round($totalDist, 1),
            'avg_speed_kmh'      => $avgSpeedKmh,
            'estimated_trip_min' => max(1, (int)round(($totalDist / max(1.0, $avgSpeedKmh)) * 60)),
            'safe_ride_time_min' => $safeRideTimeMin,
            'needs_refuel'       => ($totalDist > $maxSafeRangeKm),
            'ml_rate_l_per_km'   => round($mlRate, 5),
            'ml_available'       => $mlAvailable,
            'tank_liters'        => $tankCapacity,
            'corridor_km'        => $detourRadiusKm,
            'station_count'      => count($stationsAlongRoute),
        ],
        'nearest'    => $nearestStation,
        'cheapest'   => $cheapestStation,
        'best_value' => $bestValueStation,
        'stations'   => $stationsAlongRoute,
    ]);
} catch (Throwable $e) {
    error_log('plan_trip.php: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error']);
}

function haversine($lat1, $lon1, $lat2, $lon2)
{
    $R = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

function getRouteDistanceAndProgress($lat, $lng, $route, $cumulativeDistances)
{
    $minDistance = PHP_FLOAT_MAX;
    $distFromStart = 0.0;
    $bestSegIdx = 0;
    $bestT = 0.0;

    for ($i = 0; $i < count($route) - 1; $i++) {
        $p1 = $route[$i];
        $p2 = $route[$i + 1];

        $seg = distanceToSegment($lat, $lng, $p1[0], $p1[1], $p2[0], $p2[1]);
        if ($seg['dist_km'] < $minDistance) {
            $minDistance = $seg['dist_km'];
            $bestSegIdx = $i;
            $bestT = $seg['t'];
            $segLen = max(0.0, $cumulativeDistances[$i + 1] - $cumulativeDistances[$i]);
            $distFromStart = $cumulativeDistances[$i] + ($seg['t'] * $segLen);
        }
    }
    return [
        'detour_km'           => $minDistance,
        'distance_from_start' => $distFromStart,
        'seg_index'           => $bestSegIdx,
        't'                   => $bestT,
    ];
}

function distanceToSegment($pLat, $pLng, $lat1, $lng1, $lat2, $lng2)
{
    $toRad = fn($d) => $d * M_PI / 180.0;
    $cosRef = cos($toRad($pLat));

    $x  = $toRad($pLng) * $cosRef;
    $y  = $toRad($pLat);
    $x1 = $toRad($lng1) * $cosRef;
    $y1 = $toRad($lat1);
    $x2 = $toRad($lng2) * $cosRef;
    $y2 = $toRad($lat2);

    $dx = $x2 - $x1;
    $dy = $y2 - $y1;

    if ($dx == 0.0 && $dy == 0.0) {
        return [
            'dist_km' => haversine($pLat, $pLng, $lat1, $lng1),
            't'       => 0.0,
        ];
    }

    $t = (($x - $x1) * $dx + ($y - $y1) * $dy) / ($dx * $dx + $dy * $dy);
    $t = max(0.0, min(1.0, $t));

    $projLat = $lat1 + $t * ($lat2 - $lat1);
    $projLng = $lng1 + $t * ($lng2 - $lng1);

    return [
        'dist_km' => haversine($pLat, $pLng, $projLat, $projLng),
        't'       => $t,
    ];
}
