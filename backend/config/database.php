<?php
declare(strict_types=1);

/*
 * Copy local.example.php to local.php on the server and add the database
 * credentials there. Never commit local.php.
 */
$localConfig = __DIR__ . '/local.php';
if (!is_file($localConfig)) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Backend configuration is not installed.']);
    exit;
}
$config = require $localConfig;
$dsn = sprintf(
    'mysql:host=%s;dbname=%s;charset=utf8mb4',
    $config['db_host'] ?? 'localhost',
    $config['db_name'] ?? ''
);
try {
    $pdo = new PDO($dsn, $config['db_user'] ?? '', $config['db_pass'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (Throwable $e) {
    error_log('Unimark database connection failed: ' . $e->getMessage());
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Database connection unavailable.']);
    exit;
}
