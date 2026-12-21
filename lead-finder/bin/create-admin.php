<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/bootstrap.php';
$email = strtolower(trim((string)readline('Admin email: ')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "Invalid email.\n"); exit(1); }
$password = (string)readline('Admin password (minimum 14 characters): ');
if (strlen($password) < 14) { fwrite(STDERR, "Use at least 14 characters.\n"); exit(1); }
$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = lf_db()->prepare('INSERT INTO admin_users (email,password_hash,role) VALUES (?,?,?)');
$stmt->execute([$email,$hash,'admin']);
echo "Admin account created for {$email}. Do not expose a public admin registration URL.\n";
