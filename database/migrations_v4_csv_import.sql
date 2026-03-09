-- =====================================================================
-- Lead Management System - Migration v4: CSV Import & Lead Capture
-- =====================================================================
-- Adds:
--   1. csv_imports table for tracking CSV import jobs
--   2. capture_source column on leads table
--   3. webhook_url column on api_keys table
-- =====================================================================

-- 1. CSV Imports table
CREATE TABLE IF NOT EXISTS csv_imports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    filename VARCHAR(255) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    imported_rows INT UNSIGNED NOT NULL DEFAULT 0,
    failed_rows INT UNSIGNED NOT NULL DEFAULT 0,
    skipped_rows INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('pending', 'processing', 'completed', 'failed') NOT NULL DEFAULT 'pending',
    error_log JSON NULL,
    field_mapping JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_status (user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Add capture_source to leads table
ALTER TABLE leads ADD COLUMN capture_source ENUM('manual', 'web_form', 'api', 'csv_import') NOT NULL DEFAULT 'manual' AFTER created_by;

-- 3. Add webhook_url to api_keys table (optional enhancement)
ALTER TABLE api_keys ADD COLUMN webhook_url VARCHAR(500) DEFAULT NULL AFTER is_active;
