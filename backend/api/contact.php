<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../config/database.php';

$local = require __DIR__ . '/../config/local.php';
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = $local['allowed_origin'] ?? 'https://unimarktechsol.com';
if ($origin !== '' && $origin !== $allowed) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Origin not allowed.']);
    exit;
}
header('Access-Control-Allow-Origin: ' . $allowed);
header('Vary: Origin');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) { $input = $_POST; }
$name = trim((string)($input['name'] ?? ''));
$email = trim((string)($input['email'] ?? ''));
$phone = trim((string)($input['phone'] ?? ''));
$message = trim((string)($input['message'] ?? ''));
$company = trim((string)($input['company'] ?? ''));
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $message === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Name, valid email and message are required.']);
    exit;
}
if (strlen($name) > 150 || strlen($email) > 190 || strlen($phone) > 40 || strlen($company) > 190 || strlen($message) > 10000) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'One or more fields are too long.']);
    exit;
}
$stmt = $pdo->prepare('INSERT INTO enquiries (name, email, phone, company, message, status, created_at) VALUES (:name, :email, :phone, :company, :message, "new", NOW())');
$stmt->execute(['name'=>$name,'email'=>$email,'phone'=>$phone,'company'=>$company,'message'=>$message]);
http_response_code(201);
echo json_encode(['ok' => true, 'message' => 'Your enquiry has been received.']);
