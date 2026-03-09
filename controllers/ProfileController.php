<?php

/**
 * Profile Controller
 *
 * Handles user profile viewing, updating, and password changes.
 * Any authenticated user can manage their own profile.
 *
 * @package LeadManagement\Controllers
 */

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../helpers/Flash.php';
require_once __DIR__ . '/../helpers/AuditLog.php';
require_once __DIR__ . '/../controllers/AuthController.php';

class ProfileController
{
    /** @var User User model instance */
    private $userModel;

    /** @var PDO Database connection */
    private $db;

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

    /**
     * Show user profile page.
     *
     * @return void
     */
    public function index(): void
    {
        AuthController::requireAuth();

        $user = $this->userModel->findById(AuthController::getUserId());
        if (!$user) {
            Flash::error('User not found.');
            header('Location: ' . url('/'));
            exit;
        }

        $errors    = [];
        $csrfToken = AuthController::generateCsrfToken();
        $pageTitle = 'My Profile';
        require __DIR__ . '/../views/profile/index.php';
    }

    /**
     * Update user profile details.
     *
     * @return void
     */
    public function update(): void
    {
        AuthController::requireAuth();

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::error('Invalid request. Please try again.');
            header('Location: ' . url('/profile'));
            exit;
        }

        $userId = AuthController::getUserId();
        $user   = $this->userModel->findById($userId);

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $phone     = trim($_POST['phone'] ?? '');

        $errors = [];

        if (empty($firstName) || strlen($firstName) < 2) {
            $errors[] = 'First name must be at least 2 characters.';
        }
        if (empty($lastName) || strlen($lastName) < 2) {
            $errors[] = 'Last name must be at least 2 characters.';
        }
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (!empty($phone) && !preg_match('/^\+?[\d]{10,15}$/', $phone)) {
            $errors[] = 'Phone must be 10-15 digits.';
        }

        // Check email uniqueness (if changed)
        if (strtolower($email) !== strtolower($user['email'])) {
            if ($this->userModel->emailExists($email)) {
                $errors[] = 'Email is already registered.';
            }
        }

        if (!empty($errors)) {
            $csrfToken = AuthController::generateCsrfToken();
            $pageTitle = 'My Profile';
            require __DIR__ . '/../views/profile/index.php';
            return;
        }

        $this->userModel->updateProfile($userId, [
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'email'      => $email,
            'phone'      => $phone ?: null,
        ]);

        // Update session data
        $_SESSION['full_name'] = trim($firstName . ' ' . $lastName);
        $_SESSION['email']     = $email;

        AuditLog::authEvent('profile_updated', $userId, $userId);
        Flash::success('Profile updated successfully.');
        header('Location: ' . url('/profile'));
        exit;
    }

    /**
     * Show the change password form.
     *
     * @return void
     */
    public function showChangePassword(): void
    {
        AuthController::requireAuth();

        $errors    = [];
        $csrfToken = AuthController::generateCsrfToken();
        $pageTitle = 'Change Password';
        require __DIR__ . '/../views/profile/change-password.php';
    }

    /**
     * Process password change.
     *
     * @return void
     */
    public function changePassword(): void
    {
        AuthController::requireAuth();

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::error('Invalid request. Please try again.');
            header('Location: ' . url('/profile/change-password'));
            exit;
        }

        $userId  = AuthController::getUserId();
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $errors = [];

        if (empty($current)) {
            $errors[] = 'Current password is required.';
        }

        // Validate new password policy
        $user = $this->userModel->findById($userId);
        $passwordErrors = AuthController::validatePasswordPolicy($new, $user['username'] ?? '', $user['email'] ?? '');
        $errors = array_merge($errors, $passwordErrors);

        if ($new !== $confirm) {
            $errors[] = 'New passwords do not match.';
        }

        if (!empty($errors)) {
            $csrfToken = AuthController::generateCsrfToken();
            $pageTitle = 'Change Password';
            require __DIR__ . '/../views/profile/change-password.php';
            return;
        }

        // Attempt password change (verifies current password)
        $result = $this->userModel->changePassword($userId, $new, $current);

        if ($result === true) {
            AuditLog::authEvent('password_changed', $userId, $userId);
            Flash::success('Password changed successfully.');
            header('Location: ' . url('/profile'));
            exit;
        }

        $errors[] = 'Current password is incorrect.';
        $csrfToken = AuthController::generateCsrfToken();
        $pageTitle = 'Change Password';
        require __DIR__ . '/../views/profile/change-password.php';
    }
}
