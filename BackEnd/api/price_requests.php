<?php
    
// File: price_requests.php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/csrf.php';

header('Content-Type: application/json; charset=utf-8');

// 1. Auth Check
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Login required']);
    exit;
}
$userId = (int)$_SESSION['user_id'];

function jout($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // 2. GET Requests (For the "My Requests" page)
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare("
            SELECT r.id, r.status, r.current_price_at_submit, r.suggested_price,
                   r.comment, r.evidence_path, r.decline_reason,
                   r.created_at, r.reviewed_at,
                   s.name AS station_name, s.brand AS station_brand,
                   ft.display_name AS fuel_name
            FROM fuel_price_requests r
            JOIN stations   s  ON s.id  = r.station_id
            JOIN fuel_types ft ON ft.id = r.fuel_type_id
            WHERE r.user_id = ?
            ORDER BY r.id DESC
            LIMIT 100
        ");
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        jout(['success' => true, 'requests' => $rows]);
    }

    // 3. POST Requests (For the Suggest Modal)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        
        // CSRF Check
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
        if (!csrf_verify('user', $token)) {
            jout(['success' => false, 'message' => 'CSRF token missing or invalid. Please refresh the page.'], 419);
        }

        $stationId = (int)($_POST['station_id'] ?? 0);
        $fuelKey   = trim((string)($_POST['fuel_key'] ?? ''));
        $suggested = (float)($_POST['suggested_price'] ?? 0);
        $comment   = trim((string)($_POST['comment'] ?? ''));

        if ($stationId <= 0 || $fuelKey === '' || $suggested <= 0) {
            jout(['success' => false, 'message' => 'Missing or invalid fields.'], 422);
        }

        // Look up the fuel_type_id
        $lookup = $pdo->prepare("SELECT id FROM fuel_types WHERE key_name = ? AND is_active = 1 LIMIT 1");
        $lookup->execute([$fuelKey]);
        $fuelTypeId = $lookup->fetchColumn();

        if ($fuelTypeId === false) {
            jout(['success' => false, 'message' => 'Invalid fuel type.'], 422);
        }
        $fuelTypeId = (int)$fuelTypeId;

        // Get current price
        $cur = $pdo->prepare("SELECT price FROM fuel_prices WHERE station_id = ? AND fuel_type_id = ? LIMIT 1");
        $cur->execute([$stationId, $fuelTypeId]);
        $currentPrice = $cur->fetchColumn();

        if ($currentPrice === false) {
            jout(['success' => false, 'message' => 'No price registered for this fuel type yet.'], 404);
        }
        $currentPrice = (float)$currentPrice;

        // Anti-Duplicate Check (24 hours)
        $dup = $pdo->prepare("
            SELECT id FROM fuel_price_requests
            WHERE user_id = ? AND station_id = ? AND fuel_type_id = ?
              AND status = 'pending' AND created_at > NOW() - INTERVAL 24 HOUR
            LIMIT 1
        ");
        $dup->execute([$userId, $stationId, $fuelTypeId]);
        if ($dup->fetch()) {
            jout(['success' => false, 'message' => 'You already have a pending request for this fuel within 24 hours.'], 429);
        }

        // Handle Photo Evidence Upload (Safely)
        $evidencePath = null;
        if (!empty($_FILES['evidence']) && $_FILES['evidence']['error'] === UPLOAD_ERR_OK) {
            $f = $_FILES['evidence'];
            if ($f['size'] > 5 * 1024 * 1024) {
                jout(['success' => false, 'message' => 'Photo must be under 5 MB.'], 413);
            }
            
            $mime = mime_content_type($f['tmp_name']);
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            
            if (isset($allowed[$mime])) {
                $dir = __DIR__ . '/../uploads/evidence';
                
                // Create folder if it doesn't exist
                if (!is_dir($dir)) {
                    if (!mkdir($dir, 0755, true)) {
                        error_log("Failed to create directory: " . $dir);
                    }
                }
                
                $safe = 'ev_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
                if (@move_uploaded_file($f['tmp_name'], $dir . '/' . $safe)) {
                    $evidencePath = 'uploads/evidence/' . $safe;
                } else {
                    error_log("Failed to move uploaded file to: " . $dir . '/' . $safe);
                }
            } else {
                jout(['success' => false, 'message' => 'Only JPG, PNG, or WebP images are allowed.'], 415);
            }
        }

        // Insert Request
        $stmt = $pdo->prepare("
            INSERT INTO fuel_price_requests
                (user_id, station_id, fuel_type_id, current_price_at_submit, suggested_price, comment, evidence_path)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $stationId, $fuelTypeId, $currentPrice, $suggested, ($comment ?: null), $evidencePath]);

        jout(['success' => true, 'message' => 'Request submitted successfully!']);
    }

    jout(['success' => false, 'message' => 'Method not allowed'], 405);

} catch (Throwable $e) {
    error_log('price_requests.php: ' . $e->getMessage());
    // Output the exact error to the browser for debugging
    jout(['success' => false, 'message' => 'Server error: ' . $e->getMessage()], 500);
}