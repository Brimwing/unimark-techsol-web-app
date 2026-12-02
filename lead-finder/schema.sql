-- Unimark Techsol Internal Lead Finder
-- MySQL 5.7+ / MariaDB 10.3+. No external API tables or integrations.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS admin_users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(30) NOT NULL DEFAULT 'admin',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prospect_companies (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_name VARCHAR(190) NOT NULL,
  website_url VARCHAR(500) NOT NULL,
  website_domain VARCHAR(190) NOT NULL,
  country_code CHAR(2) NOT NULL,
  region VARCHAR(120) NULL,
  industry VARCHAR(120) NOT NULL,
  employee_range VARCHAR(60) NULL,
  description TEXT NULL,
  keywords TEXT NULL,
  business_email VARCHAR(190) NULL,
  business_phone VARCHAR(60) NULL,
  linkedin_url VARCHAR(500) NULL,
  source_url VARCHAR(500) NOT NULL,
  source_type VARCHAR(40) NOT NULL,
  researched_on DATE NOT NULL,
  verification_status VARCHAR(30) NOT NULL DEFAULT 'unverified',
  data_basis VARCHAR(50) NOT NULL,
  contact_scope VARCHAR(30) NOT NULL DEFAULT 'none',
  do_not_contact TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_prospect_domain (website_domain),
  KEY idx_prospect_country_industry (country_code, industry, is_active),
  KEY idx_prospect_status (is_active, do_not_contact)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lead_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name_enc MEDIUMBLOB NOT NULL,
  company_name_enc MEDIUMBLOB NOT NULL,
  business_email_enc MEDIUMBLOB NOT NULL,
  phone_enc MEDIUMBLOB NOT NULL,
  submitted_website VARCHAR(500) NOT NULL,
  website_domain VARCHAR(190) NOT NULL,
  target_country VARCHAR(3) NOT NULL,
  target_industry VARCHAR(120) NOT NULL,
  ideal_customer_profile VARCHAR(500) NULL,
  detected_business_type VARCHAR(120) NULL,
  detected_industries VARCHAR(500) NULL,
  ip_hash CHAR(64) NOT NULL,
  consent_accepted TINYINT(1) NOT NULL DEFAULT 1,
  consent_version VARCHAR(30) NOT NULL DEFAULT '2026-12-02',
  match_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  delete_after DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_request_ip_date (ip_hash, created_at),
  KEY idx_request_expiry (delete_after)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lead_request_matches (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id BIGINT UNSIGNED NOT NULL,
  prospect_company_id BIGINT UNSIGNED NOT NULL,
  match_score TINYINT UNSIGNED NOT NULL,
  match_reason VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_request_prospect (request_id, prospect_company_id),
  KEY idx_match_request (request_id, match_score),
  CONSTRAINT fk_match_request FOREIGN KEY (request_id)
    REFERENCES lead_requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_match_prospect FOREIGN KEY (prospect_company_id)
    REFERENCES prospect_companies(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lead_request_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip_hash CHAR(64) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_attempt_ip_date (ip_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip_hash CHAR(64) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_admin_attempt_ip_date (ip_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_user_id BIGINT UNSIGNED NULL,
  event_type VARCHAR(80) NOT NULL,
  target_type VARCHAR(80) NULL,
  target_id BIGINT UNSIGNED NULL,
  detail VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_date (created_at),
  KEY idx_audit_admin (admin_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
