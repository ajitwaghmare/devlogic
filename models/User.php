<?php

/**
 * User Model (v2)
 *
 * Handles all database interactions for the users table.
 * Supports enhanced fields: first_name, last_name, phone, avatar_url,
 * is_active, last_login_at, email_verified_at, soft deletes.
 *
 * @package LeadManagement\Models
 */
class User
{
    /** @var PDO Database connection */
    private $db;

    /**
     * Constructor - accepts a PDO connection.
     *
     * @param PDO $db
     */
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Find a user by their ID (excludes soft-deleted).
     *
     * @param int $id User ID
     * @return array|false User record or false if not found
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare(
            "SELECT id, username, email, first_name, last_name, phone, avatar_url, role, is_active, last_login_at, email_verified_at, created_at
             FROM users
             WHERE id = :id AND deleted_at IS NULL"
        );
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Find a user by their username (includes password for authentication).
     *
     * @param string $username
     * @return array|false User record (includes password hash) or false
     */
    public function findByUsername(string $username)
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM users WHERE username = :username AND deleted_at IS NULL"
        );
        $stmt->execute([':username' => $username]);
        return $stmt->fetch();
    }

    /**
     * Find a user by their email.
     *
     * @param string $email
     * @return array|false User record or false
     */
    public function findByEmail(string $email)
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM users WHERE email = :email AND deleted_at IS NULL"
        );
        $stmt->execute([':email' => $email]);
        return $stmt->fetch();
    }

    /**
     * Register a new user.
     *
     * @param string $username
     * @param string $email
     * @param string $password Plain-text password (will be hashed)
     * @param string $role     User role (admin, manager, agent)
     * @return int|false New user ID or false on failure
     */
    public function create(string $username, string $email, string $password, string $role = 'viewer')
    {
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        $stmt = $this->db->prepare(
            "INSERT INTO users (username, email, password, first_name, last_name, role)
             VALUES (:username, :email, :password, :first_name, :last_name, :role)"
        );

        $success = $stmt->execute([
            ':username'   => $username,
            ':email'      => $email,
            ':password'   => $hashedPassword,
            ':first_name' => '',
            ':last_name'  => '',
            ':role'       => $role,
        ]);

        return $success ? (int) $this->db->lastInsertId() : false;
    }

    /**
     * Create a user with extended profile fields.
     *
     * @param array $data Associative array of user fields
     * @return int|false New user ID or false on failure
     */
    public function createWithProfile(array $data)
    {
        $hashedPassword = password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 12]);

        $stmt = $this->db->prepare(
            "INSERT INTO users (username, email, password, first_name, last_name, phone, avatar_url, role)
             VALUES (:username, :email, :password, :first_name, :last_name, :phone, :avatar_url, :role)"
        );

        $success = $stmt->execute([
            ':username'   => $data['username'],
            ':email'      => $data['email'],
            ':password'   => $hashedPassword,
            ':first_name' => $data['first_name'] ?? '',
            ':last_name'  => $data['last_name'] ?? '',
            ':phone'      => $data['phone'] ?? null,
            ':avatar_url' => $data['avatar_url'] ?? null,
            ':role'       => $data['role'] ?? 'viewer',
        ]);

        return $success ? (int) $this->db->lastInsertId() : false;
    }

    /**
     * Update user profile.
     *
     * @param int   $id   User ID
     * @param array $data Fields to update
     * @return bool
     */
    public function updateProfile(int $id, array $data): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE users SET
                first_name = :first_name,
                last_name = :last_name,
                phone = :phone,
                avatar_url = :avatar_url
             WHERE id = :id AND deleted_at IS NULL"
        );

        return $stmt->execute([
            ':first_name' => $data['first_name'] ?? '',
            ':last_name'  => $data['last_name'] ?? '',
            ':phone'      => $data['phone'] ?? null,
            ':avatar_url' => $data['avatar_url'] ?? null,
            ':id'         => $id,
        ]);
    }

    /**
     * Authenticate a user with username and password.
     *
     * @param string $username
     * @param string $password Plain-text password
     * @return array|false User record (without password) or false
     */
    public function authenticate(string $username, string $password)
    {
        $user = $this->findByUsernameOrEmail($username);

        if ($user && !empty($user['is_active']) && password_verify($password, $user['password'])) {
            // Password rehashing: upgrade hash if cost/algorithm changed
            if (password_needs_rehash($user['password'], PASSWORD_BCRYPT, ['cost' => 12])) {
                $this->updatePassword($user['id'], $password);
            }

            // Update last login timestamp
            $this->updateLastLogin($user['id']);

            // Remove password hash from returned data
            unset($user['password']);
            return $user;
        }

        return false;
    }

    /**
     * Update the last_login_at timestamp for a user.
     *
     * @param int $id User ID
     * @return bool
     */
    public function updateLastLogin(int $id): bool
    {
        $stmt = $this->db->prepare("UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Get all active users (for admin panel / assignment dropdowns).
     *
     * @return array List of users
     */
    public function getAllUsers(): array
    {
        $stmt = $this->db->query(
            "SELECT id, username, email, first_name, last_name, role, is_active, created_at
             FROM users
             WHERE deleted_at IS NULL
             ORDER BY username ASC"
        );
        return $stmt->fetchAll();
    }

    /**
     * Get active users only.
     *
     * @return array
     */
    public function getActiveUsers(): array
    {
        $stmt = $this->db->query(
            "SELECT id, username, email, first_name, last_name, role, created_at
             FROM users
             WHERE is_active = 1 AND deleted_at IS NULL
             ORDER BY username ASC"
        );
        return $stmt->fetchAll();
    }

    /**
     * Check if a username already exists.
     *
     * @param string $username
     * @return bool
     */
    public function usernameExists(string $username): bool
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM users WHERE username = :username AND deleted_at IS NULL");
        $stmt->execute([':username' => $username]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Check if an email already exists.
     *
     * @param string $email
     * @return bool
     */
    public function emailExists(string $email): bool
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM users WHERE email = :email AND deleted_at IS NULL");
        $stmt->execute([':email' => $email]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Soft-delete a user.
     *
     * @param int $id User ID
     * @return bool
     */
    public function softDelete(int $id): bool
    {
        $stmt = $this->db->prepare("UPDATE users SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Restore a soft-deleted user.
     *
     * @param int $id User ID
     * @return bool
     */
    public function restore(int $id): bool
    {
        $stmt = $this->db->prepare("UPDATE users SET deleted_at = NULL WHERE id = :id AND deleted_at IS NOT NULL");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Deactivate a user account.
     *
     * @param int $id User ID
     * @return bool
     */
    public function deactivate(int $id): bool
    {
        $stmt = $this->db->prepare("UPDATE users SET is_active = 0 WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Activate a user account.
     *
     * @param int $id User ID
     * @return bool
     */
    public function activate(int $id): bool
    {
        $stmt = $this->db->prepare("UPDATE users SET is_active = 1 WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Validate an API key and return the associated user.
     *
     * @param string $apiKey
     * @return array|false User record or false
     */
    public function validateApiKey(string $apiKey)
    {
        $stmt = $this->db->prepare(
            "SELECT u.id, u.username, u.email, u.first_name, u.last_name, u.role
             FROM api_keys ak
             JOIN users u ON ak.user_id = u.id
             WHERE ak.api_key = :api_key
               AND ak.is_active = 1
               AND (ak.expires_at IS NULL OR ak.expires_at > CURRENT_TIMESTAMP)
               AND u.is_active = 1
               AND u.deleted_at IS NULL"
        );
        $stmt->execute([':api_key' => $apiKey]);

        $user = $stmt->fetch();

        if ($user) {
            // Update last_used_at on the API key
            $updateStmt = $this->db->prepare(
                "UPDATE api_keys SET last_used_at = CURRENT_TIMESTAMP WHERE api_key = :api_key"
            );
            $updateStmt->execute([':api_key' => $apiKey]);
        }

        return $user;
    }

    // ================================================================
    // New methods for v3 Auth System
    // ================================================================

    /**
     * Find a user by username or email (for login with either).
     * Detects if input is an email via filter_var.
     *
     * @param string $identifier Username or email
     * @return array|false User record (includes password) or false
     */
    public function findByUsernameOrEmail(string $identifier)
    {
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            return $this->findByEmail($identifier);
        }
        return $this->findByUsername($identifier);
    }

    /**
     * Change a user's password with optional current password verification.
     *
     * @param int         $userId          User ID
     * @param string      $newPassword     New plain-text password
     * @param string|null $currentPassword Current password for verification (null if admin override)
     * @param bool        $adminOverride   Skip current password check
     * @return bool|string True on success, error message string on failure
     */
    public function changePassword(int $userId, string $newPassword, ?string $currentPassword = null, bool $adminOverride = false)
    {
        $user = $this->findByUsername(''); // dummy, use direct query
        $stmt = $this->db->prepare("SELECT id, password FROM users WHERE id = :id AND deleted_at IS NULL");
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();

        if (!$user) {
            return 'User not found.';
        }

        // Verify current password unless admin override
        if (!$adminOverride) {
            if (empty($currentPassword) || !password_verify($currentPassword, $user['password'])) {
                return 'Current password is incorrect.';
            }
        }

        return $this->updatePassword($userId, $newPassword);
    }

    /**
     * Directly update a user's password (hashes internally).
     *
     * @param int    $userId      User ID
     * @param string $newPassword Plain-text password
     * @return bool
     */
    public function updatePassword(int $userId, string $newPassword): bool
    {
        $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        $stmt = $this->db->prepare("UPDATE users SET password = :password WHERE id = :id AND deleted_at IS NULL");
        return $stmt->execute([':password' => $hashedPassword, ':id' => $userId]);
    }

    /**
     * Update a user's role.
     *
     * @param int    $userId User ID
     * @param string $role   New role value
     * @return bool
     */
    public function updateRole(int $userId, string $role): bool
    {
        $stmt = $this->db->prepare("UPDATE users SET role = :role WHERE id = :id AND deleted_at IS NULL");
        return $stmt->execute([':role' => $role, ':id' => $userId]);
    }

    /**
     * Get users filtered by role.
     *
     * @param string $role Role name
     * @return array
     */
    public function getByRole(string $role): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, username, email, first_name, last_name, role, is_active, created_at
             FROM users
             WHERE role = :role AND deleted_at IS NULL
             ORDER BY username ASC"
        );
        $stmt->execute([':role' => $role]);
        return $stmt->fetchAll();
    }

    /**
     * Get users pending approval (is_active = 0, not soft-deleted).
     *
     * @return array
     */
    public function getPendingUsers(): array
    {
        $stmt = $this->db->query(
            "SELECT id, username, email, first_name, last_name, role, created_at
             FROM users
             WHERE is_active = 0 AND deleted_at IS NULL
             ORDER BY created_at DESC"
        );
        return $stmt->fetchAll();
    }

    /**
     * Update a user's full details (admin edit).
     *
     * @param int   $id   User ID
     * @param array $data Fields: first_name, last_name, email, phone, role, is_active
     * @return bool
     */
    public function updateUser(int $id, array $data): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE users SET
                first_name = :first_name,
                last_name  = :last_name,
                email      = :email,
                phone      = :phone,
                role       = :role,
                is_active  = :is_active
             WHERE id = :id AND deleted_at IS NULL"
        );
        return $stmt->execute([
            ':first_name' => $data['first_name'] ?? '',
            ':last_name'  => $data['last_name'] ?? '',
            ':email'      => $data['email'] ?? '',
            ':phone'      => $data['phone'] ?? null,
            ':role'       => $data['role'] ?? 'viewer',
            ':is_active'  => $data['is_active'] ?? 1,
            ':id'         => $id,
        ]);
    }

    /**
     * Get all users with optional filtering (for admin panel).
     *
     * @param array $filters Optional: role, status, search
     * @return array
     */
    public function getFilteredUsers(array $filters = [], int $page = 1, int $perPage = 15): array
    {
        $where  = "WHERE deleted_at IS NULL";
        $params = [];

        if (!empty($filters['role'])) {
            $where .= " AND role = :role";
            $params[':role'] = $filters['role'];
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $where .= " AND is_active = :is_active";
            $params[':is_active'] = (int) $filters['is_active'];
        }

        if (!empty($filters['search'])) {
            $where .= " AND (username LIKE :search OR email LIKE :search2 OR first_name LIKE :search3 OR last_name LIKE :search4)";
            $term = '%' . $filters['search'] . '%';
            $params[':search']  = $term;
            $params[':search2'] = $term;
            $params[':search3'] = $term;
            $params[':search4'] = $term;
        }

        // Count total
        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM users {$where}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        // Paginated results
        $offset = ($page - 1) * $perPage;
        $sql = "SELECT id, username, email, first_name, last_name, phone, role, is_active, last_login_at, created_at
                FROM users {$where} ORDER BY created_at DESC LIMIT {$perPage} OFFSET {$offset}";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $users = $stmt->fetchAll();

        return ['users' => $users, 'total' => $total];
    }

    /**
     * Get total user counts by role and status for admin dashboard.
     *
     * @return array Associative array with role counts and status counts
     */
    public function getUserCounts(): array
    {
        $stmt = $this->db->query(
            "SELECT role, COUNT(*) as cnt
             FROM users WHERE deleted_at IS NULL
             GROUP BY role"
        );
        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[$row['role']] = (int) $row['cnt'];
        }
        return $counts;
    }
}
