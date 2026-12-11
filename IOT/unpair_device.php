<?php
// ============================================================
// File: unpair_device.php
// Releases a paired device from the current user's account.
// ============================================================
session_start();
require_once __DIR__ . '/../BackEnd/config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// CSRF check (reuses device_csrf from index.php)
if (
    empty($_POST['csrf_token']) ||
    empty($_SESSION['device_csrf']) ||
    !hash_equals($_SESSION['device_csrf'], $_POST['csrf_token'])
) {
    header('Location: index.php');
    exit;
}

$deviceId = (int)($_POST['device_id'] ?? 0);
$userId   = (int)$_SESSION['user_id'];

if ($deviceId > 0) {
    try {
        $stmt = $pdo->prepare("
            UPDATE devices
            SET owner_id = NULL,
                status = 'unclaimed',
                registered_at = NULL
            WHERE id = ? AND owner_id = ?
        ");
        $stmt->execute([$deviceId, $userId]);
    } catch (PDOException $e) {
        error_log($e->getMessage());
    }
}

header('Location: index.php');
exit;