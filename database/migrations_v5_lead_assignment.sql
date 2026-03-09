-- =================================================================
-- Lead Assignment Module - Migration v5
-- =================================================================
-- Creates tables for automated lead assignment:
--   assignment_rules, round_robin_tracker, territories,
--   territory_agents, assignment_history, agent_capacity
-- =================================================================

-- 1. Assignment Rules Table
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
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_strategy (strategy),
    INDEX idx_is_active (is_active),
    INDEX idx_is_default (is_default),
    INDEX idx_priority (priority),
    INDEX idx_deleted_at (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Round-Robin Tracker Table
CREATE TABLE IF NOT EXISTS round_robin_tracker (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rule_id INT UNSIGNED NOT NULL,
    last_assigned_user_id INT UNSIGNED NULL,
    last_assigned_at TIMESTAMP NULL DEFAULT NULL,
    cycle_count INT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (rule_id) REFERENCES assignment_rules(id) ON DELETE CASCADE,
    FOREIGN KEY (last_assigned_user_id) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE INDEX idx_rule_id (rule_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Territories Table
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Territory-Agent Mapping Table
CREATE TABLE IF NOT EXISTS territory_agents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    territory_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    max_leads INT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (territory_id) REFERENCES territories(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE INDEX idx_territory_user (territory_id, user_id),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Assignment History Table
CREATE TABLE IF NOT EXISTS assignment_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lead_id INT UNSIGNED NOT NULL,
    assigned_from INT UNSIGNED NULL,
    assigned_to INT UNSIGNED NULL,
    assigned_by INT UNSIGNED NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Agent Capacity Table
CREATE TABLE IF NOT EXISTS agent_capacity (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =================================================================
-- Seed Data
-- =================================================================

-- Default assignment rule: round-robin for all new leads
INSERT INTO assignment_rules (name, description, strategy, is_active, is_default, priority, config, created_by) VALUES
('Default Round Robin', 'Default assignment rule for all new leads', 'round_robin', 1, 1, 0, '{"skip_inactive": true, "skip_at_capacity": true}', NULL);

-- Sample territories
INSERT INTO territories (name, description, type, match_field, match_patterns) VALUES
('North Region', 'Leads from northern territories', 'region', 'company', '{"patterns": ["North", "Boston", "New York", "Chicago"], "match_type": "contains"}'),
('South Region', 'Leads from southern territories', 'region', 'company', '{"patterns": ["South", "Miami", "Houston", "Atlanta"], "match_type": "contains"}'),
('West Region', 'Leads from western territories', 'region', 'company', '{"patterns": ["West", "San Francisco", "Los Angeles", "Seattle"], "match_type": "contains"}');

-- Initialize agent_capacity for existing active users with role sales_executive or sales_manager
INSERT INTO agent_capacity (user_id, max_active_leads, current_active_leads, is_available)
SELECT id, 50, 0, 1 FROM users WHERE role IN ('sales_executive', 'sales_manager') AND is_active = 1 AND deleted_at IS NULL
ON DUPLICATE KEY UPDATE user_id = user_id;
