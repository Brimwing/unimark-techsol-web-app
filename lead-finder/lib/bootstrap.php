<?php
declare(strict_types=1);

date_default_timezone_set('UTC');

$configFile = dirname(__DIR__) . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(503);
    exit('<!doctype html><meta charset="utf-8"><title>Lead Finder setup</title><h1>Lead Finder is not configured yet</h1><p>Copy config/config.example.php to config/config.php, add database credentials and generate the two secret keys. Follow lead-finder/README.md.</p>');
}
$config = require $configFile;
if (!is_array($config)) {
    http_response_code(503);
    exit('Lead Finder configuration is invalid.');
}

$requiredExtensions = ['pdo', 'pdo_mysql', 'curl', 'dom', 'sodium'];
foreach ($requiredExtensions as $extension) {
    if (!extension_loaded($extension)) {
        http_response_code(503);
        exit('Lead Finder server setup incomplete. Missing PHP extension: ' . htmlspecialchars($extension, ENT_QUOTES, 'UTF-8'));
    }
}
if (!isset($config['app_secret'], $config['encryption_key'])
    || !preg_match('/^[a-f0-9]{64}$/i', (string)$config['app_secret'])
    || !preg_match('/^[a-f0-9]{64}$/i', (string)$config['encryption_key'])) {
    http_response_code(503);
    exit('Lead Finder security keys are missing or invalid. Follow the setup guide.');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('unimark_lf_session');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => (string)($config['base_path'] ?? '/lead-finder'),
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; form-action 'self'; base-uri 'self'; frame-ancestors 'none'");

function lf_db(): PDO {
    static $pdo = null;
    global $config;
    if ($pdo instanceof PDO) return $pdo;
    $db = $config['db'] ?? [];
    $pdo = new PDO(
        (string)($db['dsn'] ?? ''),
        (string)($db['username'] ?? ''),
        (string)($db['password'] ?? ''),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]
    );
    return $pdo;
}

function lf_e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function lf_csrf_token(): string {
    if (empty($_SESSION['lf_csrf'])) {
        $_SESSION['lf_csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['lf_csrf'];
}

function lf_verify_csrf(?string $token): bool {
    return is_string($token) && isset($_SESSION['lf_csrf'])
        && hash_equals((string)$_SESSION['lf_csrf'], $token);
}

function lf_encrypt(string $plain): string {
    global $config;
    $key = hex2bin((string)$config['encryption_key']);
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
}

function lf_decrypt(string $encoded): string {
    global $config;
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';
    $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $cipher = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $plain = sodium_crypto_secretbox_open($cipher, $nonce, hex2bin((string)$config['encryption_key']));
    return $plain === false ? '' : $plain;
}

function lf_ip_hash(): string {
    global $config;
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return hash_hmac('sha256', $ip, (string)$config['app_secret']);
}

function lf_domain(string $url): string {
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
    return preg_replace('/^www\./', '', rtrim($host, '.')) ?? $host;
}

function lf_audit(string $event, ?int $adminId = null, ?string $targetType = null, ?int $targetId = null, ?string $detail = null): void {
    try {
        $stmt = lf_db()->prepare('INSERT INTO audit_events (admin_user_id,event_type,target_type,target_id,detail) VALUES (?,?,?,?,?)');
        $stmt->execute([$adminId, $event, $targetType, $targetId, $detail !== null ? substr($detail, 0, 500) : null]);
    } catch (Throwable $e) {
        error_log('Lead Finder audit write failed: ' . $e->getMessage());
    }
}

function lf_base_path(string $path = ''): string {
    global $config;
    return rtrim((string)($config['base_path'] ?? '/lead-finder'), '/') . '/' . ltrim($path, '/');
}

function lf_require_admin(): array {
    if (empty($_SESSION['lf_admin_id'])) {
        header('Location: ' . lf_base_path('admin/'));
        exit;
    }
    $stmt = lf_db()->prepare('SELECT id,email,role FROM admin_users WHERE id=? AND is_active=1 LIMIT 1');
    $stmt->execute([(int)$_SESSION['lf_admin_id']]);
    $admin = $stmt->fetch();
    if (!$admin) {
        unset($_SESSION['lf_admin_id']);
        header('Location: ' . lf_base_path('admin/'));
        exit;
    }
    return $admin;
}
