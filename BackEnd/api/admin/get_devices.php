<?php
session_start();
require_once __DIR__ . '/../_bootstrap.php';
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') json_out(['error' => 'Unauthorized'], 401);

$stmt = $pdo->query("
    SELECT d.id, d.device_id, d.status, u.name as owner_name 
    FROM devices d 
    LEFT JOIN users u ON d.owner_id = u.id 
    ORDER BY d.id DESC
");
json_out(['success' => true, 'devices' => $stmt->fetchAll()]);