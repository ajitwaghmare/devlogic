-- ============================================================
-- Lead Management System - Database Migration v2
-- Scalable MySQL Schema with Normalized Lookup Tables
-- ============================================================
-- Run this script to set up the expanded database schema.
-- Usage: mysql -u root -p < database/migrations_v2.sql
-- ============================================================

CREATE DATABASE IF NOT EXISTS lead_management
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE lead_management;

-- ============================================================
-- 1. users (enhanced from v1)
-- ============================================================
CREATE TABLE IF NOT EXISTS users (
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

-- ============================================================
-- 2. lead_sources (normalized lookup replacing ENUM)
-- ============================================================
CREATE TABLE IF NOT EXISTS lead_sources (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    display_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE INDEX idx_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3. lead_statuses (normalized lookup replacing ENUM)
-- ============================================================
CREATE TABLE IF NOT EXISTS lead_statuses (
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

-- ============================================================
-- 4. leads (enhanced with FK to lookup tables)
-- ============================================================
CREATE TABLE IF NOT EXISTS leads (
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

-- ============================================================
-- 5. lead_notes (threaded notes/comments on leads)
-- ============================================================
CREATE TABLE IF NOT EXISTS lead_notes (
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

-- ============================================================
-- 6. activities (comprehensive activity log, replaces lead_activities)
-- ============================================================
CREATE TABLE IF NOT EXISTS activities (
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

-- ============================================================
-- 7. tasks (follow-ups, reminders, to-dos)
-- ============================================================
CREATE TABLE IF NOT EXISTS tasks (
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

-- ============================================================
-- 8. campaigns (marketing campaigns)
-- ============================================================
CREATE TABLE IF NOT EXISTS campaigns (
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

-- ============================================================
-- 9. campaign_leads (junction table)
-- ============================================================
CREATE TABLE IF NOT EXISTS campaign_leads (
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

-- ============================================================
-- 10. communications (emails, calls, meetings, SMS)
-- ============================================================
CREATE TABLE IF NOT EXISTS communications (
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

-- ============================================================
-- 11. files (attachments linked to leads/notes/communications)
-- ============================================================
CREATE TABLE IF NOT EXISTS files (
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

-- ============================================================
-- 12. notifications (in-app notifications)
-- ============================================================
CREATE TABLE IF NOT EXISTS notifications (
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

-- ============================================================
-- 13. audit_logs (immutable audit trail)
-- ============================================================
CREATE TABLE IF NOT EXISTS audit_logs (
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

-- ============================================================
-- 14. api_keys (enhanced from v1)
-- ============================================================
CREATE TABLE IF NOT EXISTS api_keys (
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
-- SEED DATA
-- ============================================================

-- Lead Sources (10 default sources)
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

-- Lead Statuses (7 pipeline stages)
INSERT INTO lead_statuses (name, slug, color, pipeline_order, is_won, is_lost) VALUES
('New', 'new', '#17a2b8', 1, 0, 0),
('Contacted', 'contacted', '#ffc107', 2, 0, 0),
('Qualified', 'qualified', '#007bff', 3, 0, 0),
('Proposal', 'proposal', '#6f42c1', 4, 0, 0),
('Negotiation', 'negotiation', '#fd7e14', 5, 0, 0),
('Converted', 'converted', '#28a745', 6, 1, 0),
('Lost', 'lost', '#dc3545', 7, 0, 1);

-- Default admin user (password: admin123)
INSERT INTO users (username, email, password, first_name, last_name, role) VALUES
('admin', 'admin@example.com', '$2y$10$LSaEIGJAH3/zowEayn5.guPmmp.AHXPCB6fvkSkd5ZobUo.PSQR0i', 'System', 'Admin', 'admin');

-- Default API key for admin
INSERT INTO api_keys (user_id, api_key, description, permissions) VALUES
(1, 'lms_api_key_default_2026_secure_token_abc123def456', 'Default admin API key', '{"leads": ["read", "write"], "reports": ["read"], "users": ["read", "write"]}');

-- Sample users
INSERT INTO users (username, email, password, first_name, last_name, role) VALUES
('jmanager', 'jmanager@example.com', '$2y$10$LSaEIGJAH3/zowEayn5.guPmmp.AHXPCB6fvkSkd5ZobUo.PSQR0i', 'Jane', 'Manager', 'manager'),
('aagent', 'aagent@example.com', '$2y$10$LSaEIGJAH3/zowEayn5.guPmmp.AHXPCB6fvkSkd5ZobUo.PSQR0i', 'Alex', 'Agent', 'agent');

-- Sample leads (across different statuses)
INSERT INTO leads (first_name, last_name, email, phone, company, job_title, source_id, status_id, priority, score, estimated_value, assigned_to, created_by, notes) VALUES
('John', 'Smith', 'john.smith@acme.com', '555-0101', 'Acme Corp', 'CTO', 1, 1, 'High', 75, 50000.00, 3, 1, 'High-value enterprise lead from website.'),
('Sarah', 'Johnson', 'sarah.j@techstart.io', '555-0102', 'TechStart', 'CEO', 2, 2, 'Medium', 60, 25000.00, 3, 1, 'Referred by existing client.'),
('Michael', 'Brown', 'mbrown@globalinc.com', '555-0103', 'Global Inc', 'VP Sales', 3, 3, 'High', 85, 100000.00, 2, 1, 'Qualified after demo call.'),
('Emily', 'Davis', 'emily.d@startup.co', '555-0104', 'StartupCo', 'Founder', 4, 4, 'Urgent', 90, 75000.00, 2, 1, 'Proposal sent, awaiting response.'),
('Robert', 'Wilson', 'rwilson@enterprise.com', '555-0105', 'Enterprise Ltd', 'Director', 5, 5, 'High', 80, 120000.00, 3, 1, 'In final negotiation stage.'),
('Lisa', 'Anderson', 'lisa.a@converted.com', '555-0106', 'Converted LLC', 'Manager', 1, 6, 'Medium', 95, 60000.00, 2, 1, 'Successfully converted client.'),
('David', 'Taylor', 'dtaylor@lost.org', '555-0107', 'Lost Corp', 'Analyst', 6, 7, 'Low', 20, 15000.00, 3, 1, 'Went with competitor.'),
('Jennifer', 'Martinez', 'jmartinez@newlead.com', '555-0108', 'NewLead Inc', 'COO', 7, 1, 'Medium', 40, 35000.00, NULL, 1, 'New lead, needs assignment.'),
('Chris', 'Lee', 'chris.lee@partner.com', '555-0109', 'Partner Corp', 'BDM', 8, 2, 'High', 70, 80000.00, 3, 1, 'Contacted via paid ad campaign.'),
('Amanda', 'White', 'awhite@organic.io', '555-0110', 'Organic Solutions', 'Head of Ops', 9, 3, 'Medium', 65, 45000.00, 2, 1, 'Found through organic search.');

-- Sample tasks linked to leads
INSERT INTO tasks (lead_id, assigned_to, created_by, title, description, type, priority, status, due_date) VALUES
(1, 3, 1, 'Follow up with John Smith', 'Send product brochure and schedule demo.', 'follow_up', 'High', 'pending', DATE_ADD(NOW(), INTERVAL 2 DAY)),
(2, 3, 1, 'Call Sarah Johnson', 'Discuss referral program details.', 'call', 'Medium', 'pending', DATE_ADD(NOW(), INTERVAL 1 DAY)),
(3, 2, 1, 'Prepare proposal for Global Inc', 'Draft and review enterprise proposal.', 'follow_up', 'High', 'in_progress', DATE_ADD(NOW(), INTERVAL 3 DAY)),
(4, 2, 1, 'Schedule demo for StartupCo', 'Set up product demo session.', 'demo', 'Urgent', 'pending', DATE_ADD(NOW(), INTERVAL 1 DAY)),
(5, 3, 1, 'Send final contract to Enterprise Ltd', 'Final contract review and send.', 'email', 'High', 'pending', DATE_ADD(NOW(), INTERVAL 5 DAY));

-- Sample activities
INSERT INTO activities (lead_id, user_id, type, subject, description, metadata) VALUES
(1, 1, 'lead_created', 'Lead created', 'John Smith was added as a new lead.', '{"source": "Website"}'),
(2, 1, 'lead_created', 'Lead created', 'Sarah Johnson was added as a new lead.', '{"source": "Referral"}'),
(2, 3, 'status_change', 'Status changed from New to Contacted', 'Initial outreach completed.', '{"old_status": "New", "new_status": "Contacted"}'),
(3, 1, 'lead_created', 'Lead created', 'Michael Brown was added as a new lead.', '{"source": "Social Media"}'),
(3, 2, 'status_change', 'Status changed from Contacted to Qualified', 'Demo completed successfully.', '{"old_status": "Contacted", "new_status": "Qualified"}'),
(6, 2, 'status_change', 'Status changed to Converted', 'Deal closed successfully!', '{"old_status": "Negotiation", "new_status": "Converted"}');
