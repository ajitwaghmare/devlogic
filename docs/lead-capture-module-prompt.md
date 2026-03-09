# Prompt: Build a Lead Capture Module (Multi-Channel Ingestion)

## Context

You are working on an existing PHP Lead Management System at `/php-lead-management/`. The system is a plain PHP MVC application (no frameworks) using PDO/MySQL, session-based authentication, CSRF protection, and RBAC with four roles (`admin`, `sales_manager`, `sales_executive`, `viewer`).

### Existing Codebase Summary

**Architecture:** Front controller (`public/index.php`) routes all requests via URI matching. Controllers receive a `PDO $db` instance. Models are plain classes with PDO. Views are PHP templates rendered via `require`. Assets served from `assets/css/` and `assets/js/`.

**Database:** MySQL/MariaDB with normalized lookup tables:
- `users` — id, username, email, password, first_name, last_name, role (ENUM: admin/sales_manager/sales_executive/viewer), is_active, deleted_at
- `lead_sources` — id, name, description, is_active, display_order (seeded: Website, Referral, Social Media, Cold Call, Email Campaign, Trade Show, Partner, Paid Ad, Organic Search, Other)
- `lead_statuses` — id, name, slug, color, pipeline_order, is_won, is_lost (seeded: New, Contacted, Qualified, Proposal, Negotiation, Converted, Lost)
- `leads` — id, first_name, last_name, email, phone, company, job_title, website, source_id (FK → lead_sources), status_id (FK → lead_statuses), priority (ENUM: Low/Medium/High/Urgent), score, estimated_value, assigned_to (FK → users), created_by (FK → users), notes, converted_at, last_contacted_at, next_follow_up_at, created_at, updated_at, deleted_at
- `activities` — id, lead_id, user_id, type, subject, description, metadata (JSON), ip_address, created_at
- `lead_notes` — id, lead_id, user_id, content, is_pinned, created_at, deleted_at
- `api_keys` — id, user_id, api_key (VARCHAR 64, UNIQUE), description, permissions (JSON), is_active, created_at
- `audit_logs` — id, user_id (FK → users), action, table_name, record_id, old_values (JSON), new_values (JSON), ip_address, user_agent, created_at
- `login_attempts`, `password_resets`, `remember_tokens` — auth support tables

**Key Files Already Implemented:**

| File | Purpose |
|------|---------|
| `config/database.php` | PDO singleton (`Database::getConnection()`, `Database::setConnection()`) |
| `models/Lead.php` | Full CRUD, `getSources()`, `getStatuses()`, `getSourceIdByName()`, `getStatusIdByName()`, `getDefaultStatusId()`, `create($data)`, `update()`, `getFiltered()`, `logActivity()`, `addNote()`, `getNotes()` |
| `models/User.php` | Auth, roles, `findById()`, `findByUsernameOrEmail()`, `authenticate()`, `getAllUsers()`, `getActiveUsers()`, `validateApiKey()` |
| `controllers/LeadController.php` | `index()`, `create()`, `store()`, `edit()`, `update()`, `view()`, `delete()`, `bulk()`, `ajaxUpdateStatus()`, `sanitizeLeadInput()`, `validateLeadInput()` |
| `controllers/AuthController.php` | Login, register, logout, CSRF, password reset, remember me |
| `helpers/AccessControl.php` | RBAC: `hasPermission()`, `requirePermission()`, `canAccessLead()`, `canEditLead()` |
| `helpers/AuditLog.php` | `log()`, `authEvent()` — writes to `audit_logs` table |
| `helpers/Flash.php` | Session flash messages |
| `helpers/RateLimiter.php` | Brute force protection |
| `public/index.php` | Front controller with route table, `url()` helper, `BASE_URL` |
| `api/leads.php` | REST API: CRUD via X-API-Key auth, JSON input/output |
| `views/leads/create.php` | Manual lead entry form |
| `views/leads/index.php` | Lead list with search, filters, pagination, bulk actions |
| `views/leads/edit.php` | Edit lead form |
| `views/leads/view.php` | Lead detail + activity timeline |
| `views/layouts/main.php` | Master layout (sidebar + header) |
| `assets/css/style.css` | Full responsive CSS |
| `assets/js/app.js` | Client-side JS (validation, AJAX, charts) |

**Existing `Lead::create()` Signature:**
```php
public function create(array $data)
// Accepts: first_name, last_name, email, phone, company, job_title, website,
//          source_id OR source (name), status_id OR status (name),
//          priority, score, estimated_value, notes, assigned_to, created_by
// Returns: int lead_id on success, false on failure
```

**Existing API (`api/leads.php`):**
- `POST /api/leads` — JSON body: `{ name, email, phone?, company?, source?, status?, priority?, notes?, assigned_to? }`. Authenticated via `X-API-Key` header. Returns `201` with lead data.
- `GET /api/leads?search=&status=&source=&page=&limit=` — List with filters
- `GET /api/leads?id={id}` — Single lead
- `PUT /api/leads?id={id}` — Update
- `DELETE /api/leads?id={id}` — Soft delete

**Existing Route Table (in `public/index.php`):**
```
GET  /leads              → LeadController::index()
GET  /leads/create       → LeadController::create()
POST /leads/store        → LeadController::store()
GET  /leads/edit/{id}    → LeadController::edit($id)
POST /leads/update/{id}  → LeadController::update($id)
GET  /leads/view/{id}    → LeadController::view($id)
POST /leads/delete/{id}  → LeadController::delete($id)
POST /leads/bulk         → LeadController::bulk()
POST /leads/ajax-status  → LeadController::ajaxUpdateStatus()
/api/*                   → api/leads.php
```

**Active Bug (visible in screenshot):** The Source and Status dropdowns on the create form currently show "Array" as values/labels. The `<option>` values and display text are rendering `Array` instead of the actual names. This was partially fixed for some views but the create view at `views/leads/create.php` still has the issue. Ensure all dropdown options use `$s['name']` not `$s` directly.

---

## Task

Build a **Lead Capture Module** that enables leads to be created from **four channels**: website forms (public embed), manual entry (existing), API (existing), and CSV import (new). Integrate with all existing patterns — same model, controller, auth, RBAC, audit logging, activity tracking, and CSS.

---

## Requirements

### 1. Website Form (Public Embeddable Lead Capture)

Create a **public-facing lead capture form** that works without authentication (for embedding on external websites).

#### 1.1 Public Form Endpoint
- **Route:** `GET /lead-form` → Renders a standalone capture form (no sidebar, no auth)
- **Route:** `POST /lead-form/submit` → Processes submission, returns thank-you page or JSON
- The form must **not** require login — it's a public-facing page
- Include a standalone HTML template (not the admin `main.php` layout)

#### 1.2 Form Fields
| Field | Type | Required | Validation |
|-------|------|----------|------------|
| Name | text | Yes | Min 2 chars, max 100 |
| Email | email | Yes | Valid email, max 150 |
| Phone | tel | No | Max 20 chars, digits/dashes/spaces/+ only |
| Company | text | No | Max 150 chars |
| Source | hidden | No | Auto-set from UTM or default to "Website" |
| Notes / Message | textarea | No | Max 2000 chars |

#### 1.3 Security
- **Honeypot field:** Hidden field `website_url` — if filled, silently reject (bot trap)
- **Rate limiting:** Max 5 submissions per IP per hour (use `RateLimiter` pattern — add `isWebFormLimited($ip)` method)
- **CSRF token** on the standalone form (generate in the GET handler, validate in POST)
- **Input sanitization:** `htmlspecialchars()`, `trim()`, `filter_var()` for email
- Do NOT expose internal IDs or system error details in responses

#### 1.4 Lead Creation
- Call `Lead::create()` with `source` = `'Website'` (or from UTM `source` param if provided, validated against `lead_sources`)
- Set `status` = default (first pipeline stage = "New")
- `assigned_to` = null (unassigned, pending manual assignment)
- `created_by` = null (no authenticated user)
- Log activity: type = `'lead_captured'`, subject = `'Website Form Submission'`
- Log audit: `AuditLog::log('lead_captured_web', null, 'leads', $leadId, null, ['source' => 'website_form', 'ip' => $ip])`

#### 1.5 Embeddable Snippet
- Create endpoint `GET /lead-form/embed.js` that returns a JavaScript snippet
- The JS snippet renders an `<iframe>` or injects the form via `fetch()` + DOM insertion
- Usage: `<script src="https://yourdomain.com/php-lead-management/public/lead-form/embed.js"></script>`
- Support attributes: `data-source="landing_page"`, `data-theme="light|dark"`

#### 1.6 Thank-You Page
- On successful submission: redirect to `GET /lead-form/thank-you` with a simple confirmation message
- If submitted via AJAX (`Accept: application/json` header): return `{ "success": true, "message": "Thank you! We'll be in touch." }`

#### 1.7 View File
- Create `views/lead-form/form.php` — Standalone responsive form page (self-contained CSS, no layout dependency)
- Create `views/lead-form/thank-you.php` — Confirmation page
- Style should be clean, minimal, mobile-responsive, and brandable via CSS variables

---

### 2. Manual Entry (Fix & Enhance Existing)

The existing `views/leads/create.php` form handles manual entry but has bugs and missing features.

#### 2.1 Fix the "Array" Dropdown Bug
The Source and Status `<select>` dropdowns currently render `Array` as option values and labels. **Root cause:** The views use `$s` directly (which is an array row) instead of `$s['name']`. Fix in **all** lead views:
- `views/leads/create.php` — Source and Status `<select>` options: use `$s['name']` for both `value` and display
- `views/leads/edit.php` — Same fix, also fix selected-state comparison (compare `$lead['source_id']` against `$s['id']` instead of name)
- `views/leads/index.php` — Filter dropdowns: ensure `$s['name']` is used
- `views/leads/view.php` — Status display: use `$lead['status_name']` instead of `$lead['status']`

#### 2.2 Use source_id/status_id Instead of Names in Forms
Currently forms send `source` (name string) and `status` (name string). Refactor to send `source_id` and `status_id` (integer IDs) for reliability:
- Update `<option value="...">` to use `$s['id']` for the value, `$s['name']` for display
- Update `LeadController::sanitizeLeadInput()` to prioritize `source_id`/`status_id` from POST
- Update selected-state comparisons in edit form to use `$lead['source_id'] == $s['id']`
- The model already handles both `source_id` and `source` (name) — no model changes needed

#### 2.3 Add Duplicate Detection on Manual Entry
Before creating a lead, check for duplicates:
- Add `Lead::findByEmail(string $email): ?array` — returns existing lead if email matches (excluding soft-deleted)
- In `LeadController::store()`: if duplicate found, show warning flash message with link to existing lead: "A lead with this email already exists. [View Lead #123](/leads/view/123)"
- Allow the user to proceed anyway with a `force_create=1` hidden field (for intentional duplicates)

#### 2.4 Activity Logging for Manual Entry
Already implemented — `LeadController::store()` calls `logActivity()` with type `'lead_created'`. No changes needed.

---

### 3. API Lead Creation (Enhance Existing)

The existing `api/leads.php` already supports `POST` for lead creation. Enhance it:

#### 3.1 Add `capture_source` Metadata
- Accept optional `capture_source` field in POST body: `"web_form"`, `"api"`, `"csv_import"`, `"manual"`
- Store in the activity log metadata: `$model->logActivity($leadId, ..., ..., ..., null, ['capture_source' => $captureSource])`
- Default to `"api"` if not provided

#### 3.2 Batch Create Endpoint
- Add `POST /api/leads/batch` — Accepts JSON array `{ "leads": [ {...}, {...}, ... ] }`
- Max 100 leads per batch
- Validate each lead individually; return results per lead:
  ```json
  {
    "success": true,
    "message": "Batch processed.",
    "data": {
      "total": 5,
      "created": 4,
      "failed": 1,
      "results": [
        { "index": 0, "success": true, "id": 45, "message": "Created" },
        { "index": 1, "success": false, "errors": ["A valid email is required."] },
        ...
      ]
    }
  }
  ```
- Log each successful creation as an activity
- Audit log: `AuditLog::log('lead_batch_created', $apiUser['id'], 'leads', null, null, ['count' => $createdCount, 'ip' => $ip])`

#### 3.3 Duplicate Check via API
- Accept optional `check_duplicate` parameter (boolean) in POST
- If true and email already exists: return `409 Conflict` with existing lead ID
- If `force_create=true` also provided: create anyway and return `201`

#### 3.4 Webhook Notification (Optional Enhancement)
- Add `webhook_url` field to `api_keys` table (VARCHAR 500, nullable)
- After lead creation via API: if the API key has a `webhook_url`, fire an async POST to that URL with the new lead data
- Implement as a simple `file_get_contents()` with stream context (non-blocking if possible) or log for later processing

---

### 4. CSV Import (New Feature)

Build a full CSV import flow for bulk lead creation.

#### 4.1 Database Migration
Create `database/migrations_v4_csv_import.sql`:
```sql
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
```

#### 4.2 CSV Import Controller
Create `controllers/CsvImportController.php` with these methods:

| Method | Route | Description |
|--------|-------|-------------|
| `index()` | `GET /leads/import` | Show import form + history of past imports |
| `upload()` | `POST /leads/import/upload` | Handle CSV file upload, store file, validate structure |
| `preview()` | `GET /leads/import/preview/{id}` | Show first 10 rows + column mapping interface |
| `process()` | `POST /leads/import/process/{id}` | Execute the import with the configured mapping |
| `downloadErrors()` | `GET /leads/import/errors/{id}` | Download a CSV file of failed rows with error descriptions |

#### 4.3 Upload & Validation
- Only accept `.csv` files, max 5 MB
- Validate MIME type: `text/csv`, `text/plain`, `application/vnd.ms-excel`
- Store uploaded files in `storage/csv_imports/` directory (create if not exists, add `.htaccess` to deny web access)
- Detect CSV delimiter (comma, semicolon, tab) by sampling first 5 rows
- Validate minimum required headers: at least `name` (or `first_name`) and `email` columns

#### 4.4 Column Mapping UI
Build an interactive column mapping page (`views/leads/import-preview.php`):
- Display the first 10 rows of the CSV in a table
- For each CSV column, show a `<select>` dropdown to map to a lead field:
  - Map to: First Name, Last Name, Name (full), Email, Phone, Company, Source, Status, Priority, Notes, Assigned To, Job Title, Website, Score, Estimated Value, *Skip this column*
- Auto-detect common column headers (case-insensitive matching):
  - `name`, `full_name`, `full name` → Name
  - `first_name`, `first name`, `fname` → First Name
  - `last_name`, `last name`, `lname` → Last Name
  - `email`, `email_address`, `e-mail` → Email
  - `phone`, `telephone`, `tel`, `mobile` → Phone
  - `company`, `company_name`, `organization` → Company
  - `source`, `lead_source` → Source
  - `status`, `lead_status` → Status
  - `priority` → Priority
  - `notes`, `comments`, `message` → Notes
- Save mapping in `csv_imports.field_mapping` as JSON

#### 4.5 Import Processing
- Read CSV row by row using `fgetcsv()`
- For each row:
  1. Apply the column mapping
  2. Validate: email required, valid format; name required, min 2 chars
  3. **Duplicate check:** If a lead with the same email exists, skip and count as `skipped_rows` (add to error log: "Duplicate email: existed lead #ID")
  4. Resolve `source` to `source_id` via `Lead::getSourceIdByName()` — if not found, default to "Other" or create new source (configurable in the UI)
  5. Resolve `status` to `status_id` — default to "New" if not mapped or unrecognized
  6. Set `priority` default to "Medium" if not mapped
  7. Call `Lead::create($data)` with `created_by` = importing user's ID
  8. Log activity for each created lead: type = `'lead_imported'`, subject = `'CSV Import'`
- Update `csv_imports` row: increment `imported_rows`/`failed_rows`/`skipped_rows`, set `status = 'completed'`, write `error_log` JSON
- **Audit log:** `AuditLog::log('csv_import_completed', $userId, 'csv_imports', $importId, null, ['total' => $total, 'imported' => $imported, 'failed' => $failed, 'skipped' => $skipped])`

#### 4.6 Import Results Page
- After processing, redirect to `GET /leads/import/preview/{id}` which now shows final results:
  - Summary: Total rows, Imported, Failed, Skipped, Duration
  - If failures: "Download Error Report" button → CSV with row number, data, error message
  - Link to leads list filtered by `date_from = import date`

#### 4.7 RBAC
- Only `admin` and `sales_manager` can access CSV import
- Add permissions: `'leads_import'` to `AccessControl::$permissions` for admin and sales_manager roles
- Check `AccessControl::requirePermission('leads_import')` in controller methods

#### 4.8 Views
| View File | Purpose |
|-----------|---------|
| `views/leads/import.php` | Upload form + import history table |
| `views/leads/import-preview.php` | Column mapping UI + first 10 row preview |

---

### 5. Sidebar & Navigation Updates

Update `views/partials/sidebar.php`:
- Add "Import Leads" link under the Leads section: `<a href="/leads/import">Import CSV</a>`
- Only show to admin and sales_manager roles (use `AccessControl::hasPermission('leads_import')`)
- Add icon/badge for the import link matching the existing sidebar style

---

### 6. Dashboard Integration

Update `controllers/DashboardController.php` and `views/dashboard/index.php`:
- Add a "Lead Sources" widget showing lead count per capture channel (website form, manual, API, CSV import)
- This requires tracking `capture_source` — either via the `activities` metadata or a new `capture_source` column in `leads`

**Recommended approach:** Add `capture_source` column to `leads`:
```sql
ALTER TABLE leads ADD COLUMN capture_source ENUM('manual', 'web_form', 'api', 'csv_import') NOT NULL DEFAULT 'manual' AFTER created_by;
```
- Set in `LeadController::store()` → `'manual'`
- Set in public form handler → `'web_form'`
- Set in `api/leads.php` → `'api'`
- Set in CSV import → `'csv_import'`
- Dashboard query: `SELECT capture_source, COUNT(*) FROM leads WHERE deleted_at IS NULL GROUP BY capture_source`

---

### 7. Routes to Add in `public/index.php`

Add these routes to the routing table in `public/index.php`:

```php
// ---- Public Lead Capture (no auth) ----
elseif ($uri === '/lead-form' && $method === 'GET') {
    $leadCaptureController->showForm();
} elseif ($uri === '/lead-form/submit' && $method === 'POST') {
    $leadCaptureController->submit();
} elseif ($uri === '/lead-form/thank-you' && $method === 'GET') {
    $leadCaptureController->thankYou();
} elseif ($uri === '/lead-form/embed.js' && $method === 'GET') {
    $leadCaptureController->embedScript();
}

// ---- CSV Import (auth required) ----
elseif ($uri === '/leads/import' && $method === 'GET') {
    $csvImportController->index();
} elseif ($uri === '/leads/import/upload' && $method === 'POST') {
    $csvImportController->upload();
} elseif (($id = $extractId('#^/leads/import/preview/(\d+)$#')) !== null && $method === 'GET') {
    $csvImportController->preview($id);
} elseif (($id = $extractId('#^/leads/import/process/(\d+)$#')) !== null && $method === 'POST') {
    $csvImportController->process($id);
} elseif (($id = $extractId('#^/leads/import/errors/(\d+)$#')) !== null && $method === 'GET') {
    $csvImportController->downloadErrors($id);
}

// ---- API Batch Route ----
// In api/leads.php, add route for /api/leads/batch
```

**Important:** Place the public lead-form routes **before** the auth-required lead routes, and **outside** the auth check. Lazy-load controllers:
```php
$getLeadCaptureController = function () use ($db) {
    require_once __DIR__ . '/../controllers/LeadCaptureController.php';
    return new LeadCaptureController($db);
};
$getCsvImportController = function () use ($db) {
    require_once __DIR__ . '/../controllers/CsvImportController.php';
    return new CsvImportController($db);
};
```

---

### 8. File Structure for New Files

```
php-lead-management/
├── controllers/
│   ├── LeadCaptureController.php   # NEW: Public web form handler
│   └── CsvImportController.php     # NEW: CSV import handler
├── views/
│   ├── lead-form/
│   │   ├── form.php                # NEW: Public capture form (standalone)
│   │   └── thank-you.php           # NEW: Confirmation page
│   └── leads/
│       ├── import.php              # NEW: CSV upload + history
│       └── import-preview.php      # NEW: Column mapping + preview
├── database/
│   └── migrations_v4_csv_import.sql # NEW: csv_imports table + leads.capture_source
├── storage/
│   └── csv_imports/                # NEW: Uploaded CSV files (deny web access)
│       └── .htaccess               # Deny from all
└── docs/
    └── lead-capture-module-prompt.md # This file
```

---

### 9. Testing Requirements

Create PHPUnit tests for all new functionality in `tests/Unit/`:

| Test File | Coverage |
|-----------|----------|
| `LeadCaptureControllerTest.php` | Public form GET/POST, honeypot filtering, rate limiting, CSRF validation, successful capture, UTM source resolution, JSON response for AJAX, input sanitization, duplicate handling |
| `CsvImportTest.php` | File upload validation (size, type), delimiter detection, column auto-mapping, row-by-row validation, duplicate skip, source/status resolution, import counts, error log generation, RBAC enforcement |
| `LeadModelTest.php` (extend existing) | `findByEmail()`, `capture_source` field persistence |
| `ApiBatchTest.php` | Batch creation (valid/invalid/mixed), 100-lead max limit, per-lead error reporting, duplicate check with `check_duplicate`, audit logging |

Follow existing test patterns:
- Extend `PHPUnit\Framework\TestCase`
- Use `getTestConnection()` from `tests/bootstrap.php`
- Clean up test data in `setUp()` using `DELETE FROM` or `cleanTestDatabase()`
- Use real database operations (integration-style), not mocks

---

### 10. Coding Standards

Follow existing codebase patterns exactly:
- **PHP 7.2+ compatible** — no typed properties, no arrow functions, no match expressions
- **PDO prepared statements** for all SQL — never interpolate user input
- **`htmlspecialchars($val, ENT_QUOTES, 'UTF-8')`** for all output in views
- Controller methods: `void` return type, render views via `require`
- Flash messages via `$_SESSION['flash_message']` / `$_SESSION['flash_type']`
- URL generation via `url('/path')` helper (handles XAMPP sub-directory deployment)
- CSRF: `AuthController::generateCsrfToken()` and `AuthController::validateCsrfToken()`
- Audit logging: `AuditLog::log(action, userId, tableName, recordId, oldValues, newValues)`
- Activity logging: `$leadModel->logActivity(leadId, userId, type, subject, description, metadata)`
- Access control: `AccessControl::requirePermission('permission_name')` or `AccessControl::hasPermission('permission_name')`
- CSS: Use existing CSS variables and class names from `assets/css/style.css` (`.section-card`, `.form-row`, `.form-group`, `.btn`, `.btn-primary`, `.alert`, `.table`, etc.)
- Views: Use `ob_start()` / `ob_get_clean()` with `$content` variable for layout injection

---

### 11. Implementation Order

1. **Database migration** — `migrations_v4_csv_import.sql` (csv_imports table + ALTER TABLE leads ADD capture_source)
2. **Fix Source/Status dropdown bug** — All four lead views (`create`, `edit`, `index`, `view`)
3. **Update Lead model** — Add `findByEmail()`, update `create()` to accept `capture_source`
4. **Public Lead Capture** — Controller, views, routes, embed.js, rate limiter
5. **Refactor manual entry** — Use source_id/status_id, duplicate detection
6. **CSV Import** — Controller, views, routes, file handling, column mapping, processing
7. **API batch endpoint** — In `api/leads.php`
8. **Dashboard widget** — Capture source breakdown
9. **Sidebar update** — Import link for admin/sales_manager
10. **Tests** — For all new functionality
11. **Documentation** — Update `docs/setup.md` with new features

---

### 12. Summary of Deliverables

| # | Deliverable | Type |
|---|-------------|------|
| 1 | `database/migrations_v4_csv_import.sql` | SQL migration |
| 2 | `controllers/LeadCaptureController.php` | New controller |
| 3 | `controllers/CsvImportController.php` | New controller |
| 4 | `views/lead-form/form.php` | New view (public, standalone) |
| 5 | `views/lead-form/thank-you.php` | New view |
| 6 | `views/leads/import.php` | New view |
| 7 | `views/leads/import-preview.php` | New view |
| 8 | `storage/csv_imports/.htaccess` | Security deny file |
| 9 | Updated `models/Lead.php` | Add `findByEmail()`, `capture_source` support |
| 10 | Updated `controllers/LeadController.php` | Duplicate detection, `capture_source = 'manual'` |
| 11 | Updated `api/leads.php` | Batch endpoint, `capture_source`, duplicate check |
| 12 | Updated `helpers/RateLimiter.php` | Add `isWebFormLimited()` |
| 13 | Updated `helpers/AccessControl.php` | Add `leads_import` permission |
| 14 | Updated `public/index.php` | New routes |
| 15 | Updated `views/partials/sidebar.php` | Import link |
| 16 | Updated `views/leads/create.php` | Fix dropdown bug, use IDs |
| 17 | Updated `views/leads/edit.php` | Fix dropdown bug, use IDs |
| 18 | Updated `views/leads/index.php` | Fix dropdown bug |
| 19 | Updated `views/leads/view.php` | Fix status display |
| 20 | Updated `views/dashboard/index.php` | Capture source widget |
| 21 | `tests/Unit/LeadCaptureControllerTest.php` | New tests |
| 22 | `tests/Unit/CsvImportTest.php` | New tests |
| 23 | `tests/Unit/ApiBatchTest.php` | New tests |
| 24 | Updated `tests/bootstrap.php` | Add csv_imports table, capture_source column |
