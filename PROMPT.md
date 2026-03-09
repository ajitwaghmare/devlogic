# Prompt: Build a Complete Lead Management System

## Context

You are working on a PHP Lead Management System project located at `/php-lead-management/`. The project already has a basic foundation with the following existing code:

### Existing Codebase Summary

- **`config/database.php`** — MySQLi connection to `lead_management` database (localhost, root, no password).
- **`models/Lead.php`** — Lead model with `getAllLeads()`, `addLead($name, $email, $phone)`, and `updateLeadStatus($id, $status)` using prepared statements.
- **`src/LeadController.php`** — Controller with `listLeads()`, `createLead()`, `updateStatus()` methods reading from `$_POST`.
- **`views/leads.php`** — Table view with inline status-update dropdowns (statuses: New, Contacted, Qualified, Lost, Converted).
- **`public/index.php`** — Entry point: handles POST actions (`add_lead`, `update_status`), renders the add-lead form and leads table. All CSS is inline.
- **`docs/setup.md`** — Setup guide covering PHP/MySQL install, DB schema, and running via `php -S localhost:8000 -t public`.

### Existing Database Schema

```sql
CREATE DATABASE lead_management;
USE lead_management;

CREATE TABLE leads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    email VARCHAR(100),
    phone VARCHAR(20),
    status VARCHAR(50) DEFAULT 'New',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

---

## Task

Expand this project into a **complete, production-quality Lead Management System** using **PHP, MySQL, HTML, CSS, and JavaScript**. Implement all features below while preserving the existing functionality. Use clean, well-commented code throughout.

---

## Requirements

### 1. Restructure to Full MVC Architecture

Reorganize the project to the following folder structure:

```
php-lead-management/
├── config/
│   └── database.php            # DB connection (PDO, replace mysqli)
├── controllers/
│   ├── AuthController.php      # Login, logout, registration
│   ├── LeadController.php      # Lead CRUD + search/filter
│   └── DashboardController.php # Dashboard stats & charts data
├── models/
│   ├── User.php                # User model (auth, roles)
│   └── Lead.php                # Lead model (full CRUD, search, stats)
├── views/
│   ├── layouts/
│   │   └── main.php            # Master layout (header, sidebar, footer)
│   ├── auth/
│   │   ├── login.php
│   │   └── register.php
│   ├── dashboard/
│   │   └── index.php           # Admin dashboard
│   ├── leads/
│   │   ├── index.php           # Lead list with filters
│   │   ├── create.php          # Add lead form
│   │   ├── edit.php            # Edit lead form
│   │   └── view.php            # Single lead detail
│   └── partials/
│       ├── header.php
│       ├── sidebar.php
│       └── footer.php
├── public/
│   ├── index.php               # Front controller (routes all requests)
│   └── .htaccess               # URL rewriting
├── assets/
│   ├── css/
│   │   └── style.css           # All styles (mobile-responsive)
│   └── js/
│       └── app.js              # Client-side JS (validation, AJAX, charts)
├── api/
│   └── leads.php               # REST API endpoint for leads
├── database/
│   └── migrations.sql          # Full DB schema (users + leads tables)
├── docs/
│   └── setup.md                # Updated setup documentation
├── .htaccess                   # Root-level rewrite to public/
└── README.md                   # Project overview & usage
```

### 2. Database Changes

Update the database schema. Create `database/migrations.sql` with:

```sql
-- Users table for authentication
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,       -- bcrypt hashed
    role ENUM('admin', 'manager', 'agent') DEFAULT 'agent',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Enhanced leads table
CREATE TABLE IF NOT EXISTS leads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    company VARCHAR(100),
    source ENUM('Website', 'Referral', 'Social Media', 'Cold Call', 'Email Campaign', 'Other') DEFAULT 'Website',
    status ENUM('New', 'Contacted', 'Qualified', 'Proposal', 'Negotiation', 'Converted', 'Lost') DEFAULT 'New',
    priority ENUM('Low', 'Medium', 'High') DEFAULT 'Medium',
    notes TEXT,
    assigned_to INT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

-- Activity log for lead history
CREATE TABLE IF NOT EXISTS lead_activities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lead_id INT NOT NULL,
    user_id INT,
    action VARCHAR(255) NOT NULL,
    details TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Insert default admin user (password: admin123)
INSERT INTO users (username, email, password, role) VALUES
('admin', 'admin@example.com', '$2y$10$...hash...', 'admin');
```

### 3. Switch to PDO

Replace the existing `mysqli` connection in `config/database.php` with a **PDO** connection class:

- Singleton pattern or simple function returning a PDO instance.
- Enable exceptions mode (`PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`).
- Set default fetch mode to `PDO::FETCH_ASSOC`.
- Use environment-friendly config (constants or a simple config array).

### 4. User Authentication

Implement in `controllers/AuthController.php` and `models/User.php`:

- **Registration**: Username, email, password (bcrypt hashed via `password_hash()`).
- **Login**: Session-based auth with `password_verify()`.
- **Logout**: Destroy session.
- **Role-based access**: Admin can manage users; Manager and Agent can manage leads.
- **Auth middleware**: Redirect unauthenticated users to login page. Protect all routes except `/login` and `/register`.
- **CSRF protection**: Generate and validate CSRF tokens on all forms.

### 5. Admin Dashboard (`views/dashboard/index.php`)

Build a dashboard that displays:

- **Summary cards**: Total Leads, New Leads (today), Converted Leads, Lost Leads.
- **Status breakdown chart**: Pie or doughnut chart showing lead count by status (use Chart.js via CDN).
- **Source breakdown chart**: Bar chart showing leads by source.
- **Recent leads table**: Last 10 leads added.
- **Quick stats**: Conversion rate percentage, leads added this week/month.

Wire this through `controllers/DashboardController.php` which calls aggregate methods on the Lead model.

### 6. Full Lead CRUD

Expand the Lead model and controller to support:

- **Create**: Form with all new fields (name, email, phone, company, source, status, priority, notes, assigned_to).
- **Read**: List view with sorting (click column headers), searching (name/email/company), and filtering (by status, source, priority, date range).
- **Update**: Edit form pre-filled with existing data.
- **Delete**: Soft delete or hard delete with confirmation modal.
- **View**: Detail page showing all lead info + activity log history.
- **Pagination**: Server-side pagination (10/25/50 per page).
- **Bulk actions**: Select multiple leads and update status or delete.

### 7. Lead Activity Tracking

- Log every action on a lead (created, status changed, edited, note added) in `lead_activities` table.
- Display activity timeline on the lead detail page.
- Record which user performed each action.

### 8. REST API (`api/leads.php`)

Build a simple REST API:

| Method | Endpoint            | Description              |
|--------|---------------------|--------------------------|
| GET    | `/api/leads.php`         | List all leads (supports `?status=`, `?search=`, `?page=`, `?limit=` query params) |
| GET    | `/api/leads.php?id=1`    | Get single lead by ID    |
| POST   | `/api/leads.php`         | Create a new lead        |
| PUT    | `/api/leads.php?id=1`    | Update a lead            |
| DELETE | `/api/leads.php?id=1`    | Delete a lead            |

- Accept and return JSON.
- Use HTTP status codes (200, 201, 400, 404, 500).
- Validate input data.
- Support basic API key authentication via `X-API-Key` header (store valid keys in a config or DB).
- Return proper error responses: `{ "success": false, "message": "..." }`.

### 9. Mobile-Responsive UI (`assets/css/style.css`)

- Extract all inline styles from `public/index.php` into `assets/css/style.css`.
- Use a clean, modern design with a **sidebar navigation** layout.
- Implement responsive breakpoints:
  - Desktop (>1024px): Full sidebar + content.
  - Tablet (768–1024px): Collapsible sidebar.
  - Mobile (<768px): Hamburger menu, stacked cards, horizontal-scroll tables.
- Color scheme: Professional blue/white/gray palette (primary: `#3498db`).
- Style all form elements, buttons, tables, alerts, modals, and cards consistently.
- Add hover effects, transitions, and subtle shadows for polish.

### 10. JavaScript Functionality (`assets/js/app.js`)

- **Client-side form validation**: Validate required fields, email format, phone format before submit.
- **AJAX lead status updates**: Update status via fetch/XHR without full page reload, show success toast.
- **Delete confirmation**: Modal popup before deleting a lead.
- **Search debounce**: Live search with 300ms debounce on the leads list page.
- **Sidebar toggle**: Hamburger menu for mobile.
- **Chart rendering**: Initialize Chart.js charts on dashboard page.
- **Toast notifications**: Slide-in notifications for success/error feedback.
- **Bulk select**: Select-all checkbox logic for bulk actions.

### 11. Routing (Front Controller Pattern)

In `public/index.php`, implement simple routing:

```php
// Parse the request URI and method
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

// Route map
// GET  /                  → DashboardController@index
// GET  /login             → AuthController@showLogin
// POST /login             → AuthController@login
// GET  /register          → AuthController@showRegister
// POST /register          → AuthController@register
// GET  /logout            → AuthController@logout
// GET  /leads             → LeadController@index
// GET  /leads/create      → LeadController@create
// POST /leads/store       → LeadController@store
// GET  /leads/edit/{id}   → LeadController@edit
// POST /leads/update/{id} → LeadController@update
// GET  /leads/view/{id}   → LeadController@view
// POST /leads/delete/{id} → LeadController@delete
// API routes handled separately in api/leads.php
```

Use `.htaccess` for URL rewriting to route all requests through `public/index.php`.

### 12. Secure Coding Practices

Apply these throughout the entire codebase:

- **SQL Injection Prevention**: Use PDO prepared statements with named parameters for ALL queries.
- **XSS Prevention**: Use `htmlspecialchars($var, ENT_QUOTES, 'UTF-8')` on all output.
- **CSRF Protection**: Token-based validation on all POST forms.
- **Password Security**: `password_hash()` with `PASSWORD_BCRYPT` for storage, `password_verify()` for login.
- **Input Validation**: Sanitize and validate all user inputs server-side (`filter_var`, `trim`, type casting).
- **Session Security**: `session_regenerate_id(true)` after login, use `httponly` and `secure` cookie flags.
- **Error Handling**: Never expose raw errors to users; log errors to file, show user-friendly messages.
- **HTTP Headers**: Set `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `X-XSS-Protection: 1; mode=block`.

### 13. Code Quality Standards

- Add **PHPDoc comments** on every class, method, and property.
- Use meaningful variable and function names.
- Follow **PSR-12 coding standard** for PHP.
- Add inline comments explaining complex logic.
- Keep methods short and focused (single responsibility).
- Use constants for magic strings/numbers.

### 14. Update Documentation

Update `docs/setup.md` and `README.md` to reflect:

- New project structure.
- Updated database migration instructions.
- New features list.
- API documentation with example requests/responses (curl examples).
- Default admin credentials.
- Environment requirements.

---

## Implementation Order

Follow this sequence to avoid dependency issues:

1. **Database**: Create `database/migrations.sql` with all tables.
2. **Config**: Rewrite `config/database.php` with PDO.
3. **Models**: Build `User.php` and update `Lead.php` with full CRUD + stats methods.
4. **Auth**: Implement `AuthController.php` + login/register views.
5. **Routing**: Set up front controller in `public/index.php` + `.htaccess`.
6. **Layout**: Create `views/layouts/main.php` + partials (header, sidebar, footer).
7. **Dashboard**: Build `DashboardController.php` + dashboard view.
8. **Lead Pages**: Implement all lead views (list, create, edit, view) with full CRUD.
9. **Activity Log**: Add activity tracking to Lead model and display on lead detail page.
10. **CSS**: Extract and expand styles into `assets/css/style.css` (responsive).
11. **JavaScript**: Implement `assets/js/app.js` (validation, AJAX, charts, modals).
12. **REST API**: Build `api/leads.php` with JSON endpoints.
13. **Security Hardening**: Add CSRF tokens, security headers, session hardening.
14. **Documentation**: Update `README.md` and `docs/setup.md`.

---

## Constraints

- **No frameworks** — Use plain PHP, no Composer dependencies (except Chart.js via CDN for charts).
- **PHP 8.0+** compatible.
- **MySQL 5.7+** compatible.
- **No external CSS frameworks** — Write custom CSS (no Bootstrap/Tailwind).
- Preserve the existing color scheme (primary blue `#3498db`) and general UX patterns.
- All files must be self-contained and runnable via `php -S localhost:8000 -t public`.
