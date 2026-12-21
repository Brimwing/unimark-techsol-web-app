<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../config/database.php';
$local = require __DIR__ . '/../config/local.php';

$allowed = $local['allowed_origin'] ?? 'https://unimarktechsol.com';
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && !hash_equals($allowed, $origin)) {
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
if (!empty($input['website_check'])) {
    http_response_code(200);
    echo json_encode(['ok' => true, 'message' => 'Your enquiry has been received.']);
    exit;
}
$required = ['name','email','phone','company','jobTitle','location','service','message'];
foreach ($required as $field) {
    if (!isset($input[$field]) || trim((string)$input[$field]) === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Please complete all required fields.']);
        exit;
    }
}
$name = trim((string)$input['name']);
$email = trim((string)$input['email']);
$phone = trim((string)$input['phone']);
$company = trim((string)$input['company']);
$jobTitle = trim((string)$input['jobTitle']);
$website = trim((string)($input['website'] ?? ''));
$location = trim((string)$input['location']);
$service = trim((string)$input['service']);
$message = trim((string)$input['message']);
$privacyConsent = !empty($input['privacyConsent']) ? 1 : 0;
$marketingConsent = !empty($input['marketingConsent']) ? 1 : 0;

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !$privacyConsent) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Enter a valid email and accept the privacy consent.']);
    exit;
}
$limits = ['name'=>150,'email'=>190,'phone'=>40,'company'=>190,'jobTitle'=>150,'website'=>255,'location'=>80,'service'=>150,'message'=>10000];
$values = compact('name','email','phone','company','jobTitle','website','location','service','message');
foreach ($limits as $field => $max) {
    if (strlen($values[$field]) > $max) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'One or more fields are too long.']);
        exit;
    }
}
if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Please enter a valid company website URL.']);
    exit;
}

// Keep the endpoint compatible with an existing earlier version of the enquiries table.
$pdo->exec("CREATE TABLE IF NOT EXISTS enquiries (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL,
 phone VARCHAR(40) DEFAULT NULL, company VARCHAR(190) DEFAULT NULL,
 job_title VARCHAR(150) DEFAULT NULL, website VARCHAR(255) DEFAULT NULL,
 location VARCHAR(80) DEFAULT NULL, service VARCHAR(150) DEFAULT NULL,
 message TEXT NOT NULL, privacy_consent TINYINT(1) NOT NULL DEFAULT 0,
 marketing_consent TINYINT(1) NOT NULL DEFAULT 0,
 status ENUM('new','contacted','qualified','closed','spam') NOT NULL DEFAULT 'new',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (id), KEY idx_enquiries_status_created (status, created_at),
 KEY idx_enquiries_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$existing = $pdo->query("SHOW COLUMNS FROM enquiries")->fetchAll(PDO::FETCH_COLUMN);
$columns = [
 'job_title' => "ALTER TABLE enquiries ADD job_title VARCHAR(150) DEFAULT NULL",
 'website' => "ALTER TABLE enquiries ADD website VARCHAR(255) DEFAULT NULL",
 'location' => "ALTER TABLE enquiries ADD location VARCHAR(80) DEFAULT NULL",
 'service' => "ALTER TABLE enquiries ADD service VARCHAR(150) DEFAULT NULL",
 'privacy_consent' => "ALTER TABLE enquiries ADD privacy_consent TINYINT(1) NOT NULL DEFAULT 0",
 'marketing_consent' => "ALTER TABLE enquiries ADD marketing_consent TINYINT(1) NOT NULL DEFAULT 0"
];
foreach ($columns as $column => $sql) {
    if (!in_array($column, $existing, true)) { $pdo->exec($sql); }
}
$stmt = $pdo->prepare('INSERT INTO enquiries
 (name,email,phone,company,job_title,website,location,service,message,privacy_consent,marketing_consent,status,created_at)
 VALUES (:name,:email,:phone,:company,:job_title,:website,:location,:service,:message,:privacy_consent,:marketing_consent,"new",NOW())');
$stmt->execute([
 'name'=>$name,'email'=>$email,'phone'=>$phone,'company'=>$company,
 'job_title'=>$jobTitle,'website'=>$website ?: null,'location'=>$location,
 'service'=>$service,'message'=>$message,'privacy_consent'=>$privacyConsent,
 'marketing_consent'=>$marketingConsent
]);
$leadId = (int)$pdo->lastInsertId();

$salesEmail = 'sales@unimarktechsol.com';
$notifyEmail = 'santosh.waghmare@unimarktechsol.com';
$fromName = 'Unimark Techsol';
$clean = static function(string $value): string {
    return trim(str_replace(["\\r","\\n"], ' ', $value));
};
$subjectCustomer = 'We received your enquiry - Unimark Techsol';
$customerBody = "Hello {$name},\n\nThank you for contacting Unimark Techsol. We have received your enquiry and our team will review it and get back to you.\n\nYour enquiry reference: #{$leadId}\nService: {$service}\nCompany: {$company}\n\nRegards,\nUnimark Techsol\n{$salesEmail}";
$subjectInternal = "New website lead #{$leadId}: {$company}";
$internalBody = "A new enquiry has been submitted on unimarktechsol.com.\n\nLead ID: #{$leadId}\nName: {$name}\nEmail: {$email}\nPhone: {$phone}\nCompany: {$company}\nJob title: {$jobTitle}\nWebsite: ".($website ?: 'Not provided')."\nLocation: {$location}\nService: {$service}\nPrivacy consent: Yes\nMarketing consent: ".($marketingConsent ? 'Yes' : 'No')."\n\nMessage:\n{$message}\n\nView the lead in the enquiries database.";
$headers = "MIME-Version: 1.0\\r\\n";
$headers .= "Content-Type: text/plain; charset=UTF-8\\r\\n";
$headers .= "From: {$fromName} <{$salesEmail}>\\r\\n";
$headers .= "Reply-To: ".$clean($name)." <".$clean($email).">\\r\\n";
$customerSent = @mail($email, $subjectCustomer, $customerBody, $headers);
$internalSent = @mail($notifyEmail, $subjectInternal, $internalBody, $headers);
if (!$customerSent || !$internalSent) {
    error_log("Unimark lead #{$leadId} saved; email delivery status customer=".($customerSent?'sent':'failed').", internal=".($internalSent?'sent':'failed'));
}
http_response_code(201);
echo json_encode([
 'ok' => true,
 'message' => 'Your enquiry has been received.',
 'reference' => $leadId,
 'emails' => ['customer' => $customerSent, 'internal' => $internalSent]
]);
