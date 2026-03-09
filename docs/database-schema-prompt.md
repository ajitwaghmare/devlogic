# Development Prompt: Scalable MySQL Database Schema for Lead Management System

## Objective

Design and implement a production-grade, scalable MySQL database schema for a Lead Management System. The schema must support multi-user lead tracking, campaign management, task scheduling, communication logging, file attachments, and real-time notifications — all with full audit trails, proper indexing, and referential integrity.

---

## Current State

The system has 4 existing tables (`users`, `leads`, `lead_activities`, `api_keys`) serving basic lead CRUD and authentication. This prompt defines the expanded schema that replaces and extends those tables into a fully normalized, enterprise-ready design.

**Existing tables to migrate/extend:**
- `users` — basic auth with username/email/password/role
- `leads` — lead records with ENUM-based source/status/priority
- `lead_activities` — simple action log
- `api_keys` — REST API authentication

---

## Requirements

### General Constraints

- **Engine:** InnoDB (all tables) for transaction support and foreign key enforcement
- **Charset:** `utf8mb4` / `utf8mb4_unicode_ci` for full Unicode support
- **Timestamps:** Every table must include `created_at` and `updated_at` columns using `TIMESTAMP DEFAULT CURRENT_TIMESTAMP` and `ON UPDATE CURRENT_TIMESTAMP`
- **Soft Deletes:** Tables with user-facing data must include `deleted_at TIMESTAMP NULL DEFAULT NULL` for soft-delete support
- **Primary Keys:** Auto-incrementing `INT UNSIGNED` (`BIGINT UNSIGNED` for high-volume tables like `activities`, `audit_logs`, `notifications`)
- **Foreign Keys:** All relationships must have explicit `FOREIGN KEY` constraints with appropriate `ON DELETE` behavior (`CASCADE`, `SET NULL`, or `RESTRICT`)
- **Indexing:** Composite and single-column indexes on all columns used in `WHERE`, `JOIN`, `ORDER BY`, and `GROUP BY` clauses
- **ENUM Avoidance:** Use normalized lookup/reference tables (`lead_sources`, `lead_statuses`) instead of ENUM columns for flexibility — existing ENUM values must be migrated as seed data

---

## Table Specifications

### 1. `users`

Stores all system users (admins, managers, agents).

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | INT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | Unique user ID |
| `username` | VARCHAR(50) | NOT NULL, UNIQUE | Login username |
| `email` | VARCHAR(100) | NOT NULL, UNIQUE | User email address |
| `password` | VARCHAR(255) | NOT NULL | bcrypt-hashed password |
| `first_name` | VARCHAR(50) | NOT NULL | First name |
| `last_name` | VARCHAR(50) | NOT NULL | Last name |
| `phone` | VARCHAR(20) | NULL | Contact phone |
| `avatar_url` | VARCHAR(500) | NULL | Profile image URL |
| `role` | ENUM('admin','manager','agent') | NOT NULL DEFAULT 'agent' | System role |
| `is_active` | TINYINT(1) | NOT NULL DEFAULT 1 | Account active flag |
| `last_login_at` | TIMESTAMP | NULL | Last successful login |
| `email_verified_at` | TIMESTAMP | NULL | Email verification timestamp |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | Record creation |
| `updated_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP ON UPDATE | Last modification |
| `deleted_at` | TIMESTAMP | NULL DEFAULT NULL | Soft delete marker |

**Indexes:**
- `UNIQUE idx_username (username)`
- `UNIQUE idx_email (email)`
- `INDEX idx_role (role)`
- `INDEX idx_is_active (is_active)`
- `INDEX idx_deleted_at (deleted_at)`

---

### 2. `lead_sources`

Normalized lookup table replacing the `source` ENUM on `leads`.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | INT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | Source ID |
| `name` | VARCHAR(100) | NOT NULL, UNIQUE | Source name (e.g., Website, Referral) |
| `description` | VARCHAR(255) | NULL | Optional description |
| `is_active` | TINYINT(1) | NOT NULL DEFAULT 1 | Whether source is selectable |
| `display_order` | INT | NOT NULL DEFAULT 0 | Sort order in dropdowns |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |
| `updated_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP ON UPDATE | |

**Seed data:** Website, Referral, Social Media, Cold Call, Email Campaign, Trade Show, Partner, Paid Ad, Organic Search, Other

---

### 3. `lead_statuses`

Normalized lookup table replacing the `status` ENUM on `leads`. Supports pipeline stage ordering and visual indicators.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | INT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | Status ID |
| `name` | VARCHAR(100) | NOT NULL, UNIQUE | Status label (e.g., New, Contacted) |
| `slug` | VARCHAR(100) | NOT NULL, UNIQUE | URL-safe identifier |
| `color` | VARCHAR(7) | NOT NULL DEFAULT '#6c757d' | Hex color code for UI badges |
| `pipeline_order` | INT | NOT NULL DEFAULT 0 | Position in the sales pipeline |
| `is_active` | TINYINT(1) | NOT NULL DEFAULT 1 | Whether status is selectable |
| `is_won` | TINYINT(1) | NOT NULL DEFAULT 0 | Marks "Converted" type statuses |
| `is_lost` | TINYINT(1) | NOT NULL DEFAULT 0 | Marks "Lost" type statuses |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |
| `updated_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP ON UPDATE | |

**Seed data (with pipeline_order):**
1. New (#17a2b8) → 2. Contacted (#ffc107) → 3. Qualified (#007bff) → 4. Proposal (#6f42c1) → 5. Negotiation (#fd7e14) → 6. Converted (#28a745, is_won=1) → 7. Lost (#dc3545, is_lost=1)

**Indexes:**
- `UNIQUE idx_slug (slug)`
- `INDEX idx_pipeline_order (pipeline_order)`

---

### 4. `leads`

Core table storing all lead/prospect records. References normalized lookup tables.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | INT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | Lead ID |
| `first_name` | VARCHAR(100) | NOT NULL | Lead first name |
| `last_name` | VARCHAR(100) | NULL | Lead last name |
| `email` | VARCHAR(150) | NOT NULL | Lead email |
| `phone` | VARCHAR(20) | NULL | Phone number |
| `company` | VARCHAR(150) | NULL | Company name |
| `job_title` | VARCHAR(100) | NULL | Lead's job title |
| `website` | VARCHAR(255) | NULL | Company/personal website |
| `source_id` | INT UNSIGNED | NULL | FK → lead_sources.id |
| `status_id` | INT UNSIGNED | NOT NULL | FK → lead_statuses.id (default: "New") |
| `priority` | ENUM('Low','Medium','High','Urgent') | NOT NULL DEFAULT 'Medium' | Lead priority |
| `score` | INT | NOT NULL DEFAULT 0 | Lead score (0–100) for qualification |
| `estimated_value` | DECIMAL(12,2) | NULL | Estimated deal value |
| `assigned_to` | INT UNSIGNED | NULL | FK → users.id (assigned agent/manager) |
| `created_by` | INT UNSIGNED | NULL | FK → users.id (who created the lead) |
| `converted_at` | TIMESTAMP | NULL | When the lead was converted |
| `last_contacted_at` | TIMESTAMP | NULL | Last outreach timestamp |
| `next_follow_up_at` | TIMESTAMP | NULL | Scheduled next follow-up |
| `notes` | TEXT | NULL | General notes |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |
| `updated_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP ON UPDATE | |
| `deleted_at` | TIMESTAMP | NULL DEFAULT NULL | Soft delete |

**Foreign Keys:**
```sql
FOREIGN KEY (source_id) REFERENCES lead_sources(id) ON DELETE SET NULL,
FOREIGN KEY (status_id) REFERENCES lead_statuses(id) ON DELETE RESTRICT,
FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
```

**Indexes:**
- `INDEX idx_status_id (status_id)`
- `INDEX idx_source_id (source_id)`
- `INDEX idx_priority (priority)`
- `INDEX idx_assigned_to (assigned_to)`
- `INDEX idx_created_by (created_by)`
- `INDEX idx_score (score)`
- `INDEX idx_deleted_at (deleted_at)`
- `INDEX idx_next_follow_up (next_follow_up_at)`
- `INDEX idx_converted_at (converted_at)`
- `INDEX idx_email (email)`
- `FULLTEXT idx_search (first_name, last_name, email, company)` — for text search

---

### 5. `lead_notes`

Threaded notes/comments on leads, separate from the general `notes` field.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | INT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | Note ID |
| `lead_id` | INT UNSIGNED | NOT NULL | FK → leads.id |
| `user_id` | INT UNSIGNED | NULL | FK → users.id (author) |
| `content` | TEXT | NOT NULL | Note body (supports markdown) |
| `is_pinned` | TINYINT(1) | NOT NULL DEFAULT 0 | Pin important notes to top |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |
| `updated_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP ON UPDATE | |
| `deleted_at` | TIMESTAMP | NULL DEFAULT NULL | Soft delete |

**Foreign Keys:**
```sql
FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
```

**Indexes:**
- `INDEX idx_lead_id (lead_id)`
- `INDEX idx_user_id (user_id)`
- `INDEX idx_pinned_lead (is_pinned, lead_id)`

---

### 6. `activities`

Comprehensive activity/event log tracking all system interactions (replaces `lead_activities`).

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | Activity ID |
| `lead_id` | INT UNSIGNED | NULL | FK → leads.id (NULL for non-lead activities) |
| `user_id` | INT UNSIGNED | NULL | FK → users.id (who performed the action) |
| `type` | VARCHAR(50) | NOT NULL | Activity type: `status_change`, `note_added`, `email_sent`, `call_logged`, `task_completed`, `file_uploaded`, `lead_created`, `lead_updated`, `lead_deleted`, `lead_assigned` |
| `subject` | VARCHAR(255) | NOT NULL | Short summary (e.g., "Status changed from New to Contacted") |
| `description` | TEXT | NULL | Detailed description |
| `metadata` | JSON | NULL | Structured data (old/new values, extra context) |
| `ip_address` | VARCHAR(45) | NULL | User's IP address (IPv6 compatible) |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |

**Foreign Keys:**
```sql
FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
```

**Indexes:**
- `INDEX idx_lead_id (lead_id)`
- `INDEX idx_user_id (user_id)`
- `INDEX idx_type (type)`
- `INDEX idx_created_at (created_at)`
- `INDEX idx_lead_type (lead_id, type)` — composite for filtered activity feeds

**Example `metadata` JSON:**
```json
{
  "old_status": "New",
  "new_status": "Contacted",
  "old_assigned_to": null,
  "new_assigned_to": 3
}
```

---

### 7. `tasks`

Follow-up tasks, reminders, and to-dos associated with leads.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | INT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | Task ID |
| `lead_id` | INT UNSIGNED | NULL | FK → leads.id |
| `assigned_to` | INT UNSIGNED | NULL | FK → users.id (task owner) |
| `created_by` | INT UNSIGNED | NULL | FK → users.id (task creator) |
| `title` | VARCHAR(255) | NOT NULL | Task title |
| `description` | TEXT | NULL | Detailed task description |
| `type` | VARCHAR(50) | NOT NULL DEFAULT 'follow_up' | `follow_up`, `call`, `meeting`, `email`, `demo`, `other` |
| `priority` | ENUM('Low','Medium','High','Urgent') | NOT NULL DEFAULT 'Medium' | Task priority |
| `status` | ENUM('pending','in_progress','completed','cancelled') | NOT NULL DEFAULT 'pending' | Task status |
| `due_date` | DATETIME | NULL | When the task is due |
| `completed_at` | TIMESTAMP | NULL | When the task was completed |
| `reminder_at` | DATETIME | NULL | When to send a reminder notification |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |
| `updated_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP ON UPDATE | |
| `deleted_at` | TIMESTAMP | NULL DEFAULT NULL | Soft delete |

**Foreign Keys:**
```sql
FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
```

**Indexes:**
- `INDEX idx_lead_id (lead_id)`
- `INDEX idx_assigned_to (assigned_to)`
- `INDEX idx_status (status)`
- `INDEX idx_due_date (due_date)`
- `INDEX idx_reminder_at (reminder_at)`
- `INDEX idx_assigned_status_due (assigned_to, status, due_date)` — composite for "my open tasks" queries

---

### 8. `campaigns`

Marketing campaigns that generate leads.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | INT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | Campaign ID |
| `name` | VARCHAR(150) | NOT NULL | Campaign name |
| `description` | TEXT | NULL | Campaign description/goals |
| `type` | VARCHAR(50) | NOT NULL | `email`, `social`, `ppc`, `event`, `webinar`, `content`, `other` |
| `status` | ENUM('draft','active','paused','completed','cancelled') | NOT NULL DEFAULT 'draft' | Campaign lifecycle status |
| `budget` | DECIMAL(12,2) | NULL | Campaign budget |
| `actual_cost` | DECIMAL(12,2) | NULL | Actual spend |
| `start_date` | DATE | NULL | Campaign start date |
| `end_date` | DATE | NULL | Campaign end date |
| `target_leads` | INT | NULL | Target number of leads |
| `created_by` | INT UNSIGNED | NULL | FK → users.id |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |
| `updated_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP ON UPDATE | |
| `deleted_at` | TIMESTAMP | NULL DEFAULT NULL | Soft delete |

**Indexes:**
- `INDEX idx_status (status)`
- `INDEX idx_type (type)`
- `INDEX idx_dates (start_date, end_date)`
- `INDEX idx_created_by (created_by)`

**Junction table — `campaign_leads`:**

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `campaign_id` | INT UNSIGNED | NOT NULL, FK → campaigns.id ON DELETE CASCADE | |
| `lead_id` | INT UNSIGNED | NOT NULL, FK → leads.id ON DELETE CASCADE | |
| `added_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | When lead was linked |
| `response_status` | VARCHAR(50) | NULL | `sent`, `opened`, `clicked`, `responded`, `converted` |

**Primary Key:** `PRIMARY KEY (campaign_id, lead_id)`

**Indexes:**
- `INDEX idx_lead_id (lead_id)`
- `INDEX idx_response_status (response_status)`

---

### 9. `communications`

Log of all communications with leads (emails, calls, meetings, SMS).

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | INT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | Communication ID |
| `lead_id` | INT UNSIGNED | NOT NULL | FK → leads.id |
| `user_id` | INT UNSIGNED | NULL | FK → users.id (who communicated) |
| `type` | VARCHAR(30) | NOT NULL | `email`, `phone_call`, `meeting`, `sms`, `video_call`, `in_person` |
| `direction` | ENUM('inbound','outbound') | NOT NULL DEFAULT 'outbound' | Communication direction |
| `subject` | VARCHAR(255) | NULL | Subject line / call summary |
| `body` | TEXT | NULL | Full message body / call notes |
| `duration_seconds` | INT | NULL | Call/meeting duration |
| `outcome` | VARCHAR(100) | NULL | `answered`, `voicemail`, `no_answer`, `interested`, `not_interested`, `follow_up_scheduled` |
| `scheduled_at` | DATETIME | NULL | For scheduled meetings/calls |
| `communicated_at` | TIMESTAMP | NOT NULL DEFAULT CURRENT_TIMESTAMP | When the communication occurred |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |
| `updated_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP ON UPDATE | |

**Foreign Keys:**
```sql
FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
```

**Indexes:**
- `INDEX idx_lead_id (lead_id)`
- `INDEX idx_user_id (user_id)`
- `INDEX idx_type (type)`
- `INDEX idx_direction (direction)`
- `INDEX idx_communicated_at (communicated_at)`
- `INDEX idx_lead_type_date (lead_id, type, communicated_at)` — composite for communication timeline

---

### 10. `files`

File attachments linked to leads, notes, or communications.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | INT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | File ID |
| `lead_id` | INT UNSIGNED | NULL | FK → leads.id |
| `uploaded_by` | INT UNSIGNED | NULL | FK → users.id |
| `file_name` | VARCHAR(255) | NOT NULL | Original filename |
| `file_path` | VARCHAR(500) | NOT NULL | Server storage path |
| `file_size` | INT UNSIGNED | NOT NULL | Size in bytes |
| `mime_type` | VARCHAR(100) | NOT NULL | MIME type (e.g., application/pdf) |
| `category` | VARCHAR(50) | NULL | `proposal`, `contract`, `invoice`, `screenshot`, `document`, `other` |
| `entity_type` | VARCHAR(50) | NULL | Polymorphic: `lead`, `note`, `communication` |
| `entity_id` | INT UNSIGNED | NULL | Polymorphic: ID of the parent record |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |
| `updated_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP ON UPDATE | |
| `deleted_at` | TIMESTAMP | NULL DEFAULT NULL | Soft delete |

**Foreign Keys:**
```sql
FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
```

**Indexes:**
- `INDEX idx_lead_id (lead_id)`
- `INDEX idx_uploaded_by (uploaded_by)`
- `INDEX idx_entity (entity_type, entity_id)` — polymorphic lookup
- `INDEX idx_category (category)`
- `INDEX idx_mime_type (mime_type)`

---

### 11. `notifications`

In-app notifications for users (task reminders, lead assignments, status changes).

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | Notification ID |
| `user_id` | INT UNSIGNED | NOT NULL | FK → users.id (recipient) |
| `type` | VARCHAR(50) | NOT NULL | `lead_assigned`, `task_due`, `status_changed`, `note_added`, `mention`, `system` |
| `title` | VARCHAR(255) | NOT NULL | Notification headline |
| `message` | TEXT | NULL | Notification body |
| `entity_type` | VARCHAR(50) | NULL | Polymorphic: `lead`, `task`, `communication` |
| `entity_id` | INT UNSIGNED | NULL | Polymorphic: ID of related record |
| `is_read` | TINYINT(1) | NOT NULL DEFAULT 0 | Read status |
| `read_at` | TIMESTAMP | NULL | When notification was read |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |

**Foreign Keys:**
```sql
FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
```

**Indexes:**
- `INDEX idx_user_id (user_id)`
- `INDEX idx_user_read (user_id, is_read)` — composite for "unread count" badge
- `INDEX idx_type (type)`
- `INDEX idx_entity (entity_type, entity_id)`
- `INDEX idx_created_at (created_at)`

---

### 12. `audit_logs`

Immutable audit trail of all data-modifying operations across the system.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | Audit log ID |
| `user_id` | INT UNSIGNED | NULL | FK → users.id (who made the change) |
| `action` | VARCHAR(20) | NOT NULL | `INSERT`, `UPDATE`, `DELETE`, `SOFT_DELETE`, `RESTORE` |
| `table_name` | VARCHAR(64) | NOT NULL | Which table was modified |
| `record_id` | INT UNSIGNED | NOT NULL | Primary key of the modified record |
| `old_values` | JSON | NULL | Previous column values (for UPDATE/DELETE) |
| `new_values` | JSON | NULL | New column values (for INSERT/UPDATE) |
| `ip_address` | VARCHAR(45) | NULL | User's IP address |
| `user_agent` | VARCHAR(500) | NULL | Browser/client user agent string |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |

**Indexes:**
- `INDEX idx_user_id (user_id)`
- `INDEX idx_table_record (table_name, record_id)` — look up history for a specific record
- `INDEX idx_action (action)`
- `INDEX idx_created_at (created_at)`
- `INDEX idx_table_name (table_name)`

**Example rows:**
```json
// UPDATE on leads table
{
  "action": "UPDATE",
  "table_name": "leads",
  "record_id": 42,
  "old_values": {"status_id": 1, "assigned_to": null},
  "new_values": {"status_id": 3, "assigned_to": 5}
}

// SOFT_DELETE on leads table
{
  "action": "SOFT_DELETE",
  "table_name": "leads",
  "record_id": 42,
  "old_values": {"deleted_at": null},
  "new_values": {"deleted_at": "2026-03-06 14:30:00"}
}
```

---

### 13. `api_keys` (existing, enhanced)

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | INT UNSIGNED AUTO_INCREMENT | PRIMARY KEY | Key ID |
| `user_id` | INT UNSIGNED | NULL | FK → users.id ON DELETE CASCADE |
| `api_key` | VARCHAR(64) | NOT NULL, UNIQUE | The API key string |
| `description` | VARCHAR(255) | NULL | Purpose of the key |
| `permissions` | JSON | NULL | Allowed actions: `{"leads": ["read","write"], "reports": ["read"]}` |
| `is_active` | TINYINT(1) | NOT NULL DEFAULT 1 | Active flag |
| `expires_at` | TIMESTAMP | NULL | Expiration date |
| `last_used_at` | TIMESTAMP | NULL | Last usage timestamp |
| `created_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP | |
| `updated_at` | TIMESTAMP | DEFAULT CURRENT_TIMESTAMP ON UPDATE | |

**Indexes:**
- `UNIQUE idx_api_key (api_key)`
- `INDEX idx_user_id (user_id)`
- `INDEX idx_is_active (is_active)`

---

## Entity Relationship Diagram (Text)

```
users ──────────┬──── 1:N ────→ leads (assigned_to, created_by)
                ├──── 1:N ────→ lead_notes (user_id)
                ├──── 1:N ────→ activities (user_id)
                ├──── 1:N ────→ tasks (assigned_to, created_by)
                ├──── 1:N ────→ communications (user_id)
                ├──── 1:N ────→ files (uploaded_by)
                ├──── 1:N ────→ notifications (user_id)
                ├──── 1:N ────→ audit_logs (user_id)
                ├──── 1:N ────→ campaigns (created_by)
                └──── 1:N ────→ api_keys (user_id)

lead_sources ── 1:N ────→ leads (source_id)
lead_statuses ─ 1:N ────→ leads (status_id)

leads ──────────┬──── 1:N ────→ lead_notes (lead_id)
                ├──── 1:N ────→ activities (lead_id)
                ├──── 1:N ────→ tasks (lead_id)
                ├──── 1:N ────→ communications (lead_id)
                ├──── 1:N ────→ files (lead_id)
                └──── M:N ────→ campaigns (via campaign_leads)

campaigns ───── M:N ────→ leads (via campaign_leads)
```

---

## Migration Execution Order

Tables must be created in dependency order:

```
1. users
2. lead_sources
3. lead_statuses
4. leads              (depends on: users, lead_sources, lead_statuses)
5. lead_notes         (depends on: leads, users)
6. activities         (depends on: leads, users)
7. tasks              (depends on: leads, users)
8. campaigns          (depends on: users)
9. campaign_leads     (depends on: campaigns, leads)
10. communications    (depends on: leads, users)
11. files             (depends on: leads, users)
12. notifications     (depends on: users)
13. audit_logs        (depends on: users)
14. api_keys          (depends on: users)
```

---

## Data Migration Plan (Existing → New Schema)

### Step 1: Create lookup tables and seed data
```sql
-- Migrate ENUM values to lead_sources
INSERT INTO lead_sources (name) VALUES
('Website'), ('Referral'), ('Social Media'), ('Cold Call'),
('Email Campaign'), ('Trade Show'), ('Partner'), ('Paid Ad'),
('Organic Search'), ('Other');

-- Migrate ENUM values to lead_statuses
INSERT INTO lead_statuses (name, slug, color, pipeline_order, is_won, is_lost) VALUES
('New', 'new', '#17a2b8', 1, 0, 0),
('Contacted', 'contacted', '#ffc107', 2, 0, 0),
('Qualified', 'qualified', '#007bff', 3, 0, 0),
('Proposal', 'proposal', '#6f42c1', 4, 0, 0),
('Negotiation', 'negotiation', '#fd7e14', 5, 0, 0),
('Converted', 'converted', '#28a745', 6, 1, 0),
('Lost', 'lost', '#dc3545', 7, 0, 1);
```

### Step 2: Migrate leads data
```sql
-- Map old ENUM source values to lead_sources.id
UPDATE leads_new ln
JOIN leads_old lo ON ln.id = lo.id
JOIN lead_sources ls ON ls.name = lo.source
SET ln.source_id = ls.id;

-- Map old ENUM status values to lead_statuses.id
UPDATE leads_new ln
JOIN leads_old lo ON ln.id = lo.id
JOIN lead_statuses lst ON lst.name = lo.status
SET ln.status_id = lst.id;
```

### Step 3: Migrate lead_activities → activities
```sql
INSERT INTO activities (lead_id, user_id, type, subject, description, created_at)
SELECT lead_id, user_id, 'lead_updated', action, details, created_at
FROM lead_activities;
```

---

## Seed Data Requirements

After schema creation, insert the following baseline data:

1. **Default admin user** — username: `admin`, password: `admin123` (bcrypt hashed), role: `admin`
2. **Lead sources** — 10 default sources (listed above)
3. **Lead statuses** — 7 pipeline stages with colors and order (listed above)
4. **Default API key** — linked to admin user
5. **Sample leads** — 5-10 sample leads across different statuses for development/testing
6. **Sample tasks** — 3-5 tasks linked to sample leads

---

## Key Query Patterns to Optimize For

The schema indexes are designed to support these common queries efficiently:

| Query Pattern | Tables Involved | Key Indexes |
|---------------|-----------------|-------------|
| Lead list with filters + pagination | leads, lead_statuses, lead_sources, users | idx_status_id, idx_source_id, idx_assigned_to, idx_deleted_at |
| Full-text lead search | leads | FULLTEXT idx_search |
| Dashboard: count by status | leads, lead_statuses | idx_status_id |
| Dashboard: leads this week/month | leads | idx_created_at (on created_at) |
| My open tasks (agent view) | tasks | idx_assigned_status_due |
| Lead activity timeline | activities | idx_lead_id, idx_created_at |
| Communication history for lead | communications | idx_lead_type_date |
| Unread notification count | notifications | idx_user_read |
| Audit trail for record | audit_logs | idx_table_record |
| Campaign ROI (leads per campaign) | campaigns, campaign_leads, leads | campaign_leads PK, idx_lead_id |
| Overdue tasks | tasks | idx_due_date, idx_status |
| Lead conversion rate | leads, lead_statuses | idx_status_id, is_won/is_lost flags |

---

## Performance & Scalability Considerations

1. **Partitioning** — For tables expected to exceed 10M rows (`activities`, `audit_logs`, `notifications`), consider RANGE partitioning by `created_at` (monthly or quarterly)
2. **Archival** — Implement a policy to move `audit_logs` and `notifications` older than 12 months to archive tables
3. **JSON columns** — `metadata`, `old_values`, `new_values`, `permissions` use native MySQL JSON type for structured queries with `JSON_EXTRACT()`
4. **Read replicas** — Dashboard/reporting queries should target read replicas in production
5. **Connection pooling** — Use persistent PDO connections or a connection pooler for high concurrency
6. **Query caching** — Cache dashboard aggregate queries (status counts, conversion rates) with 5-minute TTL

---

## Validation Rules (Application Layer)

| Field | Validation |
|-------|-----------|
| `users.email` | RFC 5322 format, unique |
| `users.password` | Minimum 8 chars, bcrypt hashed |
| `leads.email` | RFC 5322 format |
| `leads.phone` | E.164 format or local format |
| `leads.score` | Integer 0–100 |
| `leads.estimated_value` | Positive decimal |
| `tasks.due_date` | Must be in the future on creation |
| `files.mime_type` | Whitelist: pdf, doc, docx, xls, xlsx, jpg, png, gif |
| `files.file_size` | Max 10 MB |
| `api_keys.api_key` | 64-char cryptographically random string |

---

## Deliverables

1. **`database/migrations_v2.sql`** — Complete SQL migration script with all tables, foreign keys, indexes, and seed data
2. **`database/rollback_v2.sql`** — Rollback script to drop new tables in reverse dependency order
3. **`database/migrate_data.sql`** — Data migration script from existing schema to new schema
4. **Updated `config/database.php`** — Any new connection configuration
5. **Updated models** — `Lead.php`, `User.php` updated to use new schema; new models for `Task`, `Campaign`, `Communication`, `File`, `Notification`
6. **Updated controllers** — Adjusted to work with normalized lookup tables instead of ENUMs
7. **Test coverage** — Unit tests for all new models and schema validations
