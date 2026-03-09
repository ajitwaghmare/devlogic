-- ============================================================
-- Lead Management System - Rollback Migration v3 (Auth System)
-- Reverses changes from migrations_v3_auth.sql
-- ============================================================
-- Run: mysql -u root -p < database/rollback_v3_auth.sql
-- ============================================================

USE lead_management;

-- Remove sample users added in v3
DELETE FROM users WHERE username IN ('sales_mgr', 'sales_exec', 'viewer_user');

-- Drop new tables
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS remember_tokens;
DROP TABLE IF EXISTS password_resets;

-- Revert role ENUM: first add back old values
ALTER TABLE users
    MODIFY COLUMN role ENUM('admin','manager','agent','sales_manager','sales_executive','viewer')
    NOT NULL DEFAULT 'agent';

-- Migrate data back
UPDATE users SET role = 'manager' WHERE role = 'sales_manager';
UPDATE users SET role = 'agent' WHERE role = 'sales_executive';
UPDATE users SET role = 'agent' WHERE role = 'viewer';

-- Remove new ENUM values
ALTER TABLE users
    MODIFY COLUMN role ENUM('admin','manager','agent')
    NOT NULL DEFAULT 'agent';

