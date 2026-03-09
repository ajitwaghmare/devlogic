# Prompt: Enhanced Lead Management Dashboard with Charts and Tables

## Context

You are working on an existing PHP Lead Management System at `/php-lead-management/`. The system is a plain PHP MVC application (no frameworks) using PDO/MySQL, session-based authentication, CSRF protection, and RBAC with roles (`admin`, `manager`, `agent`).

### Existing Codebase Summary

**Architecture:** Front controller (`public/index.php`) routes all requests via URI matching. Controllers receive a `PDO $db` instance. Models are plain classes with PDO. Views are PHP templates rendered via `require` and output buffering (`ob_start()`/`ob_get_clean()`). The layout uses `views/layouts/main.php` as the master template, which includes `views/partials/sidebar.php`, `views/partials/header.php`, and `views/partials/footer.php`. Assets are served from `assets/css/style.css` and `assets/js/app.js`. Chart.js v4.4.0 is loaded via CDN in the layout.

**Database:** MySQL/MariaDB with normalized lookup tables:
- `users` — id (INT UNSIGNED), username, email, password, first_name, last_name, phone, avatar_url, role (ENUM: admin/manager/agent), is_active, last_login_at, deleted_at, created_at, updated_at
- `lead_sources` — id (INT UNSIGNED), name, description, is_active, display_order (seeded: Website, Referral, Social Media, Cold Call, Email Campaign, Trade Show, Partner, Paid Ad, Organic Search, Other)
- `lead_statuses` — id (INT UNSIGNED), name, slug, color (hex), pipeline_order, is_active, is_won, is_lost (seeded: New, Contacted, Qualified, Proposal, Negotiation, Converted, Lost)
- `leads` — id (INT UNSIGNED), first_name, last_name, email, phone, company, job_title, website, source_id (FK → lead_sources), status_id (FK → lead_statuses), priority (ENUM: Low/Medium/High/Urgent), score (INT), estimated_value (DECIMAL), assigned_to (FK → users), created_by (FK → users), capture_source (ENUM: manual/web_form/api/csv_import), notes, converted_at, last_contacted_at, next_follow_up_at, created_at, updated_at, deleted_at
- `activities` — id (BIGINT UNSIGNED), lead_id, user_id, type, subject, description, metadata (JSON), ip_address, created_at
- `lead_notes` — id (INT UNSIGNED), lead_id, user_id, content, is_pinned, created_at, deleted_at
- `tasks` — id (INT UNSIGNED), lead_id, assigned_to, created_by, title, description, type, priority, status (ENUM: pending/in_progress/completed/cancelled), due_date, completed_at, reminder_at, created_at, updated_at, deleted_at
- `campaigns` — id (INT UNSIGNED), name, description, type, status, budget, actual_cost, start_date, end_date, created_by, created_at, updated_at, deleted_at
- `api_keys` — id, user_id, api_key (VARCHAR 64, UNIQUE), description, permissions (JSON), is_active, created_at
- `audit_logs` — id (BIGINT UNSIGNED), user_id, action, table_name, record_id, old_values (JSON), new_values (JSON), ip_address, user_agent, created_at

**Key Files Already Implemented:**

| File | Purpose |
|------|---------|
| `config/database.php` | PDO singleton (`Database::getConnection()`, `Database::setConnection()`) |
| `models/Lead.php` | Full CRUD with normalized lookup tables. Key stats methods: `getTotalCount()`, `getNewLeadsToday()`, `getLeadsThisWeek()`, `getLeadsThisMonth()`, `getConversionRate()`, `getCountByStatus()`, `getCountBySource()`, `getCountByCaptureSource()`, `getRecentLeads($limit)`, `getUpcomingFollowUps()`, `getSources()`, `getStatuses()` |
| `models/User.php` | Auth, roles, `findById()`, `getAllUsers()`, `getActiveUsers()` |
| `controllers/DashboardController.php` | Current `index()` method: calls Lead model stats methods, passes data to `views/dashboard/index.php` |
| `controllers/LeadController.php` | `index()`, `create()`, `store()`, `edit()`, `update()`, `view()`, `delete()`, `bulk()`, `ajaxUpdateStatus()` |
| `controllers/AuthController.php` | Login, register, logout, CSRF, password reset, remember me. `requireAuth()` for route protection, `generateCsrfToken()` for forms |
| `helpers/AccessControl.php` | RBAC: `hasPermission()`, `requirePermission()`, `canAccessLead()` |
| `helpers/AuditLog.php` | `log()`, `authEvent()` — writes to `audit_logs` table |
| `helpers/Flash.php` | Session flash messages |
| `public/index.php` | Front controller with route table, `url()` helper, `BASE_URL` constant |
| `views/dashboard/index.php` | Current dashboard view with summary cards, two charts, recent leads table |
| `views/layouts/main.php` | Master layout (sidebar + header + footer), loads Chart.js CDN and `app.js` |
| `views/partials/sidebar.php` | Navigation sidebar with RBAC-based menu items |
| `assets/css/style.css` | Full responsive CSS (1700+ lines) with CSS variables, sidebar layout, dashboard cards, charts, tables, badges, modals, responsive breakpoints |
| `assets/js/app.js` | Client-side JS (520+ lines) — Chart.js initialization, AJAX, toast notifications, sidebar toggle, search debounce |

**Existing Dashboard Route:**
```
GET /  → DashboardController::index()
GET /dashboard → DashboardController::index()
```

**Existing `DashboardController::index()` Logic:**
```php
public function index(): void
{
    AuthController::requireAuth();

    $totalLeads     = $this->leadModel->getTotalCount();
    $newLeadsToday  = $this->leadModel->getNewLeadsToday();
    $leadsThisWeek  = $this->leadModel->getLeadsThisWeek();
    $leadsThisMonth = $this->leadModel->getLeadsThisMonth();
    $conversionRate = $this->leadModel->getConversionRate();

    $statusCounts = $this->leadModel->getCountByStatus();
    $sourceCounts = $this->leadModel->getCountBySource();
    $captureSourceCounts = $this->leadModel->getCountByCaptureSource();

    $convertedCount = $statusCounts['Converted'] ?? 0;
    $lostCount      = $statusCounts['Lost'] ?? 0;

    $recentLeads = $this->leadModel->getRecentLeads(10);

    $statusLabels = json_encode(array_keys($statusCounts));
    $statusData   = json_encode(array_values($statusCounts));
    $sourceLabels = json_encode(array_keys($sourceCounts));
    $sourceData   = json_encode(array_values($sourceCounts));

    $csrfToken = AuthController::generateCsrfToken();

    $pageTitle = 'Dashboard';
    $currentPage = 'dashboard';

    require __DIR__ . '/../views/dashboard/index.php';
}
```

**Existing Lead Model Stats Methods:**
```php
public function getTotalCount(): int           // COUNT(*) WHERE deleted_at IS NULL
public function getCountByStatus(): array      // ['New' => 5, 'Contacted' => 3, ...] via lead_statuses join
public function getCountBySource(): array      // ['Website' => 10, 'Referral' => 5, ...] via lead_sources join
public function getNewLeadsToday(): int        // COUNT where DATE(created_at) = CURDATE()
public function getLeadsThisWeek(): int        // COUNT where YEARWEEK = current
public function getLeadsThisMonth(): int       // COUNT where YEAR/MONTH = current
public function getConversionRate(): float     // (won leads / total) * 100
public function getRecentLeads(int $limit): array // Latest N leads with joins
public function getCountByCaptureSource(): array  // ['manual' => 5, 'web_form' => 3, ...]
```

**Current Dashboard View (`views/dashboard/index.php`) Structure:**
- 4 summary cards (Total Leads, New Today, Converted, Lost)
- Quick stats row (Conversion Rate %, This Week, This Month)
- 2 Chart.js charts (Leads by Status — doughnut, Leads by Source — bar)
- Capture source breakdown cards
- Recent Leads table (last 10)
- Chart data passed via `window.dashboardData` JSON object

**Current Chart.js Initialization (in `assets/js/app.js`):**
Chart data is read from `window.dashboardData` and rendered via Chart.js on `<canvas id="statusChart">` and `<canvas id="sourceChart">`.

**CSS Variables (from `assets/css/style.css`):**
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

**Existing CSS Classes for Dashboard:**
- `.dashboard-cards` — Flex grid for summary cards
- `.card`, `.card-primary`, `.card-info`, `.card-success`, `.card-danger` — Card components
- `.card-icon`, `.card-body` — Card inner elements
- `.stats-row`, `.stat-item`, `.stat-value`, `.stat-label` — Stats row
- `.charts-row`, `.chart-container` — Chart layout (2-column grid)
- `.section-card`, `.section-header` — Section with header
- `.table-responsive`, `table`, `thead`, `tbody`, `th`, `td` — Data tables
- `.badge`, `.badge-new`, `.badge-contacted`, `.badge-qualified`, `.badge-converted`, `.badge-lost` — Status badges
- `.btn`, `.btn-primary`, `.btn-sm`, `.btn-outline` — Buttons

---

## Task

Enhance the existing dashboard into a **comprehensive, data-rich Lead Management Dashboard** that provides a complete overview of lead pipeline health, performance metrics, and actionable insights. Expand the existing components and add new visualizations, tables, and interactive features — all while preserving the current functionality and matching the existing design system.

---

## Requirements

### 1. Summary Cards (Enhance Existing)

Keep the existing 4 summary cards and enhance them with trend indicators and interactivity:

| Card | Data | Icon | Color Class | Enhancement |
|------|------|------|-------------|-------------|
| Total Leads | `getTotalCount()` | ★ | `card-primary` | Add trend arrow (↑/↓) with percentage change vs. last month |
| New Today | `getNewLeadsToday()` | ☀ | `card-info` | Add "Yesterday: N" as sub-text comparison |
| Converted | Count from `getCountByStatus()['Converted']` | ✓ | `card-success` | Add conversion rate as sub-text |
| Lost | Count from `getCountByStatus()['Lost']` | ✗ | `card-danger` | Add loss rate as sub-text |

Add **2 new summary cards**:

| Card | Data | Icon | Color Class |
|------|------|------|-------------|
| This Week | `getLeadsThisWeek()` | 📅 | `card-warning` |
| This Month | `getLeadsThisMonth()` | 📊 | `card-dark` |

#### New Lead Model Methods Needed
```php
public function getNewLeadsYesterday(): int
// COUNT(*) WHERE DATE(created_at) = CURDATE() - INTERVAL 1 DAY AND deleted_at IS NULL

public function getLastMonthTotalCount(): int
// COUNT(*) WHERE YEAR(created_at) <= YEAR(CURDATE() - INTERVAL 1 MONTH)
//   AND MONTH(created_at) <= MONTH(CURDATE() - INTERVAL 1 MONTH)
//   AND deleted_at IS NULL
// (Total leads as of end of last month — for trend comparison)

public function getLossRate(): float
// (lost leads / total) * 100
```

---

### 2. Charts Section (Enhance Existing + Add New)

#### 2.1 Leads by Status Chart (Enhance Existing)
- **Type:** Doughnut chart (keep existing)
- **Enhancement:** Use the `color` field from `lead_statuses` table for chart segment colors instead of hardcoded colors
- **Center text:** Show total leads count in the doughnut center
- **Legend:** Show count next to each label in the legend

#### 2.2 Leads by Source Chart (Enhance Existing)
- **Type:** Horizontal bar chart (change from vertical to horizontal for better label readability)
- **Enhancement:** Add data labels on each bar showing the count
- **Colors:** Use a gradient palette based on `--primary` color

#### 2.3 Lead Trend Chart (NEW)
- **Type:** Line chart
- **Data:** Number of leads created per day for the last 30 days
- **Canvas ID:** `trendChart`
- **Features:**
  - Smooth line with fill underneath (area chart style)
  - Tooltip showing exact count and date on hover
  - Responsive

#### New Lead Model Method Needed
```php
public function getLeadsTrendDaily(int $days = 30): array
// Returns array of ['date' => 'YYYY-MM-DD', 'count' => N] for the last N days
// Include days with zero leads (fill gaps)
// SQL:
// SELECT DATE(created_at) AS date, COUNT(*) AS count
// FROM leads WHERE created_at >= CURDATE() - INTERVAL :days DAY AND deleted_at IS NULL
// GROUP BY DATE(created_at)
// ORDER BY date ASC
// Then fill in missing dates with count = 0 in PHP
```

#### 2.4 Lead Priority Distribution Chart (NEW)
- **Type:** Pie chart
- **Data:** Count of leads grouped by priority (Low, Medium, High, Urgent)
- **Canvas ID:** `priorityChart`
- **Colors:** Low = `--gray-400`, Medium = `--info`, High = `--warning`, Urgent = `--danger`

#### New Lead Model Method Needed
```php
public function getCountByPriority(): array
// Returns ['Low' => N, 'Medium' => N, 'High' => N, 'Urgent' => N]
// SQL:
// SELECT priority, COUNT(*) as count FROM leads WHERE deleted_at IS NULL GROUP BY priority ORDER BY FIELD(priority, 'Low', 'Medium', 'High', 'Urgent')
```

---

### 3. Tables Section (Enhance Existing + Add New)

#### 3.1 Recent Leads Table (Enhance Existing)
Enhance the existing recent leads table:

| Column | Data | Notes |
|--------|------|-------|
| Name | `first_name` + `last_name` | Link to `/leads/view/{id}` |
| Email | `email` | |
| Company | `company` | Show `-` if null |
| Status | `status_name` | Styled badges using `badge-{slug}` classes |
| Source | `source_name` | Show `-` if null |
| Priority | `priority` | Styled badges: Low=gray, Medium=info, High=warning, Urgent=danger |
| Score | `score` | Show as progress bar (0–100) with color coding: 0-25=danger, 26-50=warning, 51-75=info, 76-100=success |
| Created | `created_at` | Formatted as `M d, Y` |

#### 3.2 Leads by Status Table (NEW)
Display a summary table showing lead count and percentage breakdown by status.

| Column | Data |
|--------|------|
| Status | Status name with colored badge |
| Count | Number of leads |
| Percentage | `(count / total) * 100` |
| Bar | Visual percentage bar using CSS width |

#### 3.3 Leads by Source Table (NEW)
Display a summary table showing lead count and percentage breakdown by source.

| Column | Data |
|--------|------|
| Source | Source name |
| Count | Number of leads |
| Percentage | `(count / total) * 100` |
| Bar | Visual percentage bar using CSS width |

#### 3.4 Top Performing Agents Table (NEW)
Show lead assignment and conversion stats per user.

| Column | Data |
|--------|------|
| Agent | Username |
| Assigned Leads | Count of leads assigned to this user |
| Converted | Count of converted leads assigned to this user |
| Conversion Rate | `(converted / assigned) * 100` |
| Avg Score | Average lead score for assigned leads |

#### New Lead Model Method Needed
```php
public function getAgentPerformance(): array
// Returns array of ['username' => '...', 'assigned_count' => N, 'converted_count' => N, 'avg_score' => F]
// SQL:
// SELECT u.username,
//        COUNT(l.id) AS assigned_count,
//        SUM(CASE WHEN lst.is_won = 1 THEN 1 ELSE 0 END) AS converted_count,
//        ROUND(AVG(l.score), 1) AS avg_score
// FROM users u
// LEFT JOIN leads l ON l.assigned_to = u.id AND l.deleted_at IS NULL
// LEFT JOIN lead_statuses lst ON l.status_id = lst.id
// WHERE u.is_active = 1 AND u.deleted_at IS NULL
// GROUP BY u.id, u.username
// HAVING assigned_count > 0
// ORDER BY converted_count DESC, assigned_count DESC
```

---

### 4. Dashboard Layout Structure

Organize the enhanced dashboard into a clear visual hierarchy:

```
┌──────────────────────────────────────────────────────────┐
│ Summary Cards (6 cards in responsive flex grid)          │
│ [Total] [New Today] [Converted] [Lost] [Week] [Month]   │
├──────────────────────────────────────────────────────────┤
│ Quick Stats Row (Conversion Rate, This Week, This Month) │
├────────────────────────┬─────────────────────────────────┤
│ Leads by Status        │ Leads by Source                 │
│ (Doughnut Chart)       │ (Horizontal Bar Chart)          │
├────────────────────────┴─────────────────────────────────┤
│ Lead Trend - Last 30 Days (Line/Area Chart, full width)  │
├────────────────────────┬─────────────────────────────────┤
│ Priority Distribution  │ Capture Channel Cards           │
│ (Pie Chart)            │ (Manual, Web Form, API, CSV)    │
├────────────────────────┴─────────────────────────────────┤
│ Leads by Status Table  │ Leads by Source Table            │
│ (count + % bars)       │ (count + % bars)                 │
├──────────────────────────────────────────────────────────┤
│ Top Performing Agents Table (full width)                  │
├──────────────────────────────────────────────────────────┤
│ Recent Leads Table (last 10, full width)                 │
└──────────────────────────────────────────────────────────┘
```

---

### 5. DashboardController Changes

Update `controllers/DashboardController.php` `index()` method to:

1. Call all existing stats methods (keep current behavior)
2. Call new model methods:
   - `$newLeadsYesterday = $this->leadModel->getNewLeadsYesterday();`
   - `$lastMonthTotal = $this->leadModel->getLastMonthTotalCount();`
   - `$lossRate = $this->leadModel->getLossRate();`
   - `$trendData = $this->leadModel->getLeadsTrendDaily(30);`
   - `$priorityCounts = $this->leadModel->getCountByPriority();`
   - `$agentPerformance = $this->leadModel->getAgentPerformance();`
3. Compute trend percentage: `$trendPercent = $lastMonthTotal > 0 ? round((($totalLeads - $lastMonthTotal) / $lastMonthTotal) * 100, 1) : 0;`
4. JSON-encode all chart data arrays for JavaScript:
   - `$trendLabels = json_encode(array_column($trendData, 'date'));`
   - `$trendValues = json_encode(array_column($trendData, 'count'));`
   - `$priorityLabels = json_encode(array_keys($priorityCounts));`
   - `$priorityData = json_encode(array_values($priorityCounts));`
5. Pass all variables to the view via `require`

---

### 6. View Updates (`views/dashboard/index.php`)

Update the dashboard view with the following sections (use output buffering pattern: `ob_start()` → HTML → `$content = ob_get_clean()` → `require layouts/main.php`):

1. **Summary Cards Grid**: 6 cards in a responsive flex container. Each card shows:
   - Icon (HTML entity)
   - Main value (large number)
   - Label text
   - Sub-text for trend/comparison (small muted text below label)

2. **Quick Stats Row**: Keep existing (Conversion Rate, This Week, This Month)

3. **Charts Row 1**: 2-column grid — Status doughnut + Source horizontal bar

4. **Trend Chart**: Full-width section card with `<canvas id="trendChart">`

5. **Charts Row 2**: 2-column grid — Priority pie + Capture channel cards

6. **Summary Tables Row**: 2-column grid — Status breakdown table + Source breakdown table. Each table row has:
   - Name with badge/color
   - Count
   - Percentage `(count/total*100)`
   - Visual bar: `<div class="progress-bar" style="width: <?php echo $pct; ?>%"></div>`

7. **Agent Performance Table**: Full-width section card with the agents table

8. **Recent Leads Table**: Keep existing, add priority and score columns

9. **Chart Data Script**: Extend `window.dashboardData` to include:
   ```javascript
   window.dashboardData = {
       statusLabels: [...],
       statusData: [...],
       statusColors: [...],     // NEW: from lead_statuses.color
       sourceLabels: [...],
       sourceData: [...],
       trendLabels: [...],      // NEW: dates
       trendData: [...],        // NEW: counts
       priorityLabels: [...],   // NEW
       priorityData: [...]      // NEW
   };
   ```

---

### 7. JavaScript Updates (`assets/js/app.js`)

Update the Chart.js initialization section:

1. **Status Chart Enhancement:**
   - Use `window.dashboardData.statusColors` for segment colors
   - Add center text plugin to show total count in doughnut center
   - Include count in legend labels

2. **Source Chart Enhancement:**
   - Change to horizontal bar (`indexAxis: 'y'`)
   - Add data labels on bars using `datalabels` plugin or custom `afterDatasetsDraw`

3. **Trend Chart (NEW):**
   ```javascript
   // Line chart on canvas #trendChart
   // X-axis: dashboardData.trendLabels (formatted as 'MMM DD')
   // Y-axis: dashboardData.trendData
   // Style: smooth line (tension: 0.4), fill underneath with primary-light color
   // Responsive, maintain aspect ratio on mobile
   ```

4. **Priority Chart (NEW):**
   ```javascript
   // Pie chart on canvas #priorityChart
   // Labels: dashboardData.priorityLabels
   // Data: dashboardData.priorityData
   // Colors: gray, info (#17a2b8), warning (#f39c12), danger (#e74c3c)
   ```

5. **Chart Null Safety:** Wrap all chart initializations in `if (document.getElementById('canvasId'))` checks to prevent errors on non-dashboard pages.

---

### 8. CSS Updates (`assets/css/style.css`)

Add styles for new dashboard components:

```css
/* Card sub-text for trend indicators */
.card-trend { ... }
.card-trend.up { color: var(--success); }
.card-trend.down { color: var(--danger); }

/* Card-warning and card-dark variants */
.card-warning { border-left: 4px solid var(--warning); }
.card-dark { border-left: 4px solid var(--dark); }

/* Progress bar for percentage tables */
.progress-bar-container { ... }
.progress-bar { ... }

/* Summary tables with alternating rows */
.summary-table { ... }

/* Agent performance styling */
/* Score bar in recent leads table */
.score-bar { ... }

/* Responsive: stack 2-column grids on mobile */
```

Ensure all new styles follow existing naming conventions and use CSS variables from `:root`.

---

### 9. New Lead Model Methods to Add (`models/Lead.php`)

Add these methods to the existing Lead model class:

```php
/**
 * Get new leads from yesterday.
 * @return int
 */
public function getNewLeadsYesterday(): int

/**
 * Get total lead count as of end of last month (for trend comparison).
 * @return int
 */
public function getLastMonthTotalCount(): int

/**
 * Get loss rate (lost leads / total * 100).
 * @return float
 */
public function getLossRate(): float

/**
 * Get daily lead creation counts for the last N days.
 * @param int $days
 * @return array [['date' => 'YYYY-MM-DD', 'count' => N], ...]
 */
public function getLeadsTrendDaily(int $days = 30): array

/**
 * Get lead counts grouped by priority.
 * @return array ['Low' => N, 'Medium' => N, 'High' => N, 'Urgent' => N]
 */
public function getCountByPriority(): array

/**
 * Get agent performance stats (assigned, converted, avg score).
 * @return array [['username' => '...', 'assigned_count' => N, 'converted_count' => N, 'avg_score' => F], ...]
 */
public function getAgentPerformance(): array

/**
 * Get status colors mapped by name for chart rendering.
 * @return array ['New' => '#3498db', 'Contacted' => '#f39c12', ...]
 */
public function getStatusColors(): array
```

---

### 10. Unit Tests (`tests/Unit/DashboardStatsTest.php`)

Extend the existing test file with tests for all new methods:

```php
// Test getNewLeadsYesterday()
public function testNewLeadsYesterday(): void

// Test getLastMonthTotalCount()
public function testLastMonthTotalCount(): void

// Test getLossRate()
public function testLossRateCalculation(): void
public function testLossRateZeroWithNoLeads(): void

// Test getLeadsTrendDaily()
public function testLeadsTrendDailyReturns30Days(): void
public function testLeadsTrendDailyFillsGaps(): void

// Test getCountByPriority()
public function testCountByPriority(): void

// Test getAgentPerformance()
public function testAgentPerformanceWithConversions(): void
public function testAgentPerformanceExcludesInactiveUsers(): void

// Test getStatusColors()
public function testStatusColorsMapping(): void
```

Follow the existing test patterns — use `getTestConnection()`, `cleanTestDatabase()`, create test users and leads with `createLead()` helper.

---

## Implementation Order

Follow this sequence to avoid dependency issues:

1. **Model Methods**: Add all new methods to `models/Lead.php` (`getNewLeadsYesterday()`, `getLastMonthTotalCount()`, `getLossRate()`, `getLeadsTrendDaily()`, `getCountByPriority()`, `getAgentPerformance()`, `getStatusColors()`)
2. **Unit Tests**: Add tests for new model methods in `tests/Unit/DashboardStatsTest.php`
3. **Controller**: Update `controllers/DashboardController.php` to call new methods and pass data to view
4. **CSS**: Add new styles to `assets/css/style.css` (card variants, progress bars, score bars, responsive rules)
5. **View**: Update `views/dashboard/index.php` with enhanced cards, new chart canvases, new tables
6. **JavaScript**: Update `assets/js/app.js` with new chart initializations and enhanced existing charts

---

## Constraints

- **No frameworks** — Use plain PHP, no Composer dependencies (except Chart.js via CDN for charts)
- **PHP 8.0+** compatible
- **MySQL 5.7+** compatible
- **No external CSS frameworks** — Write custom CSS, use existing CSS variables and design system
- Preserve all existing functionality — the dashboard must continue to work as before with additions
- All output must use `htmlspecialchars($val, ENT_QUOTES, 'UTF-8')` for XSS prevention
- All SQL must use PDO prepared statements
- All files must be self-contained and runnable via `php -S localhost:8000 -t public`
- Match existing code style (PSR-12, PHPDoc comments, inline comments for complex logic)
- All chart canvas IDs must be unique and checked for existence before initialization
- Mobile responsive: all new sections must stack vertically on screens < 768px
- Use existing `url()` helper for all links
- Use existing `badge-*` CSS classes for status/priority display
