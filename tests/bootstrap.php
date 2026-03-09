<?php

/**
 * PHPUnit Bootstrap File
 *
 * Sets up the test environment: autoloading, test database, and shared helpers.
 * Updated for v2 schema with normalized lookup tables, soft deletes, and new models.
 *
 * @package LeadManagement\Tests
 */

// Composer autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// Prevent session_start() errors in CLI testing
if (session_status() === PHP_SESSION_NONE) {
    // Use a null session handler for testing
    ini_set('session.use_cookies', 0);
    ini_set('session.use_only_cookies', 0);
    ini_set('session.cache_limiter', '');
    @session_start();
}

// ---------------------------------------------------------------
// Test Database Configuration
// ---------------------------------------------------------------
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'lead_management_test');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

// Define BASE_URL for controllers that use url()
define('BASE_URL', '');

/**
 * Helper function to generate URLs (mirrors public/index.php)
 */
function url(string $path = '/'): string
{
    if ($path === '/') {
        return BASE_URL . '/';
    }
    return BASE_URL . '/' . ltrim($path, '/');
}

/**
 * Get a PDO connection to the test database.
 *
 * @return PDO
 */
function getTestConnection(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;charset=%s', DB_HOST, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // Create test database if needed
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `" . DB_NAME . "`");

        // Create tables
        setupTestSchema($pdo);

        // Wire Database singleton to use test connection (for RateLimiter, AuditLog, etc.)
        Database::setConnection($pdo);
    }

    return $pdo;
}

/**
 * Set up the v2 test database schema.
 *
 * @param PDO $pdo
 */
function setupTestSchema(PDO $pdo): void
{
    // Drop all tables in reverse dependency order to handle stale v1 schema
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
    $tables = [
        'agent_capacity', 'assignment_history', 'territory_agents', 'territories',
        'round_robin_tracker', 'assignment_rules',
        'csv_imports', 'api_keys', 'audit_logs', 'notifications', 'files', 'communications',
        'campaign_leads', 'campaigns', 'tasks', 'activities', 'lead_notes',
        'leads', 'lead_statuses', 'lead_sources', 'remember_tokens',
        'password_resets', 'login_attempts', 'users',
    ];
    foreach ($tables as $t) {
        $pdo->exec("DROP TABLE IF EXISTS `$t`");
    }
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

    // -- Users --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            email VARCHAR(100) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            first_name VARCHAR(50) DEFAULT '',
            last_name VARCHAR(50) DEFAULT '',
            phone VARCHAR(20) DEFAULT NULL,
            avatar_url VARCHAR(500) DEFAULT NULL,
            role ENUM('admin', 'sales_manager', 'sales_executive', 'viewer') NOT NULL DEFAULT 'viewer',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            last_login_at TIMESTAMP NULL DEFAULT NULL,
            email_verified_at TIMESTAMP NULL DEFAULT NULL,
            deleted_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_role (role),
            INDEX idx_is_active (is_active),
            INDEX idx_deleted_at (deleted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Lead Sources (lookup table) --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS lead_sources (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL UNIQUE,
            description VARCHAR(255) DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            display_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Lead Statuses (lookup table) --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS lead_statuses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL UNIQUE,
            slug VARCHAR(50) NOT NULL UNIQUE,
            color VARCHAR(7) DEFAULT '#6c757d',
            pipeline_order INT NOT NULL DEFAULT 0,
            is_won TINYINT(1) NOT NULL DEFAULT 0,
            is_lost TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Leads --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS leads (
            id INT AUTO_INCREMENT PRIMARY KEY,
            first_name VARCHAR(50) NOT NULL,
            last_name VARCHAR(50) DEFAULT NULL,
            email VARCHAR(100) NOT NULL,
            phone VARCHAR(20) DEFAULT NULL,
            company VARCHAR(100) DEFAULT NULL,
            job_title VARCHAR(100) DEFAULT NULL,
            website VARCHAR(255) DEFAULT NULL,
            source_id INT DEFAULT NULL,
            status_id INT NOT NULL,
            priority ENUM('Low', 'Medium', 'High', 'Urgent') DEFAULT 'Medium',
            capture_source ENUM('manual', 'web_form', 'api', 'csv_import') DEFAULT 'manual',
            score INT NOT NULL DEFAULT 0,
            estimated_value DECIMAL(12,2) DEFAULT NULL,
            notes TEXT,
            assigned_to INT DEFAULT NULL,
            created_by INT DEFAULT NULL,
            next_follow_up DATETIME DEFAULT NULL,
            deleted_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (source_id) REFERENCES lead_sources(id) ON DELETE SET NULL,
            FOREIGN KEY (status_id) REFERENCES lead_statuses(id) ON DELETE RESTRICT,
            FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_status_id (status_id),
            INDEX idx_source_id (source_id),
            INDEX idx_priority (priority),
            INDEX idx_assigned_to (assigned_to),
            INDEX idx_score (score),
            INDEX idx_deleted_at (deleted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Lead Notes --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS lead_notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            lead_id INT NOT NULL,
            user_id INT DEFAULT NULL,
            content TEXT NOT NULL,
            is_pinned TINYINT(1) NOT NULL DEFAULT 0,
            deleted_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_lead_id (lead_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Activities --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS activities (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            lead_id INT NOT NULL,
            user_id INT DEFAULT NULL,
            type VARCHAR(50) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            description TEXT,
            metadata JSON DEFAULT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_lead_id (lead_id),
            INDEX idx_type (type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Tasks --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS tasks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            lead_id INT DEFAULT NULL,
            assigned_to INT DEFAULT NULL,
            created_by INT DEFAULT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT,
            type ENUM('follow_up', 'call', 'email', 'meeting', 'reminder', 'other') DEFAULT 'follow_up',
            priority ENUM('Low', 'Medium', 'High', 'Urgent') DEFAULT 'Medium',
            status ENUM('pending', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
            due_date DATETIME DEFAULT NULL,
            completed_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
            FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_lead_id (lead_id),
            INDEX idx_assigned_to (assigned_to),
            INDEX idx_status (status),
            INDEX idx_due_date (due_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Campaigns --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS campaigns (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            description TEXT,
            type ENUM('email', 'social', 'paid_ads', 'content', 'event', 'referral', 'other') DEFAULT 'email',
            status ENUM('draft', 'active', 'paused', 'completed', 'cancelled') DEFAULT 'draft',
            budget DECIMAL(12,2) DEFAULT NULL,
            start_date DATE DEFAULT NULL,
            end_date DATE DEFAULT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_status (status),
            INDEX idx_type (type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Campaign-Lead junction --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS campaign_leads (
            id INT AUTO_INCREMENT PRIMARY KEY,
            campaign_id INT NOT NULL,
            lead_id INT NOT NULL,
            added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            response VARCHAR(50) DEFAULT NULL,
            responded_at TIMESTAMP NULL DEFAULT NULL,
            FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE,
            FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
            UNIQUE KEY idx_campaign_lead (campaign_id, lead_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Communications --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS communications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            lead_id INT NOT NULL,
            user_id INT DEFAULT NULL,
            type ENUM('email', 'phone', 'meeting', 'sms', 'chat', 'other') NOT NULL,
            direction ENUM('inbound', 'outbound') DEFAULT 'outbound',
            subject VARCHAR(255) DEFAULT NULL,
            body TEXT,
            outcome ENUM('successful', 'no_answer', 'voicemail', 'bounced', 'pending', 'other') DEFAULT NULL,
            duration_seconds INT DEFAULT NULL,
            scheduled_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_lead_id (lead_id),
            INDEX idx_type (type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Files --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            lead_id INT DEFAULT NULL,
            uploaded_by INT DEFAULT NULL,
            file_name VARCHAR(255) NOT NULL,
            file_path VARCHAR(500) NOT NULL,
            file_size INT UNSIGNED DEFAULT 0,
            mime_type VARCHAR(100) DEFAULT NULL,
            category VARCHAR(50) DEFAULT NULL,
            entity_type VARCHAR(50) DEFAULT NULL,
            entity_id INT UNSIGNED DEFAULT NULL,
            deleted_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE SET NULL,
            FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_lead_id (lead_id),
            INDEX idx_entity (entity_type, entity_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Notifications --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS notifications (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            type VARCHAR(50) NOT NULL,
            title VARCHAR(255) NOT NULL,
            message TEXT,
            entity_type VARCHAR(50) DEFAULT NULL,
            entity_id INT UNSIGNED DEFAULT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            read_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user_read (user_id, is_read),
            INDEX idx_entity (entity_type, entity_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Audit Logs --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS audit_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT DEFAULT NULL,
            action VARCHAR(100) NOT NULL,
            table_name VARCHAR(64) NOT NULL DEFAULT 'users',
            record_id INT UNSIGNED DEFAULT 0,
            old_values JSON DEFAULT NULL,
            new_values JSON DEFAULT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            user_agent TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_table_record (table_name, record_id),
            INDEX idx_user_action (user_id, action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- API Keys --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS api_keys (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT DEFAULT NULL,
            api_key VARCHAR(64) NOT NULL UNIQUE,
            description VARCHAR(255) DEFAULT NULL,
            permissions JSON DEFAULT NULL,
            is_active TINYINT(1) DEFAULT 1,
            webhook_url VARCHAR(500) DEFAULT NULL,
            expires_at TIMESTAMP NULL DEFAULT NULL,
            last_used_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_api_key (api_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- CSV Imports (v4) --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS csv_imports (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            filename VARCHAR(255) NOT NULL,
            original_filename VARCHAR(255) NOT NULL,
            total_rows INT UNSIGNED NOT NULL DEFAULT 0,
            imported_rows INT UNSIGNED NOT NULL DEFAULT 0,
            failed_rows INT UNSIGNED NOT NULL DEFAULT 0,
            skipped_rows INT UNSIGNED NOT NULL DEFAULT 0,
            status ENUM('pending', 'processing', 'completed', 'failed') NOT NULL DEFAULT 'pending',
            error_log JSON DEFAULT NULL,
            field_mapping JSON DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            completed_at TIMESTAMP NULL DEFAULT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user_status (user_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Assignment Rules (v5) --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS assignment_rules (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            description TEXT NULL,
            strategy ENUM('round_robin', 'load_based', 'territory_based', 'manual') NOT NULL DEFAULT 'round_robin',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            priority INT NOT NULL DEFAULT 0,
            conditions JSON NULL,
            config JSON NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at TIMESTAMP NULL DEFAULT NULL,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_strategy (strategy),
            INDEX idx_is_active (is_active),
            INDEX idx_is_default (is_default),
            INDEX idx_priority (priority),
            INDEX idx_deleted_at (deleted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Round-Robin Tracker (v5) --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS round_robin_tracker (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            rule_id INT UNSIGNED NOT NULL,
            last_assigned_user_id INT NULL,
            last_assigned_at TIMESTAMP NULL DEFAULT NULL,
            cycle_count INT UNSIGNED NOT NULL DEFAULT 0,
            FOREIGN KEY (rule_id) REFERENCES assignment_rules(id) ON DELETE CASCADE,
            FOREIGN KEY (last_assigned_user_id) REFERENCES users(id) ON DELETE SET NULL,
            UNIQUE INDEX idx_rule_id (rule_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Territories (v5) --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS territories (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            description TEXT NULL,
            type ENUM('region', 'state', 'city', 'zip_code', 'country', 'custom') NOT NULL DEFAULT 'region',
            match_field ENUM('company', 'phone', 'email_domain', 'custom_field') NOT NULL DEFAULT 'company',
            match_patterns JSON NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at TIMESTAMP NULL DEFAULT NULL,
            UNIQUE INDEX idx_name (name),
            INDEX idx_type (type),
            INDEX idx_is_active (is_active),
            INDEX idx_deleted_at (deleted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Territory Agents (v5) --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS territory_agents (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            territory_id INT UNSIGNED NOT NULL,
            user_id INT NOT NULL,
            is_primary TINYINT(1) NOT NULL DEFAULT 0,
            max_leads INT UNSIGNED NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (territory_id) REFERENCES territories(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            UNIQUE INDEX idx_territory_user (territory_id, user_id),
            INDEX idx_user_id (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Assignment History (v5) --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS assignment_history (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            lead_id INT NOT NULL,
            assigned_from INT NULL,
            assigned_to INT NULL,
            assigned_by INT NULL,
            assignment_type ENUM('auto', 'manual', 'round_robin', 'load_based', 'territory', 'bulk', 'reassign') NOT NULL,
            rule_id INT UNSIGNED NULL,
            reason TEXT NULL,
            metadata JSON NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
            FOREIGN KEY (assigned_from) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (rule_id) REFERENCES assignment_rules(id) ON DELETE SET NULL,
            INDEX idx_lead_id (lead_id),
            INDEX idx_assigned_to (assigned_to),
            INDEX idx_assigned_from (assigned_from),
            INDEX idx_assignment_type (assignment_type),
            INDEX idx_rule_id (rule_id),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Agent Capacity (v5) --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS agent_capacity (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            max_active_leads INT UNSIGNED NOT NULL DEFAULT 50,
            current_active_leads INT UNSIGNED NOT NULL DEFAULT 0,
            max_daily_assignments INT UNSIGNED NOT NULL DEFAULT 20,
            today_assignments INT UNSIGNED NOT NULL DEFAULT 0,
            is_available TINYINT(1) NOT NULL DEFAULT 1,
            availability_note VARCHAR(255) NULL,
            last_assigned_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            UNIQUE INDEX idx_user_id (user_id),
            INDEX idx_is_available (is_available)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Password Resets (v3) --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS password_resets (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(100) NOT NULL,
            token_hash VARCHAR(64) NOT NULL,
            expires_at TIMESTAMP NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_email (email),
            INDEX idx_token_hash (token_hash),
            INDEX idx_expires_at (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Login Attempts (v3) --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS login_attempts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            username_or_email VARCHAR(100) NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            success TINYINT(1) NOT NULL DEFAULT 0,
            INDEX idx_username_email (username_or_email),
            INDEX idx_ip_address (ip_address),
            INDEX idx_attempted_at (attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Remember Tokens (v3) --
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS remember_tokens (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token_hash VARCHAR(64) NOT NULL,
            expires_at TIMESTAMP NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user_id (user_id),
            INDEX idx_token_hash (token_hash),
            INDEX idx_expires_at (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -- Seed lookup tables (required for Lead model to function) --
    $pdo->exec("
        INSERT IGNORE INTO lead_sources (name, description, is_active, display_order) VALUES
        ('Website', 'Organic website visit', 1, 1),
        ('Referral', 'Referred by existing client', 1, 2),
        ('Social Media', 'Social media campaigns', 1, 3),
        ('Cold Call', 'Outbound cold calling', 1, 4),
        ('Email Campaign', 'Email marketing campaign', 1, 5),
        ('Trade Show', 'Industry trade shows', 1, 6),
        ('Partner', 'Partner referral', 1, 7),
        ('Advertisement', 'Online/offline advertising', 1, 8),
        ('Direct Mail', 'Physical mail campaigns', 1, 9),
        ('Other', 'Other or unknown source', 1, 10)
    ");

    $pdo->exec("
        INSERT IGNORE INTO lead_statuses (name, slug, color, pipeline_order, is_won, is_lost) VALUES
        ('New', 'new', '#17a2b8', 1, 0, 0),
        ('Contacted', 'contacted', '#ffc107', 2, 0, 0),
        ('Qualified', 'qualified', '#007bff', 3, 0, 0),
        ('Proposal', 'proposal', '#6f42c1', 4, 0, 0),
        ('Negotiation', 'negotiation', '#fd7e14', 5, 0, 0),
        ('Converted', 'converted', '#28a745', 6, 1, 0),
        ('Lost', 'lost', '#dc3545', 7, 0, 1)
    ");
}

/**
 * Truncate all test tables to reset state between tests.
 *
 * @param PDO $pdo
 */
function cleanTestDatabase(PDO $pdo): void
{
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
    $pdo->exec("TRUNCATE TABLE agent_capacity");
    $pdo->exec("TRUNCATE TABLE assignment_history");
    $pdo->exec("TRUNCATE TABLE territory_agents");
    $pdo->exec("TRUNCATE TABLE territories");
    $pdo->exec("TRUNCATE TABLE round_robin_tracker");
    $pdo->exec("TRUNCATE TABLE assignment_rules");
    $pdo->exec("TRUNCATE TABLE csv_imports");
    $pdo->exec("TRUNCATE TABLE audit_logs");
    $pdo->exec("TRUNCATE TABLE notifications");
    $pdo->exec("TRUNCATE TABLE files");
    $pdo->exec("TRUNCATE TABLE communications");
    $pdo->exec("TRUNCATE TABLE campaign_leads");
    $pdo->exec("TRUNCATE TABLE campaigns");
    $pdo->exec("TRUNCATE TABLE tasks");
    $pdo->exec("TRUNCATE TABLE activities");
    $pdo->exec("TRUNCATE TABLE lead_notes");
    $pdo->exec("TRUNCATE TABLE leads");
    $pdo->exec("TRUNCATE TABLE api_keys");
    $pdo->exec("TRUNCATE TABLE remember_tokens");
    $pdo->exec("TRUNCATE TABLE password_resets");
    $pdo->exec("TRUNCATE TABLE login_attempts");
    $pdo->exec("TRUNCATE TABLE users");
    // Re-seed lookup tables (they were truncated indirectly or may need refresh)
    $pdo->exec("TRUNCATE TABLE lead_statuses");
    $pdo->exec("TRUNCATE TABLE lead_sources");
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

    // Re-seed lookup tables
    $pdo->exec("
        INSERT IGNORE INTO lead_sources (name, description, is_active, display_order) VALUES
        ('Website', 'Organic website visit', 1, 1),
        ('Referral', 'Referred by existing client', 1, 2),
        ('Social Media', 'Social media campaigns', 1, 3),
        ('Cold Call', 'Outbound cold calling', 1, 4),
        ('Email Campaign', 'Email marketing campaign', 1, 5),
        ('Trade Show', 'Industry trade shows', 1, 6),
        ('Partner', 'Partner referral', 1, 7),
        ('Advertisement', 'Online/offline advertising', 1, 8),
        ('Direct Mail', 'Physical mail campaigns', 1, 9),
        ('Other', 'Other or unknown source', 1, 10)
    ");

    $pdo->exec("
        INSERT IGNORE INTO lead_statuses (name, slug, color, pipeline_order, is_won, is_lost) VALUES
        ('New', 'new', '#17a2b8', 1, 0, 0),
        ('Contacted', 'contacted', '#ffc107', 2, 0, 0),
        ('Qualified', 'qualified', '#007bff', 3, 0, 0),
        ('Proposal', 'proposal', '#6f42c1', 4, 0, 0),
        ('Negotiation', 'negotiation', '#fd7e14', 5, 0, 0),
        ('Converted', 'converted', '#28a745', 6, 1, 0),
        ('Lost', 'lost', '#dc3545', 7, 0, 1)
    ");
}

// Load model and controller classes
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Lead.php';
require_once __DIR__ . '/../models/Task.php';
require_once __DIR__ . '/../models/Campaign.php';
require_once __DIR__ . '/../models/Communication.php';
require_once __DIR__ . '/../models/FileModel.php';
require_once __DIR__ . '/../models/NotificationModel.php';
require_once __DIR__ . '/../helpers/Flash.php';
require_once __DIR__ . '/../helpers/AccessControl.php';
require_once __DIR__ . '/../helpers/AuditLog.php';
require_once __DIR__ . '/../helpers/RateLimiter.php';
require_once __DIR__ . '/../models/LeadAssignment.php';
