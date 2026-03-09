-- ============================================================
-- Lead Management System — v1 → v2 Schema Upgrade
-- ============================================================
-- This script upgrades an existing v1 database to the v2 schema.
-- It preserves existing users and API keys while rebuilding all
-- tables with INT UNSIGNED primary keys and the new normalized
-- lookup tables.
--
-- Prerequisites:
--   • Existing v1 database (lead_management).
--   • No critical lead data (leads table will be recreated).
--
-- Usage:
--   mysql -h 127.0.0.1 -u root < database/upgrade_v1_to_v2.sql
-- ============================================================

USE lead_management;

SET FOREIGN_KEY_CHECKS = 0;
SET @OLD_SQL_MODE = @@SQL_MODE;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';

-- ============================================================
-- 1. Backup existing data into temporary tables
-- ============================================================
DROP TEMPORARY TABLE IF EXISTS _bak_users;
DROP TEMPORARY TABLE IF EXISTS _bak_api_keys;

CREATE TEMPORARY TABLE _bak_users AS
    SELECT id, username, email, password, role, created_at, updated_at
    FROM users;

CREATE TEMPORARY TABLE _bak_api_keys AS
    SELECT id, user_id, api_key, description, is_active, created_at
    FROM api_keys;

-- ============================================================
-- 2. Drop ALL existing v1 tables (reverse dependency order)
-- ============================================================
DROP TABLE IF EXISTS api_keys;
DROP TABLE IF EXISTS lead_activities;
DROP TABLE IF EXISTS leads;
DROP TABLE IF EXISTS users;

-- Also drop any partially-created v2 tables from a failed run
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS files;
DROP TABLE IF EXISTS communications;
DROP TABLE IF EXISTS campaign_leads;
DROP TABLE IF EXISTS campaigns;
DROP TABLE IF EXISTS tasks;
DROP TABLE IF EXISTS activities;
DROP TABLE IF EXISTS lead_notes;
DROP TABLE IF EXISTS lead_statuses;
DROP TABLE IF EXISTS lead_sources;

-- ============================================================
-- 3. Create all v2 tables (INT UNSIGNED throughout)
-- ============================================================

-- 3a. users
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    first_name VARCHAR(50) NOT NULL DEFAULT '',
    last_name VARCHAR(50) NOT NULL DEFAULT '',
    phone VARCHAR(20) NULL,
    avatar_url VARCHAR(500) NULL,
    role ENUM('admin','manager','agent') NOT NULL DEFAULT 'agent',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at TIMESTAMP NULL DEFAULT NULL,
    email_verified_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE INDEX idx_username (username),
    UNIQUE INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_is_active (is_active),
    INDEX idx_deleted_at (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3b. lead_sources
CREATE TABLE lead_sources (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    display_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE INDEX idx_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3c. lead_statuses
CREATE TABLE lead_statuses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL,
    color VARCHAR(7) NOT NULL DEFAULT '#6c757d',
    pipeline_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_won TINYINT(1) NOT NULL DEFAULT 0,
    is_lost TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE INDEX idx_name (name),
    UNIQUE INDEX idx_slug (slug),
    INDEX idx_pipeline_order (pipeline_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3d. leads
CREATE TABLE leads (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NULL,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NULL,
    company VARCHAR(150) NULL,
    job_title VARCHAR(100) NULL,
    website VARCHAR(255) NULL,
    source_id INT UNSIGNED NULL,
    status_id INT UNSIGNED NOT NULL,
    priority ENUM('Low','Medium','High','Urgent') NOT NULL DEFAULT 'Medium',
    score INT NOT NULL DEFAULT 0,
    estimated_value DECIMAL(12,2) NULL,
    assigned_to INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    converted_at TIMESTAMP NULL DEFAULT NULL,
    last_contacted_at TIMESTAMP NULL DEFAULT NULL,
    next_follow_up_at TIMESTAMP NULL DEFAULT NULL,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (source_id) REFERENCES lead_sources(id) ON DELETE SET NULL,
    FOREIGN KEY (status_id) REFERENCES lead_statuses(id) ON DELETE RESTRICT,
    FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status_id (status_id),
    INDEX idx_source_id (source_id),
    INDEX idx_priority (priority),
    INDEX idx_assigned_to (assigned_to),
    INDEX idx_created_by (created_by),
    INDEX idx_score (score),
    INDEX idx_deleted_at (deleted_at),
    INDEX idx_next_follow_up (next_follow_up_at),
    INDEX idx_converted_at (converted_at),
    INDEX idx_email (email),
    FULLTEXT INDEX idx_search (first_name, last_name, email, company)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3e. lead_notes
CREATE TABLE lead_notes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lead_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    content TEXT NOT NULL,
    is_pinned TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_lead_id (lead_id),
    INDEX idx_user_id (user_id),
    INDEX idx_pinned_lead (is_pinned, lead_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3f. activities
CREATE TABLE activities (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lead_id INT UNSIGNED NULL,
    user_id INT UNSIGNED NULL,
    type VARCHAR(50) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    description TEXT NULL,
    metadata JSON NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_lead_id (lead_id),
    INDEX idx_user_id (user_id),
    INDEX idx_type (type),
    INDEX idx_created_at (created_at),
    INDEX idx_lead_type (lead_id, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3g. tasks
CREATE TABLE tasks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lead_id INT UNSIGNED NULL,
    assigned_to INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    type VARCHAR(50) NOT NULL DEFAULT 'follow_up',
    priority ENUM('Low','Medium','High','Urgent') NOT NULL DEFAULT 'Medium',
    status ENUM('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
    due_date DATETIME NULL,
    completed_at TIMESTAMP NULL DEFAULT NULL,
    reminder_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_lead_id (lead_id),
    INDEX idx_assigned_to (assigned_to),
    INDEX idx_status (status),
    INDEX idx_due_date (due_date),
    INDEX idx_reminder_at (reminder_at),
    INDEX idx_assigned_status_due (assigned_to, status, due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3h. campaigns
CREATE TABLE campaigns (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    type VARCHAR(50) NOT NULL,
    status ENUM('draft','active','paused','completed','cancelled') NOT NULL DEFAULT 'draft',
    budget DECIMAL(12,2) NULL,
    actual_cost DECIMAL(12,2) NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    target_leads INT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_type (type),
    INDEX idx_dates (start_date, end_date),
    INDEX idx_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3i. campaign_leads
CREATE TABLE campaign_leads (
    campaign_id INT UNSIGNED NOT NULL,
    lead_id INT UNSIGNED NOT NULL,
    added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    response_status VARCHAR(50) NULL,
    PRIMARY KEY (campaign_id, lead_id),
    FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE,
    FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
    INDEX idx_lead_id (lead_id),
    INDEX idx_response_status (response_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3j. communications
CREATE TABLE communications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lead_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    type VARCHAR(30) NOT NULL,
    direction ENUM('inbound','outbound') NOT NULL DEFAULT 'outbound',
    subject VARCHAR(255) NULL,
    body TEXT NULL,
    duration_seconds INT NULL,
    outcome VARCHAR(100) NULL,
    scheduled_at DATETIME NULL,
    communicated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_lead_id (lead_id),
    INDEX idx_user_id (user_id),
    INDEX idx_type (type),
    INDEX idx_direction (direction),
    INDEX idx_communicated_at (communicated_at),
    INDEX idx_lead_type_date (lead_id, type, communicated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3k. files
CREATE TABLE files (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lead_id INT UNSIGNED NULL,
    uploaded_by INT UNSIGNED NULL,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_size INT UNSIGNED NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    category VARCHAR(50) NULL,
    entity_type VARCHAR(50) NULL,
    entity_id INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_lead_id (lead_id),
    INDEX idx_uploaded_by (uploaded_by),
    INDEX idx_entity (entity_type, entity_id),
    INDEX idx_category (category),
    INDEX idx_mime_type (mime_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3l. notifications
CREATE TABLE notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    type VARCHAR(50) NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NULL,
    entity_type VARCHAR(50) NULL,
    entity_id INT UNSIGNED NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    read_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_user_read (user_id, is_read),
    INDEX idx_type (type),
    INDEX idx_entity (entity_type, entity_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3m. audit_logs
CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(20) NOT NULL,
    table_name VARCHAR(64) NOT NULL,
    record_id INT UNSIGNED NOT NULL,
    old_values JSON NULL,
    new_values JSON NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(500) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_table_record (table_name, record_id),
    INDEX idx_action (action),
    INDEX idx_created_at (created_at),
    INDEX idx_table_name (table_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3n. api_keys
CREATE TABLE api_keys (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    api_key VARCHAR(64) NOT NULL,
    description VARCHAR(255) NULL,
    permissions JSON NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    expires_at TIMESTAMP NULL DEFAULT NULL,
    last_used_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE INDEX idx_api_key (api_key),
    INDEX idx_user_id (user_id),
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 4. Seed lookup tables
-- ============================================================

INSERT INTO lead_sources (name, description, display_order) VALUES
('Website', 'Leads from company website', 1),
('Referral', 'Referred by existing clients', 2),
('Social Media', 'Leads from social media platforms', 3),
('Cold Call', 'Leads from cold calling campaigns', 4),
('Email Campaign', 'Leads from email marketing', 5),
('Trade Show', 'Leads from trade shows and events', 6),
('Partner', 'Leads from partner referrals', 7),
('Paid Ad', 'Leads from paid advertising', 8),
('Organic Search', 'Leads from organic search results', 9),
('Other', 'Other lead sources', 10);

INSERT INTO lead_statuses (name, slug, color, pipeline_order, is_won, is_lost) VALUES
('New', 'new', '#17a2b8', 1, 0, 0),
('Contacted', 'contacted', '#ffc107', 2, 0, 0),
('Qualified', 'qualified', '#007bff', 3, 0, 0),
('Proposal', 'proposal', '#6f42c1', 4, 0, 0),
('Negotiation', 'negotiation', '#fd7e14', 5, 0, 0),
('Converted', 'converted', '#28a745', 6, 1, 0),
('Lost', 'lost', '#dc3545', 7, 0, 1);

-- ============================================================
-- 5. Restore backed-up users (preserves passwords & IDs)
-- ============================================================
INSERT INTO users (id, username, email, password, role, created_at, updated_at)
SELECT id, username, email, password, role, created_at, updated_at
FROM _bak_users;

-- ============================================================
-- 6. Restore backed-up API keys
-- ============================================================
INSERT INTO api_keys (id, user_id, api_key, description, is_active, created_at)
SELECT id, user_id, api_key, description, is_active, created_at
FROM _bak_api_keys;

-- ============================================================
-- Cleanup
-- ============================================================
DROP TEMPORARY TABLE IF EXISTS _bak_users;
DROP TEMPORARY TABLE IF EXISTS _bak_api_keys;

SET SQL_MODE = @OLD_SQL_MODE;
SET FOREIGN_KEY_CHECKS = 1;

SELECT '✅ Upgrade complete! v2 schema applied successfully.' AS result;
SELECT CONCAT('   Restored ', COUNT(*), ' users') AS detail FROM users
UNION ALL
SELECT CONCAT('   Restored ', COUNT(*), ' API keys') FROM api_keys
UNION ALL
SELECT CONCAT('   Seeded ', COUNT(*), ' lead sources') FROM lead_sources
UNION ALL
SELECT CONCAT('   Seeded ', COUNT(*), ' lead statuses') FROM lead_statuses
UNION ALL
SELECT CONCAT('   Created 14 tables total') ;
