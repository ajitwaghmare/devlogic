<?php

/**
 * Unit Tests for User Model (v3 Auth Schema)
 *
 * Tests user CRUD, authentication, v3 auth methods (findByUsernameOrEmail,
 * changePassword, updateRole, getByRole, getPendingUsers, createWithProfile,
 * getFilteredUsers), soft deletes, activation/deactivation, and API keys.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

class UserModelTest extends TestCase
{
    /** @var PDO */
    private static $pdo;

    /** @var User */
    private $userModel;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = getTestConnection();
    }

    protected function setUp(): void
    {
        cleanTestDatabase(self::$pdo);
        $this->userModel = new User(self::$pdo);
    }

    // ==================================================================
    // User Creation
    // ==================================================================

    public function testCreateUserReturnsUserId(): void
    {
        $id = $this->userModel->create('testuser', 'test@example.com', 'password123', 'admin');

        $this->assertIsInt($id);
        $this->assertGreaterThan(0, $id);
    }

    public function testCreateUserWithDefaultRole(): void
    {
        $id = $this->userModel->create('vieweruser', 'viewer@example.com', 'password123');

        $user = $this->userModel->findById($id);
        $this->assertEquals('viewer', $user['role']);
    }

    public function testCreateUserHashesPassword(): void
    {
        $this->userModel->create('hashtest', 'hash@example.com', 'plainpassword');

        $stmt = self::$pdo->prepare("SELECT password FROM users WHERE username = 'hashtest'");
        $stmt->execute();
        $row = $stmt->fetch();

        $this->assertNotEquals('plainpassword', $row['password']);
        $this->assertStringStartsWith('$2y$', $row['password']);
        $this->assertTrue(password_verify('plainpassword', $row['password']));
    }

    public function testCreateDuplicateUsernameThrowsException(): void
    {
        $this->userModel->create('duplicate', 'first@example.com', 'password123');

        $this->expectException(PDOException::class);
        $this->userModel->create('duplicate', 'second@example.com', 'password123');
    }

    public function testCreateDuplicateEmailThrowsException(): void
    {
        $this->userModel->create('user1', 'same@example.com', 'password123');

        $this->expectException(PDOException::class);
        $this->userModel->create('user2', 'same@example.com', 'password123');
    }

    // ==================================================================
    // createWithProfile
    // ==================================================================

    public function testCreateWithProfileReturnsUserId(): void
    {
        $id = $this->userModel->createWithProfile([
            'username'   => 'profuser',
            'email'      => 'prof@example.com',
            'password'   => 'Str0ng!Pass',
            'first_name' => 'John',
            'last_name'  => 'Doe',
            'phone'      => '+1234567890',
            'role'       => 'sales_executive',
        ]);

        $this->assertIsInt($id);
        $this->assertGreaterThan(0, $id);

        $user = $this->userModel->findById($id);
        $this->assertEquals('profuser', $user['username']);
        $this->assertEquals('John', $user['first_name']);
        $this->assertEquals('Doe', $user['last_name']);
        $this->assertEquals('+1234567890', $user['phone']);
        $this->assertEquals('sales_executive', $user['role']);
    }

    public function testCreateWithProfileHashesPassword(): void
    {
        $id = $this->userModel->createWithProfile([
            'username' => 'profhash',
            'email'    => 'profhash@example.com',
            'password' => 'MyP@ss123',
            'role'     => 'viewer',
        ]);

        $stmt = self::$pdo->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        $this->assertTrue(password_verify('MyP@ss123', $row['password']));
    }

    public function testCreateWithProfileDefaultsEmptyFields(): void
    {
        $id = $this->userModel->createWithProfile([
            'username' => 'minimal',
            'email'    => 'minimal@example.com',
            'password' => 'Pass123!',
        ]);

        $user = $this->userModel->findById($id);
        $this->assertEquals('', $user['first_name']);
        $this->assertEquals('', $user['last_name']);
    }

    // ==================================================================
    // User Lookup
    // ==================================================================

    public function testFindByIdReturnsUser(): void
    {
        $id = $this->userModel->create('findme', 'find@example.com', 'password123', 'admin');

        $user = $this->userModel->findById($id);

        $this->assertIsArray($user);
        $this->assertEquals('findme', $user['username']);
        $this->assertEquals('find@example.com', $user['email']);
        $this->assertEquals('admin', $user['role']);
        $this->assertArrayNotHasKey('password', $user);
        $this->assertArrayHasKey('first_name', $user);
        $this->assertArrayHasKey('last_name', $user);
        $this->assertArrayHasKey('is_active', $user);
    }

    public function testFindByIdReturnsFalseForNonexistent(): void
    {
        $result = $this->userModel->findById(99999);
        $this->assertFalse($result);
    }

    public function testFindByIdExcludesSoftDeleted(): void
    {
        $id = $this->userModel->create('softdel', 'softdel@example.com', 'password123');
        $this->userModel->softDelete($id);
        $this->assertFalse($this->userModel->findById($id));
    }

    public function testFindByUsernameReturnsUser(): void
    {
        $this->userModel->create('byname', 'byname@example.com', 'password123');

        $user = $this->userModel->findByUsername('byname');
        $this->assertIsArray($user);
        $this->assertEquals('byname', $user['username']);
        $this->assertArrayHasKey('password', $user); // findByUsername includes password
    }

    public function testFindByEmailReturnsUser(): void
    {
        $this->userModel->create('emailuser', 'specific@example.com', 'password123');

        $user = $this->userModel->findByEmail('specific@example.com');
        $this->assertIsArray($user);
        $this->assertEquals('specific@example.com', $user['email']);
    }

    // ==================================================================
    // findByUsernameOrEmail (v3)
    // ==================================================================

    public function testFindByUsernameOrEmailWithUsername(): void
    {
        $this->userModel->create('lookup', 'lookup@example.com', 'pass123');

        $user = $this->userModel->findByUsernameOrEmail('lookup');
        $this->assertIsArray($user);
        $this->assertEquals('lookup', $user['username']);
    }

    public function testFindByUsernameOrEmailWithEmail(): void
    {
        $this->userModel->create('lookup2', 'lookup2@example.com', 'pass123');

        $user = $this->userModel->findByUsernameOrEmail('lookup2@example.com');
        $this->assertIsArray($user);
        $this->assertEquals('lookup2@example.com', $user['email']);
    }

    public function testFindByUsernameOrEmailReturnsFalseForNonexistent(): void
    {
        $this->assertFalse($this->userModel->findByUsernameOrEmail('nobody'));
        $this->assertFalse($this->userModel->findByUsernameOrEmail('nobody@example.com'));
    }

    // ==================================================================
    // Authentication
    // ==================================================================

    public function testAuthenticateWithValidCredentials(): void
    {
        $this->userModel->create('authuser', 'auth@example.com', 'correctpass', 'admin');

        $user = $this->userModel->authenticate('authuser', 'correctpass');

        $this->assertIsArray($user);
        $this->assertEquals('authuser', $user['username']);
        $this->assertEquals('admin', $user['role']);
        $this->assertArrayNotHasKey('password', $user);
    }

    public function testAuthenticateWithEmail(): void
    {
        $this->userModel->create('emailauth', 'emailauth@example.com', 'mypassword', 'sales_manager');

        $user = $this->userModel->authenticate('emailauth@example.com', 'mypassword');

        $this->assertIsArray($user);
        $this->assertEquals('emailauth', $user['username']);
    }

    public function testAuthenticateWithWrongPassword(): void
    {
        $this->userModel->create('authuser', 'auth@example.com', 'correctpass');
        $this->assertFalse($this->userModel->authenticate('authuser', 'wrongpass'));
    }

    public function testAuthenticateWithNonexistentUser(): void
    {
        $this->assertFalse($this->userModel->authenticate('nobody', 'password'));
    }

    public function testAuthenticateFailsForInactiveUser(): void
    {
        $id = $this->userModel->create('inactive', 'inactive@example.com', 'password123');
        $this->userModel->deactivate($id);
        $this->assertFalse($this->userModel->authenticate('inactive', 'password123'));
    }

    public function testAuthenticateFailsForSoftDeletedUser(): void
    {
        $id = $this->userModel->create('deleted', 'deleted@example.com', 'password123');
        $this->userModel->softDelete($id);
        $this->assertFalse($this->userModel->authenticate('deleted', 'password123'));
    }

    public function testAuthenticateUpdatesLastLogin(): void
    {
        $id = $this->userModel->create('logintrack', 'logintrack@example.com', 'pass123');

        $beforeAuth = $this->userModel->findById($id);
        $this->assertNull($beforeAuth['last_login_at']);

        $this->userModel->authenticate('logintrack', 'pass123');

        $afterAuth = $this->userModel->findById($id);
        $this->assertNotNull($afterAuth['last_login_at']);
    }

    // ==================================================================
    // Password Management (v3)
    // ==================================================================

    public function testUpdatePasswordChangesHash(): void
    {
        $id = $this->userModel->create('pwdchange', 'pwd@example.com', 'OldPass123!');

        $result = $this->userModel->updatePassword($id, 'NewPass456!');
        $this->assertTrue($result);

        // Verify old password no longer works
        $this->assertFalse($this->userModel->authenticate('pwdchange', 'OldPass123!'));
        // Verify new password works
        $this->assertIsArray($this->userModel->authenticate('pwdchange', 'NewPass456!'));
    }

    public function testChangePasswordWithCorrectCurrentPassword(): void
    {
        $id = $this->userModel->create('changepwd', 'changepwd@example.com', 'Current123!');

        $result = $this->userModel->changePassword($id, 'NewPassword1!', 'Current123!');
        $this->assertTrue($result);

        $this->assertIsArray($this->userModel->authenticate('changepwd', 'NewPassword1!'));
    }

    public function testChangePasswordWithWrongCurrentPassword(): void
    {
        $id = $this->userModel->create('wrongpwd', 'wrongpwd@example.com', 'Correct123!');

        $result = $this->userModel->changePassword($id, 'NewPass1!', 'WrongCurrent!');
        $this->assertEquals('Current password is incorrect.', $result);
    }

    public function testChangePasswordWithAdminOverride(): void
    {
        $id = $this->userModel->create('adminreset', 'adminreset@example.com', 'OldPass123!');

        $result = $this->userModel->changePassword($id, 'AdminSetPass1!', null, true);
        $this->assertTrue($result);

        $this->assertIsArray($this->userModel->authenticate('adminreset', 'AdminSetPass1!'));
    }

    public function testChangePasswordForNonexistentUser(): void
    {
        $result = $this->userModel->changePassword(99999, 'NewPass1!', 'OldPass1!');
        $this->assertEquals('User not found.', $result);
    }

    // ==================================================================
    // Role Management (v3)
    // ==================================================================

    public function testUpdateRole(): void
    {
        $id = $this->userModel->create('roleuser', 'role@example.com', 'pass123', 'viewer');

        $result = $this->userModel->updateRole($id, 'sales_manager');
        $this->assertTrue($result);

        $user = $this->userModel->findById($id);
        $this->assertEquals('sales_manager', $user['role']);
    }

    public function testGetByRole(): void
    {
        $this->userModel->create('admin1', 'admin1@example.com', 'pass', 'admin');
        $this->userModel->create('admin2', 'admin2@example.com', 'pass', 'admin');
        $this->userModel->create('viewer1', 'viewer1@example.com', 'pass', 'viewer');

        $admins = $this->userModel->getByRole('admin');
        $this->assertCount(2, $admins);

        $viewers = $this->userModel->getByRole('viewer');
        $this->assertCount(1, $viewers);
    }

    public function testGetByRoleReturnsEmptyForNoMatches(): void
    {
        $result = $this->userModel->getByRole('sales_executive');
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * @dataProvider validRoleProvider
     */
    public function testCreateUserWithAllValidRoles(string $role): void
    {
        $id = $this->userModel->create("role_{$role}", "{$role}@test.com", 'pass123', $role);
        $user = $this->userModel->findById($id);
        $this->assertEquals($role, $user['role']);
    }

    public function validRoleProvider(): array
    {
        return [
            ['admin'],
            ['sales_manager'],
            ['sales_executive'],
            ['viewer'],
        ];
    }

    // ==================================================================
    // Pending Users (v3)
    // ==================================================================

    public function testGetPendingUsers(): void
    {
        $id1 = $this->userModel->create('pending1', 'p1@example.com', 'pass');
        $id2 = $this->userModel->create('pending2', 'p2@example.com', 'pass');
        $this->userModel->create('active1', 'a1@example.com', 'pass');

        $this->userModel->deactivate($id1);
        $this->userModel->deactivate($id2);

        $pending = $this->userModel->getPendingUsers();
        $this->assertCount(2, $pending);
    }

    public function testGetPendingUsersExcludesSoftDeleted(): void
    {
        $id = $this->userModel->create('pendingdel', 'pdel@example.com', 'pass');
        $this->userModel->deactivate($id);
        $this->userModel->softDelete($id);

        $pending = $this->userModel->getPendingUsers();
        $this->assertEmpty($pending);
    }

    // ==================================================================
    // Soft Delete & Restore
    // ==================================================================

    public function testSoftDeleteUser(): void
    {
        $id = $this->userModel->create('deluser', 'del@example.com', 'password');
        $this->assertTrue($this->userModel->softDelete($id));
        $this->assertFalse($this->userModel->findById($id));
    }

    public function testRestoreSoftDeletedUser(): void
    {
        $id = $this->userModel->create('restoreuser', 'restore@example.com', 'password');
        $this->userModel->softDelete($id);
        $this->userModel->restore($id);

        $user = $this->userModel->findById($id);
        $this->assertIsArray($user);
        $this->assertEquals('restoreuser', $user['username']);
    }

    public function testSoftDeletedUserCannotAuthenticate(): void
    {
        $id = $this->userModel->create('delauth', 'delauth@example.com', 'pass123');
        $this->userModel->softDelete($id);
        $this->assertFalse($this->userModel->authenticate('delauth', 'pass123'));
    }

    // ==================================================================
    // Activate / Deactivate
    // ==================================================================

    public function testDeactivateUser(): void
    {
        $id = $this->userModel->create('deact', 'deact@example.com', 'password');
        $this->assertTrue($this->userModel->deactivate($id));

        $user = $this->userModel->findById($id);
        $this->assertEquals(0, $user['is_active']);
    }

    public function testActivateUser(): void
    {
        $id = $this->userModel->create('act', 'act@example.com', 'password');
        $this->userModel->deactivate($id);
        $this->userModel->activate($id);

        $user = $this->userModel->findById($id);
        $this->assertEquals(1, $user['is_active']);
    }

    // ==================================================================
    // Profile Updates
    // ==================================================================

    public function testUpdateProfile(): void
    {
        $id = $this->userModel->create('profuser', 'prof@example.com', 'password');

        $result = $this->userModel->updateProfile($id, [
            'first_name' => 'John',
            'last_name'  => 'Doe',
            'phone'      => '+15551234567',
        ]);

        $this->assertTrue($result);
        $user = $this->userModel->findById($id);
        $this->assertEquals('John', $user['first_name']);
        $this->assertEquals('Doe', $user['last_name']);
        $this->assertEquals('+15551234567', $user['phone']);
    }

    public function testUpdateUser(): void
    {
        $id = $this->userModel->create('edituser', 'edit@example.com', 'password', 'viewer');

        $result = $this->userModel->updateUser($id, [
            'first_name' => 'Jane',
            'last_name'  => 'Smith',
            'email'      => 'newedit@example.com',
            'phone'      => '+19998887777',
            'role'       => 'sales_manager',
            'is_active'  => 1,
        ]);

        $this->assertTrue($result);
        $user = $this->userModel->findById($id);
        $this->assertEquals('Jane', $user['first_name']);
        $this->assertEquals('newedit@example.com', $user['email']);
        $this->assertEquals('sales_manager', $user['role']);
    }

    // ==================================================================
    // User Lists & Counts
    // ==================================================================

    public function testGetAllUsersReturnsAllNonDeleted(): void
    {
        $this->userModel->create('user1', 'u1@example.com', 'pass');
        $this->userModel->create('user2', 'u2@example.com', 'pass');
        $id3 = $this->userModel->create('user3', 'u3@example.com', 'pass');
        $this->userModel->softDelete($id3);

        $users = $this->userModel->getAllUsers();
        $this->assertCount(2, $users);
    }

    public function testGetActiveUsers(): void
    {
        $this->userModel->create('active1', 'a1@example.com', 'pass');
        $id2 = $this->userModel->create('active2', 'a2@example.com', 'pass');
        $this->userModel->create('active3', 'a3@example.com', 'pass');
        $this->userModel->deactivate($id2);

        $activeUsers = $this->userModel->getActiveUsers();
        $this->assertCount(2, $activeUsers);
    }

    public function testGetFilteredUsersWithRoleFilter(): void
    {
        $this->userModel->create('fadmin', 'fadmin@example.com', 'pass', 'admin');
        $this->userModel->create('fview', 'fview@example.com', 'pass', 'viewer');
        $this->userModel->create('fview2', 'fview2@example.com', 'pass', 'viewer');

        $result = $this->userModel->getFilteredUsers(['role' => 'viewer']);
        $this->assertEquals(2, $result['total']);
        $this->assertCount(2, $result['users']);
    }

    public function testGetFilteredUsersWithSearchFilter(): void
    {
        $this->userModel->createWithProfile([
            'username'   => 'searchable',
            'email'      => 'searchable@example.com',
            'password'   => 'Pass123!',
            'first_name' => 'SearchName',
            'last_name'  => 'TestLast',
            'role'       => 'viewer',
        ]);
        $this->userModel->create('other', 'other@example.com', 'pass');

        $result = $this->userModel->getFilteredUsers(['search' => 'SearchName']);
        $this->assertEquals(1, $result['total']);
    }

    public function testGetFilteredUsersWithActiveFilter(): void
    {
        $this->userModel->create('factive', 'factive@example.com', 'pass');
        $id = $this->userModel->create('finactive', 'finactive@example.com', 'pass');
        $this->userModel->deactivate($id);

        $active = $this->userModel->getFilteredUsers(['is_active' => 1]);
        $this->assertEquals(1, $active['total']);

        $inactive = $this->userModel->getFilteredUsers(['is_active' => 0]);
        $this->assertEquals(1, $inactive['total']);
    }

    public function testGetFilteredUsersPagination(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->userModel->create("pag{$i}", "pag{$i}@example.com", 'pass');
        }

        $page1 = $this->userModel->getFilteredUsers([], 1, 10);
        $this->assertEquals(20, $page1['total']);
        $this->assertCount(10, $page1['users']);

        $page2 = $this->userModel->getFilteredUsers([], 2, 10);
        $this->assertCount(10, $page2['users']);
    }

    public function testGetUserCounts(): void
    {
        $this->userModel->create('ca1', 'ca1@example.com', 'pass', 'admin');
        $this->userModel->create('ca2', 'ca2@example.com', 'pass', 'admin');
        $this->userModel->create('cv1', 'cv1@example.com', 'pass', 'viewer');

        $counts = $this->userModel->getUserCounts();
        $this->assertEquals(2, $counts['admin']);
        $this->assertEquals(1, $counts['viewer']);
    }

    // ==================================================================
    // Existence Checks
    // ==================================================================

    public function testUsernameExistsReturnsTrue(): void
    {
        $this->userModel->create('exists', 'exists@example.com', 'pass');
        $this->assertTrue($this->userModel->usernameExists('exists'));
    }

    public function testUsernameExistsReturnsFalse(): void
    {
        $this->assertFalse($this->userModel->usernameExists('doesnotexist'));
    }

    public function testEmailExistsReturnsTrue(): void
    {
        $this->userModel->create('emailtest', 'exists@example.com', 'pass');
        $this->assertTrue($this->userModel->emailExists('exists@example.com'));
    }

    public function testEmailExistsReturnsFalse(): void
    {
        $this->assertFalse($this->userModel->emailExists('nope@example.com'));
    }

    public function testUsernameExistsExcludesSoftDeleted(): void
    {
        $id = $this->userModel->create('softcheck', 'softcheck@example.com', 'pass');
        $this->userModel->softDelete($id);
        $this->assertFalse($this->userModel->usernameExists('softcheck'));
    }

    // ==================================================================
    // API Key Validation
    // ==================================================================

    public function testValidateApiKeyReturnsUser(): void
    {
        $userId = $this->userModel->create('apiuser', 'api@example.com', 'pass', 'admin');

        $stmt = self::$pdo->prepare(
            "INSERT INTO api_keys (user_id, api_key, description, is_active) VALUES (?, ?, ?, 1)"
        );
        $stmt->execute([$userId, 'test_api_key_12345', 'Test key']);

        $user = $this->userModel->validateApiKey('test_api_key_12345');
        $this->assertIsArray($user);
        $this->assertEquals('apiuser', $user['username']);
    }

    public function testValidateApiKeyReturnsFalseForInvalidKey(): void
    {
        $this->assertFalse($this->userModel->validateApiKey('invalid_key'));
    }

    public function testValidateApiKeyReturnsFalseForInactiveUser(): void
    {
        $userId = $this->userModel->create('inactapi', 'inactapi@example.com', 'pass');
        $this->userModel->deactivate($userId);

        $stmt = self::$pdo->prepare(
            "INSERT INTO api_keys (user_id, api_key, description, is_active) VALUES (?, ?, ?, 1)"
        );
        $stmt->execute([$userId, 'inactuser_key', 'Key for inactive user']);

        $this->assertFalse($this->userModel->validateApiKey('inactuser_key'));
    }
}
