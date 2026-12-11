<?php
// ============================================================
// File: ml_import_prediction.php
// V4 — points to index.php; calls inline anomaly check after insert
// ============================================================
session_start();
require_once __DIR__ . '/../BackEnd/config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];

if (empty($_SESSION['ml_import_csrf'])) {
    $_SESSION['ml_import_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf_token'])
        || !hash_equals($_SESSION['ml_import_csrf'], $_POST['csrf_token'])) {
        die('Invalid request.');
    }

    if (!isset($_FILES['prediction_file'])
        || $_FILES['prediction_file']['error'] !== UPLOAD_ERR_OK) {
        die('Please upload a JSON file.');
    }

    if ($_FILES['prediction_file']['size'] > 100000) {
        die('File too large.');
    }

    $data = json_decode(file_get_contents($_FILES['prediction_file']['tmp_name']), true);
    if (!is_array($data)) {
        die('Invalid JSON.');
    }

    $deviceId = filter_var($data['device_id'] ?? null, FILTER_VALIDATE_INT);
    $rate     = $data['predicted_consumption_rate'] ?? null;
    $fuel     = $data['current_fuel_liters'] ?? null;
    $source   = $data['data_source'] ?? '';

    $tank = user_tank_liters($pdo, $userId);

    if ((int)($data['user_id'] ?? 0) !== $userId ||
        !$deviceId ||
        !is_numeric($rate) || (float)$rate <= 0 || (float)$rate > 1 ||
        !is_numeric($fuel) || (float)$fuel <= 0 || (float)$fuel > $tank ||
        !in_array($source, ['SIMULATED', 'SENSOR'], true)) {
        die('Invalid prediction values.');
    }

    $check = $pdo->prepare("SELECT id FROM devices WHERE id = ? AND owner_id = ?");
    $check->execute([$deviceId, $userId]);
    if (!$check->fetch()) {
        die('Device not found.');
    }

    $range = (float)$fuel / (float)$rate;

    $stmt = $pdo->prepare("
        INSERT INTO ml_predictions (
            user_id, device_id,
            predicted_consumption_rate,
            current_fuel_liters,
            estimated_range_km,
            model_name, data_source
        ) VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $userId, $deviceId, $rate, $fuel, $range,
        'Random Forest Regression', $source
    ]);
    $predictionId = (int)$pdo->lastInsertId();

    $message = 'Prediction saved successfully!';

    // ---- Inline anomaly check (V2 logic restored) ----
    try {
        $B_T = 10; $MIN_T = 3; $DEV = 25.0;
        $baseStmt = $pdo->prepare("
            SELECT COUNT(*) AS n, COALESCE(AVG(consumption_pct_per_km),0) AS avg_rate
            FROM (
                SELECT consumption_pct_per_km FROM trip_segments
                WHERE device_id = ?
                  AND consumption_pct_per_km IS NOT NULL
                  AND distance_km >= 0.010
                ORDER BY id DESC LIMIT ?
            ) t
        ");
        $baseStmt->execute([$deviceId, $B_T * 20]);
        $base = $baseStmt->fetch(PDO::FETCH_ASSOC);

        if ((int)$base['n'] >= $MIN_T && (float)$base['avg_rate'] > 0) {
            $baselinePctPerKm = (float)$base['avg_rate'];
            $mlPctPerKm       = ((float)$rate / (float)$tank) * 100.0;
            $deviationPct     = (($mlPctPerKm - $baselinePctPerKm) / $baselinePctPerKm) * 100.0;
            $absDev           = abs($deviationPct);

            if ($absDev >= $DEV) {
                $type    = $deviationPct > 0 ? 'CONSUMPTION_HIGH' : 'CONSUMPTION_LOW';
                $dirW    = $deviationPct > 0 ? 'higher' : 'lower';
                $title   = $deviationPct > 0 ? 'Fuel consumption increased' : 'Fuel consumption decreased';
                $msg     = sprintf(
                    'Latest ML prediction is %.1f%% %s than your recent average. Predicted: %.4f L/km (~%.2f%%/km). Recent average: %.2f%%/km over %d segments.',
                    $absDev, $dirW, (float)$rate, $mlPctPerKm, $baselinePctPerKm, (int)$base['n']
                );
                $anomalyKey  = 'ml_' . $predictionId;
                $contextJson = json_encode([
                    'ml_prediction_id'        => $predictionId,
                    'predicted_rate_l_per_km' => round((float)$rate, 5),
                    'ml_pct_per_km'           => round($mlPctPerKm, 3),
                    'baseline_pct_per_km'     => round($baselinePctPerKm, 3),
                    'deviation_pct'           => round($deviationPct, 1),
                    'baseline_segments'       => (int)$base['n'],
                ]);
                try {
                    $ins = $pdo->prepare("
                        INSERT INTO notifications
                            (user_id, device_id, type, title, body, message, context_json, anomaly_key, is_read)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)
                    ");
                    $ins->execute([
                        $userId, $deviceId, $type, $title, $msg, $msg,
                        $contextJson, $anomalyKey
                    ]);
                } catch (PDOException $e) {
                    // duplicate anomaly_key — already notified
                }
            }
        }
    } catch (Throwable $e) {
        error_log('ml_import anomaly: ' . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Import ML Prediction</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body {font-family:Arial;background:#f4f6f9;padding:20px}
        .card {max-width:500px;margin:auto;background:white;padding:25px;border-radius:12px}
        input,button {width:100%;padding:12px;margin-top:15px}
        button {background:#1677ff;color:white;border:0}
        a {display:block;margin-top:15px;color:#1677ff;text-decoration:none}
        .ok {background:#e8f5e9;padding:10px;border-radius:6px;color:#1b5e20}
    </style>
</head>
<body>
<div class="card">
<h2>Import ML Prediction</h2>

<?php if ($message): ?>
    <p class="ok"><?= htmlspecialchars($message) ?></p>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data">
    <input type="file" name="prediction_file" accept=".json,application/json" required>
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['ml_import_csrf']) ?>">
    <button type="submit">Upload Prediction</button>
</form>

<a href="ml_results.php">View ML Results</a>
<a href="index.php">Back to Dashboard</a>
</div>
</body>
</html>