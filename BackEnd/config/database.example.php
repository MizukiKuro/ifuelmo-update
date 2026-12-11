<?php
// Copy to BackEnd/config/database.php on InfinityFree and fill in your DB credentials.
date_default_timezone_set('Asia/Manila');

$host     = 'YOUR_MYSQL_HOST';
$dbname   = 'YOUR_MYSQL_DB_NAME';
$username = 'YOUR_MYSQL_USER';
$password = 'YOUR_MYSQL_PASSWORD';

function db_create_pdo(): PDO
{
    global $host, $dbname, $username, $password;
    $conn = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    $conn->exec("SET time_zone = '+08:00'");
    return $conn;
}

function db_ensure_alive(PDO &$pdo): void
{
    try {
        $pdo->query('SELECT 1');
    } catch (Throwable $e) {
        $pdo = db_create_pdo();
        $GLOBALS['pdo'] = $pdo;
    }
}

try {
    $pdo = db_create_pdo();
} catch (PDOException $e) {
    error_log('DB connect failed: ' . $e->getMessage());
    http_response_code(500);
    die("Database connection failed.");
}

function db_setting(PDO $pdo, string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach ($pdo->query("SELECT key_name, value FROM settings") as $r) {
                $cache[$r['key_name']] = $r['value'];
            }
        } catch (Throwable $e) {
        }
    }
    return array_key_exists($key, $cache) ? $cache[$key] : $default;
}

require_once __DIR__ . '/../includes/thingspeak.php';
require_once __DIR__ . '/../includes/session_guard.php';
if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['user_id'])) {
    enforce_active_session($pdo);
}

function user_tank_liters(PDO $pdo, int $userId): float
{
    try {
        $stmt = $pdo->prepare("SELECT tankCapacity FROM motorcycles WHERE userID = ? LIMIT 1");
        $stmt->execute([$userId]);
        $tank = $stmt->fetchColumn();
        if ($tank !== false && (float)$tank > 0) {
            return (float)$tank;
        }
    } catch (Throwable $e) {
    }
    return (float) db_setting($pdo, 'default_tank_liters', 4.2);
}
