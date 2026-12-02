<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/bootstrap.php';
$stmt = lf_db()->prepare('DELETE FROM lead_requests WHERE delete_after < UTC_TIMESTAMP()');
$stmt->execute();
$count = $stmt->rowCount();
lf_audit('requests.retention_purge', null, 'lead_requests', null, "Deleted {$count} expired request(s)");
echo "Expired requests deleted: {$count}\n";
