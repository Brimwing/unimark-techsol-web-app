<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib/bootstrap.php';

$db = lf_db();
$errors = [];
$success = '';
$admin = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    if (!lf_verify_csrf($_POST['csrf_token'] ?? null)) $errors[] = 'Your login session expired. Refresh and try again.';
    else {
        $tries = (int)($_SESSION['lf_login_tries'] ?? 0);
        if ($tries >= 6) $errors[] = 'Too many login attempts in this session. Try again later.';
        else {
            $_SESSION['lf_login_tries'] = $tries + 1;
            $loginIpHash = lf_ip_hash();
            $loginCount = $db->prepare('SELECT COUNT(*) FROM admin_login_attempts WHERE ip_hash=? AND attempted_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)');
            $loginCount->execute([$loginIpHash]);
            if ((int)$loginCount->fetchColumn() >= 6) {
                $errors[] = 'Too many sign-in attempts from this connection. Please wait 15 minutes.';
            }
            $db->prepare('INSERT INTO admin_login_attempts (ip_hash) VALUES (?)')->execute([$loginIpHash]);
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');
            $stmt = $db->prepare('SELECT id,email,password_hash FROM admin_users WHERE email=? AND is_active=1 LIMIT 1');
            $stmt->execute([$email]);
            $row = $stmt->fetch();
            if (!$errors && $row && password_verify($password, (string)$row['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['lf_admin_id'] = (int)$row['id'];
                $_SESSION['lf_login_tries'] = 0;
                $db->prepare('UPDATE admin_users SET last_login_at=UTC_TIMESTAMP() WHERE id=?')->execute([(int)$row['id']]);
                lf_audit('admin.login', (int)$row['id'], 'admin', (int)$row['id'], 'Successful admin sign-in');
                header('Location: ' . lf_base_path('admin/')); exit;
            }
            lf_audit('admin.login_failed', null, 'admin', null, 'Failed admin sign-in attempt');
            if (!$errors) $errors[] = 'Email or password was not recognised.';
        }
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout') {
    if (!lf_verify_csrf($_POST['csrf_token'] ?? null)) $errors[] = 'Your sign-out session expired. Refresh and try again.';
    else {
        if (!empty($_SESSION['lf_admin_id'])) lf_audit('admin.logout', (int)$_SESSION['lf_admin_id'], 'admin', (int)$_SESSION['lf_admin_id'], 'Admin signed out');
        unset($_SESSION['lf_admin_id']); session_regenerate_id(true);
        header('Location: ' . lf_base_path('admin/')); exit;
    }
}
if (!empty($_SESSION['lf_admin_id'])) $admin = lf_require_admin();

$expectedHeaders = ['company_name','website_url','country_code','region','industry','employee_range','description','keywords','business_email','business_phone','linkedin_url','source_url','source_type','researched_on','verification_status','data_basis','contact_scope','do_not_contact','is_active'];

if ($admin && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import') {
    if (!lf_verify_csrf($_POST['csrf_token'] ?? null)) $errors[] = 'Your import session expired. Refresh and try again.';
    elseif (empty($_FILES['csv']['tmp_name']) || !is_uploaded_file($_FILES['csv']['tmp_name']) || strtolower(pathinfo((string)($_FILES['csv']['name'] ?? ''), PATHINFO_EXTENSION)) !== 'csv') $errors[] = 'Choose a CSV file exported from the Excel template.';
    elseif ((int)$_FILES['csv']['size'] > 5 * 1024 * 1024) $errors[] = 'CSV file exceeds the 5 MB upload limit.';
    else {
        $handle = fopen($_FILES['csv']['tmp_name'], 'rb');
        if (!$handle) $errors[] = 'The uploaded CSV could not be opened.';
        else {
            $header = fgetcsv($handle, 0, ',', '"', '\\');
            if ($header && isset($header[0])) $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
            if ($header !== $expectedHeaders) $errors[] = 'CSV columns do not match the Unimark template. Download a fresh template and keep header names and order unchanged.';
            else {
                $count=0;$created=0;$updated=0;$skipped=0;$db->beginTransaction();
                try {
                    while (($row=fgetcsv($handle,0,',','"','\\')) !== false) {
                        if (count($row)===1 && trim((string)$row[0])==='') continue;
                        if (++$count>20000) throw new RuntimeException('Import stopped: maximum 20,000 rows per file.');
                        if (count($row)!==count($expectedHeaders)) {$skipped++;continue;}
                        $v=array_combine($expectedHeaders,array_map(static fn($x)=>trim((string)$x),$row));
                        if (!$v || $v['company_name']==='' || $v['industry']==='' || !preg_match('/^[A-Z]{2}$/',strtoupper($v['country_code']))) {$skipped++;continue;}
                        $website=preg_match('~^https://~i',$v['website_url'])?$v['website_url']:'https://'.$v['website_url'];
                        $siteParts=parse_url($website);$sourceParts=parse_url($v['source_url']);
                        if (!is_array($siteParts)||empty($siteParts['host'])||($siteParts['scheme']??'')!=='https'||!is_array($sourceParts)||empty($sourceParts['host'])||($sourceParts['scheme']??'')!=='https') {$skipped++;continue;}
                        $domain=preg_replace('/^www\./i','',strtolower((string)$siteParts['host']));
                        $email=$v['business_email']!==''?strtolower($v['business_email']):null;
                        if ($email!==null&&!filter_var($email,FILTER_VALIDATE_EMAIL)) {$skipped++;continue;}
                        $phone=$v['business_phone']!==''?$v['business_phone']:null;
                        $scope=$v['contact_scope']!==''?$v['contact_scope']:'none';
                        if (($email||$phone)&&!in_array($scope,['generic_business','role_based'],true)) {$skipped++;continue;}
                        if (!in_array($scope,['none','generic_business','role_based'],true)) {$skipped++;continue;}
                        $sourceType=in_array($v['source_type'],['company_website','public_directory','first_party','licensed_source','other'],true)?$v['source_type']:'other';
                        $verify=in_array($v['verification_status'],['unverified','format_checked','human_verified'],true)?$v['verification_status']:'unverified';
                        $basis=in_array($v['data_basis'],['public_business_source','first_party_opt_in','licensed_source'],true)?$v['data_basis']:'';
                        if ($basis===''||$v['researched_on']===''||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$v['researched_on'])) {$skipped++;continue;}
                        if ($v['linkedin_url']!==''&&(!filter_var($v['linkedin_url'],FILTER_VALIDATE_URL)||!str_starts_with($v['linkedin_url'],'https://'))) {$skipped++;continue;}
                        $dnc=in_array(strtolower($v['do_not_contact']),['1','yes','true','y'],true)?1:0;
                        $active=in_array(strtolower($v['is_active']),['0','no','false','n'],true)?0:1;
                        $params=[$v['company_name'],$website,$domain,strtoupper($v['country_code']),$v['region'],$v['industry'],$v['employee_range'],$v['description'],$v['keywords'],$email,$phone,$v['linkedin_url']?:null,$v['source_url'],$sourceType,$v['researched_on'],$verify,$basis,$scope,$dnc,$active];
                        $find=$db->prepare('SELECT id FROM prospect_companies WHERE website_domain=? LIMIT 1');$find->execute([$domain]);$existing=$find->fetchColumn();
                        if ($existing) {$params[]=(int)$existing;$db->prepare('UPDATE prospect_companies SET company_name=?,website_url=?,website_domain=?,country_code=?,region=?,industry=?,employee_range=?,description=?,keywords=?,business_email=?,business_phone=?,linkedin_url=?,source_url=?,source_type=?,researched_on=?,verification_status=?,data_basis=?,contact_scope=?,do_not_contact=?,is_active=? WHERE id=?')->execute($params);$updated++;}
                        else {$db->prepare('INSERT INTO prospect_companies (company_name,website_url,website_domain,country_code,region,industry,employee_range,description,keywords,business_email,business_phone,linkedin_url,source_url,source_type,researched_on,verification_status,data_basis,contact_scope,do_not_contact,is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute($params);$created++;}
                    }
                    $db->commit();lf_audit('prospects.csv_import',(int)$admin['id'],'prospect_companies',null,"Created {$created}; updated {$updated}; skipped {$skipped}");
                    $success="Import complete: {$created} added, {$updated} updated, {$skipped} skipped.";
                } catch(Throwable $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    error_log('Lead Finder import failed: '.$e->getMessage());
                    $errors[] = $e instanceof RuntimeException ? $e->getMessage() : 'Import failed. Check the CSV format and database permissions, then try again.';
                }
            }
            fclose($handle);
        }
    }
}
if ($admin) {
    $prospectCount=(int)$db->query('SELECT COUNT(*) FROM prospect_companies WHERE is_active=1 AND do_not_contact=0')->fetchColumn();
    $requestCount=(int)$db->query('SELECT COUNT(*) FROM lead_requests')->fetchColumn();
    $recent=$db->query('SELECT id,full_name_enc,company_name_enc,business_email_enc,phone_enc,submitted_website,target_country,target_industry,match_count,created_at FROM lead_requests ORDER BY id DESC LIMIT 30')->fetchAll();
}
$csrf=lf_csrf_token();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Lead Finder Admin | Unimark Techsol</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f7fb;color:#17263b;font:14px/1.55 Arial,sans-serif}.wrap{width:min(100% - 32px,1100px);margin:auto}.head{background:#07152b;color:white;padding:19px 0}.head .wrap{display:flex;justify-content:space-between;align-items:center;gap:12px}.head a{color:#bfe9f5;text-decoration:none}.card{background:#fff;border:1px solid #e2ebf2;border-radius:13px;padding:22px;margin:22px 0;box-shadow:0 8px 25px rgba(10,35,60,.04)}h1{font-size:24px;margin:0}h2{font-size:18px;margin:0 0 12px}label{display:block;font-weight:700;font-size:12px;margin:10px 0 5px}input[type=email],input[type=password],input[type=file]{width:100%;padding:11px;border:1px solid #dbe6ee;border-radius:8px}button{padding:12px 17px;border:0;border-radius:8px;background:#078fbe;color:white;font-weight:700;cursor:pointer;margin-top:12px}.muted{color:#718398;font-size:12px}.alert{padding:12px;border-radius:8px;margin:15px 0;font-size:12px}.bad{background:#fff0ef;color:#9b302b}.good{background:#e9f8f0;color:#176c46}.stats{display:flex;gap:12px;flex-wrap:wrap}.stat{background:#f1f8fc;border:1px solid #dfedf5;padding:13px 17px;border-radius:10px;min-width:150px}.stat b{display:block;font-size:23px}.table-wrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:750px;font-size:12px}th,td{text-align:left;padding:9px 10px;border-bottom:1px solid #e7eef4;vertical-align:top}th{background:#f4f8fb}a{color:#087fae}
</style></head><body><header class="head"><div class="wrap"><h1>Unimark Lead Finder · Admin</h1><?php if($admin): ?><form method="post" style="margin:0"><input type="hidden" name="csrf_token" value="<?=lf_e($csrf)?>"><input type="hidden" name="action" value="logout"><button type="submit" style="margin:0">Sign out</button></form><?php endif; ?></div></header>
<main class="wrap"><?php foreach($errors as $error): ?><div class="alert bad"><?=lf_e($error)?></div><?php endforeach; ?><?php if($success): ?><div class="alert good"><?=lf_e($success)?></div><?php endif; ?>
<?php if(!$admin): ?><section class="card" style="max-width:430px;margin:50px auto"><h2>Admin sign in</h2><p class="muted">Only authorised Unimark data administrators can access the prospect library.</p>
<form method="post"><input type="hidden" name="csrf_token" value="<?=lf_e($csrf)?>"><input type="hidden" name="action" value="login"><label for="email">Admin email</label><input id="email" name="email" type="email" autocomplete="username" required><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required><button type="submit">Sign in securely</button></form></section>
<?php else: ?>
<section class="card"><div class="stats"><div class="stat"><b><?=$prospectCount?></b><span class="muted">Active prospect companies</span></div><div class="stat"><b><?=$requestCount?></b><span class="muted">Website analysis requests</span></div></div></section>
<section class="card"><h2>Import the prospect library</h2><p class="muted">Upload a CSV saved from the Unimark Excel template. A company row needs a source URL, research date and data basis. Generic company or role-based business contacts only.</p>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=lf_e($csrf)?>"><input type="hidden" name="action" value="import"><label for="csv">Prospect CSV (maximum 5 MB)</label><input id="csv" name="csv" type="file" accept=".csv,text/csv" required><button type="submit">Validate & import records</button></form>
<p class="muted">Download: <a href="../Unimark_Lead_Finder_Prospect_Import_Template.xlsx">Excel workbook template</a> · <a href="../sample-company-leads.csv">CSV header template</a>. Fill the workbook, then export the Company Leads sheet as CSV UTF-8 before upload.</p></section>
<section class="card"><h2>Recent customer requests</h2><p class="muted">Personal details are decrypted only for signed-in admins. Visitor contact fields are encrypted in the database and scheduled for deletion after the configured retention period.</p>
<div class="table-wrap"><table><thead><tr><th>Received</th><th>Name / Company</th><th>Contact</th><th>Website</th><th>Target</th><th>Matches</th></tr></thead><tbody>
<?php foreach($recent as $r): ?><tr><td><?=lf_e($r['created_at'])?></td><td><?=lf_e(lf_decrypt((string)$r['full_name_enc']))?><br><?=lf_e(lf_decrypt((string)$r['company_name_enc']))?></td><td><?=lf_e(lf_decrypt((string)$r['business_email_enc']))?><br><?=lf_e(lf_decrypt((string)$r['phone_enc']))?></td><td><a href="<?=lf_e($r['submitted_website'])?>" target="_blank" rel="noopener noreferrer"><?=lf_e($r['submitted_website'])?></a></td><td><?=lf_e($r['target_country'])?> · <?=lf_e($r['target_industry'])?></td><td><?=(int)$r['match_count']?></td></tr><?php endforeach; ?>
<?php if(!$recent): ?><tr><td colspan="6">No requests have been received yet.</td></tr><?php endif; ?></tbody></table></div></section>
<?php endif; ?></main></body></html>
