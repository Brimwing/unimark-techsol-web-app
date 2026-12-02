<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/SiteAnalyzer.php';
require_once __DIR__ . '/lib/Matcher.php';

$errors = [];
$analysis = null;
$results = [];
$requestId = null;
$values = ['full_name'=>'','company_name'=>'','business_email'=>'','phone'=>'','website'=>'','target_country'=>'IN','target_industry'=>'Any industry','ideal_customer_profile'=>'','lead_count'=>'5'];
$countries = ['IN'=>'India','US'=>'United States','GB'=>'United Kingdom','CA'=>'Canada','AU'=>'Australia','AE'=>'United Arab Emirates','SG'=>'Singapore','DE'=>'Germany','FR'=>'France','NL'=>'Netherlands','ALL'=>'Any country'];
$industries = ['Any industry','SaaS & Software','IT & Technology Services','Manufacturing','Financial Services & FinTech','Healthcare & HealthTech','Retail & E-commerce','Logistics & Supply Chain','Education & EdTech','Professional & Marketing Services','Construction & Real Estate','Energy & CleanTech'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $key => $default) $values[$key] = trim((string)($_POST[$key] ?? $default));
    if (!lf_verify_csrf($_POST['csrf_token'] ?? null)) $errors[] = 'Your form session expired. Refresh the page and try again.';
    if (!empty($_POST['website_confirm'] ?? '')) $errors[] = 'The request could not be accepted.';
    $startedAt = (int)($_POST['form_started_at'] ?? 0);
    if ($startedAt <= 0 || time() - $startedAt < 3) $errors[] = 'Please take a moment to complete the form and try again.';
    if ($values['full_name'] === '' || strlen($values['full_name']) > 120) $errors[] = 'Enter your name (up to 120 characters).';
    if ($values['company_name'] === '' || strlen($values['company_name']) > 160) $errors[] = 'Enter your company name.';
    if (!filter_var($values['business_email'], FILTER_VALIDATE_EMAIL) || strlen($values['business_email']) > 190) $errors[] = 'Enter a valid business email address.';
    if (strlen(preg_replace('/\D+/', '', $values['phone']) ?? '') < 7 || strlen($values['phone']) > 40) $errors[] = 'Enter a valid business phone number.';
    if (strlen($values['website']) > 500) $errors[] = 'Website URL is too long.';
    if (!isset($countries[$values['target_country']])) $errors[] = 'Choose a valid target country.';
    if (!in_array($values['target_industry'], $industries, true)) $errors[] = 'Choose a valid target industry.';
    if (strlen($values['ideal_customer_profile']) > 500) $errors[] = 'Your ideal-customer description must be 500 characters or fewer.';
    if (!in_array($values['lead_count'], ['5','10'], true)) $errors[] = 'Choose 5 or 10 results.';
    if (empty($_POST['consent'])) $errors[] = 'Please confirm that Unimark Techsol may use your details to respond to this lead research request.';

    if (!$errors) {
        try {
            $db = lf_db();
            $ipHash = lf_ip_hash();
            $limit = max(1, (int)($config['daily_request_limit'] ?? 3));
            $rate = $db->prepare('SELECT COUNT(*) FROM lead_request_attempts WHERE ip_hash=? AND attempted_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)');
            $rate->execute([$ipHash]);
            if ((int)$rate->fetchColumn() >= $limit) throw new RuntimeException('You have reached the daily request limit from this connection. Please contact our team for help.');
            $db->prepare('INSERT INTO lead_request_attempts (ip_hash) VALUES (?)')->execute([$ipHash]);

            $analysis = (new SiteAnalyzer())->analyze($values['website']);
            $maxResults = min(10, max(1, (int)($config['public_result_limit'] ?? 10)));
            $requestedCount = min($maxResults, (int)$values['lead_count']);
            $results = (new Matcher())->find($db, $analysis, $values['target_country'], $values['target_industry'], $values['ideal_customer_profile'], $requestedCount);

            $retentionDays = max(7, min(365, (int)($config['request_retention_days'] ?? 90)));
            $deleteAfter = gmdate('Y-m-d H:i:s', time() + ($retentionDays * 86400));
            $insert = $db->prepare('INSERT INTO lead_requests
                (full_name_enc,company_name_enc,business_email_enc,phone_enc,submitted_website,website_domain,target_country,target_industry,ideal_customer_profile,detected_business_type,detected_industries,ip_hash,consent_accepted,consent_version,match_count,delete_after)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1,?,?,?)');
            $insert->execute([
                lf_encrypt($values['full_name']), lf_encrypt($values['company_name']),
                lf_encrypt(strtolower($values['business_email'])), lf_encrypt($values['phone']),
                $analysis['url'], $analysis['domain'], $values['target_country'], $values['target_industry'],
                $values['ideal_customer_profile'], $analysis['business_type'], implode(', ', $analysis['industries']),
                $ipHash, '2026-12-02', count($results), $deleteAfter
            ]);
            $requestId = (int)$db->lastInsertId();
            if ($results) {
                $saveMatch = $db->prepare('INSERT INTO lead_request_matches (request_id,prospect_company_id,match_score,match_reason) VALUES (?,?,?,?)');
                foreach ($results as $row) $saveMatch->execute([$requestId, (int)$row['id'], (int)$row['match_score'], (string)$row['match_reason']]);
            }
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Lead Finder request failed: ' . $e->getMessage());
            $errors[] = 'We could not complete the request at the moment. Your contact details have not been sent to any external AI or lead provider. Please try again later or contact our team.';
        }
    }
}
$csrf = lf_csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#07152b">
<title>Internal Lead Finder | Unimark Techsol</title>
<style>
:root{--navy:#07152b;--ink:#12243b;--muted:#63758a;--blue:#079bd2;--line:#e3edf5;--pale:#f3f8fc}
*{box-sizing:border-box}body{margin:0;background:#f5f9fc;color:var(--ink);font:15px/1.65 Inter,Arial,sans-serif}
.wrap{width:min(100% - 34px,1080px);margin:auto}.top{background:#fff;border-bottom:1px solid var(--line)}
.top-in{height:70px;display:flex;align-items:center;justify-content:space-between;gap:14px}
.brand{font-weight:800;font-size:19px;letter-spacing:-.7px;color:var(--navy);text-decoration:none}.brand small{display:block;font-size:10px;font-weight:500;color:var(--muted);letter-spacing:0}
.back{color:#087fae;text-decoration:none;font-size:12px;font-weight:700}
.hero{padding:52px 0 32px;background:linear-gradient(140deg,#07152b,#0d3655);color:white}
.eyebrow{color:#6bd9ef;font-size:11px;font-weight:800;letter-spacing:1.8px;text-transform:uppercase}
h1,h2,h3{font-family:Arial,sans-serif;letter-spacing:-.8px;line-height:1.15}
h1{font-size:clamp(34px,5vw,52px);margin:12px 0}.hero p{color:#c6d7e7;max-width:680px;margin:0;font-size:15px}
.badges{display:flex;flex-wrap:wrap;gap:8px;margin-top:20px}.badge{font-size:11px;color:#d9edf7;border:1px solid #31516b;border-radius:99px;padding:6px 10px}
.main{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(250px,.85fr);gap:22px;padding:28px 0 65px;align-items:start}
.card{background:white;border:1px solid var(--line);border-radius:16px;padding:24px;box-shadow:0 12px 36px rgba(10,36,60,.05)}
.card h2{font-size:23px;margin:0 0 6px}.sub{color:var(--muted);font-size:13px;margin:0 0 22px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.field{display:flex;flex-direction:column;gap:6px}.field.full{grid-column:1/-1}
label{font-size:12px;font-weight:700;color:#344a61}
input,select,textarea{width:100%;border:1px solid #dce7ef;background:#fff;border-radius:8px;padding:12px 13px;color:var(--ink);font:14px Inter,Arial,sans-serif;outline:none}
input:focus,select:focus,textarea:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(7,155,210,.1)}textarea{resize:vertical;min-height:76px}
.hint{font-size:10px;color:#8b99a8}.consent{display:flex;align-items:flex-start;gap:9px;font-size:11px;color:#63758a;margin:17px 0}
.consent input{width:16px;height:16px;margin-top:2px;flex:none}
.btn{width:100%;border:0;border-radius:9px;background:var(--blue);color:white;font-weight:800;padding:14px 17px;font-size:14px;cursor:pointer;box-shadow:0 8px 20px rgba(7,155,210,.2)}
.btn:hover{background:#087fac}.side{background:#edf7fb;border:1px solid #d9edf5;border-radius:14px;padding:20px}
.side h3{font-size:18px;margin:0 0 15px}.step{display:flex;gap:11px;margin:15px 0}
.num{width:27px;height:27px;flex:none;border-radius:50%;background:#d7f2fa;color:#078fbe;font-size:12px;font-weight:800;display:grid;place-items:center}
.step b{font-size:12px;display:block}.step span{font-size:11px;color:var(--muted);display:block}
.note{font-size:11px;color:#65798e;border-top:1px solid #dbeaf1;padding-top:14px;margin-top:15px}
.alert{padding:13px 15px;border-radius:9px;margin:0 0 18px;font-size:12px}.alert.error{background:#fff0ef;color:#9a2f2a;border:1px solid #f5d0cd}.alert.ok{background:#eaf9f1;color:#176b46;border:1px solid #cbeedb}
.results{margin:0 0 24px}.results h2{font-size:23px;margin:0 0 6px}.result-card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:16px;margin-top:11px}
.result-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}.result-card h3{font-size:16px;margin:0 0 4px}.score{background:#e9f8fc;color:#067da7;border-radius:99px;padding:5px 9px;font-size:11px;font-weight:800;white-space:nowrap}
.meta{font-size:11px;color:#75869a}.why{font-size:11px;color:#087fae;margin-top:7px}.contacts{display:flex;flex-wrap:wrap;gap:12px;margin-top:10px;font-size:11px}.contacts a{color:#087fae;font-weight:700;text-decoration:none;overflow-wrap:anywhere}
footer{border-top:1px solid var(--line);background:#fff;padding:22px 0;color:#8190a1;font-size:10px}.hp{position:absolute!important;left:-10000px!important;top:auto!important;width:1px!important;height:1px!important;overflow:hidden!important}
@media(max-width:800px){.main{grid-template-columns:1fr}.side{order:2}}
@media(max-width:560px){.hero{padding:38px 0 28px}.main{padding:18px 0 45px}.card{padding:18px}.grid{grid-template-columns:1fr}.field.full{grid-column:auto}.top-in{height:64px}.brand{font-size:17px}}
</style></head><body>
<header class="top"><div class="wrap top-in"><a class="brand" href="../">Unimark Techsol<small>Universal Marketing Technical Solutions</small></a><a class="back" href="../">← Main website</a></div></header>
<section class="hero"><div class="wrap"><span class="eyebrow">Internal prospect matching</span><h1>Find companies that fit your offer.</h1><p>Share your business website and ideal customer profile. Our on-site analyser reads your public homepage and matches it against Unimark Techsol’s privately managed prospect library.</p><div class="badges"><span class="badge">No AI API</span><span class="badge">No paid data APIs</span><span class="badge">Explainable matching</span><span class="badge">Business contacts only</span></div></div></section>
<main class="wrap main"><div>
<?php if ($errors): ?><div class="alert error"><?php foreach ($errors as $error): ?><div><?=lf_e($error)?></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($analysis && !$errors): ?>
<section class="results"><div class="alert ok">Website analysed successfully. Your request has been recorded securely.</div>
<h2>Prospect matches</h2><p class="sub">We reviewed <strong><?=lf_e($analysis['title'])?></strong> and matched it with the local prospect library. The score is an internal relevance estimate, not a guarantee of a sale or response.</p>
<?php if (!$results): ?><div class="result-card"><h3>No matching records in the library yet</h3><p class="meta">Your homepage was analysed, but the internal prospect database has no suitable records for these criteria yet. Unimark must add researched company records before the finder can return real prospects. We do not invent companies or contact details.</p></div>
<?php else: foreach ($results as $row): ?><article class="result-card">
<div class="result-head"><div><h3><?=lf_e($row['company_name'])?></h3><div class="meta"><?=lf_e($row['industry'])?><?=!empty($row['region'])?' · '.lf_e($row['region']):''?> · <?=lf_e($row['country_code'])?></div></div><span class="score"><?= (int)$row['match_score'] ?>% fit</span></div>
<?php if (!empty($row['description'])): ?><p class="meta"><?=lf_e(function_exists('mb_substr') ? mb_substr((string)$row['description'],0,240) : substr((string)$row['description'],0,240))?></p><?php endif; ?>
<div class="why"><?=lf_e($row['match_reason'])?></div><div class="contacts">
<a href="<?=lf_e($row['website_url'])?>" target="_blank" rel="noopener noreferrer">Website ↗</a>
<?php if (!empty($row['business_email'])): ?><a href="mailto:<?=lf_e($row['business_email'])?>"><?=lf_e($row['business_email'])?></a><?php endif; ?>
<?php if (!empty($row['business_phone'])): ?><a href="tel:<?=lf_e(preg_replace('/[^0-9+]/','',(string)$row['business_phone']))?>"><?=lf_e($row['business_phone'])?></a><?php endif; ?>
<?php if (!empty($row['linkedin_url'])): ?><a href="<?=lf_e($row['linkedin_url'])?>" target="_blank" rel="noopener noreferrer">LinkedIn ↗</a><?php endif; ?>
</div><div class="meta" style="margin-top:9px">Contact status: <?=lf_e(str_replace('_',' ',(string)$row['verification_status']))?></div></article><?php endforeach; endif; ?>
<p class="hint" style="margin-top:14px">Request reference: #<?= (int)$requestId ?> · Results use only company records uploaded and maintained by Unimark.</p></section><?php endif; ?>

<section class="card"><h2>Get your prospect matches</h2><p class="sub">Start with your website. Tell us who you want to reach and where.</p>
<form method="post" action="" autocomplete="on">
<input type="hidden" name="csrf_token" value="<?=lf_e($csrf)?>"><input type="hidden" name="form_started_at" value="<?=time()?>">
<div class="hp"><label>Leave this field empty<input name="website_confirm" tabindex="-1" autocomplete="off"></label></div>
<div class="grid">
<div class="field full"><label for="website">Your company website *</label><input id="website" name="website" type="url" placeholder="https://yourcompany.com" value="<?=lf_e($values['website'])?>" required><span class="hint">We read only the public homepage over HTTPS. We do not crawl private pages or log in.</span></div>
<div class="field"><label for="full_name">Your name *</label><input id="full_name" name="full_name" maxlength="120" value="<?=lf_e($values['full_name'])?>" required></div>
<div class="field"><label for="company_name">Company name *</label><input id="company_name" name="company_name" maxlength="160" value="<?=lf_e($values['company_name'])?>" required></div>
<div class="field"><label for="business_email">Business email *</label><input id="business_email" name="business_email" type="email" maxlength="190" value="<?=lf_e($values['business_email'])?>" required></div>
<div class="field"><label for="phone">Business phone *</label><input id="phone" name="phone" type="tel" maxlength="40" value="<?=lf_e($values['phone'])?>" required></div>
<div class="field"><label for="target_country">Where are your customers? *</label><select id="target_country" name="target_country"><?php foreach($countries as $code=>$name): ?><option value="<?=lf_e($code)?>" <?=$values['target_country']===$code?'selected':''?>><?=lf_e($name)?></option><?php endforeach; ?></select></div>
<div class="field"><label for="target_industry">Target industry</label><select id="target_industry" name="target_industry"><?php foreach($industries as $name): ?><option value="<?=lf_e($name)?>" <?=$values['target_industry']===$name?'selected':''?>><?=lf_e($name)?></option><?php endforeach; ?></select></div>
<div class="field full"><label for="ideal_customer_profile">Describe your ideal customer</label><textarea id="ideal_customer_profile" name="ideal_customer_profile" maxlength="500" placeholder="Example: manufacturers with 50–500 employees looking for inventory or ERP software."><?=lf_e($values['ideal_customer_profile'])?></textarea><span class="hint">This helps the local matching rules rank companies more accurately.</span></div>
<div class="field"><label for="lead_count">Number of matches to show</label><select id="lead_count" name="lead_count"><option value="5" <?=$values['lead_count']==='5'?'selected':''?>>5 matches</option><option value="10" <?=$values['lead_count']==='10'?'selected':''?>>10 matches</option></select></div>
</div>
<label class="consent"><input type="checkbox" name="consent" value="1" required><span>I confirm I am authorised to submit this public company website for analysis and agree that Unimark Techsol may use the contact details above to respond to this specific request. I have read the <a href="../privacy-policy.html" target="_blank" rel="noopener">Privacy Policy</a>.</span></label>
<button class="btn" type="submit">Analyse my website & find prospects →</button>
<p class="hint" style="margin:11px 0 0">No third-party AI, enrichment or lead APIs are called. Your contact details are encrypted before database storage and are not included in the matching engine.</p>
</form></section></div>
<aside class="side"><h3>What happens next?</h3>
<div class="step"><span class="num">1</span><div><b>Read your public homepage</b><span>Extract the title, description, headings and business keywords.</span></div></div>
<div class="step"><span class="num">2</span><div><b>Build a simple business profile</b><span>Internal keyword rules suggest the business category.</span></div></div>
<div class="step"><span class="num">3</span><div><b>Match local prospect records</b><span>Compare the target country, industry and profile against Unimark’s imported company dataset.</span></div></div>
<div class="step"><span class="num">4</span><div><b>Show relevant companies</b><span>See business-level contact channels only when they exist in the approved dataset.</span></div></div>
<p class="note"><strong>Important:</strong> This is an internal rules-based MVP, not an AI model or live web-wide search engine. Results depend on the quality and coverage of the prospect database uploaded by Unimark.</p>
<p class="note">Visitor request details are encrypted at rest, rate-limited, and scheduled for deletion after <?= (int)($config['request_retention_days'] ?? 90) ?> days.</p></aside></main>
<footer><div class="wrap">© 2026 Unimark Techsol · Internal Lead Finder · <a href="../privacy-policy.html">Privacy</a> · <a href="../terms.html">Terms</a></div></footer>
</body></html>
