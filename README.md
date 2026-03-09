# PHP Lead Management System

A complete, production-quality Lead Management System built with **PHP**, **MySQL**, **HTML**, **CSS**, and **JavaScript**. Features MVC architecture, user authentication, admin dashboard with charts, full CRUD, REST API, and mobile-responsive UI.

## Features

- **User Authentication** — Login, registration, session-based auth with bcrypt passwords
- **Role-Based Access** — Admin, Manager, and Agent roles
- **Admin Dashboard** — Summary cards, Chart.js charts (status/source breakdown), conversion rate stats
- **Full Lead CRUD** — Create, Read, Update, Delete with all fields
- **Search & Filters** — Search by name/email/company, filter by status/source/priority/date range
- **Sorting & Pagination** — Click column headers to sort, server-side pagination (10/25/50 per page)
- **Bulk Actions** — Multi-select leads for bulk status change or delete
- **AJAX Status Updates** — Change lead status inline without page reload
- **Activity Tracking** — Full audit log of all lead changes with user attribution
- **REST API** — JSON endpoints with API key authentication
- **Mobile-Responsive** — Sidebar layout with hamburger menu for mobile
- **Security** — CSRF protection, XSS prevention, PDO prepared statements, security headers

## Quick Start

### Prerequisites

- PHP 8.0+
- MySQL 5.7+
- Web browser

### Setup

1. **Clone the repository:**
   ```bash
   git clone <repository-url>
   cd php-lead-management
   ```

2. **Create the database:**
   ```bash
   mysql -u root -p < database/migrations.sql
   ```

3. **Configure database credentials** (if not using defaults):
   Edit `config/database.php` and update `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`.

4. **Start the PHP development server:**
   ```bash
   php -S localhost:8000 -t public
   ```

5. **Open your browser:** [http://localhost:8000](http://localhost:8000)

### Default Admin Login

- **Username:** `admin`
- **Password:** `admin123`

## Project Structure

```
php-lead-management/
├── config/
│   └── database.php            # PDO database connection (singleton)
├── controllers/
│   ├── AuthController.php      # Login, logout, register
│   ├── DashboardController.php # Dashboard stats & charts
│   └── LeadController.php      # Lead CRUD, search, bulk actions
├── models/
│   ├── User.php                # User authentication & management
│   └── Lead.php                # Lead CRUD, stats, activity logging
├── views/
│   ├── layouts/main.php        # Master layout template
│   ├── auth/                   # Login & register forms
│   ├── dashboard/              # Dashboard with charts
│   ├── leads/                  # Lead list, create, edit, view
│   └── partials/               # Header, sidebar, footer, 404
├── public/
│   ├── index.php               # Front controller (all routes)
│   └── .htaccess               # URL rewriting
├── assets/
│   ├── css/style.css           # Full responsive stylesheet
│   └── js/app.js               # Client-side JS (validation, AJAX, charts)
├── api/
│   └── leads.php               # REST API endpoints
├── database/
│   └── migrations.sql          # Complete DB schema
└── docs/
    └── setup.md                # Detailed setup guide
```

## REST API

All API endpoints require an `X-API-Key` header.

**Default API Key:** `lms_api_key_default_2026_secure_token_abc123def456`

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/leads.php` | List leads (?search=, ?status=, ?page=, ?limit=) |
| GET | `/api/leads.php?id=1` | Get single lead |
| POST | `/api/leads.php` | Create lead (JSON body) |
| PUT | `/api/leads.php?id=1` | Update lead (JSON body) |
| DELETE | `/api/leads.php?id=1` | Delete lead |

### Example Requests

```bash
# List all leads
curl -H "X-API-Key: lms_api_key_default_2026_secure_token_abc123def456" \
     http://localhost:8000/api/leads.php

# Get a single lead
curl -H "X-API-Key: lms_api_key_default_2026_secure_token_abc123def456" \
     http://localhost:8000/api/leads.php?id=1

# Create a lead
curl -X POST \
     -H "X-API-Key: lms_api_key_default_2026_secure_token_abc123def456" \
     -H "Content-Type: application/json" \
     -d '{"name":"John Doe","email":"john@example.com","phone":"+1234567890","company":"Acme Corp","source":"Website","priority":"High"}' \
     http://localhost:8000/api/leads.php

# Update a lead
curl -X PUT \
     -H "X-API-Key: lms_api_key_default_2026_secure_token_abc123def456" \
     -H "Content-Type: application/json" \
     -d '{"status":"Contacted","notes":"Follow-up scheduled"}' \
     http://localhost:8000/api/leads.php?id=1

# Delete a lead
curl -X DELETE \
     -H "X-API-Key: lms_api_key_default_2026_secure_token_abc123def456" \
     http://localhost:8000/api/leads.php?id=1
```

## License

This project is open-source and available under the MIT License.