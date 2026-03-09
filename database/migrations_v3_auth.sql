-- ============================================================
-- Lead Management System - Database Migration v3 (Auth System)
-- Secure Authentication with RBAC, Password Reset, Remember Me
-- ============================================================
-- Run: mysql -u root -p < database/migrations_v3_auth.sql
-- Rollback: mysql -u root -p < database/rollback_v3_auth.sql
-- ============================================================

USE lead_management;

-- ============================================================
-- 1. Expand user roles ENUM
-- ============================================================
-- Step 1a: Add new ENUM values (MySQL requires column redefine)
ALTER TABLE users
    MODIFY COLUMN role ENUM('admin','manager','agent','sales_manager','sales_executive','viewer')
    NOT NULL DEFAULT 'viewer';

-- Step 1b: Migrate existing data
UPDATE users SET role = 'sales_manager' WHERE role = 'manager';
UPDATE users SET role = 'sales_executive' WHERE role = 'agent';

-- Step 1c: Remove old values from ENUM (redefine without them)
ALTER TABLE users
    MODIFY COLUMN role ENUM('admin','sales_manager','sales_executive','viewer')
    NOT NULL DEFAULT 'viewer';

-- ============================================================
-- 2. password_resets table
-- ============================================================
CREATE TABLE IF NOT EXISTS password_resets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    token_hash VARCHAR(64) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_token_hash (token_hash),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3. remember_tokens table
-- ============================================================
CREATE TABLE IF NOT EXISTS remember_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash VARCHAR(64) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_token_hash (token_hash),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 4. login_attempts table
-- ============================================================
CREATE TABLE IF NOT EXISTS login_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username_or_email VARCHAR(100) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    success TINYINT(1) NOT NULL DEFAULT 0,
    INDEX idx_username_email (username_or_email),
    INDEX idx_ip_address (ip_address),
    INDEX idx_attempted_at (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 5. Seed sample users for each role (password: password123)
-- BCrypt hash for 'password123' with cost 12
-- ============================================================
-- Hash generated via: password_hash('password123', PASSWORD_BCRYPT, ['cost' => 12])
SET @pw_hash = '$2y$12$RQt3ceIYtk5UVNSYH5ZKb.mAGUUj.xo9lBLKea84kGuU4OTLj9dbu';

-- Remove old sample users if they exist (by username)
DELETE FROM users WHERE username IN ('sales_mgr', 'sales_exec', 'viewer_user');

-- Insert sample users (password: password123)
INSERT INTO users (username, email, password, first_name, last_name, role, is_active) VALUES
('sales_mgr', 'manager@lms.com', '$2y$12$RQt3ceIYtk5UVNSYH5ZKb.mAGUUj.xo9lBLKea84kGuU4OTLj9dbu', 'Jane', 'Manager', 'sales_manager', 1),
('sales_exec', 'exec@lms.com', '$2y$12$RQt3ceIYtk5UVNSYH5ZKb.mAGUUj.xo9lBLKea84kGuU4OTLj9dbu', 'Alex', 'Executive', 'sales_executive', 1),
('viewer_user', 'viewer@lms.com', '$2y$12$RQt3ceIYtk5UVNSYH5ZKb.mAGUUj.xo9lBLKea84kGuU4OTLj9dbu', 'Bob', 'Viewer', 'viewer', 1);

-- Update admin user password if exists
UPDATE users SET password = '$2y$12$RQt3ceIYtk5UVNSYH5ZKb.mAGUUj.xo9lBLKea84kGuU4OTLj9dbu'
WHERE username = 'admin' AND role = 'admin';

