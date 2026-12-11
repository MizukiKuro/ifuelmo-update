<?php
// File: api/admin/users.php
require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();
require_once __DIR__ . '/../../includes/csrf.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Flexible CSRF Check for POST/PUT/DELETE
function check_admin_csrf() {
    $sentToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ($_GET['csrf_token'] ?? ''));
    if (!empty($_SESSION['admin_csrf']) && !empty($sentToken)) {
        if (!hash_equals($_SESSION['admin_csrf'], $sentToken)) {
            admin_json(['success' => false, 'message' => 'CSRF token invalid.'], 419);
        }
    }
}

try {
    // --- GET USERS ---
    if ($method === 'GET') {
        $stmt = $pdo->query("SELECT id, name, email, role, status, created_at FROM users ORDER BY id DESC");
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        admin_json(['success' => true, 'users' => $users]);
    }
    
    // --- CREATE USER ---
    if ($method === 'POST') {
        check_admin_csrf();
        $b = body();
        $name = trim((string)($b['name'] ?? ''));
        $email = trim((string)($b['email'] ?? ''));
        $password = (string)($b['password'] ?? '');
        $role = in_array($b['role'] ?? '', ['user', 'admin'], true) ? $b['role'] : 'user';

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            admin_json(['success' => false, 'message' => 'Invalid name, email, or password too short.'], 422);
        }

        $chk = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $chk->execute([$email]);
        if ($chk->fetch()) {
            admin_json(['success' => false, 'message' => 'Email already registered.'], 409);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)")->execute([$name, $email, $hash, $role]);
        
        admin_json(['success' => true, 'user' => ['name' => $name]]);
    }

    // --- UPDATE USER ---
    if ($method === 'PUT') {
        check_admin_csrf();
        $b = body();
        $id = (int)($b['id'] ?? 0);
        if ($id <= 0) admin_json(['success' => false, 'message' => 'id required'], 422);
        if ($id === $adminId && ($b['role'] ?? '') !== 'admin') admin_json(['success' => false, 'message' => 'Cannot demote yourself'], 422);

        $name = trim((string)($b['name'] ?? ''));
        $email = trim((string)($b['email'] ?? ''));
        $role = in_array($b['role'] ?? '', ['user', 'admin'], true) ? $b['role'] : 'user';
        $password = (string)($b['password'] ?? '');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            admin_json(['success' => false, 'message' => 'Invalid name or email.'], 422);
        }

        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET name=?, email=?, role=?, password=? WHERE id=?")->execute([$name, $email, $role, $hash, $id]);
        } else {
            $pdo->prepare("UPDATE users SET name=?, email=?, role=? WHERE id=?")->execute([$name, $email, $role, $id]);
        }

        admin_json(['success' => true]);
    }

    // --- DELETE USER ---
    if ($method === 'DELETE') {
        check_admin_csrf();
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) admin_json(['success' => false, 'message' => 'id required'], 422);
        if ($id === $adminId) admin_json(['success' => false, 'message' => 'Cannot delete yourself'], 422);

        $pdo->beginTransaction();
        try {
            $unpair = $pdo->prepare("UPDATE devices SET owner_id = NULL, status = 'unclaimed' WHERE owner_id = ?");
            $unpair->execute([$id]);
            $unpaired = $unpair->rowCount();

            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            $pdo->commit();

            admin_json(['success' => true, 'unpaired_devices' => $unpaired]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    admin_json(['success' => false, 'message' => 'Method not allowed'], 405);

} catch (Throwable $e) {
    error_log('admin/users.php: ' . $e->getMessage());
    admin_json(['success' => false, 'message' => 'Database error: ' . $e->getMessage()], 500);
}