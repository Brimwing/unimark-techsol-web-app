# Unimark Techsol - Internal Lead Finder (PHP MVP)

This is a standalone PHP module in its own feature branch. It is deliberately separate from the currently published static website. Review and merge this module only when ready.

## What it does

1. A visitor submits their company website, name, business email, phone, target country, target industry and optional ideal-customer description.
2. The server reads the visitor's public HTTPS homepage only. It extracts the title, description, headings and limited page text.
3. Local keyword rules create a simple business profile. This is deterministic analysis, not an AI model.
4. A local matching engine compares the website profile and requested target criteria with company records already uploaded to Unimark's MySQL database.
5. It returns up to five or ten matches from that local database, including explainable fit reasons and business-level contact details where available.

### No third-party APIs

There are no AI, lead-enrichment, search-engine, email-validation or data-provider API integrations. The only outbound HTTP request is a bounded HTTPS GET to the website that the visitor explicitly submits. The module does not search Google, crawl the public web for lead lists, or call a remote AI service.

**Important:** A website URL alone cannot reveal a complete list of that business's potential customers. This MVP matches only against companies Unimark has researched and imported into its own database. If the prospect library is empty or contains no suitable companies, the tool reports zero matches instead of inventing company names, emails or phone numbers.

## Runtime requirements

- PHP 8.1 or newer.
- MySQL 5.7+ or MariaDB 10.3+.
- PHP extensions: PDO MySQL, cURL, DOM/libxml and Sodium.
- HTTPS on the PHP host.
- Apache with .htaccess support, or equivalent server access rules.
- Outbound HTTPS access from the host to the submitted public website.

This is a PHP application. **GitHub Pages cannot execute it.** Install the folder on a PHP hosting account, such as a PHP shared host, under a folder named lead-finder.

## Installation

1. Create a MySQL database and a restricted database user. Give that user permissions only on this app's database.
2. Import schema.sql with phpMyAdmin or the hosting database tool.
3. Copy config/config.example.php to config/config.php.
4. Add the database DSN, username and password.
5. Generate two different 32-byte keys:
   ~~~bash
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ~~~
   Put one 64-character value in app_secret and a different value in encryption_key.
6. Keep config/config.php private. The config directory and app .htaccess deny direct web access. Do not commit the real config file.
7. Set base_path to the installed public path, usually /lead-finder.
8. Create the first admin account over SSH/CLI:
   ~~~bash
   php lead-finder/bin/create-admin.php
   ~~~
   If the host has no SSH/CLI, create the account manually with PHP password_hash() and an INSERT into admin_users. Do not create a public admin-registration page.
9. Open https://your-domain.example/lead-finder/ and sign in at /lead-finder/admin/.
10. Prepare company records in the separately supplied Excel workbook template, save/export the Company Leads sheet as CSV UTF-8, and import the CSV in the admin panel. The PHP importer intentionally accepts CSV only; it has no XLSX parser dependency.
11. Schedule the CLI retention job daily:
   ~~~bash
   php /absolute/path/to/lead-finder/bin/purge-expired.php
   ~~~

## Prospect Excel / CSV import format

The importer accepts UTF-8 CSV with these exact columns in this exact order. The attached workbook contains dropdowns and an instructions sheet, but it must be exported to CSV UTF-8 before upload:

| Column | Required | Meaning |
|---|---:|---|
| company_name | Yes | Legal or trading company name |
| website_url | Yes | Public company website, HTTPS |
| country_code | Yes | ISO 3166-1 alpha-2, e.g. IN, US, GB |
| region | No | State, province, city or business region |
| industry | Yes | Use the industry labels in the Excel template |
| employee_range | No | E.g. 1-10, 11-50, 51-200, 201-500, 500+ |
| description | No | Short factual company description |
| keywords | No | Semicolon-separated terms |
| business_email | No | Generic corporate or role-based business address only |
| business_phone | No | Published company switchboard/business number only |
| linkedin_url | No | Public company page, not personal profile |
| source_url | Yes | Where the company/contact information was researched |
| source_type | Yes | company_website, public_directory, first_party, licensed_source, other |
| researched_on | Yes | YYYY-MM-DD |
| verification_status | Yes | unverified, format_checked, human_verified |
| data_basis | Yes | public_business_source, first_party_opt_in, licensed_source |
| contact_scope | Yes | none, generic_business, role_based |
| do_not_contact | Yes | 1/0; suppressed records never appear in results |
| is_active | Yes | 1/0 |

The importer skips invalid rows, updates existing records by company website domain, and reports added, updated and skipped totals. A source URL and research date are mandatory for provenance. Do not upload personal mobile numbers, private email accounts, sensitive data, personal-profile scraping, or records you do not have the right to use. Only company-level published or otherwise lawfully sourced business contact channels are supported by this MVP.

## Security controls implemented

- Prepared PDO statements for database access.
- HTTPS-only website analysis on standard port 443.
- DNS resolution checks and cURL IP pinning to mitigate SSRF and DNS rebinding.
- Redirects are not followed; non-HTML responses and oversized pages are rejected.
- Maximum homepage response size 1.2 MB and a short request timeout.
- Visitor CSRF token, hidden honeypot and minimum form-completion time.
- Daily rate limit using an HMAC hash of the visitor IP; the raw IP is not stored.
- Visitor name, company, business email and phone are encrypted with libsodium SecretBox before database storage.
- Database credentials and encryption keys are not committed.
- Secure session flags, output escaping, security headers and password_hash/password_verify for admins.
- Admin-only CSV import and audit events.
- Do-not-contact suppression, source provenance and verification-status fields.
- Visitor request records are configured to expire after 90 days by default; schedule the CLI purge job.

## Known MVP limits and production checks

- Only the homepage is analysed. The module does not crawl the whole website, log in, download files or execute JavaScript.
- Industry detection and match scores are transparent keyword heuristics, not AI; they should be tuned with representative test cases.
- Results depend entirely on the size and quality of the internally maintained prospect dataset.
- The public result cap and IP rate limit reduce bulk harvesting risk but do not replace abuse monitoring or human review.
- Verification status is the importing team's own label. The software does not independently verify email deliverability or phone ownership.
- Review the privacy notice, source rights and legal basis for each market before using prospect data commercially. Depending on facts, relevant rules may include EU/UK GDPR, PECR, CASL, CAN-SPAM, applicable US state privacy laws, Australian privacy/spam rules and Indian data-protection requirements.
- Before production, perform a security review, test on the target host, confirm extension and server rules, configure database backups, rotate secrets safely and set up monitoring.
- This is a code hand-off on a feature branch. It does not change the live main website or deploy PHP to GitHub Pages.
