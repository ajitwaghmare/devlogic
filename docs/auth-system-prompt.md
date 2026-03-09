# Prompt: Secure Authentication System for Lead Management System

## Context

You are working on a PHP Lead Management System located at `/php-lead-management/`. The project uses a full MVC architecture with **PDO (MySQL)**, session-based auth, and no external PHP frameworks. The codebase already has a partial authentication implementation that must be **extended and hardened** to support a complete, production-grade auth system with role-based access control (RBAC).

---

## Existing Codebase Summary

### Database — `config/database.php`

- Singleton PDO connection to `lead_management` database (`127.0.0.1`, root, no password).
- Options: `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES = false`, charset `utf8mb4`.
- `Database::getConnection()` returns the shared PDO instance.
- `Database::resetInstance()` available for testing/reconnection.

### Users Table — `database/migrations_v2.sql`

```sql
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    first_name VARCHAR(50) NOT NULL DEFAULT '',
    last_name VARCHAR(50) NOT NULL DEFAULT '',
    phone VARCHAR(20) NULL,
    avatar_url VARCHAR(500) NULL,
    role ENUM('admin','manager','agent') NOT NULL DEFAULT 'agent',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at TIMESTAMP NULL DEFAULT NULL,
    email_verified_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE INDEX idx_username (username),
    UNIQUE INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_is_active (is_active),
    INDEX idx_deleted_at (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Current Roles — `ENUM('admin','manager','agent')`

The system currently defines three roles. **This must be expanded** to four roles (see requirements below).

### Existing Auth Controller — `controllers/AuthController.php`

Already implemented:

- `showLogin()` / `login()` — login form + POST handler with CSRF.
- `showRegister()` / `register()` — registration form + POST handler with CSRF.
- `logout()` — destroys session and clears cookie.
- `isLoggedIn()` — checks `$_SESSION['logged_in']` and `$_SESSION['user_id']`.
- `requireAuth()` — redirects to `/login` if not authenticated.
- `getUserId()` / `getUserRole()` — read session values.
- `generateCsrfToken()` / `validateCsrfToken()` — CSRF token management.

**What is NOT yet implemented:**

- Forgot Password / Password Reset flow
- Role-based access control (RBAC) middleware
- Account lockout after failed attempts
- "Remember Me" functionality
- Password strength enforcement
- Email verification
- Audit logging for auth events
- The two new roles (`sales_executive`, `viewer`)

### Existing User Model — `models/User.php`

Already implemented:

- `findById()`, `findByUsername()`, `findByEmail()` — lookup methods (exclude soft-deleted).
- `create()` — register user with `password_hash(PASSWORD_BCRYPT)`.
- `createWithProfile()` — extended creation with first/last name, phone, avatar.
- `updateProfile()` — update name, phone, avatar.
- `authenticate()` — verify password + check `is_active` + update `last_login_at`.
- `getAllUsers()`, `getActiveUsers()` — list queries.
- `usernameExists()`, `emailExists()` — uniqueness checks.
- `softDelete()`, `restore()`, `deactivate()`, `activate()` — user lifecycle.
- `validateApiKey()` — API key authentication for REST endpoints.

### Existing Views

- `views/auth/login.php` — Login form (username + password + CSRF token).
- `views/auth/register.php` — Registration form (username + email + password + confirm + CSRF token).
- Both use `url()` helper for links and `htmlspecialchars()` for XSS prevention.

### Front Controller — `public/index.php`

- Session configured with `cookie_httponly`, `use_strict_mode`.
- Security headers: `X-Content-Type-Options`, `X-Frame-Options`, `X-XSS-Protection`.
- Routes: `/login` (GET/POST), `/register` (GET/POST), `/logout`, `/` (dashboard), `/leads/*`.
- Auth routes (login, register) do NOT require authentication.
- All other routes call `AuthController::requireAuth()` via their respective controllers.

### Related Tables

- `api_keys` — API key storage with expiration, permissions JSON, last_used_at.
- `audit_logs` — Immutable audit trail (user_id, action, table_name, record_id, old/new values, IP, user_agent).
- `activities` — Application-level activity log.
- `notifications` — In-app notification system (user_id, type, title, message, is_read).

---

## Task

Implement a **complete, secure authentication system** with the features listed below. Preserve all existing functionality and extend it. Follow the existing code patterns, naming conventions, and architectural style (plain PHP MVC, PDO, no frameworks, sessions, CSRF tokens).

---

## Requirements

### 1. Expand Role Definitions

**Change the `role` ENUM** on the `users` table from `('admin','manager','agent')` to support four clearly defined roles:

| Role              | DB Value           | Description                                                       |
|-------------------|--------------------|-------------------------------------------------------------------|
| **Admin**         | `admin`            | Full system access. Manage users, roles, settings, all leads.     |
| **Sales Manager** | `sales_manager`    | Manage team leads, assign leads, view reports, manage agents.      |
| **Sales Executive** | `sales_executive` | Work assigned leads, create/edit own leads, update statuses.      |
| **Viewer**        | `viewer`           | Read-only access to leads and dashboard. Cannot create or edit.    |

Create a migration file `database/migrations_v3_auth.sql` that:

1. Alters the `users` table ENUM to include `sales_manager`, `sales_executive`, `viewer`.
2. Migrates existing data: `manager` → `sales_manager`, `agent` → `sales_executive`.
3. Creates a `password_resets` table (see Section 4).
4. Creates a `login_attempts` table (see Section 6).
5. Adds indexes for performance on new columns.
6. Seeds sample users for each role (all with password `password123`):
   - `admin` / admin@lms.com / Admin
   - `sales_mgr` / manager@lms.com / Sales Manager
   - `sales_exec` / exec@lms.com / Sales Executive
   - `viewer_user` / viewer@lms.com / Viewer

Include a rollback script `database/rollback_v3_auth.sql` to reverse these changes.

---

### 2. User Registration (Enhanced)

Extend the existing registration to support:

#### 2.1 Registration Form Fields

```
- First Name *         (min 2 chars, alpha + spaces only)
- Last Name *          (min 2 chars, alpha + spaces only)
- Username *           (3-30 chars, alphanumeric + underscores, unique)
- Email *              (valid format, unique, max 100 chars)
- Phone                (optional, 10-15 digits, format: +1234567890)
- Password *           (min 8 chars — see password policy below)
- Confirm Password *   (must match)
```

#### 2.2 Password Policy

Enforce a strong password policy on both client and server side:

- Minimum 8 characters
- At least one uppercase letter (A-Z)
- At least one lowercase letter (a-z)
- At least one digit (0-9)
- At least one special character (!@#$%^&*()_+-=)
- Must not contain the username or email local part
- Must not be in a list of common weak passwords (maintain an array of top 100 common passwords like `password`, `123456`, `qwerty`, etc.)

Display a **real-time password strength meter** on the registration form:

- **Weak** (red): Meets <3 criteria
- **Medium** (orange): Meets 3-4 criteria
- **Strong** (green): Meets all 5+ criteria

#### 2.3 Server-Side Validation

- All fields trimmed and sanitized
- Return all errors at once (not one at a time)
- Preserve submitted form values on validation failure (except passwords)
- Rate-limit registration: max 5 registrations per IP per hour

#### 2.4 Post-Registration Behavior

- **Do NOT auto-login** after registration (change from current behavior).
- New users are created with `is_active = 0` (pending admin approval).
- Show a "Registration successful! Your account is pending admin approval." message.
- Notify admins (insert a record in the `notifications` table) that a new user registered.
- Default role for self-registration: `viewer` (changeable by admin later).

---

### 3. Login / Logout (Enhanced)

#### 3.1 Login Form

Extend the existing login form to support:

```
- Username or Email *   (allow login with either)
- Password *
- Remember Me          (checkbox)
- Forgot Password?     (link)
```

#### 3.2 Login Logic

1. Accept username **or** email (detect format via `filter_var` for email).
2. Find the user by username or email (excluding soft-deleted).
3. Check `is_active = 1` — if inactive, show "Your account is deactivated. Contact admin."
4. Verify password with `password_verify()`.
5. Check for account lockout (see Section 6).
6. On **success**:
   - `session_regenerate_id(true)` to prevent session fixation.
   - Store in `$_SESSION`: `user_id`, `username`, `user_role`, `full_name`, `email`, `logged_in`, `login_time`.
   - Update `last_login_at` in users table.
   - Reset failed login attempts counter.
   - If "Remember Me" is checked, set a secure persistent cookie (see Section 3.4).
   - Log the login event in `audit_logs` (action: `login`, IP, user_agent).
   - Redirect to intended URL (if captured) or dashboard `/`.
7. On **failure**:
   - Increment failed attempt counter (see Section 6).
   - Show generic error: "Invalid credentials." (do not reveal whether username or password is wrong).
   - Log the failed attempt in `audit_logs`.

#### 3.3 Logout Logic

1. Clear all session data.
2. Delete the "Remember Me" cookie (if present) and invalidate the token in the database.
3. Destroy the session.
4. Regenerate session ID.
5. Log the logout event in `audit_logs`.
6. Redirect to `/login` with a "You have been logged out." flash message.

#### 3.4 Remember Me

Implement a secure "Remember Me" feature:

1. On login with "Remember Me" checked:
   - Generate a cryptographically random token: `bin2hex(random_bytes(32))`.
   - Hash the token with `hash('sha256', $token)` before storing in DB.
   - Store `user_id`, `hashed_token`, `expires_at` (30 days) in a `remember_tokens` table.
   - Set an HTTP-only, secure cookie `remember_me` with `user_id:plain_token`, expiring in 30 days.
2. On page load (in `requireAuth` or a middleware check):
   - If session is not active but `remember_me` cookie exists:
     - Parse `user_id:token` from the cookie.
     - Hash the token and look up in `remember_tokens` where `user_id` matches, token matches, and `expires_at > NOW()`.
     - If valid, regenerate session, log the user in, and issue a **new** token (token rotation).
     - If invalid, delete the cookie and all tokens for that user (possible theft detection).
3. On logout: delete all `remember_tokens` for the user.

Create the `remember_tokens` table in the migration:

```sql
CREATE TABLE IF NOT EXISTS remember_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash VARCHAR(64) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_token_hash (token_hash),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

### 4. Forgot Password / Password Reset

Implement a full password reset flow:

#### 4.1 Forgot Password Page (`/forgot-password`)

- Form with a single field: **Email address**.
- On submit:
  1. Validate email format.
  2. Look up user by email (exclude soft-deleted, include inactive).
  3. **Always show the same success message** regardless of whether the email exists: "If an account with that email exists, a password reset link has been generated."
  4. If user exists:
     - Generate a reset token: `bin2hex(random_bytes(32))`.
     - Hash it: `hash('sha256', $token)`.
     - Store in `password_resets` table with `email`, `token_hash`, `expires_at` (1 hour from now).
     - Delete any previous reset tokens for this email.
     - **For development purposes** (no email server): Display the reset link on the confirmation page or store it in a flash message. Format: `/reset-password?token={plain_token}&email={email}`.
     - In production, this would be sent via email (add a TODO comment for email integration).
  5. Rate-limit: max 3 reset requests per email per hour.

#### 4.2 Password Reset Page (`/reset-password`)

- Accepts `token` and `email` as query parameters.
- Form fields: **New Password**, **Confirm New Password**.
- On submit:
  1. Validate the token:
     - Hash the provided token.
     - Look up in `password_resets` where `email` matches, `token_hash` matches, and `expires_at > NOW()`.
  2. If invalid or expired: show "This reset link is invalid or has expired." with a link to request a new one.
  3. If valid:
     - Validate new password against the password policy (Section 2.2).
     - Update the user's password (`password_hash`).
     - Delete all reset tokens for this email.
     - Delete all remember tokens for this user (force re-login everywhere).
     - Log the password change in `audit_logs`.
     - Redirect to `/login` with flash message: "Password reset successful. Please log in with your new password."

#### 4.3 Password Resets Table

```sql
CREATE TABLE IF NOT EXISTS password_resets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    token_hash VARCHAR(64) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_token_hash (token_hash),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

### 5. Role-Based Access Control (RBAC)

Implement a granular permission system based on the four roles.

#### 5.1 Permission Matrix

| Permission                  | Admin | Sales Manager | Sales Executive | Viewer |
|-----------------------------|:-----:|:-------------:|:---------------:|:------:|
| **Dashboard — View**        |  ✅   |      ✅       |       ✅        |   ✅   |
| **Dashboard — Full Stats**  |  ✅   |      ✅       |       ❌        |   ❌   |
| **Leads — View All**        |  ✅   |      ✅       |       ❌        |   ✅   |
| **Leads — View Own/Assigned** | ✅  |      ✅       |       ✅        |   ✅   |
| **Leads — Create**          |  ✅   |      ✅       |       ✅        |   ❌   |
| **Leads — Edit Any**        |  ✅   |      ✅       |       ❌        |   ❌   |
| **Leads — Edit Own/Assigned** | ✅  |      ✅       |       ✅        |   ❌   |
| **Leads — Delete**          |  ✅   |      ❌       |       ❌        |   ❌   |
| **Leads — Bulk Actions**    |  ✅   |      ✅       |       ❌        |   ❌   |
| **Leads — Assign**          |  ✅   |      ✅       |       ❌        |   ❌   |
| **Leads — Export**          |  ✅   |      ✅       |       ❌        |   ❌   |
| **Users — View List**       |  ✅   |      ✅       |       ❌        |   ❌   |
| **Users — Create**          |  ✅   |      ❌       |       ❌        |   ❌   |
| **Users — Edit**            |  ✅   |      ❌       |       ❌        |   ❌   |
| **Users — Delete**          |  ✅   |      ❌       |       ❌        |   ❌   |
| **Users — Assign Roles**    |  ✅   |      ❌       |       ❌        |   ❌   |
| **Users — Activate/Deactivate** | ✅ |     ❌       |       ❌        |   ❌   |
| **Reports — View**          |  ✅   |      ✅       |       ❌        |   ✅   |
| **Reports — Export**        |  ✅   |      ✅       |       ❌        |   ❌   |
| **Settings — View**         |  ✅   |      ❌       |       ❌        |   ❌   |
| **Settings — Edit**         |  ✅   |      ❌       |       ❌        |   ❌   |
| **API Keys — Manage**       |  ✅   |      ❌       |       ❌        |   ❌   |
| **Audit Logs — View**       |  ✅   |      ❌       |       ❌        |   ❌   |

#### 5.2 RBAC Implementation

Create a new file `helpers/AccessControl.php`:

```php
class AccessControl
{
    /**
     * Permission map: role => [permission1, permission2, ...]
     */
    private static array $permissions = [ /* ... */ ];

    /**
     * Check if the current user has a specific permission.
     */
    public static function hasPermission(string $permission): bool { /* ... */ }

    /**
     * Require a specific permission or return 403.
     */
    public static function requirePermission(string $permission): void { /* ... */ }

    /**
     * Check if user has a specific role.
     */
    public static function hasRole(string $role): bool { /* ... */ }

    /**
     * Require one of the given roles or return 403.
     */
    public static function requireRole(string ...$roles): void { /* ... */ }

    /**
     * Check if user can access a specific lead (owns it or has permission to view all).
     */
    public static function canAccessLead(array $lead): bool { /* ... */ }

    /**
     * Check if user can edit a specific lead.
     */
    public static function canEditLead(array $lead): bool { /* ... */ }

    /**
     * Get the list of permissions for a given role.
     */
    public static function getPermissionsForRole(string $role): array { /* ... */ }

    /**
     * Get all defined roles.
     */
    public static function getAllRoles(): array { /* ... */ }
}
```

#### 5.3 Integration Points

- **Front Controller (`public/index.php`)**: After `requireAuth()`, check route-level permissions using `AccessControl::requirePermission()`.
- **Controllers**: Check permission before executing any action. Example:
  ```php
  public function delete(int $id): void {
      AccessControl::requirePermission('leads.delete');
      // ...
  }
  ```
- **Views**: Conditionally show/hide UI elements based on permissions:
  ```php
  <?php if (AccessControl::hasPermission('leads.create')): ?>
      <a href="<?= url('/leads/create') ?>" class="btn btn-primary">Add Lead</a>
  <?php endif; ?>
  ```
- **Lead Queries**: Sales Executives should only see leads where `assigned_to = current_user_id` OR `created_by = current_user_id`. Modify the Lead model's query methods to accept and apply this filter.

#### 5.4 Forbidden Page (403)

Create `views/partials/403.php`:

- Display a styled "Access Denied" page.
- Show a message: "You do not have permission to access this resource."
- Include a "Go to Dashboard" button.
- Log the access attempt in `audit_logs`.

---

### 6. Account Lockout & Brute-Force Protection

#### 6.1 Login Attempts Table

```sql
CREATE TABLE IF NOT EXISTS login_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username_or_email VARCHAR(100) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    success TINYINT(1) NOT NULL DEFAULT 0,
    INDEX idx_username_email (username_or_email),
    INDEX idx_ip_address (ip_address),
    INDEX idx_attempted_at (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### 6.2 Lockout Rules

- **Per-account**: After **5 consecutive failed attempts** for the same username/email within 15 minutes, lock the account for **15 minutes**.
- **Per-IP**: After **10 failed attempts** from the same IP within 15 minutes, block that IP for **30 minutes**.
- On lockout, show: "Too many failed login attempts. Please try again in X minutes."
- Successful login resets the attempt counter for that account.
- Admin can manually unlock accounts.

#### 6.3 Implementation

Add methods to the `AuthController` or a new `helpers/RateLimiter.php`:

```php
class RateLimiter
{
    public static function recordAttempt(string $identifier, string $ip, bool $success): void { /* ... */ }
    public static function isAccountLocked(string $identifier): bool { /* ... */ }
    public static function isIpBlocked(string $ip): bool { /* ... */ }
    public static function getRemainingLockoutMinutes(string $identifier): int { /* ... */ }
    public static function clearAttempts(string $identifier): void { /* ... */ }
    public static function cleanupOldAttempts(): void { /* ... */ } // Cron-callable
}
```

---

### 7. Password Hashing (Enhanced)

Ensure the following throughout the system:

- Use `password_hash($password, PASSWORD_BCRYPT, ['cost' => 12])` for all new passwords.
- Use `password_verify()` for all authentication checks.
- Implement **password rehashing**: After successful login, check if the stored hash needs upgrading with `password_needs_rehash()`. If yes, re-hash and update the database transparently.
- **Never** log, display, or store passwords in plain text anywhere.
- Passwords must never appear in URL query strings, error logs, or audit logs.

Add a `changePassword()` method to the User model:

```php
/**
 * Change a user's password.
 * Requires the current password for verification (unless admin override).
 */
public function changePassword(int $userId, string $newPassword, ?string $currentPassword = null, bool $adminOverride = false): bool
```

And a "Change Password" form accessible from the user's profile page at `/profile/change-password`.

---

### 8. Session Security Hardening

Apply these session security measures in `public/index.php` or a bootstrap file:

```php
// Session configuration (set BEFORE session_start())
ini_set('session.cookie_httponly', 1);       // Prevent JS access to session cookie
ini_set('session.cookie_secure', 0);         // Set to 1 in production (HTTPS only)
ini_set('session.cookie_samesite', 'Strict'); // Prevent CSRF via cookies
ini_set('session.use_strict_mode', 1);       // Reject uninitialized session IDs
ini_set('session.use_only_cookies', 1);      // No session ID in URLs
ini_set('session.gc_maxlifetime', 1800);     // 30-minute server-side expiry
ini_set('session.cookie_lifetime', 0);       // Cookie expires when browser closes

session_start();

// Session timeout check
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 1800)) {
    // Session expired
    session_unset();
    session_destroy();
    session_start();
    $_SESSION['flash_error'] = 'Your session has expired. Please log in again.';
    header('Location: ' . url('/login'));
    exit;
}
$_SESSION['last_activity'] = time();

// Fingerprint validation (detect session hijacking)
$fingerprint = hash('sha256', $_SERVER['HTTP_USER_AGENT'] . ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
if (isset($_SESSION['fingerprint']) && $_SESSION['fingerprint'] !== $fingerprint) {
    session_unset();
    session_destroy();
    header('Location: ' . url('/login'));
    exit;
}
$_SESSION['fingerprint'] = $fingerprint;
```

---

### 9. Flash Messages

Implement a flash message system for auth feedback:

Create `helpers/Flash.php`:

```php
class Flash
{
    public static function set(string $type, string $message): void
    {
        $_SESSION['flash_messages'][] = ['type' => $type, 'message' => $message];
    }

    public static function get(): array
    {
        $messages = $_SESSION['flash_messages'] ?? [];
        unset($_SESSION['flash_messages']);
        return $messages;
    }

    public static function hasMessages(): bool
    {
        return !empty($_SESSION['flash_messages']);
    }
}
```

Types: `success`, `error`, `warning`, `info`.

Display in the layout template (`views/layouts/main.php`) and on auth pages.

---

### 10. Audit Logging for Auth Events

Log all authentication-related events in the existing `audit_logs` table:

| Event                    | Action Value           | Details Stored                               |
|--------------------------|------------------------|----------------------------------------------|
| Successful login         | `auth_login`           | IP, user_agent, remember_me used             |
| Failed login             | `auth_login_failed`    | IP, user_agent, username/email attempted     |
| Logout                   | `auth_logout`          | IP                                           |
| Registration             | `auth_register`        | IP, username, email                          |
| Password reset requested | `auth_password_reset_request` | IP, email                             |
| Password reset completed | `auth_password_reset`  | IP                                           |
| Password changed         | `auth_password_change` | IP, method (self/admin)                      |
| Account locked           | `auth_account_locked`  | IP, username/email, attempts count           |
| Account activated        | `auth_account_activate` | Admin user ID, target user ID               |
| Account deactivated      | `auth_account_deactivate` | Admin user ID, target user ID            |
| Role changed             | `auth_role_change`     | Admin user ID, old role, new role            |

Create a helper or extend a model:

```php
class AuditLog
{
    public static function log(string $action, ?int $userId = null, string $tableName = 'users', ?int $recordId = null, ?array $oldValues = null, ?array $newValues = null): void
    {
        $db = Database::getConnection();
        $stmt = $db->prepare(
            "INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent, created_at)
             VALUES (:user_id, :action, :table_name, :record_id, :old_values, :new_values, :ip, :ua, CURRENT_TIMESTAMP)"
        );
        $stmt->execute([
            ':user_id'    => $userId,
            ':action'     => $action,
            ':table_name' => $tableName,
            ':record_id'  => $recordId ?? 0,
            ':old_values'  => $oldValues ? json_encode($oldValues) : null,
            ':new_values'  => $newValues ? json_encode($newValues) : null,
            ':ip'         => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ':ua'         => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
        ]);
    }
}
```

---

### 11. Admin User Management Panel

Create a user management section accessible only to Admins at `/users`:

#### Routes

| Method | Route              | Action                            |
|--------|--------------------|-----------------------------------|
| GET    | `/users`           | List all users with filters       |
| GET    | `/users/create`    | Show create user form             |
| POST   | `/users/store`     | Create a new user                 |
| GET    | `/users/edit/{id}` | Show edit user form               |
| POST   | `/users/update/{id}` | Update user details             |
| POST   | `/users/toggle-status/{id}` | Activate/Deactivate user |
| POST   | `/users/delete/{id}` | Soft-delete user                |

#### User List Page (`views/users/index.php`)

- Table columns: ID, Name, Username, Email, Role, Status (Active/Inactive), Last Login, Actions.
- Filter by: Role (dropdown), Status (Active/Inactive/All).
- Search by: Name, username, email.
- Actions: Edit, Activate/Deactivate toggle, Delete.
- Show badge for role (color-coded).
- Show badge for status (green=active, red=inactive).

#### Create/Edit User Form

- Fields: First Name, Last Name, Username, Email, Phone, Role (dropdown), Active (toggle), Password (required on create, optional on edit).
- Admin can assign any role.
- Admin can bypass the "pending approval" state.

#### Controller — `controllers/UserController.php`

- All methods require `admin` role.
- Use `AccessControl::requireRole('admin')` at the top of each method.
- Handle soft-delete (not hard delete).
- Log all changes in `audit_logs`.

---

### 12. User Profile Page

Allow authenticated users to view and edit their own profile at `/profile`:

#### Routes

| Method | Route                    | Action                     |
|--------|--------------------------|----------------------------|
| GET    | `/profile`               | View own profile           |
| POST   | `/profile/update`        | Update own profile         |
| GET    | `/profile/change-password` | Show change password form |
| POST   | `/profile/change-password` | Process password change   |

#### Profile View (`views/profile/index.php`)

- Display: Full name, username (read-only), email, phone, role (read-only), avatar, join date, last login.
- Edit form: First name, last name, phone, avatar URL.
- Separate "Change Password" section requiring current password + new password + confirm.

---

### 13. Views & UI Components

#### 13.1 Auth Pages Updates

**Login page** (`views/auth/login.php`) — Add:
- "Username or Email" label on the input.
- "Remember Me" checkbox.
- "Forgot Password?" link below the form.
- Flash message display area.

**Register page** (`views/auth/register.php`) — Add:
- First Name, Last Name fields.
- Phone field (optional).
- Password strength meter (JS).
- Password requirements listed below the field.
- Note: "Accounts require admin approval before access is granted."

**Forgot Password page** (`views/auth/forgot-password.php`) — New:
- Email input field.
- Submit button.
- Flash message area.
- Link back to login.

**Reset Password page** (`views/auth/reset-password.php`) — New:
- New Password + Confirm fields.
- Password strength meter.
- Hidden fields for token and email.

#### 13.2 Sidebar Integration

Update `views/partials/sidebar.php` to:
- Show navigation items based on the current user's permissions.
- Show user avatar + name + role badge at the top/bottom.
- Highlight the active page.
- Include "Users" menu item (admin only).
- Include "Profile" link.
- Include "Logout" button.

#### 13.3 CSS Classes for Auth

Add to `assets/css/style.css`:

```css
/* Password strength meter */
.password-strength { /* ... */ }
.password-strength--weak { background: #dc3545; }
.password-strength--medium { background: #fd7e14; }
.password-strength--strong { background: #28a745; }

/* Role badges */
.badge-admin { background: #dc3545; }
.badge-sales-manager { background: #007bff; }
.badge-sales-executive { background: #28a745; }
.badge-viewer { background: #6c757d; }

/* Status badges */
.badge-active { background: #28a745; }
.badge-inactive { background: #dc3545; }

/* Flash messages */
.flash-success { border-left: 4px solid #28a745; background: #d4edda; }
.flash-error { border-left: 4px solid #dc3545; background: #f8d7da; }
.flash-warning { border-left: 4px solid #ffc107; background: #fff3cd; }
.flash-info { border-left: 4px solid #17a2b8; background: #d1ecf1; }

/* 403 page */
.forbidden-page { /* styled like 404 page */ }
```

---

### 14. JavaScript Enhancements

Add to `assets/js/app.js`:

#### 14.1 Password Strength Meter

```javascript
function checkPasswordStrength(password) {
    // Returns: { score: 0-5, label: 'Weak'|'Medium'|'Strong', criteria: {...} }
    // Criteria: length >= 8, hasUpper, hasLower, hasDigit, hasSpecial
}
```

- Attach to password input on register and reset-password pages.
- Update a visual meter bar and text label in real-time.
- Show/hide criteria checklist (✓ green / ✗ red).

#### 14.2 Client-Side Validation

- Validate all auth forms before submit.
- Show inline error messages next to fields.
- Disable submit button until required fields are filled.
- Match confirm password in real-time.

#### 14.3 Session Timeout Warning

- If session is about to expire (e.g., 5 minutes before), show a modal: "Your session is about to expire. Click to stay logged in."
- Include a "Stay Logged In" button that makes an AJAX request to `/session/refresh` to reset the session timer.
- If no action, redirect to `/login` when the session expires.

---

### 15. Testing Considerations

Update or create PHPUnit tests in `tests/Unit/`:

- **`AuthControllerTest.php`**: Test login, registration, logout, CSRF validation, remember me, account lockout.
- **`UserModelTest.php`**: Test `create`, `findByUsername`, `findByEmail`, `authenticate`, `changePassword`, `softDelete`, `activate`.
- **`AccessControlTest.php`**: Test permission checks for all roles and edge cases (e.g., viewer trying to create a lead).
- **`RateLimiterTest.php`**: Test lockout logic, attempt counting, IP blocking.
- **`FlashTest.php`**: Test set/get/clear.

Ensure the test bootstrap (`tests/bootstrap.php`) properly configures a test database or mock PDO connections.

---

## File Summary

### New Files to Create

| File | Purpose |
|------|---------|
| `database/migrations_v3_auth.sql` | Schema changes for expanded auth system |
| `database/rollback_v3_auth.sql` | Rollback script for v3 changes |
| `helpers/AccessControl.php` | RBAC permission checking |
| `helpers/RateLimiter.php` | Brute-force / lockout protection |
| `helpers/Flash.php` | Session flash messages |
| `helpers/AuditLog.php` | Centralized audit logging |
| `controllers/UserController.php` | Admin user management |
| `controllers/ProfileController.php` | User self-service profile |
| `views/auth/forgot-password.php` | Forgot password form |
| `views/auth/reset-password.php` | Reset password form |
| `views/users/index.php` | User list (admin) |
| `views/users/create.php` | Create user form (admin) |
| `views/users/edit.php` | Edit user form (admin) |
| `views/profile/index.php` | User profile page |
| `views/profile/change-password.php` | Change password form |
| `views/partials/403.php` | Forbidden error page |
| `views/partials/flash-messages.php` | Flash message partial |
| `tests/Unit/AccessControlTest.php` | RBAC unit tests |
| `tests/Unit/RateLimiterTest.php` | Rate limiter unit tests |

### Existing Files to Modify

| File | Changes |
|------|---------|
| `models/User.php` | Add `findByUsernameOrEmail()`, `changePassword()`, `updateRole()`, `updatePassword()`, `getByRole()`, `getPendingUsers()`, password rehash logic |
| `controllers/AuthController.php` | Enhance login (email login, remember me, lockout check, audit logging), enhance register (new fields, pending approval, notification), add `showForgotPassword()`, `forgotPassword()`, `showResetPassword()`, `resetPassword()`, session fingerprinting |
| `views/auth/login.php` | Add remember me, forgot password link, email/username label, flash messages |
| `views/auth/register.php` | Add first/last name, phone, strength meter, approval notice |
| `views/partials/sidebar.php` | Permission-based menu rendering |
| `views/layouts/main.php` | Include flash messages partial, session timeout JS |
| `public/index.php` | Add new routes (forgot-password, reset-password, users/*, profile/*), session hardening, remember me check |
| `assets/css/style.css` | Auth styles, badges, flash messages, password meter, 403 page |
| `assets/js/app.js` | Password strength meter, client-side validation, session timeout warning |
| `config/database.php` | No changes needed (already well-configured) |

---

## Implementation Order

Follow this dependency-safe sequence:

1. **Migration** — Create `database/migrations_v3_auth.sql` and `rollback_v3_auth.sql`.
2. **Helpers** — Build `Flash.php`, `AuditLog.php`, `RateLimiter.php`, `AccessControl.php`.
3. **User Model** — Extend `models/User.php` with new methods.
4. **Auth Controller** — Enhance `controllers/AuthController.php` (login, register, forgot/reset password).
5. **Session Hardening** — Update `public/index.php` with session security measures.
6. **Forgot/Reset Password Views** — Create `views/auth/forgot-password.php` and `views/auth/reset-password.php`.
7. **Update Login/Register Views** — Modify existing auth views.
8. **RBAC Integration** — Wire `AccessControl` into controllers and views.
9. **User Management** — Build `UserController.php` + views.
10. **Profile** — Build `ProfileController.php` + views.
11. **Sidebar/Layout** — Update with permission-based navigation.
12. **CSS** — Add all new styles.
13. **JavaScript** — Password meter, validation, session timeout.
14. **403 Page + Flash Partial** — Create error/feedback views.
15. **Routes** — Register all new routes in `public/index.php`.
16. **Tests** — Write/update PHPUnit tests.
17. **Audit** — Verify all auth events are logged.

---

## Constraints

- **No frameworks** — Plain PHP, no Composer dependencies (except PHPUnit for testing).
- **PHP 8.0+** compatible.
- **MySQL 5.7+** compatible.
- **No external CSS frameworks** — Custom CSS only (existing `style.css` palette: primary `#3498db`).
- **No email sending** — For forgot password, display the reset link directly on the page (dev mode).
- Preserve existing color scheme, layout, and UX patterns.
- All files must be runnable via `php -S localhost:8000 -t public`.
- Use PDO prepared statements for **all** database queries.
- Use `htmlspecialchars($var, ENT_QUOTES, 'UTF-8')` on **all** output.
- Use CSRF tokens on **all** POST forms.
- Follow PSR-12 coding standards and include PHPDoc comments on every class and method.
