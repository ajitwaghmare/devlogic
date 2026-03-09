<?php

/**
 * Unit Tests for AccessControl Helper (RBAC)
 *
 * Tests role-based permission checking, role validation, lead access/edit
 * policies, role labels, and badge classes for all four roles.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

class AccessControlTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    // ------------------------------------------------------------------
    // getAllRoles / getRoleLabel / getRoleBadgeClass
    // ------------------------------------------------------------------

    public function testGetAllRolesReturnsFourRoles(): void
    {
        $roles = AccessControl::getAllRoles();

        $this->assertCount(4, $roles);
        $this->assertArrayHasKey('admin', $roles);
        $this->assertArrayHasKey('sales_manager', $roles);
        $this->assertArrayHasKey('sales_executive', $roles);
        $this->assertArrayHasKey('viewer', $roles);
    }

    /**
     * @dataProvider roleLabelProvider
     */
    public function testGetRoleLabelReturnsCorrectLabel(string $role, string $expectedLabel): void
    {
        $this->assertEquals($expectedLabel, AccessControl::getRoleLabel($role));
    }

    public function roleLabelProvider(): array
    {
        return [
            ['admin', 'Admin'],
            ['sales_manager', 'Sales Manager'],
            ['sales_executive', 'Sales Executive'],
            ['viewer', 'Viewer'],
        ];
    }

    public function testGetRoleLabelFallsBackForUnknownRole(): void
    {
        $label = AccessControl::getRoleLabel('unknown_role');
        // Should ucfirst + replace underscores
        $this->assertEquals('Unknown role', $label);
    }

    /**
     * @dataProvider roleBadgeProvider
     */
    public function testGetRoleBadgeClass(string $role, string $expectedClass): void
    {
        $this->assertEquals($expectedClass, AccessControl::getRoleBadgeClass($role));
    }

    public function roleBadgeProvider(): array
    {
        return [
            ['admin', 'badge-admin'],
            ['sales_manager', 'badge-sales-manager'],
            ['sales_executive', 'badge-sales-executive'],
            ['viewer', 'badge-viewer'],
        ];
    }

    public function testGetRoleBadgeClassFallsBackForUnknownRole(): void
    {
        $this->assertEquals('badge-viewer', AccessControl::getRoleBadgeClass('unknown'));
    }

    // ------------------------------------------------------------------
    // hasPermission
    // ------------------------------------------------------------------

    public function testHasPermissionReturnsFalseWithNoSession(): void
    {
        $this->assertFalse(AccessControl::hasPermission('leads.create'));
    }

    public function testHasPermissionReturnsFalseForInvalidRole(): void
    {
        $_SESSION['user_role'] = 'bogus_role';
        $this->assertFalse(AccessControl::hasPermission('leads.create'));
    }

    public function testAdminHasAllPermissions(): void
    {
        $_SESSION['user_role'] = 'admin';

        $adminPermissions = [
            'dashboard.view', 'dashboard.full_stats',
            'leads.view_all', 'leads.view_own', 'leads.create',
            'leads.edit_any', 'leads.edit_own', 'leads.delete',
            'leads.bulk_actions', 'leads.assign', 'leads.export',
            'users.view_list', 'users.create', 'users.edit',
            'users.delete', 'users.assign_roles', 'users.activate_deactivate',
            'manage_users',
            'reports.view', 'reports.export',
            'settings.view', 'settings.edit',
            'api_keys.manage', 'audit_logs.view',
        ];

        foreach ($adminPermissions as $perm) {
            $this->assertTrue(
                AccessControl::hasPermission($perm),
                "Admin should have permission: {$perm}"
            );
        }
    }

    public function testSalesManagerPermissions(): void
    {
        $_SESSION['user_role'] = 'sales_manager';

        // Should have
        $allowed = [
            'dashboard.view', 'dashboard.full_stats',
            'leads.view_all', 'leads.view_own', 'leads.create',
            'leads.edit_any', 'leads.edit_own', 'leads.bulk_actions',
            'leads.assign', 'leads.export',
            'users.view_list', 'reports.view', 'reports.export',
        ];
        foreach ($allowed as $perm) {
            $this->assertTrue(
                AccessControl::hasPermission($perm),
                "Sales Manager should have permission: {$perm}"
            );
        }

        // Should NOT have
        $denied = [
            'leads.delete', 'users.create', 'users.edit', 'users.delete',
            'users.assign_roles', 'users.activate_deactivate', 'manage_users',
            'settings.view', 'settings.edit', 'api_keys.manage', 'audit_logs.view',
        ];
        foreach ($denied as $perm) {
            $this->assertFalse(
                AccessControl::hasPermission($perm),
                "Sales Manager should NOT have permission: {$perm}"
            );
        }
    }

    public function testSalesExecutivePermissions(): void
    {
        $_SESSION['user_role'] = 'sales_executive';

        $allowed = ['dashboard.view', 'leads.view_own', 'leads.create', 'leads.edit_own'];
        foreach ($allowed as $perm) {
            $this->assertTrue(
                AccessControl::hasPermission($perm),
                "Sales Executive should have permission: {$perm}"
            );
        }

        $denied = [
            'dashboard.full_stats', 'leads.view_all', 'leads.edit_any',
            'leads.delete', 'leads.bulk_actions', 'leads.assign', 'leads.export',
            'users.view_list', 'users.create', 'users.edit',
            'manage_users', 'reports.view', 'settings.view',
        ];
        foreach ($denied as $perm) {
            $this->assertFalse(
                AccessControl::hasPermission($perm),
                "Sales Executive should NOT have permission: {$perm}"
            );
        }
    }

    public function testViewerPermissions(): void
    {
        $_SESSION['user_role'] = 'viewer';

        $allowed = ['dashboard.view', 'leads.view_all', 'leads.view_own', 'reports.view'];
        foreach ($allowed as $perm) {
            $this->assertTrue(
                AccessControl::hasPermission($perm),
                "Viewer should have permission: {$perm}"
            );
        }

        $denied = [
            'leads.create', 'leads.edit_any', 'leads.edit_own',
            'leads.delete', 'leads.bulk_actions', 'leads.assign',
            'users.view_list', 'users.create', 'manage_users',
            'settings.view', 'api_keys.manage',
        ];
        foreach ($denied as $perm) {
            $this->assertFalse(
                AccessControl::hasPermission($perm),
                "Viewer should NOT have permission: {$perm}"
            );
        }
    }

    // ------------------------------------------------------------------
    // hasRole
    // ------------------------------------------------------------------

    public function testHasRoleReturnsTrueForMatchingRole(): void
    {
        $_SESSION['user_role'] = 'sales_manager';
        $this->assertTrue(AccessControl::hasRole('sales_manager'));
    }

    public function testHasRoleReturnsFalseForMismatch(): void
    {
        $_SESSION['user_role'] = 'viewer';
        $this->assertFalse(AccessControl::hasRole('admin'));
    }

    public function testHasRoleReturnsFalseWithNoSession(): void
    {
        $this->assertFalse(AccessControl::hasRole('admin'));
    }

    // ------------------------------------------------------------------
    // getPermissionsForRole
    // ------------------------------------------------------------------

    public function testGetPermissionsForRoleReturnsArray(): void
    {
        $perms = AccessControl::getPermissionsForRole('admin');
        $this->assertIsArray($perms);
        $this->assertNotEmpty($perms);
    }

    public function testGetPermissionsForUnknownRoleReturnsEmpty(): void
    {
        $perms = AccessControl::getPermissionsForRole('nonexistent');
        $this->assertIsArray($perms);
        $this->assertEmpty($perms);
    }

    public function testAdminHasMorePermissionsThanOtherRoles(): void
    {
        $admin = AccessControl::getPermissionsForRole('admin');
        $manager = AccessControl::getPermissionsForRole('sales_manager');
        $exec = AccessControl::getPermissionsForRole('sales_executive');
        $viewer = AccessControl::getPermissionsForRole('viewer');

        $this->assertGreaterThan(count($manager), count($admin));
        $this->assertGreaterThan(count($exec), count($manager));
        // sales_executive and viewer have same count but different permissions
        $this->assertGreaterThanOrEqual(count($viewer), count($exec));
    }

    // ------------------------------------------------------------------
    // canAccessLead
    // ------------------------------------------------------------------

    public function testAdminCanAccessAnyLead(): void
    {
        $_SESSION['user_role'] = 'admin';
        $_SESSION['user_id'] = 99;

        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertTrue(AccessControl::canAccessLead($lead));
    }

    public function testSalesManagerCanAccessAnyLead(): void
    {
        $_SESSION['user_role'] = 'sales_manager';
        $_SESSION['user_id'] = 99;

        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertTrue(AccessControl::canAccessLead($lead));
    }

    public function testViewerCanAccessAnyLead(): void
    {
        $_SESSION['user_role'] = 'viewer';
        $_SESSION['user_id'] = 99;

        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertTrue(AccessControl::canAccessLead($lead));
    }

    public function testSalesExecutiveCanAccessOwnAssignedLead(): void
    {
        $_SESSION['user_role'] = 'sales_executive';
        $_SESSION['user_id'] = 5;

        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertTrue(AccessControl::canAccessLead($lead));
    }

    public function testSalesExecutiveCanAccessOwnCreatedLead(): void
    {
        $_SESSION['user_role'] = 'sales_executive';
        $_SESSION['user_id'] = 10;

        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertTrue(AccessControl::canAccessLead($lead));
    }

    public function testSalesExecutiveCannotAccessOthersLead(): void
    {
        $_SESSION['user_role'] = 'sales_executive';
        $_SESSION['user_id'] = 99;

        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertFalse(AccessControl::canAccessLead($lead));
    }

    public function testCanAccessLeadReturnsFalseWithNoSession(): void
    {
        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertFalse(AccessControl::canAccessLead($lead));
    }

    // ------------------------------------------------------------------
    // canEditLead
    // ------------------------------------------------------------------

    public function testAdminCanEditAnyLead(): void
    {
        $_SESSION['user_role'] = 'admin';
        $_SESSION['user_id'] = 99;

        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertTrue(AccessControl::canEditLead($lead));
    }

    public function testSalesManagerCanEditAnyLead(): void
    {
        $_SESSION['user_role'] = 'sales_manager';
        $_SESSION['user_id'] = 99;

        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertTrue(AccessControl::canEditLead($lead));
    }

    public function testViewerCannotEditAnyLead(): void
    {
        $_SESSION['user_role'] = 'viewer';
        $_SESSION['user_id'] = 99;

        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertFalse(AccessControl::canEditLead($lead));
    }

    public function testSalesExecutiveCanEditOwnAssignedLead(): void
    {
        $_SESSION['user_role'] = 'sales_executive';
        $_SESSION['user_id'] = 5;

        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertTrue(AccessControl::canEditLead($lead));
    }

    public function testSalesExecutiveCanEditOwnCreatedLead(): void
    {
        $_SESSION['user_role'] = 'sales_executive';
        $_SESSION['user_id'] = 10;

        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertTrue(AccessControl::canEditLead($lead));
    }

    public function testSalesExecutiveCannotEditOthersLead(): void
    {
        $_SESSION['user_role'] = 'sales_executive';
        $_SESSION['user_id'] = 99;

        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertFalse(AccessControl::canEditLead($lead));
    }

    public function testCanEditLeadReturnsFalseWithNoSession(): void
    {
        $lead = ['assigned_to' => 5, 'created_by' => 10];
        $this->assertFalse(AccessControl::canEditLead($lead));
    }
}
