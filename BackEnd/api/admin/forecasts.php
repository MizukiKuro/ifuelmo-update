
<?php
// ============================================================
// iFuel-Mo V4
// File: api/admin/forecasts.php
// Purpose: Admin Price Forecast Management
// ============================================================

session_start();

require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function respond($success, $message = '', $extra = [], $status = 200) {
    http_response_code($status);

    echo json_encode(array_merge([
        'success' => $success,
        'message' => $message
    ], $extra));

    exit;
}

// Admin authentication
if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'admin'
) {
    respond(false, 'Admin access required.', [], 403);
}

$method = $_SERVER['REQUEST_METHOD'];

// GET: Retrieve forecasts
if ($method === 'GET') {
    try {
        $stmt = $pdo->query("
            SELECT
                fuel_group,
                trend,
                amount,
                effective_date,
                is_active,
                updated_at
            FROM fuel_forecasts
            ORDER BY FIELD(
                fuel_group,
                'gasoline',
                'diesel',
                'kerosene'
            )
        ");

        $forecasts = $stmt->fetchAll(PDO::FETCH_ASSOC);

        respond(true, 'Forecasts loaded.', [
            'forecasts' => $forecasts
        ]);

    } catch (Throwable $e) {
        error_log('Admin forecasts GET: ' . $e->getMessage());

        respond(false, 'Unable to load forecasts.', [], 500);
    }
}

// Only GET and POST are supported
if ($method !== 'POST') {
    respond(false, 'Method not allowed.', [], 405);
}

// CSRF validation
$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

if (
    empty($_SESSION['admin_csrf']) ||
    $csrf === '' ||
    !hash_equals($_SESSION['admin_csrf'], $csrf)
) {
    respond(false, 'Invalid security token. Refresh the page.', [], 403);
}

// Read JSON
$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input) || !isset($input['forecasts']) || !is_array($input['forecasts'])) {
    respond(false, 'Invalid forecast data.', [], 400);
}

$allowedGroups = [
    'gasoline',
    'diesel',
    'kerosene'
];

$allowedTrends = [
    'DECREASE',
    'INCREASE',
    'STABLE'
];

$submitted = [];

foreach ($input['forecasts'] as $forecast) {

    if (!is_array($forecast)) {
        respond(false, 'Invalid forecast entry.', [], 400);
    }

    $group = $forecast['fuel_group'] ?? '';
    $trend = $forecast['trend'] ?? '';
    $amount = $forecast['amount'] ?? null;
    $date = $forecast['effective_date'] ?? '';
    $active = $forecast['is_active'] ?? null;

    if (
        !in_array($group, $allowedGroups, true) ||
        !in_array($trend, $allowedTrends, true)
    ) {
        respond(false, 'Invalid fuel type or forecast direction.', [], 400);
    }

    if (isset($submitted[$group])) {
        respond(false, 'Duplicate fuel forecast.', [], 400);
    }

    if (
        !is_numeric($amount) ||
        !is_finite((float)$amount) ||
        (float)$amount < 0 ||
        (float)$amount > 999999.99
    ) {
        respond(false, 'Invalid forecast amount for ' . $group . '.', [], 400);
    }

    if (
        !is_string($date) ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
    ) {
        respond(false, 'Invalid effective date.', [], 400);
    }

    $dateObj = DateTime::createFromFormat('!Y-m-d', $date);

    if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
        respond(false, 'Invalid effective date.', [], 400);
    }

    if (!in_array($active, [0, 1, '0', '1', true, false], true)) {
        respond(false, 'Invalid forecast status.', [], 400);
    }

    if ($trend === 'STABLE' && (float)$amount != 0) {
        respond(false, 'Stable forecasts must have a zero amount.', [], 400);
    }

    $submitted[$group] = [
        'fuel_group' => $group,
        'trend' => $trend,
        'amount' => number_format((float)$amount, 2, '.', ''),
        'effective_date' => $date,
        'is_active' => (int)$active
    ];
}

// Require all three fuel groups
if (count($submitted) !== 3) {
    respond(false, 'Please submit Gasoline, Diesel, and Kerosene.', [], 400);
}

try {

    $pdo->beginTransaction();

    $sql = "
        INSERT INTO fuel_forecasts (
            fuel_group,
            trend,
            amount,
            effective_date,
            is_active,
            updated_by
        )
        VALUES (?, ?, ?, ?, ?, ?)

        ON DUPLICATE KEY UPDATE
            trend = VALUES(trend),
            amount = VALUES(amount),
            effective_date = VALUES(effective_date),
            is_active = VALUES(is_active),
            updated_by = VALUES(updated_by)
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($submitted as $forecast) {
        $stmt->execute([
            $forecast['fuel_group'],
            $forecast['trend'],
            $forecast['amount'],
            $forecast['effective_date'],
            $forecast['is_active'],
            $_SESSION['user_id']
        ]);
    }

    $pdo->commit();

    // Record the admin action when audit logging is available.
    try {
        $details = json_encode(
            ['forecasts' => array_values($submitted)],
            JSON_UNESCAPED_UNICODE
        );

        $audit = $pdo->prepare("
            INSERT INTO admin_audit_log (
                admin_id,
                action,
                target_type,
                target_id,
                details_json,
                ip_address
            )
            VALUES (?, ?, ?, NULL, ?, ?)
        ");

        $audit->execute([
            $_SESSION['user_id'],
            'forecast.update',
            'fuel_forecast',
            $details,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

    } catch (Throwable $auditError) {
        error_log('Forecast audit error: ' . $auditError->getMessage());
    }

    respond(true, 'All fuel forecasts saved successfully.');

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Admin forecasts SAVE: ' . $e->getMessage());

    respond(false, 'Unable to save forecasts.', [], 500);
}
