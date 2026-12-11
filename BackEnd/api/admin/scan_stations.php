<?php
// File: api/admin/scan_stations.php
require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();

// --- Geoapify API Key ---
$geoapifyApiKey = '991570406d29454c98a349f4e1fc5883';

// --- Get map coordinates & radius ---
$lat = isset($_GET['lat']) ? (float)$_GET['lat'] : 0;
$lng = isset($_GET['lng']) ? (float)$_GET['lng'] : 0;
$radius = isset($_GET['radius']) ? (int)$_GET['radius'] : 5000; // in meters (5km)

if ($lat == 0 || $lng == 0) {
    admin_json(['success' => false, 'message' => 'Valid lat/lng required'], 422);
}

// --- Geoapify Places API Endpoint ---
$url = "https://api.geoapify.com/v2/places?categories=service.vehicle.fuel&filter=circle:{$lng},{$lat},{$radius}&limit=100&apiKey={$geoapifyApiKey}";

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_USERAGENT => 'iFuelMo-Admin/1.0'
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($response === false || $httpCode !== 200) {
    admin_json(['success' => false, 'message' => 'API error: ' . $curlError . ' (HTTP ' . $httpCode . ')'], 500);
}

$data = json_decode($response, true);
$stations = [];

if (isset($data['features'])) {
    foreach ($data['features'] as $f) {
        $props = $f['properties'];
        $coords = $f['geometry']['coordinates'];
        
        // Skip if no name
        $name = $props['name'] ?? ($props['brand'] ?? 'Unknown Station');
        
        $stations[] = [
            'osm_id'  => $props['place_id'] ?? uniqid(),
            'name'    => $name,
            'brand'   => $props['brand'] ?? '',
            'lat'     => $coords[1], // Geoapify gives [lng, lat]
            'lng'     => $coords[0],
            'address' => $props['address_line2'] ?? ($props['street'] ?? ''),
        ];
    }
}

admin_json(['success' => true, 'stations' => $stations]);