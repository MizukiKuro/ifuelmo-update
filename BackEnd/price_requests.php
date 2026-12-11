<?php
// File: price_requests.php
session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/csrf.php';

header('Content-Type: application/json; charset=utf-8');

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
        jout(['success' => true, 'requests' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
        if (!csrf_verify('user', $token)) {
            jout(['success' => false, 'message' => 'CSRF token missing or invalid. Please refresh.'], 419);
        }

        $stationId = (int)($_POST['station_id'] ?? 0);
        $updatesJson = $_POST['updates_json'] ?? '{}';
        $comment   = trim((string)($_POST['comment'] ?? ''));

        $updates = json_decode($updatesJson, true);
        if ($stationId <= 0 || !is_array($updates) || empty($updates)) {
            jout(['success' => false, 'message' => 'No valid prices provided.'], 422);
        }

        // Handle Photo Upload
        $evidencePath = null;
        if (!empty($_FILES['evidence']) && $_FILES['evidence']['error'] === UPLOAD_ERR_OK) {
            $f = $_FILES['evidence'];
            if ($f['size'] <= 5 * 1024 * 1024) {
                $mime = mime_content_type($f['tmp_name']);
                $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                if (isset($allowed[$mime])) {
                    $dir = __DIR__ . '/uploads/evidence';
                    if (!is_dir($dir)) @mkdir($dir, 0755, true);
                    $safe = 'ev_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
                    if (@move_uploaded_file($f['tmp_name'], $dir . '/' . $safe)) {
                        $evidencePath = 'uploads/evidence/' . $safe;
                    }
                }
            }
        }

        $pdo->beginTransaction();
        $insertedCount = 0;

        foreach ($updates as $fuelKey => $suggestedPrice) {
            $suggestedPrice = (float)$suggestedPrice;
            if ($suggestedPrice <= 0) continue;

            $lookup = $pdo->prepare("SELECT id FROM fuel_types WHERE key_name = ? AND is_active = 1 LIMIT 1");
            $lookup->execute([$fuelKey]);
            $fuelTypeId = $lookup->fetchColumn();
            if ($fuelTypeId === false) continue;
            $fuelTypeId = (int)$fuelTypeId;

            $cur = $pdo->prepare("SELECT price FROM fuel_prices WHERE station_id = ? AND fuel_type_id = ? LIMIT 1");
            $cur->execute([$stationId, $fuelTypeId]);
            $currentPrice = $cur->fetchColumn();
            if ($currentPrice === false) continue;

            $dup = $pdo->prepare("
                SELECT id FROM fuel_price_requests
                WHERE user_id = ? AND station_id = ? AND fuel_type_id = ?
                  AND status = 'pending' AND created_at > NOW() - INTERVAL 24 HOUR
                LIMIT 1
            ");
            $dup->execute([$userId, $stationId, $fuelTypeId]);
            if ($dup->fetch()) continue;

            $stmt = $pdo->prepare("
                INSERT INTO fuel_price_requests
                    (user_id, station_id, fuel_type_id, current_price_at_submit, suggested_price, comment, evidence_path)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $userId, $stationId, $fuelTypeId, 
                (float)$currentPrice, $suggestedPrice, 
                ($comment ?: null), $evidencePath
            ]);
            $insertedCount++;
        }

        // Notify Admins
        if ($insertedCount > 0) {
            $adminStmt = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'");
            $admins = $adminStmt->fetchAll(PDO::FETCH_COLUMN);
            
            $notifStmt = $pdo->prepare("
                INSERT INTO notifications (user_id, type, title, body, message, link)
                VALUES (?, 'price_request', 'New Fuel Price Suggestion', ?, ?, 'admin.php')
            ");
            $stQ = $pdo->prepare("SELECT name FROM stations WHERE id = ? LIMIT 1");
            $stQ->execute([$stationId]);
            $stationName = (string)($stQ->fetchColumn() ?: ('Station #' . $stationId));
            $bodyMsg = "A user suggested $insertedCount price update(s) for $stationName.";

            foreach ($admins as $adminId) {
                $notifStmt->execute([$adminId, $bodyMsg, $bodyMsg]);
            }
        }

        $pdo->commit();

        if ($insertedCount > 0) {
            jout(['success' => true, 'message' => "Submitted $insertedCount price updates successfully!"]);
        } else {
            jout(['success' => false, 'message' => 'No updates saved. They may have duplicates or missing current prices.'], 400);
        }
    }

    jout(['success' => false, 'message' => 'Method not allowed'], 405);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('price_requests.php: ' . $e->getMessage());
    jout(['success' => false, 'message' => 'Server error: ' . $e->getMessage()], 500);
}