<?php
// File: includes/csrf.php
// Single-source CSRF token generator + verifier.
// Usage:
//   csrf_token($bucket)            → returns token string for a form
//   csrf_field($bucket)            → returns <input type="hidden" ...>
//   csrf_verify($bucket, $token)   → bool

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function csrf_token(string $bucket = 'general'): string {
    if (empty($_SESSION['_csrf'][$bucket])) {
        $_SESSION['_csrf'][$bucket] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'][$bucket];
}

function csrf_rotate(string $bucket = 'general'): void {
    $_SESSION['_csrf'][$bucket] = bin2hex(random_bytes(32));
}

function csrf_field(string $bucket = 'general'): string {
    return '<input type="hidden" name="csrf_token" value="'
         . htmlspecialchars(csrf_token($bucket), ENT_QUOTES)
         . '">';
}

function csrf_verify(string $bucket = 'general', ?string $token = null): bool {
    $token = $token ?? ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (!is_string($token) || $token === '') return false;
    $stored = $_SESSION['_csrf'][$bucket] ?? '';
    if ($stored === '') return false;
    return hash_equals($stored, $token);
}

function csrf_require(string $bucket = 'general'): void {
    if (!csrf_verify($bucket)) {
        http_response_code(419);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'CSRF token invalid. Refresh the page.']);
        exit;
    }
}