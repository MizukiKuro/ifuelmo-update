<?php
// File: api/stations.php
// GET → list all active stations with their current approved prices.
// Optional: ?lat=&lng= to add distance_km to each row.
// Optional: ?q=search to filter by name/brand/address.

session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/schema_repair.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    ensure_ifuelmo_schema_integrity($pdo);
    $search = trim((string) ($_GET['q'] ?? ''));
    $lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : null;
    $lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float) $_GET['lng'] : null;

    $where = ["s.status = 'active'"];
    $params = [];
    if ($search !== '') {
        $where[] = "(s.name LIKE ? OR s.brand LIKE ? OR s.address LIKE ?)";
        $like = "%$search%";
        array_push($params, $like, $like, $like);
    }
    $whereSql = 'WHERE ' . implode(' AND ', $where);

    $userFuelType = '';
    if (!empty($_SESSION['user_id'])) {
        try {
            $mStmt = $pdo->prepare("SELECT fuelType FROM motorcycles WHERE userID = ? LIMIT 1");
            $mStmt->execute([(int) $_SESSION['user_id']]);
            $userFuelType = strtolower(trim((string) ($mStmt->fetchColumn() ?: '')));
        } catch (Throwable $e) {
            $userFuelType = '';
        }
    }

    $stmt = $pdo->prepare("
        SELECT s.id, s.name, s.brand, s.address, s.description,
               s.lat, s.lng, s.logo_path
        FROM stations s
        $whereSql
        ORDER BY s.name ASC
    ");
    $stmt->execute($params);
    $stations = $stmt->fetchAll();

    // Attach active prices directly from fuel_prices table (> 0)
    $availableFuels = [];
    if (!empty($stations)) {
        $ids = array_values(array_unique(array_map('intval', array_column($stations, 'id'))));
        $in = implode(',', array_fill(0, count($ids), '?'));

        $pStmt = $pdo->prepare("
            SELECT fp.station_id,
                   fp.fuel_type_id,
                   COALESCE(ft.key_name, CONCAT('fuel_', fp.fuel_type_id)) AS key_name,
                   COALESCE(ft.display_name, CONCAT('Fuel #', fp.fuel_type_id)) AS display_name,
                   fp.price,
                   fp.price_source,
                   fp.is_manual_override,
                   fp.updated_at
            FROM fuel_prices fp
            LEFT JOIN fuel_types ft ON ft.id = fp.fuel_type_id
            WHERE fp.station_id IN ($in)
              AND fp.price > 0
              AND COALESCE(ft.is_active, 1) = 1
            ORDER BY COALESCE(ft.sort_order, fp.fuel_type_id), fp.price ASC
        ");
        $pStmt->execute($ids);
        $byStation = [];
        foreach ($pStmt->fetchAll() as $r) {
            $fKey = (string) $r['key_name'];
            $fLabel = (string) $r['display_name'];
            $availableFuels[$fKey] = $fLabel;
            $byStation[(int) $r['station_id']][] = [
                'fuel_type_id'       => (int) $r['fuel_type_id'],
                'fuel'               => $fKey,
                'label'              => $fLabel,
                'price'              => (float) $r['price'],
                'price_source'       => $r['price_source'] ?? 'admin_manual',
                'is_manual_override' => isset($r['is_manual_override']) ? (int)$r['is_manual_override'] : 1,
                'updated_at'         => $r['updated_at'],
            ];
        }
        foreach ($stations as &$s) {
            $plist = $byStation[(int) $s['id']] ?? [];
            $s['prices'] = $plist;

            // Pick user's registered motorcycle fuel price if available at this station, else cheapest active fuel
            $pref = null;
            if (!empty($plist)) {
                if ($userFuelType !== '') {
                    foreach ($plist as $p) {
                        $fk = strtolower((string) $p['fuel']);
                        $fl = strtolower((string) $p['label']);
                        if (strpos($fk, $userFuelType) !== false || strpos($fl, $userFuelType) !== false) {
                            $pref = $p;
                            break;
                        }
                    }
                }
                if ($pref === null) {
                    $pref = array_reduce($plist, fn($a, $b) => ($a === null || $b['price'] < $a['price']) ? $b : $a, null);
                }
            }
            $s['preferred_price'] = $pref ? (float) $pref['price'] : null;
            $s['preferred_fuel'] = $pref ? $pref['label'] : null;
            $s['preferred_fuel_key'] = $pref ? $pref['fuel'] : null;

            $s['lat'] = (float) $s['lat'];
            $s['lng'] = (float) $s['lng'];
            $s['distance_km'] = null;
            if ($lat !== null && $lng !== null) {
                $R = 6371.0;
                $dLat = deg2rad($s['lat'] - $lat);
                $dLng = deg2rad($s['lng'] - $lng);
                $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($s['lat'])) * sin($dLng / 2) ** 2;
                $s['distance_km'] = round($R * 2 * atan2(sqrt($a), sqrt(1 - $a)), 3);
            }
        }
        unset($s);

        if ($lat !== null && $lng !== null) {
            usort($stations, fn($a, $b) => ($a['distance_km'] ?? PHP_FLOAT_MAX) <=> ($b['distance_km'] ?? PHP_FLOAT_MAX));
        }
    }

    echo json_encode([
        'success' => true,
        'user_fuel_type' => $userFuelType !== '' ? $userFuelType : null,
        'available_fuels' => $availableFuels,
        'stations' => $stations,
    ]);
} catch (Throwable $e) {
    error_log('api/stations.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
}