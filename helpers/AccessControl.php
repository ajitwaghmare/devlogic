<?php

/**
 * Access Control Helper (RBAC)
 *
 * Role-based access control system with granular permissions.
 * Defines what each role can do and provides check/require methods.
 *
 * Roles: admin, sales_manager, sales_executive, viewer
 *
 * @package LeadManagement\Helpers
 */
class AccessControl
{
    /**
     * All defined roles with display labels.
     *
     * @var array<string, string>
     */
    private static $roleLabels = [
        'admin'           => 'Admin',
        'sales_manager'   => 'Sales Manager',
        'sales_executive' => 'Sales Executive',
        'viewer'          => 'Viewer',
    ];

    /**
     * Permission map: role => list of permission strings.
     *
     * @var array<string, array<string>>
     */
    private static $permissions = [
        'admin' => [
            'dashboard.view',
            'dashboard.full_stats',
            'leads.view_all',
            'leads.view_own',
            'leads.create',
            'leads.edit_any',
            'leads.edit_own',
            'leads.delete',
            'leads.bulk_actions',
            'leads.assign',
            'leads.export',
            'leads.import',
            'users.view_list',
            'users.create',
            'users.edit',
            'users.delete',
            'users.assign_roles',
            'users.activate_deactivate',
            'manage_users',
            'reports.view',
            'reports.export',
            'settings.view',
            'settings.edit',
            'api_keys.manage',
            'audit_logs.view',
            'assignments.view',
            'assignments.manage_rules',
            'assignments.manage_territories',
            'assignments.manage_capacity',
            'assignments.auto_assign',
            'assignments.reassign',
        ],
        'sales_manager' => [
            'dashboard.view',
            'dashboard.full_stats',
            'leads.view_all',
            'leads.view_own',
            'leads.create',
            'leads.edit_any',
            'leads.edit_own',
            'leads.bulk_actions',
            'leads.assign',
            'leads.export',
            'leads.import',
            'users.view_list',
            'reports.view',
            'reports.export',
            'assignments.view',
            'assignments.auto_assign',
            'assignments.reassign',
        ],
        'sales_executive' => [
            'dashboard.view',
            'leads.view_own',
            'leads.create',
            'leads.edit_own',
        ],
        'viewer' => [
            'dashboard.view',
            'leads.view_all',
            'leads.view_own',
            'reports.view',
        ],
    ];

    /**
     * Check if the current user has a specific permission.
     *
     * @param string $permission Permission string (e.g., 'leads.create')
     * @return bool
     */
    public static function hasPermission(string $permission): bool
    {
        $role = $_SESSION['user_role'] ?? '';
        if (empty($role) || !isset(self::$permissions[$role])) {
            return false;
        }
        return in_array($permission, self::$permissions[$role], true);
    }

    /**
     * Require a specific permission or render 403 page.
     *
     * @param string $permission Permission string
     * @return void
     */
    public static function requirePermission(string $permission): void
    {
        if (!self::hasPermission($permission)) {
            self::forbidden();
        }
    }

    /**
     * Check if the current user has a specific role.
     *
     * @param string $role Role name
     * @return bool
     */
    public static function hasRole(string $role): bool
    {
        return ($_SESSION['user_role'] ?? '') === $role;
    }

    /**
     * Require the current user to have one of the given roles, or render 403.
     *
     * @param string ...$roles Allowed role names
     * @return void
     */
    public static function requireRole(string ...$roles): void
    {
        $currentRole = $_SESSION['user_role'] ?? '';
        if (!in_array($currentRole, $roles, true)) {
            self::forbidden();
        }
    }

    /**
     * Check if the current user can access (view) a specific lead.
     *
     * Admin and Sales Manager can view all.
     * Sales Executive can view own/assigned.
     * Viewer can view all.
     *
     * @param array $lead Lead data with 'assigned_to' and 'created_by' keys
     * @return bool
     */
    public static function canAccessLead(array $lead): bool
    {
        $role = $_SESSION['user_role'] ?? '';
        $userId = $_SESSION['user_id'] ?? 0;

        if (in_array($role, ['admin', 'sales_manager', 'viewer'], true)) {
            return true;
        }

        if ($role === 'sales_executive') {
            return (int)($lead['assigned_to'] ?? 0) === (int)$userId
                || (int)($lead['created_by'] ?? 0) === (int)$userId;
        }

        return false;
    }

    /**
     * Check if the current user can edit a specific lead.
     *
     * Admin and Sales Manager can edit any.
     * Sales Executive can edit own/assigned.
     * Viewer cannot edit.
     *
     * @param array $lead Lead data
     * @return bool
     */
    public static function canEditLead(array $lead): bool
    {
        $role = $_SESSION['user_role'] ?? '';
        $userId = $_SESSION['user_id'] ?? 0;

        if ($role === 'viewer') {
            return false;
        }

        if (self::hasPermission('leads.edit_any')) {
            return true;
        }

        if (self::hasPermission('leads.edit_own')) {
            return (int)($lead['assigned_to'] ?? 0) === (int)$userId
                || (int)($lead['created_by'] ?? 0) === (int)$userId;
        }

        return false;
    }

    /**
     * Get all permissions for a given role.
     *
     * @param string $role Role name
     * @return array List of permission strings
     */
    public static function getPermissionsForRole(string $role): array
    {
        return self::$permissions[$role] ?? [];
    }

    /**
     * Get all defined roles with labels.
     *
     * @return array<string, string> Role value => Display label
     */
    public static function getAllRoles(): array
    {
        return self::$roleLabels;
    }

    /**
     * Get the display label for a role.
     *
     * @param string $role Role DB value
     * @return string Display label
     */
    public static function getRoleLabel(string $role): string
    {
        return self::$roleLabels[$role] ?? ucfirst(str_replace('_', ' ', $role));
    }

    /**
     * Get the CSS badge class for a role.
     *
     * @param string $role Role DB value
     * @return string CSS class name
     */
    public static function getRoleBadgeClass(string $role): string
    {
        $map = [
            'admin'           => 'badge-admin',
            'sales_manager'   => 'badge-sales-manager',
            'sales_executive' => 'badge-sales-executive',
            'viewer'          => 'badge-viewer',
        ];
        return $map[$role] ?? 'badge-viewer';
    }

    /**
     * Render the 403 Forbidden page and exit.
     *
     * @return never
     */
    private static function forbidden(): void
    {
        // Log the access attempt
        if (class_exists('AuditLog')) {
            AuditLog::authEvent(
                'auth_access_denied',
                $_SESSION['user_id'] ?? null,
                null,
                ['uri' => $_SERVER['REQUEST_URI'] ?? '', 'role' => $_SESSION['user_role'] ?? '']
            );
        }

        http_response_code(403);
        $pageTitle = '403 - Access Denied';
        require __DIR__ . '/../views/partials/403.php';
        exit;
    }
}
