# PHP Lead Management System - Setup Documentation

## Prerequisites

### 1. PHP Installation (PHP 8.0+)

**Linux (Ubuntu/Debian):**
```bash
sudo apt update
sudo apt install php php-pdo php-mysql php-json php-mbstring
```

**Windows:**
- Download PHP from [https://windows.php.net/download](https://windows.php.net/download)
- Extract to `C:\php` and add to your system PATH
- Alternatively, install [XAMPP](https://www.apachefriends.org/) which bundles PHP, MySQL, and Apache
- Ensure `pdo_mysql` extension is enabled in `php.ini`

**macOS:**
```bash
brew install php
```

**Verify installation:**
```bash
php -v
php -m | grep pdo_mysql
```

---

### 2. MySQL Setup (MySQL 5.7+)

**Linux (Ubuntu/Debian):**
```bash
sudo apt install mysql-server
sudo mysql_secure_installation
```

**Windows/macOS:**
- Use [XAMPP](https://www.apachefriends.org/) or install MySQL from [https://dev.mysql.com/downloads/](https://dev.mysql.com/downloads/)

**Start MySQL service:**
```bash
# Linux
sudo systemctl start mysql

# macOS
brew services start mysql
```

---

## Database Setup

### 3. Run Migration Script

The migration script creates the database, all tables, and a default admin user.

```bash
mysql -u root -p < database/migrations.sql
```

This creates:
- **`users`** table — User accounts with roles (admin/manager/agent)
- **`leads`** table — Enhanced lead records with company, source, priority, notes, assignments
- **`lead_activities`** table — Activity log tracking all changes
- **`api_keys`** table — API key authentication for REST endpoints
- **Default admin user** — username: `admin`, password: `admin123`
- **Default API key** — `lms_api_key_default_2026_secure_token_abc123def456`

### Manual Database Creation

If you prefer running SQL manually:

```bash
mysql -u root -p
```

```sql
CREATE DATABASE IF NOT EXISTS lead_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE lead_management;
SOURCE database/migrations.sql;
```

---

## Project Configuration

### 4. Database Connection Settings

Open `config/database.php` and update the constants if needed:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'lead_management');
define('DB_USER', 'root');
define('DB_PASS', '');       // Set your MySQL password here
define('DB_CHARSET', 'utf8mb4');
```

The application uses PDO with a singleton pattern. All queries use prepared statements.

---

## Project Structure

```
php-lead-management/
├── config/
│   └── database.php            # PDO connection configuration
├── controllers/
│   ├── AuthController.php      # Authentication (login, register, logout)
│   ├── DashboardController.php # Dashboard statistics and chart data
│   └── LeadController.php      # Full lead CRUD, search, bulk actions
├── models/
│   ├── User.php                # User model (auth, roles, API keys)
│   └── Lead.php                # Lead model (CRUD, stats, activity logging)
├── views/
│   ├── layouts/main.php        # Master layout (sidebar + header + footer)
│   ├── auth/
│   │   ├── login.php           # Login form
│   │   └── register.php        # Registration form
│   ├── dashboard/
│   │   └── index.php           # Admin dashboard with charts
│   ├── leads/
│   │   ├── index.php           # Lead list (search, filters, pagination)
│   │   ├── create.php          # Add new lead form
│   │   ├── edit.php            # Edit lead form
│   │   └── view.php            # Lead detail + activity timeline
│   └── partials/
│       ├── header.php          # Top header bar
│       ├── sidebar.php         # Navigation sidebar
│       ├── footer.php          # Footer
│       └── 404.php             # Not found page
├── public/
│   ├── index.php               # Front controller (routes all requests)
│   └── .htaccess               # URL rewriting for Apache
├── assets/
│   ├── css/style.css           # Complete responsive stylesheet
│   └── js/app.js               # Client-side JavaScript
├── api/
│   └── leads.php               # REST API endpoints
├── database/
│   └── migrations.sql          # Full database schema
├── docs/
│   └── setup.md                # This setup documentation
├── .htaccess                   # Root-level Apache rewrite
└── README.md                   # Project overview
```

---

## Running the Project

### 5. Using PHP Built-in Server

Navigate to the project directory and start the PHP development server:

```bash
cd php-lead-management
php -S localhost:8000 -t public
```

Then open your browser and visit:

```
http://localhost:8000
```

### Using XAMPP / Apache

1. Copy the project folder to your web server's document root:
   - **XAMPP (Windows):** `C:\xampp\htdocs\php-lead-management\`
   - **XAMPP (Linux):** `/opt/lampp/htdocs/php-lead-management/`
   - **Apache (Linux):** `/var/www/html/php-lead-management/`

2. Enable `mod_rewrite` for Apache:
   ```bash
   sudo a2enmod rewrite
   sudo systemctl restart apache2
   ```

3. Start Apache and MySQL from the XAMPP control panel or terminal.

4. Open your browser and visit:
   ```
   http://localhost/php-lead-management/public/
   ```

---

## Default Credentials

| Item | Value |
|------|-------|
| Admin Username | `admin` |
| Admin Password | `admin123` |
| Admin Email | `admin@example.com` |
| Default API Key | `lms_api_key_default_2026_secure_token_abc123def456` |

> **Important:** Change the default admin password after first login in production.

---

## Features Guide

### Authentication
- Visit `/login` to sign in
- Visit `/register` to create a new account (assigned 'agent' role by default)
- Sessions are secured with httponly cookies and regenerated IDs

### Dashboard
- Summary cards: Total leads, new today, converted, lost
- Doughnut chart: Lead distribution by status
- Bar chart: Lead distribution by source
- Quick stats: Conversion rate, weekly/monthly counts
- Recent leads table with quick links

### Lead Management
- **Add Lead:** Fill in name, email, phone, company, source, status, priority, notes, assignee
- **View Leads:** Searchable, filterable, sortable table with pagination
- **Edit Lead:** Update any field; changes are logged in activity history
- **Delete Lead:** Confirmation modal before deletion
- **Bulk Actions:** Select multiple leads and change status or delete
- **AJAX Status:** Change status inline via dropdown (no page reload)

### REST API
- Authenticated via `X-API-Key` header
- Returns JSON with HTTP status codes
- Supports filtering, pagination, full CRUD
- See [README.md](../README.md) for curl examples

---

## Troubleshooting

| Problem | Solution |
|---------|----------|
| `pdo_mysql` extension not found | Install: `sudo apt install php-pdo php-mysql` and restart PHP |
| Database connection failed | Verify MySQL is running and credentials in `config/database.php` are correct |
| Tables not found | Run: `mysql -u root -p < database/migrations.sql` |
| Blank page | Enable error logging: set `display_errors = On` in `php.ini` temporarily |
| 404 on all routes | Ensure you're running `php -S localhost:8000 -t public` (note the `-t public`) |
| CSS/JS not loading | The built-in PHP server serves assets through `public/index.php`. Ensure the `/css/` and `/js/` routes are working |
| `.htaccess` not working | Enable `mod_rewrite` in Apache: `sudo a2enmod rewrite` |

---

## Security Notes

- All SQL queries use PDO prepared statements (parameterized)
- All user output is escaped with `htmlspecialchars()`
- CSRF tokens protect all POST forms
- Passwords are hashed with `bcrypt` via `password_hash()`
- Sessions use `httponly` cookies with `session_regenerate_id()` after login
- Security headers: `X-Content-Type-Options`, `X-Frame-Options`, `X-XSS-Protection`
