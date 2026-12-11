<?php
// ============================================================
// File: ml_results.php — V4 (login.php → index.php)
// ============================================================
session_start();
require_once __DIR__ . '/../BackEnd/config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT m.*, d.device_id AS esp32_device_id
    FROM ml_predictions m
    JOIN devices d ON d.id = m.device_id
    WHERE m.user_id = ?
    ORDER BY m.id DESC
    LIMIT 1
");
$stmt->execute([$userId]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <title>IFUEL-MO ML Results</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body {font-family:Arial;background:#f4f6f9;padding:20px}
        .card {max-width:600px;margin:auto;background:white;padding:25px;border-radius:12px}
        .metric {background:#f0f5ff;padding:20px;margin:12px 0;border-radius:10px}
        .value {font-size:28px;font-weight:bold;color:#1677ff}
        a {display:inline-block;margin-top:15px;color:#1677ff;text-decoration:none;margin-right:15px}
    </style>
</head>
<body>
<div class="card">
<h2>IFUEL-MO Machine Learning</h2>

<?php if ($result): ?>
    <div class="metric">Estimated Remaining Range
        <div class="value"><?= number_format($result['estimated_range_km'], 2) ?> km</div></div>
    <div class="metric">Predicted Fuel Consumption
        <div class="value"><?= number_format($result['predicted_consumption_rate'], 5) ?> L/km</div></div>
    <div class="metric">Current Fuel
        <div class="value"><?= number_format($result['current_fuel_liters'], 2) ?> L</div></div>
    <p>Device: <?= htmlspecialchars($result['esp32_device_id']) ?></p>
    <p>Algorithm: <?= htmlspecialchars($result['model_name']) ?></p>
    <p>Data Source: <?= htmlspecialchars($result['data_source']) ?></p>
    <p>Generated: <?= htmlspecialchars($result['created_at']) ?></p>
<?php else: ?>
    <p>No predictions available yet.</p>
<?php endif; ?>

<a href="index.php">Back to Dashboard</a>
<a href="ml_import_prediction.php">Import New Prediction</a>
</div>
</body>
</html>