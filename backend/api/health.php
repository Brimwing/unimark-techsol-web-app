<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';
$pdo->query('SELECT 1');
echo json_encode(['ok' => true, 'service' => 'Unimark Techsol API', 'database' => 'connected']);
