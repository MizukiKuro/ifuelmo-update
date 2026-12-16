<?php
// ============================================================
// File: includes/admin_helpers.php
// V4 — audit_log + activity_log now write correctly (schema fixed)
// ============================================================
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/schema_repair.php';

function admin_json($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function require_admin(): int {
    if (!isset($_SESSION['user_id'], $_SESSION['user_role'])
        || $_SESSION['user_role'] !== 'admin') {
        admin_json(['success' => false, 'message' => 'Unauthorized'], 401);
    }
    return (int) $_SESSION['user_id'];
}

function audit_log(PDO $pdo, int $adminId, string $action,
                   ?string $targetType = null, ?int $targetId = null,
                   array $details = []): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO admin_audit_log
                (admin_id, action, target_type, target_id, details_json, ip_address)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $adminId,
            $action,
            $targetType,
            $targetId,
            $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        error_log('audit_log failed: ' . $e->getMessage());
    }
}

function activity_log(PDO $pdo, ?int $userId, string $action,
                      string $description, array $meta = []): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO activity_logs
                (user_id, action, description, meta_json, ip_address)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $userId,
            $action,
            $description,
            $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        error_log('activity_log failed: ' . $e->getMessage());
    }
}

function push_notification(PDO $pdo, int $userId, string $type,
                           string $title, ?string $body = null,
                           ?string $link = null, ?int $deviceId = null,
                           ?array $context = null, ?string $anomalyKey = null): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO notifications
                (user_id, device_id, type, title, body, message, link, context_json, anomaly_key)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $userId,
            $deviceId,
            $type,
            $title,
            $body,
            $body,
            $link,
            $context ? json_encode($context, JSON_UNESCAPED_UNICODE) : null,
            $anomalyKey,
        ]);
    } catch (PDOException $e) {
        // Duplicate anomaly_key → already notified
        error_log('push_notification: ' . $e->getMessage());
    }
}

function notify_admins(PDO $pdo, string $type, string $title,
                       ?string $body = null, ?string $link = null): void {
    try {
        $ids = $pdo->query("SELECT id FROM users WHERE role='admin' AND status='active'")
                   ->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            push_notification($pdo, (int)$id, $type, $title, $body, $link);
        }
    } catch (Throwable $e) {
        error_log('notify_admins failed: ' . $e->getMessage());
    }
}

function get_setting(PDO $pdo, string $key, $default = null) {
    return db_setting($pdo, $key, $default);
}

function pager(PDO $pdo, string $sqlCount, string $sqlPage, array $params,
               int $page = 1, int $limit = 20): array {
    $page   = max(1, $page);
    $limit  = max(1, min(500, $limit));
    $offset = ($page - 1) * $limit;

    $stmt = $pdo->prepare($sqlCount);
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare($sqlPage . " LIMIT {$limit} OFFSET {$offset}");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    return [
        'rows'  => $rows,
        'total' => $total,
        'page'  => $page,
        'limit' => $limit,
        'pages' => (int) ceil($total / $limit),
    ];
}

function body(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) return $_POST;
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}

function require_method(string ...$allowed): void {
    $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($m, $allowed, true)) {
        admin_json(['success' => false, 'message' => "Method {$m} not allowed"], 405);
    }
}

function validate_decimal($v, $min, $max): ?float {
    if (!is_numeric($v)) return null;
    $f = (float)$v;
    if ($f < $min || $f > $max) return null;
    return round($f, 2);
}
function validate_lat($v): ?float { return validate_decimal($v, -90, 90); }
function validate_lng($v): ?float { return validate_decimal($v, -180, 180); }
function s(string $v, int $max): string { return mb_substr(trim($v), 0, $max); }

if (!function_exists('ifuelmo_normalize_station_brand')) {
    /**
     * Normalizes station brand names using both the explicit brand column and branch name fallback.
     */
    function ifuelmo_normalize_station_brand(?string $rawBrand, string $stationName = ''): string
    {
        $candidate = trim((string)$rawBrand);
        $haystack = strtolower($candidate !== '' ? $candidate : trim($stationName));
        if ($haystack === '') {
            return 'Independent';
        }

        $brandRules = [
            'Petron'      => ['petron'],
            'Shell'       => ['shell'],
            'Caltex'      => ['caltex'],
            'SEAOIL'      => ['seaoil', 'sea oil'],
            'Phoenix'     => ['phoenix'],
            'RePhil'      => ['rephil'],
            'Jetti'       => ['jetti'],
            'Total'       => ['total'],
            'PTT'         => ['ptt'],
            'Star Oil'    => ['star oil', 'staroil'],
            'Light Fuels' => ['light fuels', 'lights fuel', 'light fuel'],
            'Blu Energy'  => ['blu energy'],
            'FERC Fuels'  => ['ferc'],
            'Cebu Zebra'  => ['cebu zebra', 'zebra'],
            'Orient Fuel' => ['orient fuel', 'orient'],
        ];

        foreach ($brandRules as $canonical => $needles) {
            foreach ($needles as $needle) {
                if (strpos($haystack, $needle) !== false) {
                    return $canonical;
                }
            }
        }

        return $candidate !== '' ? $candidate : 'Independent';
    }
}

if (!function_exists('ifuelmo_extract_station_area')) {
    /**
     * Extracts the city/municipality/area label from a station's address or branch name.
     */
    function ifuelmo_extract_station_area(?string $address, string $stationName = ''): string
    {
        $text = strtolower(trim((string)$address) . ' ' . trim($stationName));
        $areas = [
            'Lapu-Lapu'   => ['lapu-lapu', 'lapulapu', 'pajo', 'gun-ob', 'basak', 'canjulao', 'looc', 'babag', 'sangi', 'marigondon'],
            'Mandaue'     => ['mandaue', 'cambaro', 'tipolo', 'alang-alang', 'plaridel', 'ouano', 'cortes'],
            'Cordova'     => ['cordova', 'dapitan'],
            'Consolacion' => ['consolacion'],
            'Cebu City'   => ['cebu city'],
        ];
        foreach ($areas as $label => $keywords) {
            foreach ($keywords as $kw) {
                if (strpos($text, $kw) !== false) {
                    return $label;
                }
            }
        }
        return 'Metro Cebu';
    }
}
