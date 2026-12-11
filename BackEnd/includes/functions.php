<?php
// File: includes/functions.php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/mailer.php'; // Include the mailer

function loginUser($email, $password) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password'])) return false;

    // Block unverified users
    if (isset($user['is_verified']) && $user['is_verified'] == 0) {
        return ['error' => 'unverified'];
    }

    if (isset($user['status']) && in_array($user['status'], ['suspended', 'deactivated'], true)) return false;

    try {
        $pdo->prepare("UPDATE users SET last_login_at=NOW(), last_login_ip=? WHERE id=?")
            ->execute([$_SERVER['REMOTE_ADDR'] ?? null, (int)$user['id']]);
    } catch (Throwable $e) {}

    unset($user['password']);
    if (!isset($user['role'])) $user['role'] = 'user';
    return $user;
}

function registerUser($name, $email, $password) {
    global $pdo;

    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) return ['success' => false, 'message' => 'Email already registered'];

    if (strlen($password) < 6) return ['success' => false, 'message' => 'Password must be at least 6 characters'];

    $hashed = password_hash($password, PASSWORD_DEFAULT);
    
    // Generate OTP
    $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));

    $stmt = $pdo->prepare("INSERT INTO users (name, email, password, is_verified, otp_code, otp_expires_at) VALUES (?, ?, ?, 0, ?, ?)");
    $stmt->execute([$name, $email, $hashed, $otp, $expires]);
    
    $userId = $pdo->lastInsertId();

    // Send Email
    sendOTPEmail($email, $name, $otp);

    return [
        'success' => true,
        'user' => [
            'id' => $userId, 
            'name' => $name, 
            'email' => $email,
            'role' => 'user',
            'is_verified' => 0
        ]
    ];
}
?>