<?php
// File: api/profile.php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/mailer.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Login required']);
    exit;
}
$userId = (int)$_SESSION['user_id'];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare("SELECT id, name, email, role, status, created_at, last_login_at FROM users WHERE id=?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!$user) { http_response_code(404); echo json_encode(['success' => false, 'message' => 'User not found']); exit; }
        echo json_encode(['success' => true, 'user' => $user]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // 1. Strict CSRF Check
        $sentToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
        if (!csrf_verify('user', $sentToken)) {
            echo json_encode(['success' => false, 'message' => 'Security token expired. Please refresh the page.']);
            exit;
        }

        // 2. Read payload (Handles both FormData and JSON)
        $raw = file_get_contents('php://input');
        $b = json_decode($raw, true);
        if (!is_array($b) || empty($b)) { 
            $b = $_POST; 
        }
        
        $action = $b['action'] ?? '';

        if ($action === 'update_info') {
            $name  = trim((string)($b['name'] ?? ''));
            $email = trim((string)($b['email'] ?? ''));
            $password = (string)($b['password'] ?? '');

            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['success' => false, 'message' => 'Valid name and email required']);
                exit;
            }

            $stmt = $pdo->prepare("SELECT email, password FROM users WHERE id=?");
            $stmt->execute([$userId]);
            $current = $stmt->fetch();

            // If the email is actually changing
            if (strtolower($email) !== strtolower($current['email'])) {
                
                if (!password_verify($password, $current['password'])) {
                    echo json_encode(['success' => false, 'message' => 'Incorrect current password. Required to change email.']);
                    exit;
                }
                
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $stmt->execute([$email, $userId]);
                if ($stmt->fetch()) {
                    echo json_encode(['success' => false, 'message' => 'Email already in use by another account.']);
                    exit;
                }

                // Generate OTP and save to pending_email
                $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                
                $pdo->prepare("UPDATE users SET pending_email=?, email_otp=?, email_otp_expires=? WHERE id=?")
                    ->execute([$email, $otp, $expires, $userId]);

                sendEmailChangeOTP($email, $otp);

                echo json_encode([
                    'success' => true, 
                    'requires_email_otp' => true, 
                    'message' => 'Verification code sent to new email.'
                ]);
                exit;
            }

            // If email is NOT changing, just update the name
            $pdo->prepare("UPDATE users SET name=? WHERE id=?")->execute([$name, $userId]);
            $_SESSION['user_name'] = $name;
            echo json_encode(['success' => true]);
            exit;
        }

        if ($action === 'verify_email_change') {
            $otp = trim((string)($b['otp'] ?? ''));
            
            $stmt = $pdo->prepare("SELECT pending_email, email_otp, email_otp_expires FROM users WHERE id=?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch();

            if (!$user || empty($user['pending_email'])) {
                echo json_encode(['success' => false, 'message' => 'No pending email change found.']);
                exit;
            }
            if ($user['email_otp'] !== $otp) {
                echo json_encode(['success' => false, 'message' => 'Invalid verification code.']);
                exit;
            }
            if (strtotime($user['email_otp_expires']) < time()) {
                echo json_encode(['success' => false, 'message' => 'Verification code expired. Please try again.']);
                exit;
            }

            $pdo->prepare("UPDATE users SET email=?, pending_email=NULL, email_otp=NULL, email_otp_expires=NULL WHERE id=?")
                ->execute([$user['pending_email'], $userId]);
            
            $_SESSION['user_email'] = $user['pending_email'];
            echo json_encode(['success' => true, 'message' => 'Email updated successfully!']);
            exit;
        }

        if ($action === 'change_password') {
            $current = (string)($b['current_password'] ?? '');
            $new     = (string)($b['new_password'] ?? '');
            $confirm = (string)($b['confirm_password'] ?? '');

            if ($new !== $confirm) {
                echo json_encode(['success' => false, 'message' => 'New passwords do not match']);
                exit;
            }
            if (strlen($new) < 6) {
                echo json_encode(['success' => false, 'message' => 'New password must be at least 6 characters']);
                exit;
            }

            $stmt = $pdo->prepare("SELECT password FROM users WHERE id=?");
            $stmt->execute([$userId]);
            $hash = $stmt->fetchColumn();

            if (!password_verify($current, $hash)) {
                echo json_encode(['success' => false, 'message' => 'Current password is incorrect']);
                exit;
            }

            $newHash = password_hash($new, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([$newHash, $userId]);
            echo json_encode(['success' => true]);
            exit;
        }

        echo json_encode(['success' => false, 'message' => 'Unknown action']);
        exit;
    }
} catch (Throwable $e) {
    error_log('api/profile.php: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}