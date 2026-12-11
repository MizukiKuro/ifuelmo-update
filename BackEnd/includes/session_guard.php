<?php
// ============================================================
// File: BackEnd/includes/session_guard.php
// Enforces single active device login per account.
// ============================================================

if (!defined('SESSION_LOCK_TTL_SECONDS')) {
    define('SESSION_LOCK_TTL_SECONDS', 600); // 10 minutes inactivity expiry for abandoned sessions
}

/**
 * Ensures active_session_token and session_last_activity columns exist on users.
 */
function ensure_session_lock_schema(PDO $pdo): bool
{
    static $checked = false;
    static $available = false;
    if ($checked) {
        return $available;
    }
    $checked = true;

    try {
        $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'active_session_token'")->fetch();
        if (!$col) {
            $pdo->exec("
                ALTER TABLE users
                ADD COLUMN active_session_token VARCHAR(128) NULL DEFAULT NULL,
                ADD COLUMN session_last_activity DATETIME NULL DEFAULT NULL
            ");
        } else {
            $colAct = $pdo->query("SHOW COLUMNS FROM users LIKE 'session_last_activity'")->fetch();
            if (!$colAct) {
                $pdo->exec("ALTER TABLE users ADD COLUMN session_last_activity DATETIME NULL DEFAULT NULL");
            }
        }
        $available = true;
    } catch (Throwable $e) {
        error_log('ensure_session_lock_schema: ' . $e->getMessage());
        $available = false;
    }
    return $available;
}

/**
 * Attempts to claim the exclusive device session lock for $userId.
 * Returns ['ok' => true, 'token' => string] or ['ok' => false, 'message' => string].
 */
function claim_user_session_lock(PDO $pdo, int $userId): array
{
    if (!ensure_session_lock_schema($pdo)) {
        // Fallback if schema migration fails due to DB privileges
        $token = bin2hex(random_bytes(32));
        return ['ok' => true, 'token' => $token, 'persisted' => false];
    }

    $currentToken = (string)($_SESSION['session_token'] ?? '');
    $startedTx = false;

    try {
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        $stmt = $pdo->prepare("
            SELECT active_session_token, session_last_activity,
                   TIMESTAMPDIFF(SECOND, session_last_activity, NOW()) AS idle_seconds
            FROM users
            WHERE id = ?
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row && !empty($row['active_session_token'])) {
            $dbToken = (string)$row['active_session_token'];
            $idleSec = isset($row['idle_seconds']) && $row['idle_seconds'] !== null
                ? (int)$row['idle_seconds']
                : SESSION_LOCK_TTL_SECONDS + 1;

            $isSameSession = ($currentToken !== '' && hash_equals($dbToken, $currentToken));
            if (!$isSameSession && $idleSec < SESSION_LOCK_TTL_SECONDS) {
                if ($startedTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $minsLeft = max(1, (int)ceil((SESSION_LOCK_TTL_SECONDS - $idleSec) / 60));
                return [
                    'ok'      => false,
                    'message' => "This account is already logged in on another device. Please log out there first (or try again in ~{$minsLeft} min if that browser was closed).",
                ];
            }
        }

        $newToken = bin2hex(random_bytes(32));
        $upd = $pdo->prepare("
            UPDATE users
            SET active_session_token = ?, session_last_activity = NOW()
            WHERE id = ?
        ");
        $upd->execute([$newToken, $userId]);

        if ($startedTx && $pdo->inTransaction()) {
            $pdo->commit();
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            if (!headers_sent()) {
                @session_regenerate_id(true);
            }
            $_SESSION['session_token']      = $newToken;
            $_SESSION['session_last_touch'] = time();
        }

        return ['ok' => true, 'token' => $newToken, 'persisted' => true];
    } catch (Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('claim_user_session_lock: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Unable to verify active session. Please try again.'];
    }
}

/**
 * Releases the exclusive session lock on explicit logout.
 */
function release_user_session_lock(PDO $pdo, int $userId): void
{
    if ($userId <= 0 || !ensure_session_lock_schema($pdo)) {
        return;
    }

    try {
        $token = (string)($_SESSION['session_token'] ?? '');
        if ($token !== '') {
            $stmt = $pdo->prepare("
                UPDATE users
                SET active_session_token = NULL, session_last_activity = NULL
                WHERE id = ? AND active_session_token = ?
            ");
            $stmt->execute([$userId, $token]);
        } else {
            $stmt = $pdo->prepare("
                UPDATE users
                SET active_session_token = NULL, session_last_activity = NULL
                WHERE id = ?
            ");
            $stmt->execute([$userId]);
        }
    } catch (Throwable $e) {
        error_log('release_user_session_lock: ' . $e->getMessage());
    }
}

/**
 * Verifies the active session token matches DB and updates session_last_activity.
 * Clears $_SESSION if another session invalidated this one or account was suspended.
 */
function enforce_active_session(PDO $pdo): void
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['user_id'])) {
        return;
    }
    if (isset($_GET['logout'])) {
        return;
    }

    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($script === 'index.php' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $act = $_POST['action'] ?? '';
        if (in_array($act, ['login', 'register', 'verify_otp', 'resend_otp', 'forgot_password', 'reset_password'], true)) {
            return;
        }
    }

    if (!ensure_session_lock_schema($pdo)) {
        return;
    }

    $userId = (int)$_SESSION['user_id'];
    $sessToken = (string)($_SESSION['session_token'] ?? '');

    try {
        $stmt = $pdo->prepare("SELECT active_session_token, status FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $statusOk = $row && (!isset($row['status']) || !in_array($row['status'], ['suspended', 'deactivated'], true));
        $dbToken  = $row ? (string)($row['active_session_token'] ?? '') : '';

        if (!$statusOk || $dbToken === '' || $sessToken === '' || !hash_equals($dbToken, $sessToken)) {
            $_SESSION = [];
            if (!headers_sent()) {
                @session_regenerate_id(true);
            }
            $GLOBALS['IFUELMO_SESSION_INVALIDATED'] = true;
            return;
        }

        // Refresh heartbeat timestamp every 30s while device is actively using the app
        $lastTouch = (int)($_SESSION['session_last_touch'] ?? 0);
        if ((time() - $lastTouch) >= 30) {
            $pdo->prepare("UPDATE users SET session_last_activity = NOW() WHERE id = ? AND active_session_token = ?")
                ->execute([$userId, $sessToken]);
            $_SESSION['session_last_touch'] = time();
        }
    } catch (Throwable $e) {
        error_log('enforce_active_session: ' . $e->getMessage());
    }
}
