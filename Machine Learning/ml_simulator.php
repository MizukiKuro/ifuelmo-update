<?php
// ============================================================
// File: ml_simulator.php — V4 (login.php / ifuelmo.php → index.php)
// ============================================================
session_start();
require_once __DIR__ . '/../BackEnd/config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];

if (empty($_SESSION['ml_csrf'])) {
    $_SESSION['ml_csrf'] = bin2hex(random_bytes(32));
}

$stmt = $pdo->prepare("
    SELECT id, device_id FROM devices
    WHERE owner_id = ? AND status = 'registered'
");
$stmt->execute([$userId]);
$devices = $stmt->fetchAll(PDO::FETCH_ASSOC);

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf_token'])
        || !hash_equals($_SESSION['ml_csrf'], $_POST['csrf_token'])) {
        die('Invalid request.');
    }

    $deviceId = filter_input(INPUT_POST, 'device_id', FILTER_VALIDATE_INT);

    $check = $pdo->prepare("
        SELECT id FROM devices
        WHERE id = ? AND owner_id = ? AND status = 'registered'
    ");
    $check->execute([$deviceId, $userId]);

    if (!$deviceId || !$check->fetch()) {
        die('Invalid device.');
    }

    $tank = user_tank_liters($pdo, $userId);

    $insert = $pdo->prepare("
        INSERT INTO fuel_reading_history (
            user_id, device_id, trip_id,
            fuel_percentage, fuel_liters,
            distance_km, segment_distance_km,
            average_speed_kmh, stop_count,
            consumption_rate, reading_source
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'SIMULATED')
    ");

    try {
        $pdo->beginTransaction();

        for ($trip = 1; $trip <= 30; $trip++) {
            $tripId = 'SIM-' . bin2hex(random_bytes(5));
            $fuel = $tank;
            $distance = 0;

            for ($i = 1; $i <= 12; $i++) {
                $segment = 5.0;
                $speed   = random_int(20, 65);
                $stops   = random_int(0, 4);

                $rate = 0.018
                      + max(0, $speed - 35) * 0.00025
                      + $stops * 0.0007
                      + random_int(5, 30) / 10000;
                $rate = min($rate, 0.040);

                $fuel      = max(0, $fuel - ($rate * $segment));
                $distance += $segment;
                $percentage = ($fuel / $tank) * 100;

                $insert->execute([
                    $userId, $deviceId, $tripId,
                    round($percentage, 2),
                    round($fuel, 3),
                    $distance, $segment,
                    $speed, $stops, round($rate, 5)
                ]);
            }
        }
        $pdo->commit();
        $message = '360 simulated readings generated successfully!';

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = 'Database error: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>IFUEL-MO ML Simulator</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body {font-family:Arial;background:#f4f6f9;padding:20px}
        .card {max-width:500px;margin:auto;background:white;padding:25px;border-radius:12px}
        select,button {width:100%;padding:13px;margin-top:15px}
        button {background:#1677ff;color:white;border:0;border-radius:6px;cursor:pointer}
        .success {background:#e8f5e9;padding:12px;border-radius:6px;color:#1b5e20}
        a {display:block;margin-top:15px;color:#1677ff;text-decoration:none}
    </style>
</head>
<body>
<div class="card">
<h2>IFUEL-MO ML Simulator</h2>
<p>Generate temporary motorcycle fuel readings.</p>

<?php if ($message): ?>
    <p class="success"><?= htmlspecialchars($message) ?></p>
<?php endif; ?>

<?php if ($devices): ?>
<form method="POST">
    <label>Select ESP32 device:</label>
    <select name="device_id" required>
    <?php foreach ($devices as $d): ?>
        <option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['device_id']) ?></option>
    <?php endforeach; ?>
    </select>
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['ml_csrf']) ?>">
    <button type="submit">Generate 360 Readings</button>
</form>
<?php else: ?>
    <p>No registered ESP32 found.</p>
<?php endif; ?>

<a href="index.php">Back to Dashboard</a>
<a href="ml_import_prediction.php">Import ML Prediction</a>
<a href="ml_export.php">Export Training CSV</a>
</div>
</body>
</html>