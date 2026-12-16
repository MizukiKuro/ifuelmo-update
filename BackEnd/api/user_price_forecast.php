
<?php
// ============================================================
// iFuel-Mo V4
// File: api/user_price_forecast.php
// Purpose: User-side manual fuel price forecasts
// ============================================================

session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/ml_client.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);

    echo json_encode([
        'success' => false,
        'message' => 'Login required.'
    ]);

    exit;
}

try {
    // Automatically run ARIMA if stored forecasts are missing or stale (> 6 hours)
    $autoMeta = ['auto_ran' => false, 'success' => true, 'reason' => 'fresh'];
    try {
        $autoMeta = ml_ensure_fresh_price_forecast($pdo, 6, 18, null, true);
    } catch (Throwable $autoErr) {
        error_log('User forecast auto-ARIMA note: ' . $autoErr->getMessage());
    }

    $groups = [
        'gasoline' => 'Gasoline',
        'diesel' => 'Diesel',
        'kerosene' => 'Kerosene'
    ];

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

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stored = [];

    foreach ($rows as $row) {
        $stored[$row['fuel_group']] = $row;
    }

    $forecasts = [];

    foreach ($groups as $key => $name) {

        $row = $stored[$key] ?? null;

        if ($row) {

            $trend = $row['trend'];
            $amount = (float)$row['amount'];
            $effectiveDate = $row['effective_date'];
            $active = (int)$row['is_active'];
            $updatedAt = $row['updated_at'];

        } else {

            // Keep the fuel card visible even if a record is missing.
            $trend = 'STABLE';
            $amount = 0;
            $effectiveDate = null;
            $active = 0;
            $updatedAt = null;
        }

        $forecasts[] = [
            'fuel_group' => $key,
            'fuel_name' => $name,
            'trend' => $trend,
            'amount' => round($amount, 2),
            'effective_date' => $effectiveDate,
            'is_active' => $active,
            'updated_at' => $updatedAt
        ];
    }

    $displayMode = 'direction_only';

    echo json_encode([
        'success' => true,
        'generated_at' => date('c'),
        'display_mode' => $displayMode,
        'total' => count($forecasts),
        'forecasts' => $forecasts
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    error_log(
        'User Price Forecast API: ' . $e->getMessage()
    );

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Unable to retrieve fuel forecasts.'
    ]);
}
