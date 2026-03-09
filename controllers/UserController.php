<?php

/**
 * User Management Controller
 *
 * Handles CRUD operations for user accounts.
 * Restricted to admin users via AccessControl.
 *
 * @package LeadManagement\Controllers
 */

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../helpers/Flash.php';
require_once __DIR__ . '/../helpers/AuditLog.php';
require_once __DIR__ . '/../helpers/AccessControl.php';
require_once __DIR__ . '/../controllers/AuthController.php';

class UserController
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
     * List all users with search, filter, and pagination.
     *
     * @return void
     */
    public function index(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('manage_users');

        $page    = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 15;
        $search  = trim($_GET['search'] ?? '');
        $role    = $_GET['role'] ?? '';
        $status  = $_GET['status'] ?? '';

        $filters = [];
        if (!empty($search)) {
            $filters['search'] = $search;
        }
        if (!empty($role)) {
            $filters['role'] = $role;
        }
        if ($status !== '') {
            $filters['is_active'] = (int) $status;
        }

        $result = $this->userModel->getFilteredUsers($filters, $page, $perPage);
        $users      = $result['users'];
        $totalUsers = $result['total'];
        $totalPages = (int) ceil($totalUsers / $perPage);

        $userCounts = $this->userModel->getUserCounts();
        $allRoles   = AccessControl::getAllRoles();

        $pageTitle = 'User Management';
        require __DIR__ . '/../views/users/index.php';
    }

    /**
     * Show the create user form.
     *
     * @return void
     */
    public function create(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('manage_users');

        $errors   = [];
        $allRoles = AccessControl::getAllRoles();
        $csrfToken = AuthController::generateCsrfToken();
        $pageTitle = 'Create User';
        require __DIR__ . '/../views/users/create.php';
    }

    /**
     * Store a new user.
     *
     * @return void
     */
    public function store(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('manage_users');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::error('Invalid request. Please try again.');
            header('Location: ' . url('/users/create'));
            exit;
        }

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name'] ?? '');
        $username  = trim($_POST['username'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $phone     = trim($_POST['phone'] ?? '');
        $role      = $_POST['role'] ?? 'viewer';
        $password  = $_POST['password'] ?? '';
        $confirm   = $_POST['confirm_password'] ?? '';
        $isActive  = isset($_POST['is_active']) ? 1 : 0;

        $errors = [];

        // Validate
        if (empty($firstName) || strlen($firstName) < 2) {
            $errors[] = 'First name must be at least 2 characters.';
        }
        if (empty($lastName) || strlen($lastName) < 2) {
            $errors[] = 'Last name must be at least 2 characters.';
        }
        if (empty($username) || strlen($username) < 3 || strlen($username) > 30) {
            $errors[] = 'Username must be 3-30 characters.';
        } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
            $errors[] = 'Username can only contain letters, numbers, and underscores.';
        }
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (!in_array($role, ['admin', 'sales_manager', 'sales_executive', 'viewer'])) {
            $errors[] = 'Invalid role selected.';
        }
        if (empty($password) || strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        $passwordErrors = AuthController::validatePasswordPolicy($password, $username, $email);
        $errors = array_merge($errors, $passwordErrors);
        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }
        if ($this->userModel->usernameExists($username)) {
            $errors[] = 'Username is already taken.';
        }
        if (!empty($email) && $this->userModel->emailExists($email)) {
            $errors[] = 'Email is already registered.';
        }

        if (!empty($errors)) {
            $allRoles  = AccessControl::getAllRoles();
            $csrfToken = AuthController::generateCsrfToken();
            $pageTitle = 'Create User';
            require __DIR__ . '/../views/users/create.php';
            return;
        }

        $userId = $this->userModel->createWithProfile([
            'username'   => $username,
            'email'      => $email,
            'password'   => $password,
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'phone'      => $phone ?: null,
            'role'       => $role,
        ]);

        if ($userId) {
            // Set active/inactive
            if ($isActive) {
                $this->userModel->activate($userId);
            } else {
                $this->userModel->deactivate($userId);
            }

            AuditLog::authEvent('user_created', AuthController::getUserId(), $userId, [
                'username' => $username,
                'role'     => $role,
            ]);

            Flash::success("User '{$username}' created successfully.");
            header('Location: ' . url('/users'));
            exit;
        }

        Flash::error('Failed to create user. Please try again.');
        header('Location: ' . url('/users/create'));
        exit;
    }

    /**
     * Show the edit user form.
     *
     * @param int $id User ID
     * @return void
     */
    public function edit(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('manage_users');

        $user = $this->userModel->findById($id);
        if (!$user) {
            Flash::error('User not found.');
            header('Location: ' . url('/users'));
            exit;
        }

        $errors   = [];
        $allRoles = AccessControl::getAllRoles();
        $csrfToken = AuthController::generateCsrfToken();
        $pageTitle = 'Edit User: ' . htmlspecialchars($user['username']);
        require __DIR__ . '/../views/users/edit.php';
    }

    /**
     * Update a user's details.
     *
     * @param int $id User ID
     * @return void
     */
    public function update(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('manage_users');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::error('Invalid request. Please try again.');
            header('Location: ' . url('/users/edit/' . $id));
            exit;
        }

        $user = $this->userModel->findById($id);
        if (!$user) {
            Flash::error('User not found.');
            header('Location: ' . url('/users'));
            exit;
        }

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $phone     = trim($_POST['phone'] ?? '');
        $role      = $_POST['role'] ?? $user['role'];
        $isActive  = isset($_POST['is_active']) ? 1 : 0;
        $password  = $_POST['password'] ?? '';
        $confirm   = $_POST['confirm_password'] ?? '';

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
        if (!in_array($role, ['admin', 'sales_manager', 'sales_executive', 'viewer'])) {
            $errors[] = 'Invalid role selected.';
        }

        // Check email uniqueness (if changed)
        if (strtolower($email) !== strtolower($user['email'])) {
            if ($this->userModel->emailExists($email)) {
                $errors[] = 'Email is already registered.';
            }
        }

        // Password (optional for edit)
        if (!empty($password)) {
            $passwordErrors = AuthController::validatePasswordPolicy($password, $user['username'], $email);
            $errors = array_merge($errors, $passwordErrors);
            if ($password !== $confirm) {
                $errors[] = 'Passwords do not match.';
            }
        }

        // Prevent admin from deactivating themselves
        if ($user['id'] === AuthController::getUserId() && !$isActive) {
            $errors[] = 'You cannot deactivate your own account.';
        }

        // Prevent admin from demoting themselves
        if ($user['id'] === AuthController::getUserId() && $role !== 'admin') {
            $errors[] = 'You cannot change your own role.';
        }

        if (!empty($errors)) {
            $allRoles  = AccessControl::getAllRoles();
            $csrfToken = AuthController::generateCsrfToken();
            $pageTitle = 'Edit User: ' . htmlspecialchars($user['username']);
            require __DIR__ . '/../views/users/edit.php';
            return;
        }

        // Update user details
        $this->userModel->updateUser($id, [
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'email'      => $email,
            'phone'      => $phone ?: null,
            'role'       => $role,
            'is_active'  => $isActive,
        ]);

        // Update password if provided
        if (!empty($password)) {
            $this->userModel->updatePassword($id, $password);
        }

        AuditLog::authEvent('user_updated', AuthController::getUserId(), $id, [
            'changes' => [
                'role'      => $role,
                'is_active' => $isActive,
            ],
        ]);

        Flash::success("User '{$user['username']}' updated successfully.");
        header('Location: ' . url('/users'));
        exit;
    }

    /**
     * Toggle user active/inactive status.
     *
     * @param int $id User ID
     * @return void
     */
    public function toggleActive(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('manage_users');

        if ($id === AuthController::getUserId()) {
            Flash::error('You cannot deactivate your own account.');
            header('Location: ' . url('/users'));
            exit;
        }

        $user = $this->userModel->findById($id);
        if (!$user) {
            Flash::error('User not found.');
            header('Location: ' . url('/users'));
            exit;
        }

        if ($user['is_active']) {
            $this->userModel->deactivate($id);
            $action = 'deactivated';
        } else {
            $this->userModel->activate($id);
            $action = 'activated';
        }

        AuditLog::authEvent("user_{$action}", AuthController::getUserId(), $id);
        Flash::success("User '{$user['username']}' has been {$action}.");
        header('Location: ' . url('/users'));
        exit;
    }

    /**
     * Soft-delete a user.
     *
     * @param int $id User ID
     * @return void
     */
    public function delete(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('manage_users');

        if ($id === AuthController::getUserId()) {
            Flash::error('You cannot delete your own account.');
            header('Location: ' . url('/users'));
            exit;
        }

        $user = $this->userModel->findById($id);
        if (!$user) {
            Flash::error('User not found.');
            header('Location: ' . url('/users'));
            exit;
        }

        $this->userModel->softDelete($id);

        AuditLog::authEvent('user_deleted', AuthController::getUserId(), $id, [
            'username' => $user['username'],
        ]);

        Flash::success("User '{$user['username']}' has been deleted.");
        header('Location: ' . url('/users'));
        exit;
    }
}
