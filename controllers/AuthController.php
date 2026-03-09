<?php

/**
 * Authentication Controller (v3)
 *
 * Handles user login, registration, logout, forgot/reset password.
 * Includes Remember Me, brute-force protection, audit logging,
 * and enhanced session management.
 *
 * @package LeadManagement\Controllers
 */

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../helpers/Flash.php';
require_once __DIR__ . '/../helpers/AuditLog.php';
require_once __DIR__ . '/../helpers/RateLimiter.php';

class AuthController
{
    /** @var User User model instance */
    private $userModel;

    /** @var PDO Database connection */
    private $db;

    /** @var array Common weak passwords list */
    private static $commonPasswords = [
        'password', '123456', '12345678', '123456789', '1234567890', 'qwerty',
        'abc123', 'password1', '111111', '123123', 'admin', 'letmein',
        'welcome', 'monkey', 'dragon', 'master', 'login', 'princess',
        'football', 'shadow', 'sunshine', 'trustno1', 'iloveyou', 'batman',
        'access', 'hello', 'charlie', 'donald', '654321', 'baseball',
        'michael', 'password123', 'pass123', 'pass1234', 'qwerty123',
        'password1234', 'passw0rd', 'p@ssword', 'p@ssw0rd', 'admin123',
        'root', 'toor', 'user', 'test', 'guest', 'info', 'mysql',
        'oracle', '1q2w3e4r', '1qaz2wsx', 'zaq12wsx', 'qazwsx',
        'changeme', 'default', 'secret', 'public', 'private',
        'starwars', 'whatever', 'freedom', 'nothing', 'computer',
        'superman', 'internet', 'ginger', 'killer', 'jordan',
        'jennifer', 'hunter', 'amanda', 'jessica', 'thomas',
        'andrew', 'joshua', 'maggie', 'soccer', 'hockey',
        'rangers', 'pepper', 'george', 'charlie', 'summer',
        'buster', 'bailey', 'cookie', 'flower', 'corvette',
        'blahblah', 'fuckyou', 'ashley', 'nicole', 'daniel',
        'matrix', 'maverick', 'merlin', 'phoenix', 'diamond',
        'bigdog', 'cheese', 'butter', 'dakota', 'dallas',
        'banana', 'coffee', 'harley', 'heaven', 'jackson',
        'asdfgh', 'asdf1234', 'zxcvbn', 'zxcvbnm', 'qwertyuiop',
        '987654321', '12341234', '11111111', '00000000', 'abcdef',
    ];

    /**
     * Constructor.
     *
     * @param PDO $db
     */
    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->userModel = new User($db);
    }

    // ==================================================================
    // LOGIN
    // ==================================================================

    /**
     * Display the login form.
     *
     * @return void
     */
    public function showLogin(): void
    {
        if ($this->isLoggedIn()) {
            header('Location: ' . url('/'));
            exit;
        }

        $error = '';
        $csrfToken = $this->generateCsrfToken();
        require __DIR__ . '/../views/auth/login.php';
    }

    /**
     * Process login form submission.
     * Supports username or email, remember me, brute-force protection.
     *
     * @return void
     */
    public function login(): void
    {
        if (!$this->validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $error = 'Invalid request. Please try again.';
            $csrfToken = $this->generateCsrfToken();
            require __DIR__ . '/../views/auth/login.php';
            return;
        }

        $identifier = trim($_POST['username'] ?? '');
        $password   = $_POST['password'] ?? '';
        $rememberMe = !empty($_POST['remember_me']);
        $ip         = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        if (empty($identifier) || empty($password)) {
            $error = 'Please enter both username/email and password.';
            $csrfToken = $this->generateCsrfToken();
            require __DIR__ . '/../views/auth/login.php';
            return;
        }

        // Check IP block
        if (RateLimiter::isIpBlocked($ip)) {
            $error = 'Too many failed login attempts from your IP. Please try again later.';
            $csrfToken = $this->generateCsrfToken();
            require __DIR__ . '/../views/auth/login.php';
            return;
        }

        // Check account lockout
        if (RateLimiter::isAccountLocked($identifier)) {
            $remaining = RateLimiter::getRemainingLockoutMinutes($identifier);
            $error = "Too many failed login attempts. Please try again in {$remaining} minute(s).";
            AuditLog::authEvent('auth_account_locked', null, null, [
                'identifier' => $identifier,
                'ip'         => $ip,
            ]);
            $csrfToken = $this->generateCsrfToken();
            require __DIR__ . '/../views/auth/login.php';
            return;
        }

        // Check if user exists and is active first
        $userCheck = $this->userModel->findByUsernameOrEmail($identifier);
        if ($userCheck && empty($userCheck['is_active'])) {
            $error = 'Your account is deactivated. Contact an administrator.';
            RateLimiter::recordAttempt($identifier, $ip, false);
            $csrfToken = $this->generateCsrfToken();
            require __DIR__ . '/../views/auth/login.php';
            return;
        }

        // Attempt authentication
        $user = $this->userModel->authenticate($identifier, $password);

        if ($user) {
            // SUCCESS
            session_regenerate_id(true);

            $_SESSION['user_id']    = $user['id'];
            $_SESSION['username']   = $user['username'];
            $_SESSION['user_role']  = $user['role'];
            $_SESSION['full_name']  = trim($user['first_name'] . ' ' . $user['last_name']);
            $_SESSION['email']      = $user['email'];
            $_SESSION['logged_in']  = true;
            $_SESSION['login_time'] = time();

            // Record successful attempt
            RateLimiter::recordAttempt($identifier, $ip, true);

            // Remember Me
            if ($rememberMe) {
                $this->setRememberMeToken($user['id']);
            }

            // Audit log
            AuditLog::authEvent('auth_login', $user['id'], $user['id'], [
                'ip'          => $ip,
                'remember_me' => $rememberMe,
            ]);

            // Redirect to intended URL or dashboard
            $redirectTo = $_SESSION['redirect_after_login'] ?? url('/');
            unset($_SESSION['redirect_after_login']);
            header('Location: ' . $redirectTo);
            exit;
        }

        // FAILURE
        RateLimiter::recordAttempt($identifier, $ip, false);
        AuditLog::authEvent('auth_login_failed', null, null, [
            'identifier' => $identifier,
            'ip'         => $ip,
        ]);

        $error = 'Invalid credentials.';
        $csrfToken = $this->generateCsrfToken();
        require __DIR__ . '/../views/auth/login.php';
    }

    // ==================================================================
    // REGISTRATION
    // ==================================================================

    /**
     * Display the registration form.
     *
     * @return void
     */
    public function showRegister(): void
    {
        if ($this->isLoggedIn()) {
            header('Location: ' . url('/'));
            exit;
        }

        $errors = [];
        $csrfToken = $this->generateCsrfToken();
        require __DIR__ . '/../views/auth/register.php';
    }

    /**
     * Process registration form submission.
     * Creates user with is_active=0 (pending admin approval).
     *
     * @return void
     */
    public function register(): void
    {
        if (!$this->validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $errors = ['Invalid request. Please try again.'];
            $csrfToken = $this->generateCsrfToken();
            require __DIR__ . '/../views/auth/register.php';
            return;
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        // Rate-limit registration
        if (RateLimiter::isRegistrationLimited($ip)) {
            $errors = ['Too many registration attempts. Please try again later.'];
            $csrfToken = $this->generateCsrfToken();
            require __DIR__ . '/../views/auth/register.php';
            return;
        }

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name'] ?? '');
        $username  = trim($_POST['username'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $phone     = trim($_POST['phone'] ?? '');
        $password  = $_POST['password'] ?? '';
        $confirm   = $_POST['confirm_password'] ?? '';

        $errors = [];

        // First Name
        if (empty($firstName) || strlen($firstName) < 2) {
            $errors[] = 'First name must be at least 2 characters.';
        } elseif (!preg_match('/^[a-zA-Z\s]+$/', $firstName)) {
            $errors[] = 'First name can only contain letters and spaces.';
        }

        // Last Name
        if (empty($lastName) || strlen($lastName) < 2) {
            $errors[] = 'Last name must be at least 2 characters.';
        } elseif (!preg_match('/^[a-zA-Z\s]+$/', $lastName)) {
            $errors[] = 'Last name can only contain letters and spaces.';
        }

        // Username
        if (empty($username) || strlen($username) < 3 || strlen($username) > 30) {
            $errors[] = 'Username must be 3-30 characters.';
        } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
            $errors[] = 'Username can only contain letters, numbers, and underscores.';
        }

        // Email
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        // Phone (optional)
        if (!empty($phone) && !preg_match('/^\+?[\d]{10,15}$/', $phone)) {
            $errors[] = 'Phone must be 10-15 digits (optional +prefix).';
        }

        // Password policy
        $passwordErrors = self::validatePasswordPolicy($password, $username, $email);
        $errors = array_merge($errors, $passwordErrors);

        // Confirm password
        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }

        // Uniqueness
        if ($this->userModel->usernameExists($username)) {
            $errors[] = 'Username is already taken.';
        }
        if (!empty($email) && $this->userModel->emailExists($email)) {
            $errors[] = 'Email is already registered.';
        }

        if (!empty($errors)) {
            $csrfToken = $this->generateCsrfToken();
            require __DIR__ . '/../views/auth/register.php';
            return;
        }

        // Create user with is_active = 0 (pending approval)
        $userId = $this->userModel->createWithProfile([
            'username'   => $username,
            'email'      => $email,
            'password'   => $password,
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'phone'      => $phone ?: null,
            'role'       => 'viewer',
        ]);

        if ($userId) {
            // Deactivate until admin approves
            $this->userModel->deactivate($userId);

            // Notify admins
            $this->notifyAdminsOfRegistration($userId, $username, $email);

            // Audit log
            AuditLog::authEvent('auth_register', $userId, $userId, [
                'username' => $username,
                'email'    => $email,
                'ip'       => $ip,
            ]);

            Flash::success('Registration successful! Your account is pending admin approval.');
            header('Location: ' . url('/login'));
            exit;
        }

        $errors[] = 'Registration failed. Please try again.';
        $csrfToken = $this->generateCsrfToken();
        require __DIR__ . '/../views/auth/register.php';
    }

    // ==================================================================
    // LOGOUT
    // ==================================================================

    /**
     * Log the user out, clear remember tokens, destroy session.
     *
     * @return void
     */
    public function logout(): void
    {
        $userId = $_SESSION['user_id'] ?? null;

        // Audit log before destroying session
        if ($userId) {
            AuditLog::authEvent('auth_logout', $userId, $userId);
        }

        // Delete remember me tokens
        if ($userId) {
            $this->clearRememberMeTokens($userId);
        }

        // Delete remember me cookie
        if (isset($_COOKIE['remember_me'])) {
            setcookie('remember_me', '', time() - 3600, '/', '', false, true);
        }

        $_SESSION = [];

        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }

        session_destroy();

        // Start a new session for flash message
        session_start();
        Flash::success('You have been logged out.');

        header('Location: ' . url('/login'));
        exit;
    }

    // ==================================================================
    // FORGOT PASSWORD
    // ==================================================================

    /**
     * Display the forgot password form.
     *
     * @return void
     */
    public function showForgotPassword(): void
    {
        if ($this->isLoggedIn()) {
            header('Location: ' . url('/'));
            exit;
        }

        $csrfToken = $this->generateCsrfToken();
        require __DIR__ . '/../views/auth/forgot-password.php';
    }

    /**
     * Process forgot password form submission.
     * Generates a reset token and displays the link (dev mode).
     *
     * @return void
     */
    public function forgotPassword(): void
    {
        if (!$this->validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::error('Invalid request. Please try again.');
            header('Location: ' . url('/forgot-password'));
            exit;
        }

        $email = strtolower(trim($_POST['email'] ?? ''));
        $ip    = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Flash::error('Please enter a valid email address.');
            header('Location: ' . url('/forgot-password'));
            exit;
        }

        // Rate limit
        if (RateLimiter::isResetLimited($email)) {
            // Still show generic message to not reveal info
            Flash::success('If an account with that email exists, a password reset link has been generated.');
            header('Location: ' . url('/forgot-password'));
            exit;
        }

        $user = $this->userModel->findByEmail($email);

        if ($user) {
            // Generate token
            $token     = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $expiresAt = date('Y-m-d H:i:s', time() + 3600); // 1 hour

            // Delete previous tokens for this email
            $stmt = $this->db->prepare("DELETE FROM password_resets WHERE email = :email");
            $stmt->execute([':email' => $email]);

            // Store new token
            $stmt = $this->db->prepare(
                "INSERT INTO password_resets (email, token_hash, expires_at) VALUES (:email, :token_hash, :expires_at)"
            );
            $stmt->execute([
                ':email'      => $email,
                ':token_hash' => $tokenHash,
                ':expires_at' => $expiresAt,
            ]);

            // Audit log
            AuditLog::authEvent('auth_password_reset_request', $user['id'] ?? null, $user['id'] ?? null, [
                'email' => $email,
                'ip'    => $ip,
            ]);

            // DEV MODE: Display the reset link
            // TODO: In production, send this link via email instead
            $resetLink = url("/reset-password?token={$token}&email=" . urlencode($email));
            Flash::info('DEV MODE — Reset link: <a href="' . htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8') . '</a>');
        }

        // Always show same message regardless of whether email exists
        Flash::success('If an account with that email exists, a password reset link has been generated.');
        header('Location: ' . url('/forgot-password'));
        exit;
    }

    // ==================================================================
    // RESET PASSWORD
    // ==================================================================

    /**
     * Display the reset password form.
     *
     * @return void
     */
    public function showResetPassword(): void
    {
        if ($this->isLoggedIn()) {
            header('Location: ' . url('/'));
            exit;
        }

        $token = $_GET['token'] ?? '';
        $email = $_GET['email'] ?? '';

        if (empty($token) || empty($email)) {
            Flash::error('Invalid reset link.');
            header('Location: ' . url('/forgot-password'));
            exit;
        }

        // Validate token
        if (!$this->validateResetToken($email, $token)) {
            Flash::error('This reset link is invalid or has expired.');
            header('Location: ' . url('/forgot-password'));
            exit;
        }

        $errors = [];
        $csrfToken = $this->generateCsrfToken();
        require __DIR__ . '/../views/auth/reset-password.php';
    }

    /**
     * Process reset password form submission.
     *
     * @return void
     */
    public function resetPassword(): void
    {
        if (!$this->validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::error('Invalid request. Please try again.');
            header('Location: ' . url('/forgot-password'));
            exit;
        }

        $token    = $_POST['token'] ?? '';
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';

        // Validate token
        if (!$this->validateResetToken($email, $token)) {
            Flash::error('This reset link is invalid or has expired.');
            header('Location: ' . url('/forgot-password'));
            exit;
        }

        $errors = [];

        // Validate password policy
        $passwordErrors = self::validatePasswordPolicy($password, '', $email);
        $errors = array_merge($errors, $passwordErrors);

        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }

        if (!empty($errors)) {
            $csrfToken = $this->generateCsrfToken();
            require __DIR__ . '/../views/auth/reset-password.php';
            return;
        }

        // Find user and update password
        $user = $this->userModel->findByEmail($email);
        if ($user) {
            $this->userModel->updatePassword($user['id'], $password);

            // Delete all reset tokens for this email
            $stmt = $this->db->prepare("DELETE FROM password_resets WHERE email = :email");
            $stmt->execute([':email' => $email]);

            // Delete all remember tokens (force re-login everywhere)
            $this->clearRememberMeTokens($user['id']);

            // Audit log
            AuditLog::authEvent('auth_password_reset', $user['id'], $user['id'], [
                'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);

            Flash::success('Password reset successful. Please log in with your new password.');
            header('Location: ' . url('/login'));
            exit;
        }

        Flash::error('An error occurred. Please try again.');
        header('Location: ' . url('/forgot-password'));
        exit;
    }

    // ==================================================================
    // SESSION REFRESH (for session timeout warning)
    // ==================================================================

    /**
     * Refresh the session (AJAX endpoint for session timeout warning).
     *
     * @return void
     */
    public function refreshSession(): void
    {
        if (self::isLoggedIn()) {
            $_SESSION['last_activity'] = time();
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
        } else {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Not authenticated']);
        }
        exit;
    }

    // ==================================================================
    // REMEMBER ME
    // ==================================================================

    /**
     * Create and set a remember me token/cookie.
     *
     * @param int $userId User ID
     * @return void
     */
    private function setRememberMeToken(int $userId): void
    {
        $token     = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expiresAt = date('Y-m-d H:i:s', time() + (30 * 24 * 60 * 60)); // 30 days

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (:user_id, :token_hash, :expires_at)"
            );
            $stmt->execute([
                ':user_id'    => $userId,
                ':token_hash' => $tokenHash,
                ':expires_at' => $expiresAt,
            ]);

            // Set cookie: user_id:token
            setcookie(
                'remember_me',
                $userId . ':' . $token,
                time() + (30 * 24 * 60 * 60), // 30 days
                '/',
                '',
                false, // Set to true in production (HTTPS)
                true   // HttpOnly
            );
        } catch (\PDOException $e) {
            error_log('setRememberMeToken failed: ' . $e->getMessage());
        }
    }

    /**
     * Attempt to authenticate via remember me cookie.
     * Called from public/index.php when session is not active.
     *
     * @param PDO $db Database connection
     * @return bool True if authenticated via cookie
     */
    public static function attemptRememberMe(PDO $db): bool
    {
        if (self::isLoggedIn() || empty($_COOKIE['remember_me'])) {
            return false;
        }

        $parts = explode(':', $_COOKIE['remember_me'], 2);
        if (count($parts) !== 2) {
            // Invalid format, clear cookie
            setcookie('remember_me', '', time() - 3600, '/', '', false, true);
            return false;
        }

        [$userId, $token] = $parts;
        $userId   = (int) $userId;
        $tokenHash = hash('sha256', $token);

        try {
            // Look up valid token
            $stmt = $db->prepare(
                "SELECT rt.id, rt.user_id, u.username, u.email, u.first_name, u.last_name, u.role, u.is_active
                 FROM remember_tokens rt
                 JOIN users u ON rt.user_id = u.id
                 WHERE rt.user_id = :user_id
                   AND rt.token_hash = :token_hash
                   AND rt.expires_at > NOW()
                   AND u.is_active = 1
                   AND u.deleted_at IS NULL"
            );
            $stmt->execute([':user_id' => $userId, ':token_hash' => $tokenHash]);
            $result = $stmt->fetch();

            if ($result) {
                // Valid token — log user in
                session_regenerate_id(true);

                $_SESSION['user_id']    = $result['user_id'];
                $_SESSION['username']   = $result['username'];
                $_SESSION['user_role']  = $result['role'];
                $_SESSION['full_name']  = trim($result['first_name'] . ' ' . $result['last_name']);
                $_SESSION['email']      = $result['email'];
                $_SESSION['logged_in']  = true;
                $_SESSION['login_time'] = time();

                // Token rotation: delete old, create new
                $delStmt = $db->prepare("DELETE FROM remember_tokens WHERE id = :id");
                $delStmt->execute([':id' => $result['id']]);

                // Issue new token
                $newToken     = bin2hex(random_bytes(32));
                $newTokenHash = hash('sha256', $newToken);
                $expiresAt    = date('Y-m-d H:i:s', time() + (30 * 24 * 60 * 60));

                $insStmt = $db->prepare(
                    "INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (:user_id, :token_hash, :expires_at)"
                );
                $insStmt->execute([
                    ':user_id'    => $userId,
                    ':token_hash' => $newTokenHash,
                    ':expires_at' => $expiresAt,
                ]);

                setcookie('remember_me', $userId . ':' . $newToken, time() + (30 * 24 * 60 * 60), '/', '', false, true);

                return true;
            } else {
                // Invalid token — possible theft, clear ALL tokens for this user
                $delStmt = $db->prepare("DELETE FROM remember_tokens WHERE user_id = :user_id");
                $delStmt->execute([':user_id' => $userId]);
                setcookie('remember_me', '', time() - 3600, '/', '', false, true);
                return false;
            }
        } catch (\PDOException $e) {
            error_log('attemptRememberMe failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Clear all remember me tokens for a user.
     *
     * @param int $userId User ID
     * @return void
     */
    private function clearRememberMeTokens(int $userId): void
    {
        try {
            $stmt = $this->db->prepare("DELETE FROM remember_tokens WHERE user_id = :user_id");
            $stmt->execute([':user_id' => $userId]);
        } catch (\PDOException $e) {
            error_log('clearRememberMeTokens failed: ' . $e->getMessage());
        }
    }

    // ==================================================================
    // PASSWORD VALIDATION
    // ==================================================================

    /**
     * Validate a password against the password policy.
     *
     * @param string $password  The password to validate
     * @param string $username  Username to check against
     * @param string $email     Email to check local part against
     * @return array List of error messages (empty if valid)
     */
    public static function validatePasswordPolicy(string $password, string $username = '', string $email = ''): array
    {
        $errors = [];

        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Password must contain at least one uppercase letter.';
        }
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'Password must contain at least one lowercase letter.';
        }
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain at least one digit.';
        }
        if (!preg_match('/[!@#$%^&*()_+\-=]/', $password)) {
            $errors[] = 'Password must contain at least one special character (!@#$%^&*()_+-=).';
        }

        // Check if password contains username
        if (!empty($username) && strlen($username) >= 3 && stripos($password, $username) !== false) {
            $errors[] = 'Password must not contain your username.';
        }

        // Check if password contains email local part
        if (!empty($email)) {
            $localPart = strstr($email, '@', true);
            if ($localPart && strlen($localPart) >= 3 && stripos($password, $localPart) !== false) {
                $errors[] = 'Password must not contain your email address.';
            }
        }

        // Check common passwords
        if (in_array(strtolower($password), self::$commonPasswords, true)) {
            $errors[] = 'This password is too common. Please choose a more unique password.';
        }

        return $errors;
    }

    // ==================================================================
    // HELPERS
    // ==================================================================

    /**
     * Validate a password reset token.
     *
     * @param string $email Email address
     * @param string $token Plain-text token
     * @return bool
     */
    private function validateResetToken(string $email, string $token): bool
    {
        $tokenHash = hash('sha256', $token);
        $stmt = $this->db->prepare(
            "SELECT id FROM password_resets
             WHERE email = :email AND token_hash = :token_hash AND expires_at > NOW()"
        );
        $stmt->execute([':email' => strtolower($email), ':token_hash' => $tokenHash]);
        return (bool) $stmt->fetch();
    }

    /**
     * Notify all admin users that a new user registered.
     *
     * @param int    $userId   New user's ID
     * @param string $username New user's username
     * @param string $email    New user's email
     * @return void
     */
    private function notifyAdminsOfRegistration(int $userId, string $username, string $email): void
    {
        try {
            $admins = $this->userModel->getByRole('admin');
            foreach ($admins as $admin) {
                $stmt = $this->db->prepare(
                    "INSERT INTO notifications (user_id, type, title, message, entity_type, entity_id)
                     VALUES (:user_id, 'user_registration', :title, :message, 'user', :entity_id)"
                );
                $stmt->execute([
                    ':user_id'   => $admin['id'],
                    ':title'     => 'New User Registration',
                    ':message'   => "User '{$username}' ({$email}) has registered and is pending approval.",
                    ':entity_id' => $userId,
                ]);
            }
        } catch (\PDOException $e) {
            error_log('notifyAdminsOfRegistration failed: ' . $e->getMessage());
        }
    }

    /**
     * Check if the current user is logged in.
     *
     * @return bool
     */
    public static function isLoggedIn(): bool
    {
        return !empty($_SESSION['logged_in']) && !empty($_SESSION['user_id']);
    }

    /**
     * Require authentication. Redirect to login if not authenticated.
     * Captures the intended URL for redirect after login.
     *
     * @return void
     */
    public static function requireAuth(): void
    {
        if (!self::isLoggedIn()) {
            $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? url('/');
            header('Location: ' . url('/login'));
            exit;
        }
    }

    /**
     * Get the currently logged-in user's ID.
     *
     * @return int|null
     */
    public static function getUserId(): ?int
    {
        return $_SESSION['user_id'] ?? null;
    }

    /**
     * Get the currently logged-in user's role.
     *
     * @return string|null
     */
    public static function getUserRole(): ?string
    {
        return $_SESSION['user_role'] ?? null;
    }

    /**
     * Generate a CSRF token and store in session.
     *
     * @return string
     */
    public static function generateCsrfToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $_SESSION['csrf_token'] = $token;
        return $token;
    }

    /**
     * Validate a CSRF token against the session value.
     *
     * @param string $token
     * @return bool
     */
    public static function validateCsrfToken(string $token): bool
    {
        if (empty($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}
