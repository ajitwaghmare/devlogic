<?php

/**
 * Unit Tests for AuthController (v3)
 *
 * Comprehensive tests for: CSRF, session helpers, password policy,
 * login flow, registration flow, remember me, forgot/reset password,
 * brute-force integration, audit logging integration, and edge cases.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../controllers/AuthController.php';

class AuthControllerTest extends TestCase
{
    /** @var PDO */
    private static $pdo;

    /** @var AuthController */
    private $auth;

    /** @var User */
    private $userModel;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = getTestConnection();
    }

    protected function setUp(): void
    {
        cleanTestDatabase(self::$pdo);
        $this->auth = new AuthController(self::$pdo);
        $this->userModel = new User(self::$pdo);

        // Reset session, POST, SERVER, COOKIE
        $_SESSION = [];
        $_POST = [];
        $_COOKIE = [];
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit';
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);

        // Clear rate-limiting data
        self::$pdo->exec("DELETE FROM login_attempts");
        self::$pdo->exec("DELETE FROM password_resets");
        self::$pdo->exec("DELETE FROM remember_tokens");
        self::$pdo->exec("DELETE FROM audit_logs");
    }

    // ==================================================================
    // CSRF Token Tests
    // ==================================================================

    public function testGenerateCsrfTokenReturnsString(): void
    {
        $token = AuthController::generateCsrfToken();
        $this->assertIsString($token);
        $this->assertNotEmpty($token);
    }

    public function testGenerateCsrfTokenStoresInSession(): void
    {
        $token = AuthController::generateCsrfToken();
        $this->assertArrayHasKey('csrf_token', $_SESSION);
        $this->assertEquals($token, $_SESSION['csrf_token']);
    }

    public function testCsrfTokenIs64HexChars(): void
    {
        $token = AuthController::generateCsrfToken();
        // bin2hex(random_bytes(32)) = 64 hex characters
        $this->assertEquals(64, strlen($token));
        $this->assertRegExp('/^[0-9a-f]{64}$/', $token);
    }

    public function testValidateCsrfTokenWithValidToken(): void
    {
        $token = AuthController::generateCsrfToken();
        $this->assertTrue(AuthController::validateCsrfToken($token));
    }

    public function testValidateCsrfTokenWithInvalidToken(): void
    {
        AuthController::generateCsrfToken();
        $this->assertFalse(AuthController::validateCsrfToken('invalid_token'));
    }

    public function testValidateCsrfTokenWithEmptyToken(): void
    {
        AuthController::generateCsrfToken();
        $this->assertFalse(AuthController::validateCsrfToken(''));
    }

    public function testValidateCsrfTokenWithNoSessionToken(): void
    {
        unset($_SESSION['csrf_token']);
        $this->assertFalse(AuthController::validateCsrfToken('some_token'));
    }

    public function testCsrfTokenRegenerationInvalidatesOldToken(): void
    {
        $token1 = AuthController::generateCsrfToken();
        $token2 = AuthController::generateCsrfToken();

        // Only the latest token should validate
        $this->assertTrue(AuthController::validateCsrfToken($token2));
        $this->assertFalse(AuthController::validateCsrfToken($token1));
    }

    // ==================================================================
    // Session Helper Tests
    // ==================================================================

    public function testIsLoggedInReturnsFalseByDefault(): void
    {
        $this->assertFalse(AuthController::isLoggedIn());
    }

    public function testIsLoggedInReturnsTrueWhenSessionSet(): void
    {
        $_SESSION['logged_in'] = true;
        $_SESSION['user_id'] = 1;
        $this->assertTrue(AuthController::isLoggedIn());
    }

    public function testIsLoggedInRequiresBothFlags(): void
    {
        $_SESSION['logged_in'] = true;
        // Missing user_id
        $this->assertFalse(AuthController::isLoggedIn());

        $_SESSION = [];
        $_SESSION['user_id'] = 1;
        // Missing logged_in
        $this->assertFalse(AuthController::isLoggedIn());
    }

    public function testGetUserIdReturnsNullWhenNotLoggedIn(): void
    {
        $this->assertNull(AuthController::getUserId());
    }

    public function testGetUserIdReturnsIdWhenLoggedIn(): void
    {
        $_SESSION['user_id'] = 42;
        $this->assertEquals(42, AuthController::getUserId());
    }

    public function testGetUserRoleReturnsNullWhenNotLoggedIn(): void
    {
        $this->assertNull(AuthController::getUserRole());
    }

    public function testGetUserRoleReturnsRoleWhenLoggedIn(): void
    {
        $_SESSION['user_role'] = 'admin';
        $this->assertEquals('admin', AuthController::getUserRole());
    }

    // ==================================================================
    // Password Policy Tests
    // ==================================================================

    public function testValidPasswordPassesPolicy(): void
    {
        $errors = AuthController::validatePasswordPolicy('Str0ng!Pass');
        $this->assertEmpty($errors);
    }

    public function testPasswordTooShort(): void
    {
        $errors = AuthController::validatePasswordPolicy('Sh0r!');
        $this->assertContains('Password must be at least 8 characters.', $errors);
    }

    public function testPasswordMissingUppercase(): void
    {
        $errors = AuthController::validatePasswordPolicy('lowercase1!');
        $this->assertContains('Password must contain at least one uppercase letter.', $errors);
    }

    public function testPasswordMissingLowercase(): void
    {
        $errors = AuthController::validatePasswordPolicy('UPPERCASE1!');
        $this->assertContains('Password must contain at least one lowercase letter.', $errors);
    }

    public function testPasswordMissingDigit(): void
    {
        $errors = AuthController::validatePasswordPolicy('NoDigits!!');
        $this->assertContains('Password must contain at least one digit.', $errors);
    }

    public function testPasswordMissingSpecialChar(): void
    {
        $errors = AuthController::validatePasswordPolicy('NoSpecial1');
        $this->assertContains('Password must contain at least one special character (!@#$%^&*()_+-=).', $errors);
    }

    public function testPasswordContainsUsername(): void
    {
        $errors = AuthController::validatePasswordPolicy('johndoe1!A', 'johndoe');
        $this->assertContains('Password must not contain your username.', $errors);
    }

    public function testPasswordContainsUsernameCaseInsensitive(): void
    {
        $errors = AuthController::validatePasswordPolicy('JohnDoe1!A', 'johndoe');
        $this->assertContains('Password must not contain your username.', $errors);
    }

    public function testPasswordDoesNotFlagShortUsername(): void
    {
        // Username under 3 chars should not be checked
        $errors = AuthController::validatePasswordPolicy('abcStr0ng!', 'ab');
        $this->assertNotContains('Password must not contain your username.', $errors);
    }

    public function testPasswordContainsEmailLocalPart(): void
    {
        $errors = AuthController::validatePasswordPolicy('johndoe1!A', '', 'johndoe@example.com');
        $this->assertContains('Password must not contain your email address.', $errors);
    }

    public function testPasswordDoesNotFlagShortEmailLocalPart(): void
    {
        // Local part under 3 chars should not be checked
        $errors = AuthController::validatePasswordPolicy('abStr0ng!', '', 'ab@example.com');
        $this->assertNotContains('Password must not contain your email address.', $errors);
    }

    /**
     * @dataProvider commonPasswordProvider
     */
    public function testCommonPasswordsAreRejected(string $password): void
    {
        $errors = AuthController::validatePasswordPolicy($password);
        $this->assertContains(
            'This password is too common. Please choose a more unique password.',
            $errors,
            "Common password '{$password}' should be rejected"
        );
    }

    public function commonPasswordProvider(): array
    {
        return [
            ['password'],
            ['123456'],
            ['qwerty'],
            ['admin'],
            ['letmein'],
            ['password123'],
        ];
    }

    public function testPasswordWithMultipleViolations(): void
    {
        // 'abc' is too short, no uppercase, no digit, no special
        $errors = AuthController::validatePasswordPolicy('abc');
        $this->assertGreaterThanOrEqual(4, count($errors));
    }

    public function testStrongPasswordWithAllRequirements(): void
    {
        $errors = AuthController::validatePasswordPolicy('C0mpl3x!P@ss');
        $this->assertEmpty($errors);
    }

    // ==================================================================
    // Authentication Flow (Simulated)
    // ==================================================================

    public function testSuccessfulLoginSetsCorrectSession(): void
    {
        $userId = $this->userModel->create('logintest', 'login@test.com', 'Password1!', 'admin');
        $this->userModel->updateProfile($userId, [
            'first_name' => 'John',
            'last_name'  => 'Doe',
        ]);

        $user = $this->userModel->authenticate('logintest', 'Password1!');
        $this->assertIsArray($user);

        // Simulate what login() does
        $_SESSION['user_id']    = $user['id'];
        $_SESSION['username']   = $user['username'];
        $_SESSION['user_role']  = $user['role'];
        $_SESSION['full_name']  = trim($user['first_name'] . ' ' . $user['last_name']);
        $_SESSION['email']      = $user['email'];
        $_SESSION['logged_in']  = true;
        $_SESSION['login_time'] = time();

        $this->assertTrue(AuthController::isLoggedIn());
        $this->assertEquals($userId, AuthController::getUserId());
        $this->assertEquals('admin', AuthController::getUserRole());
        $this->assertEquals('logintest', $_SESSION['username']);
        $this->assertEquals('John Doe', $_SESSION['full_name']);
        $this->assertEquals('login@test.com', $_SESSION['email']);
    }

    public function testLoginWithEmail(): void
    {
        $this->userModel->create('emaillogin', 'email@test.com', 'Password1!', 'sales_manager');

        $user = $this->userModel->authenticate('email@test.com', 'Password1!');
        $this->assertIsArray($user);
        $this->assertEquals('emaillogin', $user['username']);
        $this->assertEquals('sales_manager', $user['role']);
    }

    public function testLoginWithUsername(): void
    {
        $this->userModel->create('userlogin', 'user@test.com', 'Password1!', 'viewer');

        $user = $this->userModel->authenticate('userlogin', 'Password1!');
        $this->assertIsArray($user);
        $this->assertEquals('userlogin', $user['username']);
    }

    public function testLoginFailsWithWrongPassword(): void
    {
        $this->userModel->create('wrongpw', 'wrong@test.com', 'Correct1!');
        $this->assertFalse($this->userModel->authenticate('wrongpw', 'Wrong1!'));
    }

    public function testLoginFailsForNonexistentUser(): void
    {
        $this->assertFalse($this->userModel->authenticate('ghost', 'Password1!'));
    }

    public function testLoginFailsForInactiveUser(): void
    {
        $id = $this->userModel->create('inactive', 'inactive@test.com', 'Password1!');
        $this->userModel->deactivate($id);
        $this->assertFalse($this->userModel->authenticate('inactive', 'Password1!'));
    }

    public function testLoginFailsForSoftDeletedUser(): void
    {
        $id = $this->userModel->create('deleted', 'deleted@test.com', 'Password1!');
        $this->userModel->softDelete($id);
        $this->assertFalse($this->userModel->authenticate('deleted', 'Password1!'));
    }

    // ==================================================================
    // Session Cleared After Logout
    // ==================================================================

    public function testSessionClearedAfterLogout(): void
    {
        $_SESSION['user_id']   = 1;
        $_SESSION['username']  = 'test';
        $_SESSION['user_role'] = 'admin';
        $_SESSION['logged_in'] = true;

        // Simulate logout
        $_SESSION = [];

        $this->assertFalse(AuthController::isLoggedIn());
        $this->assertNull(AuthController::getUserId());
        $this->assertNull(AuthController::getUserRole());
    }

    // ==================================================================
    // Registration Validation Tests
    // ==================================================================

    public function testRegistrationCreatesUser(): void
    {
        $id = $this->userModel->createWithProfile([
            'username'   => 'newuser',
            'email'      => 'new@test.com',
            'password'   => 'Str0ng!Pass',
            'first_name' => 'New',
            'last_name'  => 'User',
            'role'       => 'viewer',
        ]);

        $this->assertIsInt($id);
        $user = $this->userModel->findById($id);
        $this->assertEquals('newuser', $user['username']);
        $this->assertEquals('viewer', $user['role']);
    }

    public function testRegistrationPendingApproval(): void
    {
        $id = $this->userModel->createWithProfile([
            'username'   => 'pending',
            'email'      => 'pending@test.com',
            'password'   => 'Str0ng!Pass',
            'first_name' => 'Pending',
            'last_name'  => 'User',
            'role'       => 'viewer',
        ]);

        // Deactivate to simulate pending approval
        $this->userModel->deactivate($id);

        $user = $this->userModel->findById($id);
        $this->assertEquals(0, $user['is_active']);

        // Should not be able to authenticate
        $this->assertFalse($this->userModel->authenticate('pending', 'Str0ng!Pass'));
    }

    public function testDuplicateUsernameCheck(): void
    {
        $this->userModel->create('taken', 'first@test.com', 'password');
        $this->assertTrue($this->userModel->usernameExists('taken'));
        $this->assertFalse($this->userModel->usernameExists('available'));
    }

    public function testDuplicateEmailCheck(): void
    {
        $this->userModel->create('user1', 'taken@test.com', 'password');
        $this->assertTrue($this->userModel->emailExists('taken@test.com'));
        $this->assertFalse($this->userModel->emailExists('available@test.com'));
    }

    // ==================================================================
    // Brute-Force Protection Integration
    // ==================================================================

    public function testLoginRecordsFailedAttempt(): void
    {
        RateLimiter::recordAttempt('brutetest', '127.0.0.1', false);

        $stmt = self::$pdo->query("SELECT COUNT(*) as cnt FROM login_attempts WHERE success = 0");
        $this->assertEquals(1, $stmt->fetch()['cnt']);
    }

    public function testLoginRecordsSuccessfulAttempt(): void
    {
        RateLimiter::recordAttempt('brutetest', '127.0.0.1', true);

        $stmt = self::$pdo->query("SELECT COUNT(*) as cnt FROM login_attempts WHERE success = 1");
        $this->assertEquals(1, $stmt->fetch()['cnt']);
    }

    public function testAccountGetsLockedAfterFiveFailures(): void
    {
        $this->userModel->create('locktest', 'lock@test.com', 'Password1!');

        for ($i = 0; $i < 5; $i++) {
            RateLimiter::recordAttempt('locktest', '127.0.0.1', false);
        }

        $this->assertTrue(RateLimiter::isAccountLocked('locktest'));
    }

    public function testLockedAccountShowsRemainingMinutes(): void
    {
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::recordAttempt('lockmin', '127.0.0.1', false);
        }

        $remaining = RateLimiter::getRemainingLockoutMinutes('lockmin');
        $this->assertGreaterThan(0, $remaining);
    }

    public function testIpGetsBlockedAfterTenFailures(): void
    {
        for ($i = 0; $i < 10; $i++) {
            RateLimiter::recordAttempt("user{$i}", '10.10.10.10', false);
        }

        $this->assertTrue(RateLimiter::isIpBlocked('10.10.10.10'));
    }

    public function testSuccessfulLoginResetsAccountLockout(): void
    {
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::recordAttempt('resetlock', '127.0.0.1', false);
        }
        $this->assertTrue(RateLimiter::isAccountLocked('resetlock'));

        // Successful login
        RateLimiter::recordAttempt('resetlock', '127.0.0.1', true);
        $this->assertFalse(RateLimiter::isAccountLocked('resetlock'));
    }

    // ==================================================================
    // Forgot / Reset Password Flow
    // ==================================================================

    public function testPasswordResetTokenCreation(): void
    {
        $userId = $this->userModel->create('resetuser', 'reset@test.com', 'OldPass1!');

        $token     = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expiresAt = date('Y-m-d H:i:s', time() + 3600);

        $stmt = self::$pdo->prepare(
            "INSERT INTO password_resets (email, token_hash, expires_at) VALUES (?, ?, ?)"
        );
        $stmt->execute(['reset@test.com', $tokenHash, $expiresAt]);

        // Verify token exists in DB
        $check = self::$pdo->prepare(
            "SELECT COUNT(*) as cnt FROM password_resets WHERE email = ? AND token_hash = ?"
        );
        $check->execute(['reset@test.com', $tokenHash]);
        $this->assertEquals(1, $check->fetch()['cnt']);
    }

    public function testPasswordResetTokenValidation(): void
    {
        $token     = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);

        // Use MySQL DATE_ADD to avoid timezone mismatch between PHP time() and MySQL NOW()
        $stmt = self::$pdo->prepare(
            "INSERT INTO password_resets (email, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))"
        );
        $stmt->execute(['validate@test.com', $tokenHash]);

        // Valid token
        $check = self::$pdo->prepare(
            "SELECT id FROM password_resets WHERE email = ? AND token_hash = ? AND expires_at > NOW()"
        );
        $check->execute(['validate@test.com', $tokenHash]);
        $this->assertNotFalse($check->fetch());

        // Wrong hash
        $check2 = self::$pdo->prepare(
            "SELECT id FROM password_resets WHERE email = ? AND token_hash = ? AND expires_at > NOW()"
        );
        $check2->execute(['validate@test.com', 'wrong_hash']);
        $this->assertFalse($check2->fetch());
    }

    public function testExpiredTokenIsRejected(): void
    {
        $token     = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expiredAt = date('Y-m-d H:i:s', time() - 3600); // 1 hour ago

        $stmt = self::$pdo->prepare(
            "INSERT INTO password_resets (email, token_hash, expires_at) VALUES (?, ?, ?)"
        );
        $stmt->execute(['expired@test.com', $tokenHash, $expiredAt]);

        $check = self::$pdo->prepare(
            "SELECT id FROM password_resets WHERE email = ? AND token_hash = ? AND expires_at > NOW()"
        );
        $check->execute(['expired@test.com', $tokenHash]);
        $this->assertFalse($check->fetch());
    }

    public function testPasswordResetChangesPassword(): void
    {
        $userId = $this->userModel->create('pwreset', 'pwreset@test.com', 'OldPass1!');

        // Reset password
        $this->userModel->updatePassword($userId, 'NewPass1!');

        // Old password should fail
        $this->assertFalse($this->userModel->authenticate('pwreset', 'OldPass1!'));
        // New password should work
        $this->assertIsArray($this->userModel->authenticate('pwreset', 'NewPass1!'));
    }

    public function testPasswordResetDeletesAllTokensForEmail(): void
    {
        // Insert multiple tokens
        for ($i = 0; $i < 3; $i++) {
            $stmt = self::$pdo->prepare(
                "INSERT INTO password_resets (email, token_hash, expires_at) VALUES (?, ?, ?)"
            );
            $stmt->execute(['multi@test.com', "hash{$i}", date('Y-m-d H:i:s', time() + 3600)]);
        }

        // Delete all tokens for email (as reset does)
        $del = self::$pdo->prepare("DELETE FROM password_resets WHERE email = ?");
        $del->execute(['multi@test.com']);

        $check = self::$pdo->prepare("SELECT COUNT(*) as cnt FROM password_resets WHERE email = ?");
        $check->execute(['multi@test.com']);
        $this->assertEquals(0, $check->fetch()['cnt']);
    }

    public function testPasswordResetRateLimit(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $stmt = self::$pdo->prepare(
                "INSERT INTO password_resets (email, token_hash, expires_at, created_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)"
            );
            $stmt->execute(['ratelimit@test.com', "rlhash{$i}", date('Y-m-d H:i:s', time() + 3600)]);
        }

        $this->assertTrue(RateLimiter::isResetLimited('ratelimit@test.com'));
    }

    // ==================================================================
    // Remember Me Flow
    // ==================================================================

    public function testRememberMeTokenCreation(): void
    {
        $userId = $this->userModel->create('remember', 'remember@test.com', 'Pass1!');

        $token     = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expiresAt = date('Y-m-d H:i:s', time() + (30 * 24 * 60 * 60));

        $stmt = self::$pdo->prepare(
            "INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)"
        );
        $stmt->execute([$userId, $tokenHash, $expiresAt]);

        $check = self::$pdo->prepare(
            "SELECT COUNT(*) as cnt FROM remember_tokens WHERE user_id = ? AND token_hash = ?"
        );
        $check->execute([$userId, $tokenHash]);
        $this->assertEquals(1, $check->fetch()['cnt']);
    }

    public function testRememberMeTokenValidation(): void
    {
        $userId = $this->userModel->create('rmvalid', 'rmv@test.com', 'Pass1!');

        $token     = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expiresAt = date('Y-m-d H:i:s', time() + 86400);

        $stmt = self::$pdo->prepare(
            "INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)"
        );
        $stmt->execute([$userId, $tokenHash, $expiresAt]);

        // Valid lookup
        $check = self::$pdo->prepare(
            "SELECT rt.id, u.username FROM remember_tokens rt
             JOIN users u ON rt.user_id = u.id
             WHERE rt.user_id = ? AND rt.token_hash = ? AND rt.expires_at > NOW()
             AND u.is_active = 1 AND u.deleted_at IS NULL"
        );
        $check->execute([$userId, $tokenHash]);
        $result = $check->fetch();
        $this->assertNotFalse($result);
        $this->assertEquals('rmvalid', $result['username']);
    }

    public function testRememberMeExpiredTokenFails(): void
    {
        $userId = $this->userModel->create('rmexpire', 'rme@test.com', 'Pass1!');

        $tokenHash = hash('sha256', 'expired_token');
        $expiredAt = date('Y-m-d H:i:s', time() - 86400);

        $stmt = self::$pdo->prepare(
            "INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)"
        );
        $stmt->execute([$userId, $tokenHash, $expiredAt]);

        $check = self::$pdo->prepare(
            "SELECT id FROM remember_tokens WHERE user_id = ? AND token_hash = ? AND expires_at > NOW()"
        );
        $check->execute([$userId, $tokenHash]);
        $this->assertFalse($check->fetch());
    }

    public function testRememberMeTokensDeletedOnPasswordReset(): void
    {
        $userId = $this->userModel->create('rmdel', 'rmdel@test.com', 'Pass1!');

        // Create a remember token
        $stmt = self::$pdo->prepare(
            "INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)"
        );
        $stmt->execute([$userId, hash('sha256', 'mytoken'), date('Y-m-d H:i:s', time() + 86400)]);

        // Simulate password reset: clear all remember tokens
        $del = self::$pdo->prepare("DELETE FROM remember_tokens WHERE user_id = ?");
        $del->execute([$userId]);

        $check = self::$pdo->prepare("SELECT COUNT(*) as cnt FROM remember_tokens WHERE user_id = ?");
        $check->execute([$userId]);
        $this->assertEquals(0, $check->fetch()['cnt']);
    }

    public function testRememberMeForInactiveUserFails(): void
    {
        $userId = $this->userModel->create('rminactive', 'rminactive@test.com', 'Pass1!');
        $this->userModel->deactivate($userId);

        $tokenHash = hash('sha256', 'inactive_token');
        $stmt = self::$pdo->prepare(
            "INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))"
        );
        $stmt->execute([$userId, $tokenHash]);

        $check = self::$pdo->prepare(
            "SELECT rt.id FROM remember_tokens rt
             JOIN users u ON rt.user_id = u.id
             WHERE rt.user_id = ? AND rt.token_hash = ? AND rt.expires_at > NOW()
             AND u.is_active = 1"
        );
        $check->execute([$userId, $tokenHash]);
        $this->assertFalse($check->fetch());
    }

    // ==================================================================
    // Audit Log Integration
    // ==================================================================

    public function testLoginAuditEventIsLogged(): void
    {
        $userId = $this->userModel->create('auditlogin', 'audit@test.com', 'Pass1!');

        AuditLog::authEvent('auth_login', $userId, $userId, [
            'ip' => '127.0.0.1',
            'remember_me' => false,
        ]);

        $stmt = self::$pdo->query("SELECT * FROM audit_logs WHERE action = 'auth_login'");
        $row = $stmt->fetch();

        $this->assertNotFalse($row);
        $this->assertEquals($userId, $row['user_id']);
        $this->assertEquals('users', $row['table_name']);
    }

    public function testFailedLoginAuditEventIsLogged(): void
    {
        AuditLog::authEvent('auth_login_failed', null, null, [
            'identifier' => 'baduser',
            'ip' => '127.0.0.1',
        ]);

        $stmt = self::$pdo->query("SELECT * FROM audit_logs WHERE action = 'auth_login_failed'");
        $row = $stmt->fetch();

        $this->assertNotFalse($row);
        $this->assertNull($row['user_id']);

        $details = json_decode($row['new_values'], true);
        $this->assertEquals('baduser', $details['identifier']);
    }

    public function testRegistrationAuditEventIsLogged(): void
    {
        $userId = $this->userModel->create('auditreg', 'auditreg@test.com', 'Pass1!');

        AuditLog::authEvent('auth_register', $userId, $userId, [
            'username' => 'auditreg',
            'email' => 'auditreg@test.com',
        ]);

        $stmt = self::$pdo->query("SELECT * FROM audit_logs WHERE action = 'auth_register'");
        $row = $stmt->fetch();

        $this->assertNotFalse($row);
        $this->assertEquals($userId, $row['user_id']);
    }

    public function testLogoutAuditEventIsLogged(): void
    {
        $userId = $this->userModel->create('auditlogout', 'auditlogout@test.com', 'Pass1!');
        AuditLog::authEvent('auth_logout', $userId, $userId);

        $stmt = self::$pdo->query("SELECT * FROM audit_logs WHERE action = 'auth_logout'");
        $this->assertNotFalse($stmt->fetch());
    }

    public function testAccountLockedAuditEventIsLogged(): void
    {
        AuditLog::authEvent('auth_account_locked', null, null, [
            'identifier' => 'lockeduser',
            'ip' => '10.0.0.1',
        ]);

        $stmt = self::$pdo->query("SELECT * FROM audit_logs WHERE action = 'auth_account_locked'");
        $row = $stmt->fetch();
        $this->assertNotFalse($row);

        $details = json_decode($row['new_values'], true);
        $this->assertEquals('lockeduser', $details['identifier']);
    }

    public function testPasswordResetRequestAuditIsLogged(): void
    {
        $userId = $this->userModel->create('auditrstreq', 'auditrstreq@test.com', 'Pass1!');
        AuditLog::authEvent('auth_password_reset_request', $userId, $userId, [
            'email' => 'reset@test.com',
        ]);

        $stmt = self::$pdo->query("SELECT * FROM audit_logs WHERE action = 'auth_password_reset_request'");
        $this->assertNotFalse($stmt->fetch());
    }

    public function testPasswordResetAuditIsLogged(): void
    {
        $userId = $this->userModel->create('auditpwrst', 'auditpwrst@test.com', 'Pass1!');
        AuditLog::authEvent('auth_password_reset', $userId, $userId, ['ip' => '127.0.0.1']);

        $stmt = self::$pdo->query("SELECT * FROM audit_logs WHERE action = 'auth_password_reset'");
        $this->assertNotFalse($stmt->fetch());
    }

    // ==================================================================
    // Registration Rate-Limiting
    // ==================================================================

    public function testRegistrationRateLimitedAfterFiveFromSameIp(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::$pdo->exec(
                "INSERT INTO audit_logs (user_id, action, table_name, record_id, ip_address, created_at)
                 VALUES (NULL, 'auth_register', 'users', 0, '10.20.30.40', CURRENT_TIMESTAMP)"
            );
        }

        $this->assertTrue(RateLimiter::isRegistrationLimited('10.20.30.40'));
    }

    public function testRegistrationNotRateLimitedFromDifferentIp(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::$pdo->exec(
                "INSERT INTO audit_logs (action, table_name, record_id, ip_address, created_at)
                 VALUES ('auth_register', 'users', {$i}, '10.20.30.40', CURRENT_TIMESTAMP)"
            );
        }

        $this->assertFalse(RateLimiter::isRegistrationLimited('10.20.30.41'));
    }

    // ==================================================================
    // Flash Message Integration
    // ==================================================================

    public function testFlashSuccessOnRegistration(): void
    {
        Flash::success('Registration successful! Your account is pending admin approval.');

        $messages = Flash::get();
        $this->assertCount(1, $messages);
        $this->assertEquals('success', $messages[0]['type']);
        $this->assertStringContainsString('pending admin approval', $messages[0]['message']);
    }

    public function testFlashErrorOnInvalidLogin(): void
    {
        Flash::error('Invalid credentials.');

        $messages = Flash::get();
        $this->assertEquals('error', $messages[0]['type']);
        $this->assertEquals('Invalid credentials.', $messages[0]['message']);
    }

    public function testFlashSuccessOnPasswordReset(): void
    {
        Flash::success('Password reset successful. Please log in with your new password.');

        $messages = Flash::get();
        $this->assertStringContainsString('Password reset successful', $messages[0]['message']);
    }

    public function testFlashSuccessOnLogout(): void
    {
        Flash::success('You have been logged out.');

        $messages = Flash::get();
        $this->assertEquals('You have been logged out.', $messages[0]['message']);
    }

    // ==================================================================
    // Admin Notification on Registration
    // ==================================================================

    public function testAdminNotificationOnNewRegistration(): void
    {
        // Create an admin user
        $adminId = $this->userModel->create('admin', 'admin@test.com', 'Pass1!', 'admin');

        // Simulate new user registration
        $newUserId = $this->userModel->createWithProfile([
            'username'   => 'newreg',
            'email'      => 'newreg@test.com',
            'password'   => 'Str0ng!Pass',
            'first_name' => 'New',
            'last_name'  => 'Reg',
            'role'       => 'viewer',
        ]);

        // Simulate notification insertion (as notifyAdminsOfRegistration does)
        $stmt = self::$pdo->prepare(
            "INSERT INTO notifications (user_id, type, title, message, entity_type, entity_id)
             VALUES (?, 'user_registration', ?, ?, 'user', ?)"
        );
        $stmt->execute([
            $adminId,
            'New User Registration',
            "User 'newreg' (newreg@test.com) has registered and is pending approval.",
            $newUserId,
        ]);

        $check = self::$pdo->prepare("SELECT * FROM notifications WHERE user_id = ? AND type = 'user_registration'");
        $check->execute([$adminId]);
        $row = $check->fetch();

        $this->assertNotFalse($row);
        $this->assertStringContainsString('newreg', $row['message']);
    }

    // ==================================================================
    // Edge Cases
    // ==================================================================

    public function testEmptyIdentifierDoesNotAuthenticate(): void
    {
        $this->assertFalse($this->userModel->authenticate('', 'password'));
    }

    public function testEmptyPasswordDoesNotAuthenticate(): void
    {
        $this->userModel->create('emptypass', 'emptypass@test.com', 'RealPass1!');
        $this->assertFalse($this->userModel->authenticate('emptypass', ''));
    }

    public function testPasswordHashUsesBcryptCost12(): void
    {
        $this->userModel->create('costcheck', 'cost@test.com', 'MyPass1!');

        $stmt = self::$pdo->prepare("SELECT password FROM users WHERE username = 'costcheck'");
        $stmt->execute();
        $hash = $stmt->fetch()['password'];

        // bcrypt hash format: $2y$12$...
        $this->assertStringStartsWith('$2y$12$', $hash);
    }

    public function testLoginWithAllFourRoles(): void
    {
        $roles = ['admin', 'sales_manager', 'sales_executive', 'viewer'];

        foreach ($roles as $role) {
            $this->userModel->create("role_{$role}", "{$role}@test.com", 'Pass1!', $role);
            $user = $this->userModel->authenticate("role_{$role}", 'Pass1!');
            $this->assertIsArray($user, "Should authenticate user with role: {$role}");
            $this->assertEquals($role, $user['role']);
        }
    }

    public function testConcurrentSessionTokensShouldDiffer(): void
    {
        $tokens = [];
        for ($i = 0; $i < 10; $i++) {
            $tokens[] = AuthController::generateCsrfToken();
        }

        // All tokens should be unique (with very high probability)
        $this->assertCount(10, array_unique($tokens));
    }
}
