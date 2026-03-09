# Prompt: Lead Assignment Module for Lead Management System

## Context

You are working on an existing PHP Lead Management System at `/php-lead-management/`. The system is a plain PHP MVC application (no frameworks) using PDO/MySQL, session-based authentication, CSRF protection, and RBAC with four roles (`admin`, `sales_manager`, `sales_executive`, `viewer`).

---

## Existing Codebase Summary

### Architecture

Front controller (`public/index.php`) routes all requests via URI matching. Controllers receive a `PDO $db` instance. Models are plain classes with PDO. Views are PHP templates rendered via `require` and output buffering (`ob_start()`/`ob_get_clean()`). The layout uses `views/layouts/main.php` as the master template, which includes `views/partials/sidebar.php`, `views/partials/header.php`, and `views/partials/footer.php`. Assets are served from `assets/css/style.css` and `assets/js/app.js`. Chart.js v4.4.0 is loaded via CDN in the layout.

### Database — MySQL/MariaDB with Normalized Lookup Tables

- `users` — id (INT UNSIGNED), username, email, password, first_name, last_name, phone, avatar_url, role (ENUM: `admin`/`sales_manager`/`sales_executive`/`viewer`), is_active, last_login_at, deleted_at, created_at, updated_at
- `lead_sources` — id (INT UNSIGNED), name, description, is_active, display_order (seeded: Website, Referral, Social Media, Cold Call, Email Campaign, Trade Show, Partner, Paid Ad, Organic Search, Other)
- `lead_statuses` — id (INT UNSIGNED), name, slug, color (hex), pipeline_order, is_active, is_won, is_lost (seeded: New, Contacted, Qualified, Proposal, Negotiation, Converted, Lost)
- `leads` — id (INT UNSIGNED), first_name, last_name, email, phone, company, job_title, website, source_id (FK → lead_sources), status_id (FK → lead_statuses), priority (ENUM: Low/Medium/High/Urgent), score (INT), estimated_value (DECIMAL), **assigned_to** (FK → users), created_by (FK → users), capture_source (ENUM: manual/web_form/api/csv_import), notes, converted_at, last_contacted_at, next_follow_up_at, created_at, updated_at, deleted_at
- `activities` — id (BIGINT UNSIGNED), lead_id, user_id, type, subject, description, metadata (JSON), ip_address, created_at
- `lead_notes` — id (INT UNSIGNED), lead_id, user_id, content, is_pinned, created_at, deleted_at
- `tasks` — id (INT UNSIGNED), lead_id, assigned_to, created_by, title, description, type, priority, status (ENUM: pending/in_progress/completed/cancelled), due_date, completed_at, reminder_at, created_at, updated_at, deleted_at
- `campaigns` — id (INT UNSIGNED), name, description, type, status, budget, actual_cost, start_date, end_date, created_by, created_at, updated_at, deleted_at
- `api_keys` — id, user_id, api_key, description, permissions (JSON), is_active, created_at
- `audit_logs` — id (BIGINT UNSIGNED), user_id, action, table_name, record_id, old_values (JSON), new_values (JSON), ip_address, user_agent, created_at
- `notifications` — id, user_id, type, title, message, data (JSON), is_read, created_at
- `login_attempts`, `password_resets`, `remember_tokens`, `csv_imports` — auth & import support tables

### Key Files Already Implemented

| File | Purpose |
|------|---------|
| `config/database.php` | PDO singleton (`Database::getConnection()`, `Database::setConnection()`) |
| `models/Lead.php` | Full CRUD with normalized lookup tables. Key methods: `create($data)`, `update($id, $data)`, `findById($id)`, `findByEmail($email)`, `getFiltered($filters)`, `getSources()`, `getStatuses()`, `getSourceIdByName()`, `getStatusIdByName()`, `getDefaultStatusId()`, `logActivity()`, `addNote()`, `getNotes()`, `getTotalCount()`, `getCountByStatus()`, `getCountBySource()`, `getAgentPerformance()` |
| `models/User.php` | Auth, roles, `findById()`, `findByUsernameOrEmail()`, `authenticate()`, `getAllUsers()`, `getActiveUsers()`, `create()`, `softDelete()`, `activate()`, `deactivate()`, `validateApiKey()` |
| `models/NotificationModel.php` | `create()`, `getUnreadForUser()`, `markAsRead()`, `getForUser()` |
| `models/Task.php` | Task CRUD, `getByAssignee()`, `getByLead()` |
| `models/Campaign.php` | Campaign management |
| `models/Communication.php` | Communication log |
| `models/FileModel.php` | File attachment handling |
| `controllers/LeadController.php` | `index()`, `create()`, `store()`, `edit()`, `update()`, `view()`, `delete()`, `bulk()`, `ajaxUpdateStatus()`, `sanitizeLeadInput()`, `validateLeadInput()` |
| `controllers/AuthController.php` | Login, register, logout, CSRF, password reset, remember me. `requireAuth()`, `generateCsrfToken()`, `validateCsrfToken()`, `getUserId()`, `getUserRole()` |
| `controllers/DashboardController.php` | Dashboard with stats, charts, trends, agent performance |
| `controllers/UserController.php` | Admin user CRUD — `index()`, `create()`, `store()`, `edit()`, `update()`, `toggleActive()`, `delete()` |
| `controllers/ProfileController.php` | User self-service profile + change password |
| `controllers/CsvImportController.php` | CSV import — upload, preview, mapping, process |
| `controllers/LeadCaptureController.php` | Public web form capture |
| `helpers/AccessControl.php` | RBAC: `hasPermission()`, `requirePermission()`, `hasRole()`, `requireRole()`, `canAccessLead()`, `canEditLead()`, `getAllRoles()`, `getRoleLabel()`, `getRoleBadgeClass()` |
| `helpers/AuditLog.php` | `log(action, userId, tableName, recordId, oldValues, newValues)`, `authEvent()` — writes to `audit_logs` table |
| `helpers/Flash.php` | Session flash messages — `set()`, `get()`, `hasMessages()` |
| `helpers/RateLimiter.php` | Brute-force protection — `isAccountLocked()`, `isIpBlocked()`, `recordAttempt()` |
| `public/index.php` | Front controller with route table, `url()` helper, `BASE_URL` constant, session management |
| `api/leads.php` | REST API: CRUD + batch via `X-API-Key` auth, JSON input/output |
| `views/layouts/main.php` | Master layout (sidebar + header + footer) |
| `views/partials/sidebar.php` | Navigation sidebar with RBAC-based menu items |
| `assets/css/style.css` | Full responsive CSS (1700+ lines) with CSS variables |
| `assets/js/app.js` | Client-side JS (520+ lines) — Chart.js, AJAX, toast notifications, sidebar toggle |

### Existing RBAC Permission Map (from `helpers/AccessControl.php`)

| Permission | Admin | Sales Manager | Sales Executive | Viewer |
|---|:---:|:---:|:---:|:---:|
| `dashboard.view` | ✅ | ✅ | ✅ | ✅ |
| `dashboard.full_stats` | ✅ | ✅ | ❌ | ❌ |
| `leads.view_all` | ✅ | ✅ | ❌ | ✅ |
| `leads.view_own` | ✅ | ✅ | ✅ | ✅ |
| `leads.create` | ✅ | ✅ | ✅ | ❌ |
| `leads.edit_any` | ✅ | ✅ | ❌ | ❌ |
| `leads.edit_own` | ✅ | ✅ | ✅ | ❌ |
| `leads.delete` | ✅ | ❌ | ❌ | ❌ |
| `leads.bulk_actions` | ✅ | ✅ | ❌ | ❌ |
| **`leads.assign`** | **✅** | **✅** | **❌** | **❌** |
| `leads.export` | ✅ | ✅ | ❌ | ❌ |
| `leads.import` | ✅ | ✅ | ❌ | ❌ |
| `users.view_list` | ✅ | ✅ | ❌ | ❌ |
| `manage_users` | ✅ | ❌ | ❌ | ❌ |

### Existing `leads.assigned_to` Column

The `leads` table already has an `assigned_to INT UNSIGNED NULL` column referencing `users(id)`. Currently, lead assignment happens only via:
1. **Manual dropdown** in `views/leads/create.php` and `views/leads/edit.php` — an "Assigned To" `<select>` listing all users.
2. **Bulk actions** in `LeadController::bulk()` — limited to status updates and deletes.
3. **API** — `POST /api/leads` accepts `assigned_to` field.

There is **no automated assignment engine, no round-robin tracking, no territory mapping, no workload awareness, and no assignment history**. This module fills that gap.

### CSS Variables (from `assets/css/style.css`)

```css
:root {
    --primary: #3498db;
    --primary-dark: #2980b9;
    --primary-light: #ebf5fb;
    --success: #27ae60;
    --danger: #e74c3c;
    --warning: #f39c12;
    --info: #17a2b8;
    --dark: #2c3e50;
    --gray-900: #1a1a2e;
    --gray-800: #34495e;
    --gray-600: #6c757d;
    --gray-400: #adb5bd;
    --gray-200: #e9ecef;
    --gray-100: #f4f6f9;
    --white: #ffffff;
    --sidebar-width: 250px;
    --header-height: 60px;
    --shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    --radius: 8px;
    --radius-sm: 4px;
}
```

---

## Task

Build a **Lead Assignment Module** that provides five assignment strategies: auto-assignment, manual assignment (enhance existing), round-robin, load-based (workload-aware), and territory-based assignment. Integrate with all existing patterns — same model, controller, auth, RBAC, audit logging, activity tracking, and CSS.

---

## Requirements

### 1. Database Migration

Create `database/migrations_v5_lead_assignment.sql`:

#### 1.1 Assignment Rules Table

Stores the global and per-source assignment configuration.

```sql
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
```

**`conditions` JSON** — Defines when this rule applies. Examples:
```json
{
    "source_ids": [1, 3],
    "priorities": ["High", "Urgent"],
    "capture_sources": ["web_form"]
}
```
A rule matches if all present conditions match the incoming lead. If `conditions` is `NULL` or `{}`, the rule applies to all leads.

**`config` JSON** — Strategy-specific settings. Examples:
```json
// round_robin
{ "agent_ids": [2, 5, 8], "skip_inactive": true, "skip_at_capacity": true }

// load_based
{ "agent_ids": [2, 5, 8], "max_active_leads": 50, "weight_by_priority": true }

// territory_based
{ "fallback_strategy": "round_robin" }

// manual
{ "notify_managers": true }
```

#### 1.2 Round-Robin Tracker Table

Tracks the position pointer for round-robin cycling.

```sql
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
```

#### 1.3 Territories Table

Maps geographic regions or custom zones to sales agents.

```sql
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
```

**`match_patterns` JSON** — Patterns used to match leads to this territory. Examples:
```json
// Phone area code matching
{ "patterns": ["+1415", "+1510", "+1650"], "match_type": "prefix" }

// Email domain matching
{ "patterns": ["@company-west.com", "@westcoast.com"], "match_type": "suffix" }

// Company name keyword matching
{ "patterns": ["West Corp", "Pacific", "California"], "match_type": "contains" }

// Regex matching
{ "patterns": ["^\\+1(415|510|650)"], "match_type": "regex" }
```

#### 1.4 Territory-Agent Mapping Table

```sql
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
```

#### 1.5 Assignment History Table

Tracks every assignment and reassignment for full audit trail.

```sql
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
```

#### 1.6 Agent Capacity Table

Tracks ongoing workload metrics per agent for load-based assignment.

```sql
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
```

#### 1.7 Seed Data

```sql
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
```

#### 1.8 Rollback Script

Create `database/rollback_v5_lead_assignment.sql`:

```sql
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS assignment_history;
DROP TABLE IF EXISTS territory_agents;
DROP TABLE IF EXISTS territories;
DROP TABLE IF EXISTS round_robin_tracker;
DROP TABLE IF EXISTS agent_capacity;
DROP TABLE IF EXISTS assignment_rules;
SET FOREIGN_KEY_CHECKS = 1;
```

---

### 2. Assignment Engine Model

Create `models/LeadAssignment.php` — the core assignment engine.

```php
class LeadAssignment
{
    /** @var PDO */
    private $db;

    public function __construct(PDO $db) { /* ... */ }

    // ==================================================================
    // MAIN ASSIGNMENT ENTRY POINT
    // ==================================================================

    /**
     * Auto-assign a lead using the matching assignment rule.
     * Called after lead creation (manual, web form, API, CSV).
     *
     * 1. Find all active rules whose conditions match the lead.
     * 2. Pick the highest-priority matching rule.
     * 3. Execute the rule's strategy.
     * 4. Update leads.assigned_to.
     * 5. Record assignment_history.
     * 6. Update agent_capacity.
     * 7. Log activity on the lead.
     * 8. Notify the assigned agent (via notifications table).
     *
     * @param int   $leadId   Lead ID
     * @param array $leadData Lead data (for condition matching)
     * @return int|null Assigned user ID or null if no match
     */
    public function autoAssign(int $leadId, array $leadData): ?int { /* ... */ }

    // ==================================================================
    // MANUAL ASSIGNMENT
    // ==================================================================

    /**
     * Manually assign a lead to a specific user.
     *
     * @param int      $leadId     Lead ID
     * @param int      $userId     Target user ID
     * @param int|null $assignedBy Who is performing the assignment (current user)
     * @param string   $reason     Optional reason for reassignment
     * @return bool Success
     */
    public function manualAssign(int $leadId, int $userId, ?int $assignedBy = null, string $reason = ''): bool { /* ... */ }

    /**
     * Bulk assign multiple leads to a single user.
     *
     * @param array    $leadIds    Array of lead IDs
     * @param int      $userId     Target user ID
     * @param int|null $assignedBy Who is performing the assignment
     * @param string   $reason     Optional reason
     * @return array ['success' => int, 'failed' => int]
     */
    public function bulkAssign(array $leadIds, int $userId, ?int $assignedBy = null, string $reason = ''): array { /* ... */ }

    /**
     * Reassign all leads from one user to another.
     * Useful when an agent leaves or goes on vacation.
     *
     * @param int      $fromUserId Source user
     * @param int      $toUserId   Target user
     * @param int|null $reassignBy Who is performing
     * @param string   $reason     Reason (e.g., "Agent on leave")
     * @return int Number of leads reassigned
     */
    public function reassignAll(int $fromUserId, int $toUserId, ?int $reassignBy = null, string $reason = ''): int { /* ... */ }

    // ==================================================================
    // ROUND-ROBIN STRATEGY
    // ==================================================================

    /**
     * Assign a lead using round-robin strategy.
     *
     * Logic:
     * 1. Get the list of agent_ids from rule config (or all active sales agents if not specified).
     * 2. Look up round_robin_tracker for this rule to find last_assigned_user_id.
     * 3. Find the next agent in the list after last_assigned_user_id.
     * 4. If skip_inactive: skip users with is_active=0.
     * 5. If skip_at_capacity: skip users whose current_active_leads >= max_active_leads.
     * 6. If all agents are at capacity or unavailable, return null (leave unassigned).
     * 7. Update round_robin_tracker with new last_assigned_user_id.
     *
     * @param array $rule  The assignment_rules row
     * @param int   $leadId
     * @param array $leadData
     * @return int|null Assigned user ID
     */
    private function roundRobinAssign(array $rule, int $leadId, array $leadData): ?int { /* ... */ }

    // ==================================================================
    // LOAD-BASED STRATEGY
    // ==================================================================

    /**
     * Assign a lead to the agent with the lightest workload.
     *
     * Logic:
     * 1. Get candidate agents from rule config (or all active sales agents).
     * 2. Query agent_capacity: filter is_available=1, current_active_leads < max_active_leads, today_assignments < max_daily_assignments.
     * 3. Sort by current_active_leads ASC (lightest load first).
     * 4. If weight_by_priority is true in config and lead is High/Urgent, prefer agents with fewer high-priority leads.
     * 5. Pick the top agent.
     * 6. If all agents are at capacity, return null.
     *
     * @param array $rule
     * @param int   $leadId
     * @param array $leadData
     * @return int|null Assigned user ID
     */
    private function loadBasedAssign(array $rule, int $leadId, array $leadData): ?int { /* ... */ }

    // ==================================================================
    // TERRITORY-BASED STRATEGY
    // ==================================================================

    /**
     * Assign a lead based on territory matching.
     *
     * Logic:
     * 1. Get all active territories.
     * 2. For each territory, check if the lead matches using match_field and match_patterns.
     * 3. If a matching territory is found:
     *    a. Get agents mapped to this territory (from territory_agents).
     *    b. Pick the primary agent (is_primary=1).
     *    c. If primary is unavailable/at capacity, pick another agent from the territory.
     *    d. If territory agent has max_leads set and is at limit, skip.
     * 4. If no territory matches, use fallback_strategy from rule config (default: round_robin).
     *
     * @param array $rule
     * @param int   $leadId
     * @param array $leadData
     * @return int|null Assigned user ID
     */
    private function territoryBasedAssign(array $rule, int $leadId, array $leadData): ?int { /* ... */ }

    /**
     * Check if a lead matches a territory's patterns.
     *
     * @param array $lead      Lead data
     * @param array $territory Territory row with match_field, match_patterns
     * @return bool
     */
    private function matchesTerritory(array $lead, array $territory): bool { /* ... */ }

    // ==================================================================
    // RULE MATCHING
    // ==================================================================

    /**
     * Find the highest-priority active rule whose conditions match the lead.
     *
     * @param array $leadData
     * @return array|null Rule row or null
     */
    private function findMatchingRule(array $leadData): ?array { /* ... */ }

    /**
     * Check if a rule's conditions match a lead.
     *
     * @param array $conditions Decoded JSON conditions
     * @param array $leadData   Lead data
     * @return bool
     */
    private function ruleConditionsMatch(array $conditions, array $leadData): bool { /* ... */ }

    // ==================================================================
    // CAPACITY MANAGEMENT
    // ==================================================================

    /**
     * Recalculate current_active_leads for an agent based on actual lead count.
     * Active leads = non-deleted, non-converted, non-lost leads assigned to the user.
     *
     * @param int $userId
     * @return void
     */
    public function recalculateCapacity(int $userId): void { /* ... */ }

    /**
     * Recalculate capacity for all agents.
     *
     * @return void
     */
    public function recalculateAllCapacities(): void { /* ... */ }

    /**
     * Increment today_assignments for a user. Reset if last_assigned_at is not today.
     *
     * @param int $userId
     * @return void
     */
    private function incrementDailyAssignment(int $userId): void { /* ... */ }

    /**
     * Update agent_capacity after a lead assignment.
     *
     * @param int|null $fromUserId Previous assignee (decrement)
     * @param int      $toUserId   New assignee (increment)
     * @return void
     */
    private function updateCapacityCounts(?int $fromUserId, int $toUserId): void { /* ... */ }

    /**
     * Get capacity info for a specific agent.
     *
     * @param int $userId
     * @return array|null
     */
    public function getAgentCapacity(int $userId): ?array { /* ... */ }

    /**
     * Update capacity settings for an agent (admin/manager action).
     *
     * @param int   $userId
     * @param array $settings ['max_active_leads', 'max_daily_assignments', 'is_available', 'availability_note']
     * @return bool
     */
    public function updateAgentCapacity(int $userId, array $settings): bool { /* ... */ }

    // ==================================================================
    // ASSIGNMENT HISTORY / REPORTING
    // ==================================================================

    /**
     * Get assignment history for a lead.
     *
     * @param int $leadId
     * @return array
     */
    public function getHistoryForLead(int $leadId): array { /* ... */ }

    /**
     * Get assignment history for an agent.
     *
     * @param int $userId
     * @param int $limit
     * @return array
     */
    public function getHistoryForAgent(int $userId, int $limit = 50): array { /* ... */ }

    /**
     * Get assignment statistics: counts by type, by agent, unassigned count.
     *
     * @return array
     */
    public function getAssignmentStats(): array { /* ... */ }

    /**
     * Get count of unassigned leads (assigned_to IS NULL and not deleted/converted/lost).
     *
     * @return int
     */
    public function getUnassignedCount(): int { /* ... */ }

    // ==================================================================
    // RULE CRUD
    // ==================================================================

    /**
     * Get all assignment rules (excluding soft-deleted).
     *
     * @return array
     */
    public function getRules(): array { /* ... */ }

    /**
     * Get a single rule by ID.
     *
     * @param int $id
     * @return array|null
     */
    public function getRuleById(int $id): ?array { /* ... */ }

    /**
     * Create a new assignment rule.
     *
     * @param array $data
     * @return int|false New rule ID or false
     */
    public function createRule(array $data) { /* ... */ }

    /**
     * Update an existing assignment rule.
     *
     * @param int   $id
     * @param array $data
     * @return bool
     */
    public function updateRule(int $id, array $data): bool { /* ... */ }

    /**
     * Soft-delete a rule.
     *
     * @param int $id
     * @return bool
     */
    public function deleteRule(int $id): bool { /* ... */ }

    // ==================================================================
    // TERRITORY CRUD
    // ==================================================================

    /**
     * Get all active territories with agent counts.
     *
     * @return array
     */
    public function getTerritories(): array { /* ... */ }

    /**
     * Get a single territory by ID with its agents.
     *
     * @param int $id
     * @return array|null
     */
    public function getTerritoryById(int $id): ?array { /* ... */ }

    /**
     * Create a territory.
     *
     * @param array $data
     * @return int|false
     */
    public function createTerritory(array $data) { /* ... */ }

    /**
     * Update a territory.
     *
     * @param int   $id
     * @param array $data
     * @return bool
     */
    public function updateTerritory(int $id, array $data): bool { /* ... */ }

    /**
     * Soft-delete a territory.
     *
     * @param int $id
     * @return bool
     */
    public function deleteTerritory(int $id): bool { /* ... */ }

    /**
     * Assign an agent to a territory.
     *
     * @param int  $territoryId
     * @param int  $userId
     * @param bool $isPrimary
     * @param int|null $maxLeads
     * @return bool
     */
    public function addAgentToTerritory(int $territoryId, int $userId, bool $isPrimary = false, ?int $maxLeads = null): bool { /* ... */ }

    /**
     * Remove an agent from a territory.
     *
     * @param int $territoryId
     * @param int $userId
     * @return bool
     */
    public function removeAgentFromTerritory(int $territoryId, int $userId): bool { /* ... */ }

    // ==================================================================
    // HELPER: NOTIFICATION
    // ==================================================================

    /**
     * Notify an agent about a new lead assignment.
     *
     * @param int $userId   Agent to notify
     * @param int $leadId   Assigned lead ID
     * @param string $leadName Name of the lead
     * @return void
     */
    private function notifyAgent(int $userId, int $leadId, string $leadName): void { /* ... */ }
}
```

---

### 3. Lead Assignment Controller

Create `controllers/LeadAssignmentController.php`:

#### 3.1 Routes

| Method | Route | Action | Permission |
|--------|-------|--------|------------|
| GET | `/assignments` | Dashboard with assignment overview | `leads.assign` |
| GET | `/assignments/unassigned` | List unassigned leads | `leads.assign` |
| POST | `/assignments/assign` | Manual single assignment (AJAX) | `leads.assign` |
| POST | `/assignments/bulk-assign` | Bulk assign selected leads | `leads.assign` |
| POST | `/assignments/reassign` | Reassign all leads between agents | `leads.assign` |
| POST | `/assignments/auto-assign` | Trigger auto-assignment for unassigned leads | `leads.assign` |
| GET | `/assignments/history` | Assignment history log | `leads.assign` |
| GET | `/assignments/history/{lead_id}` | Assignment history for a specific lead | `leads.assign` |
| GET | `/assignments/rules` | List assignment rules | `leads.assign` |
| GET | `/assignments/rules/create` | Create rule form | `leads.assign` (admin only) |
| POST | `/assignments/rules/store` | Store new rule | `leads.assign` (admin only) |
| GET | `/assignments/rules/edit/{id}` | Edit rule form | `leads.assign` (admin only) |
| POST | `/assignments/rules/update/{id}` | Update rule | `leads.assign` (admin only) |
| POST | `/assignments/rules/delete/{id}` | Delete rule | `leads.assign` (admin only) |
| GET | `/assignments/territories` | List territories | `leads.assign` |
| GET | `/assignments/territories/create` | Create territory form | `leads.assign` (admin only) |
| POST | `/assignments/territories/store` | Store territory | `leads.assign` (admin only) |
| GET | `/assignments/territories/edit/{id}` | Edit territory form | `leads.assign` (admin only) |
| POST | `/assignments/territories/update/{id}` | Update territory | `leads.assign` (admin only) |
| POST | `/assignments/territories/delete/{id}` | Delete territory | `leads.assign` (admin only) |
| POST | `/assignments/territories/agents` | Add/remove agents from territory | `leads.assign` (admin only) |
| GET | `/assignments/capacity` | Agent capacity overview | `leads.assign` |
| POST | `/assignments/capacity/update` | Update agent capacity settings | `leads.assign` (admin only) |
| POST | `/assignments/capacity/recalculate` | Recalculate all agent capacities | `leads.assign` (admin only) |

#### 3.2 Controller Structure

```php
class LeadAssignmentController
{
    /** @var LeadAssignment */
    private $assignmentModel;

    /** @var Lead */
    private $leadModel;

    /** @var User */
    private $userModel;

    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->assignmentModel = new LeadAssignment($db);
        $this->leadModel = new Lead($db);
        $this->userModel = new User($db);
    }

    // ---- Assignment Dashboard ----

    /**
     * Show the assignment dashboard: overview stats, unassigned leads,
     * agent workload summary, recent assignment history.
     */
    public function index(): void { /* ... */ }

    // ---- Manual Assignment ----

    /**
     * Show unassigned leads list with bulk assignment controls.
     */
    public function unassigned(): void { /* ... */ }

    /**
     * AJAX: Assign a single lead to a user.
     * POST body: { lead_id, user_id, reason? }
     * Returns JSON.
     */
    public function assign(): void { /* ... */ }

    /**
     * Bulk assign multiple leads to a user.
     * POST body: lead_ids[], user_id, reason?
     */
    public function bulkAssign(): void { /* ... */ }

    /**
     * Reassign all leads from one agent to another.
     * POST body: from_user_id, to_user_id, reason?
     */
    public function reassign(): void { /* ... */ }

    // ---- Auto-Assignment ----

    /**
     * Trigger auto-assignment for all currently unassigned leads.
     * Processes each unassigned lead through the assignment engine.
     * Shows results: how many were assigned, which rules applied.
     */
    public function autoAssignUnassigned(): void { /* ... */ }

    // ---- History ----

    /**
     * Show assignment history log with filters (by date, agent, type).
     */
    public function history(): void { /* ... */ }

    /**
     * Show assignment history for a specific lead.
     */
    public function historyForLead(int $leadId): void { /* ... */ }

    // ---- Rules CRUD ----

    public function rules(): void { /* ... */ }
    public function createRule(): void { /* ... */ }
    public function storeRule(): void { /* ... */ }
    public function editRule(int $id): void { /* ... */ }
    public function updateRule(int $id): void { /* ... */ }
    public function deleteRule(int $id): void { /* ... */ }

    // ---- Territories CRUD ----

    public function territories(): void { /* ... */ }
    public function createTerritory(): void { /* ... */ }
    public function storeTerritory(): void { /* ... */ }
    public function editTerritory(int $id): void { /* ... */ }
    public function updateTerritory(int $id): void { /* ... */ }
    public function deleteTerritory(int $id): void { /* ... */ }
    public function manageAgents(): void { /* ... */ }

    // ---- Capacity Management ----

    public function capacity(): void { /* ... */ }
    public function updateCapacity(): void { /* ... */ }
    public function recalculate(): void { /* ... */ }
}
```

---

### 4. Auto-Assignment Integration

Hook the auto-assignment engine into all lead creation pathways so that new leads are automatically assigned as they enter the system.

#### 4.1 Manual Lead Creation (`LeadController::store()`)

After `Lead::create()` succeeds:

```php
$leadId = $this->leadModel->create($data);
if ($leadId) {
    // Auto-assign if no manual assignee was specified
    if (empty($data['assigned_to'])) {
        $assignmentModel = new LeadAssignment($this->db);
        $leadRecord = $this->leadModel->findById($leadId);
        $assignedUserId = $assignmentModel->autoAssign($leadId, $leadRecord);
        // $assignedUserId may be null if no rule matched or all agents at capacity
    }
    // ... existing activity logging ...
}
```

#### 4.2 Public Web Form (`LeadCaptureController::submit()`)

After lead creation:

```php
$leadId = $this->leadModel->create($data);
if ($leadId) {
    $assignmentModel = new LeadAssignment($this->db);
    $leadRecord = $this->leadModel->findById($leadId);
    $assignmentModel->autoAssign($leadId, $leadRecord);
    // ... existing activity logging ...
}
```

#### 4.3 API Lead Creation (`api/leads.php`)

After `POST /api/leads` creates a lead:

```php
if (empty($body['assigned_to'])) {
    require_once __DIR__ . '/../models/LeadAssignment.php';
    $assignment = new LeadAssignment($db);
    $lead = $model->findById($newLeadId);
    $assignment->autoAssign($newLeadId, $lead);
}
```

#### 4.4 CSV Import (`CsvImportController::process()`)

After each lead is created in the import loop:

```php
$leadId = $this->leadModel->create($rowData);
if ($leadId && empty($rowData['assigned_to'])) {
    $leadRecord = $this->leadModel->findById($leadId);
    $this->assignmentModel->autoAssign($leadId, $leadRecord);
}
```

---

### 5. Enhanced Manual Assignment

#### 5.1 Quick Assign from Lead List

On the leads list page (`views/leads/index.php`), add an "Assign" action button/dropdown for each row:
- Only visible when `AccessControl::hasPermission('leads.assign')` is true.
- Clicking opens a small AJAX-powered dropdown or modal showing available agents with their current workload (e.g., "John Smith — 12 active leads").
- Selecting an agent fires `POST /assignments/assign` via AJAX.
- On success, update the row in-place without page reload.

#### 5.2 Bulk Assign from Lead List

Extend the existing bulk actions dropdown on the leads list:
- Add a "Assign To..." option to the bulk actions.
- When selected, show a user picker dropdown.
- Submit fires `POST /assignments/bulk-assign`.

#### 5.3 Reassignment from Lead Detail

On the lead detail page (`views/leads/view.php`):
- Show the current assignee with an "Reassign" button (visible to admin/sales_manager).
- Clicking opens a modal with agent list + workload info + optional reason field.
- Show the full assignment history timeline at the bottom of the page.

---

### 6. RBAC Updates

Update `helpers/AccessControl.php` to add new permissions:

```php
// Add to admin permissions:
'assignments.view',
'assignments.manage_rules',
'assignments.manage_territories',
'assignments.manage_capacity',
'assignments.auto_assign',
'assignments.reassign',

// Add to sales_manager permissions:
'assignments.view',
'assignments.auto_assign',
'assignments.reassign',
```

| Permission | Admin | Sales Manager | Sales Executive | Viewer |
|---|:---:|:---:|:---:|:---:|
| `leads.assign` (existing) | ✅ | ✅ | ❌ | ❌ |
| `assignments.view` | ✅ | ✅ | ❌ | ❌ |
| `assignments.manage_rules` | ✅ | ❌ | ❌ | ❌ |
| `assignments.manage_territories` | ✅ | ❌ | ❌ | ❌ |
| `assignments.manage_capacity` | ✅ | ❌ | ❌ | ❌ |
| `assignments.auto_assign` | ✅ | ✅ | ❌ | ❌ |
| `assignments.reassign` | ✅ | ✅ | ❌ | ❌ |

---

### 7. Views

#### 7.1 Assignment Dashboard (`views/assignments/index.php`)

The main assignment overview page with:

- **Summary Cards Row:**
  - Total Unassigned Leads (count, link to unassigned list)
  - Total Assigned Today (count)
  - Auto-Assigned Today (count)
  - Manually Assigned Today (count)

- **Agent Workload Chart** — Horizontal bar chart showing each agent's current_active_leads vs max_active_leads (Chart.js).

- **Active Assignment Rules** — Table listing all active rules with: Name, Strategy (badge), Conditions summary, Priority, Status toggle.

- **Recent Assignment History** — Table with last 20 assignments: Lead Name, From (agent), To (agent), Type (badge), Rule Used, Date.

- **Quick Actions:**
  - "Auto-Assign Unassigned" button → triggers auto-assignment for all unassigned leads
  - "View Unassigned Leads" link
  - "Manage Rules" link
  - "Manage Territories" link

#### 7.2 Unassigned Leads Page (`views/assignments/unassigned.php`)

- Filtered view of leads where `assigned_to IS NULL`.
- Table with columns: Checkbox, Name, Email, Company, Source, Priority, Score, Created Date, Assign Action.
- Bulk assignment toolbar at top: Select All, "Assign Selected To" dropdown + submit.
- Individual row: "Assign" button per lead with agent picker dropdown.
- Pagination support.

#### 7.3 Assignment Rules Pages

**List (`views/assignments/rules/index.php`):**
- Table: Name, Strategy (badge — Round Robin=blue, Load Based=green, Territory=orange, Manual=gray), Conditions, Priority, Default (star icon if is_default), Status (active/inactive toggle), Actions (Edit, Delete).
- "Create New Rule" button at top.

**Create/Edit Form (`views/assignments/rules/form.php`):**
- Fields:
  - Name (text, required)
  - Description (textarea)
  - Strategy (select: Round Robin, Load Based, Territory Based, Manual)
  - Is Default (checkbox)
  - Priority (number input)
  - **Conditions Section** (dynamic, JS-driven):
    - Source Filter: multi-select of lead_sources
    - Priority Filter: multi-select checkboxes (Low, Medium, High, Urgent)
    - Capture Source Filter: multi-select checkboxes (manual, web_form, api, csv_import)
  - **Strategy Config Section** (changes based on selected strategy):
    - **Round Robin:** Agent multi-select checkbox list (shows active sales agents), "Skip Inactive" toggle, "Skip At Capacity" toggle
    - **Load Based:** Agent multi-select, Max Active Leads threshold, "Weight by Priority" toggle
    - **Territory Based:** Fallback Strategy dropdown (round_robin, load_based)
    - **Manual:** "Notify Managers" toggle
- CSRF token, submit button.

#### 7.4 Territory Management Pages

**List (`views/assignments/territories/index.php`):**
- Table: Name, Type (badge), Match Field, # Agents, Status, Actions (Edit, Delete, Manage Agents).

**Create/Edit Form (`views/assignments/territories/form.php`):**
- Fields:
  - Name (text, required)
  - Description (textarea)
  - Type (select: Region, State, City, ZIP Code, Country, Custom)
  - Match Field (select: Company, Phone, Email Domain, Custom Field)
  - Match Type (select: Prefix, Suffix, Contains, Regex)
  - Patterns (textarea — one pattern per line, converted to JSON array)
- CSRF token, submit button.

**Agent Management (`views/assignments/territories/agents.php`):**
- Territory name/description at top.
- Table of assigned agents: Name, Role Badge, Is Primary (toggle), Max Leads (editable number), Remove button.
- "Add Agent" section: User dropdown (filtered to sales_executive and sales_manager) + Is Primary checkbox + Max Leads input + Add button.

#### 7.5 Agent Capacity Page (`views/assignments/capacity.php`)

- Table of all sales agents with:
  - Name, Role, Current Active Leads / Max Active Leads (progress bar), Today's Assignments / Daily Max, Available (toggle), Availability Note, Last Assigned At.
- Editable inline or via modal: Max Active Leads, Max Daily Assignments, Available toggle, Note.
- "Recalculate All" button at top.
- Color coding: green (<70% capacity), yellow (70-90%), red (>90%).

#### 7.6 Assignment History Page (`views/assignments/history.php`)

- Filterable table: Date range, Agent (select), Assignment Type (select), Lead search.
- Columns: Date/Time, Lead Name (link), From Agent, To Agent, Type (badge), Rule Applied, Reason, Assigned By.
- Pagination.
- "Export CSV" button (for admin).

#### 7.7 Lead Detail Enhancement (`views/leads/view.php` — modify existing)

Add an "Assignment History" section to the existing lead detail page:
- Timeline-style display showing each assignment/reassignment.
- Each entry: Date, From → To, Type badge, Rule name (if auto), Reason, Assigned By.
- "Reassign" button if user has `leads.assign` permission.

---

### 8. Sidebar & Navigation

Update `views/partials/sidebar.php`:
- Add an "Assignments" section under the existing navigation (after Leads):
  ```
  📋 Assignments
      ├── Overview          → /assignments
      ├── Unassigned Leads  → /assignments/unassigned   (with badge count)
      ├── Rules             → /assignments/rules
      ├── Territories       → /assignments/territories
      ├── Agent Capacity    → /assignments/capacity
      └── History           → /assignments/history
  ```
- Only show to users with `leads.assign` or `assignments.view` permission.
- Show unassigned leads count as a badge next to "Unassigned Leads" link.

---

### 9. Dashboard Integration

Update `controllers/DashboardController.php` and `views/dashboard/index.php`:

- Add an **"Assignment Overview" widget** to the dashboard:
  - Unassigned Leads count (linked to `/assignments/unassigned`)
  - Assignments Today count
  - Most Active Rule name
  - Agent with Highest Workload

- If `AccessControl::hasPermission('leads.assign')`, show a "Leads Need Assignment" alert card when unassigned count > 0.

---

### 10. Audit Logging

Log all assignment events in `audit_logs` using `AuditLog::log()`:

| Event | Action Value | Details |
|-------|-------------|---------|
| Manual assignment | `lead_assigned_manual` | lead_id, from_user, to_user, assigned_by, reason |
| Auto assignment | `lead_assigned_auto` | lead_id, to_user, rule_id, rule_name, strategy |
| Bulk assignment | `lead_assigned_bulk` | lead_ids (count), to_user, assigned_by |
| Reassignment | `lead_reassigned` | lead_id, from_user, to_user, assigned_by, reason |
| Bulk reassignment | `leads_reassigned_bulk` | from_user, to_user, count, assigned_by, reason |
| Rule created | `assignment_rule_created` | rule_id, name, strategy |
| Rule updated | `assignment_rule_updated` | rule_id, old_values, new_values |
| Rule deleted | `assignment_rule_deleted` | rule_id, name |
| Territory created | `territory_created` | territory_id, name |
| Territory updated | `territory_updated` | territory_id, old_values, new_values |
| Territory deleted | `territory_deleted` | territory_id, name |
| Agent capacity updated | `agent_capacity_updated` | user_id, old_values, new_values |
| Auto-assign triggered | `auto_assign_triggered` | total_unassigned, successfully_assigned, failed |

Additionally, log lead activity for each assignment via `Lead::logActivity()`:
- Type: `'lead_assigned'`
- Subject: `'Lead Assigned'`
- Description: `"Lead assigned to {agent_name} via {strategy}"`

---

### 11. Notification Integration

Use the existing `notifications` table to notify agents:

| Event | Notification |
|-------|-------------|
| Lead assigned to agent | Type: `'lead_assigned'`, Title: `'New Lead Assigned'`, Message: `'Lead "{lead_name}" has been assigned to you.'`, Data: `{ "lead_id": N, "link": "/leads/view/N" }` |
| Lead reassigned away | Type: `'lead_reassigned'`, Title: `'Lead Reassigned'`, Message: `'Lead "{lead_name}" has been reassigned from you to {new_agent}.'` |
| All leads reassigned | Type: `'leads_bulk_reassigned'`, Title: `'Leads Reassigned'`, Message: `'{count} leads have been reassigned from you to {new_agent}.'` |
| Approaching capacity | Type: `'capacity_warning'`, Title: `'Nearing Lead Capacity'`, Message: `'You have {current}/{max} active leads. Nearing your capacity limit.'` |

---

### 12. API Enhancement

Extend `api/leads.php`:

#### 12.1 Auto-Assignment on API Lead Creation

When `POST /api/leads` creates a lead without `assigned_to`, trigger auto-assignment automatically (already covered in Section 4.3).

#### 12.2 Assignment API Endpoints

Add to `api/leads.php` or create a new `api/assignments.php`:

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| POST | `/api/assignments/assign` | Assign a lead: `{ "lead_id": N, "user_id": N, "reason": "..." }` | X-API-Key |
| POST | `/api/assignments/auto-assign` | Auto-assign a specific lead: `{ "lead_id": N }` | X-API-Key |
| GET | `/api/assignments/unassigned` | Get list of unassigned leads | X-API-Key |
| GET | `/api/assignments/capacity` | Get agent capacity overview | X-API-Key |

---

### 13. CSS Additions

Add to `assets/css/style.css`:

```css
/* Assignment strategy badges */
.badge-round-robin { background: var(--primary); color: var(--white); }
.badge-load-based { background: var(--success); color: var(--white); }
.badge-territory { background: var(--warning); color: var(--white); }
.badge-manual-assign { background: var(--gray-600); color: var(--white); }
.badge-auto { background: var(--info); color: var(--white); }
.badge-bulk { background: var(--dark); color: var(--white); }
.badge-reassign { background: var(--danger); color: var(--white); }

/* Agent capacity progress bar */
.capacity-bar { height: 8px; border-radius: 4px; background: var(--gray-200); overflow: hidden; }
.capacity-bar-fill { height: 100%; border-radius: 4px; transition: width 0.3s ease; }
.capacity-bar-fill.low { background: var(--success); }       /* < 70% */
.capacity-bar-fill.medium { background: var(--warning); }    /* 70-90% */
.capacity-bar-fill.high { background: var(--danger); }       /* > 90% */

/* Assignment quick-assign dropdown */
.assign-dropdown { position: relative; display: inline-block; }
.assign-dropdown-menu { position: absolute; right: 0; top: 100%; z-index: 1000; min-width: 280px; background: var(--white); border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--gray-200); display: none; }
.assign-dropdown-menu.show { display: block; }
.assign-dropdown-item { padding: 8px 16px; display: flex; justify-content: space-between; align-items: center; cursor: pointer; }
.assign-dropdown-item:hover { background: var(--gray-100); }
.assign-dropdown-item .workload { font-size: 0.8rem; color: var(--gray-600); }

/* Assignment timeline (for lead detail page) */
.assignment-timeline { position: relative; padding-left: 24px; }
.assignment-timeline::before { content: ''; position: absolute; left: 8px; top: 0; bottom: 0; width: 2px; background: var(--gray-200); }
.assignment-timeline-item { position: relative; margin-bottom: 16px; padding: 12px; background: var(--white); border-radius: var(--radius-sm); border: 1px solid var(--gray-200); }
.assignment-timeline-item::before { content: ''; position: absolute; left: -20px; top: 16px; width: 10px; height: 10px; border-radius: 50%; background: var(--primary); border: 2px solid var(--white); }

/* Unassigned leads alert */
.unassigned-alert { background: #fff3cd; border: 1px solid #ffc107; border-radius: var(--radius); padding: 12px 16px; display: flex; align-items: center; gap: 12px; margin-bottom: 20px; }
.unassigned-alert .count { font-size: 1.5rem; font-weight: 700; color: var(--warning); }

/* Rule conditions tags */
.condition-tag { display: inline-block; padding: 2px 8px; margin: 2px; border-radius: 12px; font-size: 0.75rem; background: var(--primary-light); color: var(--primary-dark); }

/* Territory type badge */
.badge-region { background: #e8f4f8; color: #2c7be5; }
.badge-state { background: #e8f8e8; color: #27ae60; }
.badge-city { background: #f8f0e8; color: #f39c12; }
.badge-zip-code { background: #f0e8f8; color: #8e44ad; }
.badge-country { background: #f8e8e8; color: #e74c3c; }
.badge-custom { background: var(--gray-200); color: var(--gray-800); }
```

---

### 14. JavaScript Additions

Add to `assets/js/app.js`:

#### 14.1 Quick-Assign Dropdown

```javascript
/**
 * Initialize quick-assign dropdowns on lead list rows.
 * Fetches agent list with workload on first click, caches result.
 * On agent selection: AJAX POST to /assignments/assign, update row.
 */
function initQuickAssign() { /* ... */ }
```

#### 14.2 Agent Workload Chart

```javascript
/**
 * Render horizontal bar chart for agent workload on assignment dashboard.
 * Shows current_active_leads (filled) vs max_active_leads (track).
 */
function renderWorkloadChart(canvasId, agents) { /* ... */ }
```

#### 14.3 Strategy Config Toggle

```javascript
/**
 * On the rule create/edit form: show/hide strategy-specific config fields
 * based on the selected strategy dropdown value.
 */
function initStrategyConfigToggle() { /* ... */ }
```

#### 14.4 Territory Pattern Preview

```javascript
/**
 * On the territory form: show a live preview of how the patterns would
 * match against sample data (entered by user in a test input).
 */
function initPatternPreview() { /* ... */ }
```

#### 14.5 Capacity Inline Edit

```javascript
/**
 * On the capacity page: enable inline editing of max_active_leads and
 * max_daily_assignments fields. Save via AJAX POST to /assignments/capacity/update.
 */
function initCapacityInlineEdit() { /* ... */ }
```

---

### 15. Routes to Add in `public/index.php`

Add a lazy-loaded controller and routes:

```php
$getLeadAssignmentController = function () use (&$leadAssignmentController, $db) {
    if (!$leadAssignmentController) {
        require_once __DIR__ . '/../controllers/LeadAssignmentController.php';
        $leadAssignmentController = new LeadAssignmentController($db);
    }
    return $leadAssignmentController;
};
```

Routes (all require auth, placed after lead routes):

```php
// ---- Assignment Routes ----
elseif ($uri === '/assignments' && $method === 'GET') {
    $getLeadAssignmentController()->index();
} elseif ($uri === '/assignments/unassigned' && $method === 'GET') {
    $getLeadAssignmentController()->unassigned();
} elseif ($uri === '/assignments/assign' && $method === 'POST') {
    $getLeadAssignmentController()->assign();
} elseif ($uri === '/assignments/bulk-assign' && $method === 'POST') {
    $getLeadAssignmentController()->bulkAssign();
} elseif ($uri === '/assignments/reassign' && $method === 'POST') {
    $getLeadAssignmentController()->reassign();
} elseif ($uri === '/assignments/auto-assign' && $method === 'POST') {
    $getLeadAssignmentController()->autoAssignUnassigned();
} elseif ($uri === '/assignments/history' && $method === 'GET') {
    $getLeadAssignmentController()->history();
} elseif (($id = $extractId('#^/assignments/history/(\d+)$#')) !== null && $method === 'GET') {
    $getLeadAssignmentController()->historyForLead($id);
} elseif ($uri === '/assignments/rules' && $method === 'GET') {
    $getLeadAssignmentController()->rules();
} elseif ($uri === '/assignments/rules/create' && $method === 'GET') {
    $getLeadAssignmentController()->createRule();
} elseif ($uri === '/assignments/rules/store' && $method === 'POST') {
    $getLeadAssignmentController()->storeRule();
} elseif (($id = $extractId('#^/assignments/rules/edit/(\d+)$#')) !== null && $method === 'GET') {
    $getLeadAssignmentController()->editRule($id);
} elseif (($id = $extractId('#^/assignments/rules/update/(\d+)$#')) !== null && $method === 'POST') {
    $getLeadAssignmentController()->updateRule($id);
} elseif (($id = $extractId('#^/assignments/rules/delete/(\d+)$#')) !== null && $method === 'POST') {
    $getLeadAssignmentController()->deleteRule($id);
} elseif ($uri === '/assignments/territories' && $method === 'GET') {
    $getLeadAssignmentController()->territories();
} elseif ($uri === '/assignments/territories/create' && $method === 'GET') {
    $getLeadAssignmentController()->createTerritory();
} elseif ($uri === '/assignments/territories/store' && $method === 'POST') {
    $getLeadAssignmentController()->storeTerritory();
} elseif (($id = $extractId('#^/assignments/territories/edit/(\d+)$#')) !== null && $method === 'GET') {
    $getLeadAssignmentController()->editTerritory($id);
} elseif (($id = $extractId('#^/assignments/territories/update/(\d+)$#')) !== null && $method === 'POST') {
    $getLeadAssignmentController()->updateTerritory($id);
} elseif (($id = $extractId('#^/assignments/territories/delete/(\d+)$#')) !== null && $method === 'POST') {
    $getLeadAssignmentController()->deleteTerritory($id);
} elseif ($uri === '/assignments/territories/agents' && $method === 'POST') {
    $getLeadAssignmentController()->manageAgents();
} elseif ($uri === '/assignments/capacity' && $method === 'GET') {
    $getLeadAssignmentController()->capacity();
} elseif ($uri === '/assignments/capacity/update' && $method === 'POST') {
    $getLeadAssignmentController()->updateCapacity();
} elseif ($uri === '/assignments/capacity/recalculate' && $method === 'POST') {
    $getLeadAssignmentController()->recalculate();
}
```

---

### 16. Testing

Create PHPUnit tests in `tests/Unit/`:

#### `tests/Unit/LeadAssignmentTest.php`

| Test | Description |
|------|-------------|
| `testManualAssignment` | Assign a lead to a user, verify `leads.assigned_to` is updated, assignment_history is created |
| `testManualAssignmentUpdatesCapacity` | After manual assign, agent_capacity.current_active_leads increments |
| `testBulkAssignment` | Assign 5 leads, all updated, 5 history records created |
| `testReassignAll` | Reassign all leads from user A to user B, verify counts |
| `testRoundRobinBasic` | 3 agents, 3 leads → each agent gets 1 lead |
| `testRoundRobinWrapsAround` | 3 agents, 6 leads → each agent gets 2 leads |
| `testRoundRobinSkipsInactiveAgent` | Agent B is inactive → skipped, A and C get leads |
| `testRoundRobinSkipsAtCapacity` | Agent A at max capacity → skipped |
| `testRoundRobinAllAtCapacity` | All agents at capacity → returns null, lead stays unassigned |
| `testLoadBasedAssignsToLightestAgent` | Agent A has 10 leads, Agent B has 5 → B gets the lead |
| `testLoadBasedRespectsMaxActiveLeads` | Agent at max_active_leads is skipped |
| `testLoadBasedRespectsDailyLimit` | Agent at max_daily_assignments is skipped |
| `testTerritoryMatchContains` | Lead with company "North Corp" matches North territory |
| `testTerritoryMatchPrefix` | Lead phone "+1415..." matches territory with prefix "+1415" |
| `testTerritoryMatchSuffix` | Lead email "user@westcoast.com" matches suffix pattern |
| `testTerritoryMatchRegex` | Regex pattern matching works |
| `testTerritoryFallbackToRoundRobin` | No territory matches → uses fallback strategy |
| `testTerritoryPrimaryAgentPreferred` | Primary agent is chosen first |
| `testRuleConditionMatchesSource` | Rule with source_ids=[1] only applies to source_id=1 leads |
| `testRuleConditionMatchesPriority` | Rule with priorities=["High"] only applies to High priority leads |
| `testRuleConditionMatchesCaptureSource` | Rule with capture_sources=["web_form"] matches web_form leads |
| `testDefaultRuleAppliesWhenNoConditionsMatch` | Default rule (is_default=1) is used as fallback |
| `testHigherPriorityRuleWins` | Two matching rules, higher priority wins |
| `testAutoAssignSelectsCorrectRule` | End-to-end: create rule + lead → correct agent assigned |
| `testAssignmentHistoryRecorded` | Every assignment creates an assignment_history row |
| `testAgentNotifiedOnAssignment` | Notification created for agent after assignment |
| `testCapacityRecalculation` | `recalculateCapacity()` computes correct count from actual leads |
| `testGetUnassignedCount` | Returns correct count of unassigned active leads |
| `testGetAssignmentStats` | Returns correct stats breakdown |
| `testRuleCRUD` | Create, read, update, delete rules |
| `testTerritoryCRUD` | Create, read, update, delete territories |
| `testTerritoryAgentCRUD` | Add, remove agents from territory |

#### `tests/Unit/LeadAssignmentControllerTest.php`

| Test | Description |
|------|-------------|
| `testAssignmentDashboardRequiresAuth` | Unauthenticated → redirect to login |
| `testAssignmentDashboardRequiresPermission` | Viewer → 403 |
| `testManualAssignViaAjax` | POST /assignments/assign returns JSON success |
| `testBulkAssignValidation` | Missing lead_ids → error |
| `testAutoAssignTriggered` | POST /assignments/auto-assign processes unassigned leads |
| `testRuleCreateRequiresAdmin` | Sales manager → 403 for rule creation |
| `testTerritoryCreateRequiresAdmin` | Sales manager → 403 for territory creation |
| `testCapacityUpdateValidation` | Invalid max_active_leads → error |

Follow existing test patterns:
- Extend `PHPUnit\Framework\TestCase`
- Use `getTestConnection()` from `tests/bootstrap.php`
- Clean up test data in `setUp()` using `cleanTestDatabase()`
- Use real database operations (integration-style)

#### Update `tests/bootstrap.php`

Add the new tables to `setupTestSchema()`:
- `assignment_rules`
- `round_robin_tracker`
- `territories`
- `territory_agents`
- `assignment_history`
- `agent_capacity`

Add to the `$tables` drop list for cleanup.

---

### 17. File Structure

```
php-lead-management/
├── controllers/
│   └── LeadAssignmentController.php    # NEW
├── models/
│   └── LeadAssignment.php              # NEW
├── views/
│   └── assignments/
│       ├── index.php                   # NEW: Assignment dashboard
│       ├── unassigned.php              # NEW: Unassigned leads list
│       ├── history.php                 # NEW: Assignment history log
│       ├── capacity.php                # NEW: Agent capacity management
│       ├── rules/
│       │   ├── index.php               # NEW: Rules list
│       │   └── form.php                # NEW: Create/edit rule form
│       └── territories/
│           ├── index.php               # NEW: Territories list
│           ├── form.php                # NEW: Create/edit territory form
│           └── agents.php              # NEW: Territory agent management
├── database/
│   ├── migrations_v5_lead_assignment.sql  # NEW
│   └── rollback_v5_lead_assignment.sql    # NEW
└── tests/
    └── Unit/
        ├── LeadAssignmentTest.php              # NEW
        └── LeadAssignmentControllerTest.php    # NEW
```

### Existing Files to Modify

| File | Changes |
|------|---------|
| `helpers/AccessControl.php` | Add `assignments.*` permissions to admin and sales_manager roles |
| `controllers/LeadController.php` | Hook auto-assignment after `store()` creates a lead with no `assigned_to` |
| `controllers/LeadCaptureController.php` | Hook auto-assignment after web form lead creation |
| `controllers/CsvImportController.php` | Hook auto-assignment after each imported lead |
| `controllers/DashboardController.php` | Add assignment overview widget data |
| `api/leads.php` | Hook auto-assignment after API lead creation without `assigned_to` |
| `public/index.php` | Add all assignment routes, lazy-load LeadAssignmentController |
| `views/partials/sidebar.php` | Add "Assignments" navigation section |
| `views/leads/index.php` | Add quick-assign dropdown per row, bulk assign option |
| `views/leads/view.php` | Add assignment history timeline section, reassign button |
| `views/dashboard/index.php` | Add assignment overview widget |
| `assets/css/style.css` | Add assignment-related styles |
| `assets/js/app.js` | Add quick-assign, workload chart, strategy toggle, capacity inline edit JS |
| `tests/bootstrap.php` | Add new tables to schema setup and cleanup |

---

### 18. Implementation Order

Follow this dependency-safe sequence:

1. **Database migration** — Create `migrations_v5_lead_assignment.sql` and `rollback_v5_lead_assignment.sql`
2. **Model** — Build `models/LeadAssignment.php` with all CRUD, strategies, and capacity management
3. **RBAC** — Update `helpers/AccessControl.php` with new permissions
4. **Controller** — Build `controllers/LeadAssignmentController.php`
5. **Integration hooks** — Wire auto-assignment into `LeadController`, `LeadCaptureController`, `CsvImportController`, `api/leads.php`
6. **Views — Assignment dashboard** — `views/assignments/index.php`
7. **Views — Unassigned leads** — `views/assignments/unassigned.php`
8. **Views — Rules CRUD** — `views/assignments/rules/`
9. **Views — Territories CRUD** — `views/assignments/territories/`
10. **Views — Capacity management** — `views/assignments/capacity.php`
11. **Views — History** — `views/assignments/history.php`
12. **Enhance lead views** — Quick assign on list, history on detail
13. **Dashboard widget** — Assignment overview on dashboard
14. **Sidebar** — Add navigation links
15. **Routes** — Register all routes in `public/index.php`
16. **CSS** — Add all assignment styles
17. **JavaScript** — Quick assign, charts, config toggles, inline edit
18. **API** — Add assignment API endpoints
19. **Tests** — Write all unit/integration tests
20. **Test bootstrap** — Update schema with new tables

---

## Constraints

- **No frameworks** — Plain PHP, no Composer dependencies (except PHPUnit for testing).
- **PHP 8.0+** compatible.
- **MySQL 5.7+** compatible.
- **No external CSS frameworks** — Custom CSS only (existing `style.css` palette: primary `#3498db`).
- Preserve existing color scheme, layout, and UX patterns.
- All files must be runnable via `php -S localhost:8000 -t public`.
- Use PDO prepared statements for **all** database queries — never interpolate user input.
- Use `htmlspecialchars($var, ENT_QUOTES, 'UTF-8')` on **all** output in views.
- Use CSRF tokens on **all** POST forms (`AuthController::generateCsrfToken()` / `validateCsrfToken()`).
- Follow PSR-12 coding standards and include PHPDoc comments on every class and method.
- Flash messages via `Flash::set()` / `Flash::get()`.
- URL generation via `url('/path')` helper.
- Audit logging via `AuditLog::log(action, userId, tableName, recordId, oldValues, newValues)`.
- Activity logging via `$leadModel->logActivity(leadId, userId, type, subject, description, metadata)`.
- Access control via `AccessControl::requirePermission('permission')`.
- Views: Use `ob_start()` / `ob_get_clean()` with `$content` variable for layout injection.
- Controller methods: `void` return type, render views via `require`.

---

## Summary of Deliverables

| # | Deliverable | Type |
|---|-------------|------|
| 1 | `database/migrations_v5_lead_assignment.sql` | SQL migration |
| 2 | `database/rollback_v5_lead_assignment.sql` | SQL rollback |
| 3 | `models/LeadAssignment.php` | New model (assignment engine) |
| 4 | `controllers/LeadAssignmentController.php` | New controller |
| 5 | `views/assignments/index.php` | Assignment dashboard view |
| 6 | `views/assignments/unassigned.php` | Unassigned leads view |
| 7 | `views/assignments/history.php` | Assignment history view |
| 8 | `views/assignments/capacity.php` | Agent capacity view |
| 9 | `views/assignments/rules/index.php` | Rules list view |
| 10 | `views/assignments/rules/form.php` | Rule create/edit form |
| 11 | `views/assignments/territories/index.php` | Territories list view |
| 12 | `views/assignments/territories/form.php` | Territory create/edit form |
| 13 | `views/assignments/territories/agents.php` | Territory agents view |
| 14 | Updated `helpers/AccessControl.php` | Add assignment permissions |
| 15 | Updated `controllers/LeadController.php` | Auto-assign hook in `store()` |
| 16 | Updated `controllers/LeadCaptureController.php` | Auto-assign hook in `submit()` |
| 17 | Updated `controllers/CsvImportController.php` | Auto-assign hook in `process()` |
| 18 | Updated `controllers/DashboardController.php` | Assignment widget data |
| 19 | Updated `api/leads.php` | Auto-assign hook + assignment endpoints |
| 20 | Updated `public/index.php` | All assignment routes |
| 21 | Updated `views/partials/sidebar.php` | Assignments navigation |
| 22 | Updated `views/leads/index.php` | Quick assign + bulk assign |
| 23 | Updated `views/leads/view.php` | Assignment history timeline |
| 24 | Updated `views/dashboard/index.php` | Assignment overview widget |
| 25 | Updated `assets/css/style.css` | Assignment styles |
| 26 | Updated `assets/js/app.js` | Assignment JS features |
| 27 | `tests/Unit/LeadAssignmentTest.php` | Model/engine tests |
| 28 | `tests/Unit/LeadAssignmentControllerTest.php` | Controller tests |
| 29 | Updated `tests/bootstrap.php` | New table schema + cleanup |
