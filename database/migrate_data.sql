-- ============================================================
-- Lead Management System - Data Migration Script (v1 → v2)
-- ============================================================
-- Migrates data from existing v1 schema to v2 schema.
-- Assumes v2 tables already exist (run migrations_v2.sql first on a fresh DB,
-- or run this script to migrate data from a v1 database to v2).
--
-- Usage: mysql -u root -p < database/migrate_data.sql
-- ============================================================

USE lead_management;

-- ============================================================
-- Step 1: Create lookup tables and seed reference data
-- (Skip if already seeded by migrations_v2.sql)
-- ============================================================

INSERT IGNORE INTO lead_sources (name, description, display_order) VALUES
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

INSERT IGNORE INTO lead_statuses (name, slug, color, pipeline_order, is_won, is_lost) VALUES
('New', 'new', '#17a2b8', 1, 0, 0),
('Contacted', 'contacted', '#ffc107', 2, 0, 0),
('Qualified', 'qualified', '#007bff', 3, 0, 0),
('Proposal', 'proposal', '#6f42c1', 4, 0, 0),
('Negotiation', 'negotiation', '#fd7e14', 5, 0, 0),
('Converted', 'converted', '#28a745', 6, 1, 0),
('Lost', 'lost', '#dc3545', 7, 0, 1);

-- ============================================================
-- Step 2: Migrate users (add new columns with defaults)
-- ============================================================
-- If migrating in-place (ALTER TABLE approach):
-- ALTER TABLE users
--   ADD COLUMN first_name VARCHAR(50) NOT NULL DEFAULT '' AFTER password,
--   ADD COLUMN last_name VARCHAR(50) NOT NULL DEFAULT '' AFTER first_name,
--   ADD COLUMN phone VARCHAR(20) NULL AFTER last_name,
--   ADD COLUMN avatar_url VARCHAR(500) NULL AFTER phone,
--   ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role,
--   ADD COLUMN last_login_at TIMESTAMP NULL DEFAULT NULL AFTER is_active,
--   ADD COLUMN email_verified_at TIMESTAMP NULL DEFAULT NULL AFTER last_login_at,
--   ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL AFTER updated_at,
--   MODIFY COLUMN id INT UNSIGNED AUTO_INCREMENT,
--   ADD INDEX idx_role (role),
--   ADD INDEX idx_is_active (is_active),
--   ADD INDEX idx_deleted_at (deleted_at);

-- ============================================================
-- Step 3: Migrate leads from v1 → v2 (ENUM → FK mapping)
-- ============================================================
-- This creates v2 leads from v1 data, mapping ENUM source/status to FK IDs.
-- Run on a system where both old and new tables co-exist temporarily.

-- Create a temporary staging table for old leads data
CREATE TEMPORARY TABLE IF NOT EXISTS _old_leads AS
    SELECT * FROM leads;

-- If your old leads table uses `name` instead of `first_name`/`last_name`,
-- migrate accordingly:
-- INSERT INTO leads_v2 (first_name, last_name, email, phone, company, source_id, status_id, priority, notes, assigned_to, created_by, created_at, updated_at)
-- SELECT
--     SUBSTRING_INDEX(ol.name, ' ', 1) AS first_name,
--     IF(LOCATE(' ', ol.name) > 0, SUBSTRING(ol.name, LOCATE(' ', ol.name) + 1), NULL) AS last_name,
--     ol.email,
--     ol.phone,
--     ol.company,
--     ls.id AS source_id,
--     lst.id AS status_id,
--     ol.priority,
--     ol.notes,
--     ol.assigned_to,
--     ol.created_by,
--     ol.created_at,
--     ol.updated_at
-- FROM _old_leads ol
-- LEFT JOIN lead_sources ls ON ls.name = ol.source
-- LEFT JOIN lead_statuses lst ON lst.name = ol.status;

DROP TEMPORARY TABLE IF EXISTS _old_leads;

-- ============================================================
-- Step 4: Migrate lead_activities → activities
-- ============================================================
-- INSERT INTO activities (lead_id, user_id, type, subject, description, created_at)
-- SELECT
--     la.lead_id,
--     la.user_id,
--     CASE
--         WHEN la.action LIKE '%Created%' THEN 'lead_created'
--         WHEN la.action LIKE '%Updated%' THEN 'lead_updated'
--         WHEN la.action LIKE '%Status%' THEN 'status_change'
--         WHEN la.action LIKE '%Deleted%' THEN 'lead_deleted'
--         WHEN la.action LIKE '%Assigned%' THEN 'lead_assigned'
--         ELSE 'lead_updated'
--     END AS type,
--     la.action AS subject,
--     la.details AS description,
--     la.created_at
-- FROM lead_activities la;

-- ============================================================
-- Step 5: Migrate api_keys (add new columns)
-- ============================================================
-- ALTER TABLE api_keys
--   ADD COLUMN permissions JSON NULL AFTER description,
--   ADD COLUMN expires_at TIMESTAMP NULL DEFAULT NULL AFTER is_active,
--   ADD COLUMN last_used_at TIMESTAMP NULL DEFAULT NULL AFTER expires_at,
--   ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at,
--   MODIFY COLUMN id INT UNSIGNED AUTO_INCREMENT,
--   ADD INDEX idx_user_id (user_id),
--   ADD INDEX idx_is_active (is_active);

-- ============================================================
-- Notes:
-- ============================================================
-- 1. Uncomment the relevant sections based on your migration strategy:
--    a) In-place ALTER TABLE (modifying existing tables)
--    b) Side-by-side migration (creating new tables and copying data)
-- 2. Always backup the database before running migration scripts.
-- 3. Test on a staging environment first.
-- 4. The TEMPORARY TABLE approach above avoids locking issues on large datasets.
