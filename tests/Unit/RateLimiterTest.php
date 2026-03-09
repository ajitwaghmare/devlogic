<?php

/**
 * Unit Tests for RateLimiter Helper
 *
 * Tests brute-force protection: per-account lockout, per-IP blocking,
 * registration rate-limiting, password-reset rate-limiting, and cleanup.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

class RateLimiterTest extends TestCase
{
    /** @var PDO */
    private static $pdo;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = getTestConnection();
    }

    protected function setUp(): void
    {
        // Clear all rate-limiting data
        self::$pdo->exec("DELETE FROM login_attempts");
        self::$pdo->exec("DELETE FROM password_resets");
        self::$pdo->exec("DELETE FROM audit_logs");
    }

    // ------------------------------------------------------------------
    // recordAttempt
    // ------------------------------------------------------------------

    public function testRecordAttemptInsertsRow(): void
    {
        RateLimiter::recordAttempt('testuser', '127.0.0.1', false);

        $stmt = self::$pdo->query("SELECT COUNT(*) as cnt FROM login_attempts");
        $result = $stmt->fetch();
        $this->assertEquals(1, $result['cnt']);
    }

    public function testRecordAttemptStoresCorrectData(): void
    {
        RateLimiter::recordAttempt('john@test.com', '192.168.1.1', true);

        $stmt = self::$pdo->query("SELECT * FROM login_attempts ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertEquals('john@test.com', $row['username_or_email']);
        $this->assertEquals('192.168.1.1', $row['ip_address']);
        $this->assertEquals(1, $row['success']);
    }

    public function testRecordAttemptLowercasesIdentifier(): void
    {
        RateLimiter::recordAttempt('JohnDoe', '127.0.0.1', false);

        $stmt = self::$pdo->query("SELECT username_or_email FROM login_attempts ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();
        $this->assertEquals('johndoe', $row['username_or_email']);
    }

    // ------------------------------------------------------------------
    // isAccountLocked
    // ------------------------------------------------------------------

    public function testAccountNotLockedWithNoAttempts(): void
    {
        $this->assertFalse(RateLimiter::isAccountLocked('newuser'));
    }

    public function testAccountNotLockedWithFewFailedAttempts(): void
    {
        for ($i = 0; $i < 4; $i++) {
            RateLimiter::recordAttempt('fewfails', '127.0.0.1', false);
        }

        $this->assertFalse(RateLimiter::isAccountLocked('fewfails'));
    }

    public function testAccountLockedAfterFiveFailedAttempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::recordAttempt('locktest', '127.0.0.1', false);
        }

        $this->assertTrue(RateLimiter::isAccountLocked('locktest'));
    }

    public function testAccountLockedAfterMoreThanFiveFailedAttempts(): void
    {
        for ($i = 0; $i < 8; $i++) {
            RateLimiter::recordAttempt('overlock', '127.0.0.1', false);
        }

        $this->assertTrue(RateLimiter::isAccountLocked('overlock'));
    }

    public function testSuccessfulLoginResetsLockout(): void
    {
        // Create 5 failed attempts → locked
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::recordAttempt('resetuser', '127.0.0.1', false);
        }
        $this->assertTrue(RateLimiter::isAccountLocked('resetuser'));

        // Successful login
        RateLimiter::recordAttempt('resetuser', '127.0.0.1', true);

        // Should no longer be locked (query counts only failures after last success)
        $this->assertFalse(RateLimiter::isAccountLocked('resetuser'));
    }

    public function testAccountLockoutIsCaseInsensitive(): void
    {
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::recordAttempt('CaseUser', '127.0.0.1', false);
        }

        // Check with different case
        $this->assertTrue(RateLimiter::isAccountLocked('caseuser'));
        $this->assertTrue(RateLimiter::isAccountLocked('CASEUSER'));
    }

    // ------------------------------------------------------------------
    // isIpBlocked
    // ------------------------------------------------------------------

    public function testIpNotBlockedWithNoAttempts(): void
    {
        $this->assertFalse(RateLimiter::isIpBlocked('10.0.0.1'));
    }

    public function testIpNotBlockedWithFewFailedAttempts(): void
    {
        for ($i = 0; $i < 9; $i++) {
            RateLimiter::recordAttempt("user{$i}", '10.0.0.50', false);
        }

        $this->assertFalse(RateLimiter::isIpBlocked('10.0.0.50'));
    }

    public function testIpBlockedAfterTenFailedAttempts(): void
    {
        for ($i = 0; $i < 10; $i++) {
            RateLimiter::recordAttempt("user{$i}", '10.0.0.99', false);
        }

        $this->assertTrue(RateLimiter::isIpBlocked('10.0.0.99'));
    }

    public function testIpBlockingCountsAcrossDifferentAccounts(): void
    {
        // 10 failed attempts from same IP but different accounts
        for ($i = 0; $i < 10; $i++) {
            RateLimiter::recordAttempt("different_user_{$i}", '192.168.0.1', false);
        }

        $this->assertTrue(RateLimiter::isIpBlocked('192.168.0.1'));
    }

    public function testDifferentIpsAreIndependent(): void
    {
        for ($i = 0; $i < 10; $i++) {
            RateLimiter::recordAttempt("user{$i}", '172.16.0.1', false);
        }

        $this->assertTrue(RateLimiter::isIpBlocked('172.16.0.1'));
        $this->assertFalse(RateLimiter::isIpBlocked('172.16.0.2'));
    }

    // ------------------------------------------------------------------
    // getRemainingLockoutMinutes
    // ------------------------------------------------------------------

    public function testGetRemainingLockoutMinutesReturnsZeroWhenNotLocked(): void
    {
        $this->assertEquals(0, RateLimiter::getRemainingLockoutMinutes('nobody'));
    }

    public function testGetRemainingLockoutMinutesReturnsPositiveWhenLocked(): void
    {
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::recordAttempt('locktime', '127.0.0.1', false);
        }

        $remaining = RateLimiter::getRemainingLockoutMinutes('locktime');
        $this->assertGreaterThan(0, $remaining);
    }

    // ------------------------------------------------------------------
    // isRegistrationLimited
    // ------------------------------------------------------------------

    public function testRegistrationNotLimitedInitially(): void
    {
        $this->assertFalse(RateLimiter::isRegistrationLimited('127.0.0.1'));
    }

    public function testRegistrationLimitedAfterFiveFromSameIp(): void
    {
        // isRegistrationLimited checks audit_logs for action='auth_register' from same IP
        for ($i = 0; $i < 5; $i++) {
            self::$pdo->exec(
                "INSERT INTO audit_logs (user_id, action, table_name, record_id, ip_address, created_at)
                 VALUES (NULL, 'auth_register', 'users', 0, '10.0.0.5', CURRENT_TIMESTAMP)"
            );
        }

        $this->assertTrue(RateLimiter::isRegistrationLimited('10.0.0.5'));
    }

    public function testRegistrationNotLimitedFromDifferentIp(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::$pdo->exec(
                "INSERT INTO audit_logs (user_id, action, table_name, record_id, ip_address, created_at)
                 VALUES (NULL, 'auth_register', 'users', 0, '10.0.0.6', CURRENT_TIMESTAMP)"
            );
        }

        $this->assertFalse(RateLimiter::isRegistrationLimited('10.0.0.7'));
    }

    // ------------------------------------------------------------------
    // isResetLimited
    // ------------------------------------------------------------------

    public function testResetNotLimitedInitially(): void
    {
        $this->assertFalse(RateLimiter::isResetLimited('test@example.com'));
    }

    public function testResetLimitedAfterThreeRequestsPerHour(): void
    {
        for ($i = 0; $i < 3; $i++) {
            self::$pdo->exec(
                "INSERT INTO password_resets (email, token_hash, expires_at, created_at)
                 VALUES ('limited@test.com', 'hash{$i}', DATE_ADD(NOW(), INTERVAL 1 HOUR), CURRENT_TIMESTAMP)"
            );
        }

        $this->assertTrue(RateLimiter::isResetLimited('limited@test.com'));
    }

    public function testResetNotLimitedForDifferentEmail(): void
    {
        for ($i = 0; $i < 3; $i++) {
            self::$pdo->exec(
                "INSERT INTO password_resets (email, token_hash, expires_at, created_at)
                 VALUES ('other@test.com', 'hash{$i}', DATE_ADD(NOW(), INTERVAL 1 HOUR), CURRENT_TIMESTAMP)"
            );
        }

        $this->assertFalse(RateLimiter::isResetLimited('different@test.com'));
    }

    public function testResetLimitIsCaseInsensitive(): void
    {
        for ($i = 0; $i < 3; $i++) {
            self::$pdo->exec(
                "INSERT INTO password_resets (email, token_hash, expires_at, created_at)
                 VALUES ('case@test.com', 'hashcase{$i}', DATE_ADD(NOW(), INTERVAL 1 HOUR), CURRENT_TIMESTAMP)"
            );
        }

        // isResetLimited lowercases the email
        $this->assertTrue(RateLimiter::isResetLimited('Case@Test.com'));
    }

    // ------------------------------------------------------------------
    // cleanupOldAttempts
    // ------------------------------------------------------------------

    public function testCleanupOldAttemptsRemovesOldRecords(): void
    {
        // Insert an old attempt (25 hours ago)
        self::$pdo->exec(
            "INSERT INTO login_attempts (username_or_email, ip_address, attempted_at, success)
             VALUES ('olduser', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 25 HOUR), 0)"
        );

        // Insert a recent attempt
        RateLimiter::recordAttempt('recentuser', '127.0.0.1', false);

        $deleted = RateLimiter::cleanupOldAttempts();

        $this->assertEquals(1, $deleted);

        // Only the recent one should remain
        $stmt = self::$pdo->query("SELECT COUNT(*) as cnt FROM login_attempts");
        $this->assertEquals(1, $stmt->fetch()['cnt']);
    }

    public function testCleanupOldAttemptsReturnsZeroWhenNothingToClean(): void
    {
        RateLimiter::recordAttempt('freshuser', '127.0.0.1', false);
        $deleted = RateLimiter::cleanupOldAttempts();
        $this->assertEquals(0, $deleted);
    }

    // ------------------------------------------------------------------
    // Edge cases
    // ------------------------------------------------------------------

    public function testExactlyFourFailedAttemptsDoNotLockAccount(): void
    {
        for ($i = 0; $i < 4; $i++) {
            RateLimiter::recordAttempt('edge4', '127.0.0.1', false);
        }
        $this->assertFalse(RateLimiter::isAccountLocked('edge4'));
    }

    public function testExactlyNineFailedAttemptsDoNotBlockIp(): void
    {
        for ($i = 0; $i < 9; $i++) {
            RateLimiter::recordAttempt("ipedge{$i}", '10.10.10.10', false);
        }
        $this->assertFalse(RateLimiter::isIpBlocked('10.10.10.10'));
    }

    public function testAccountLockIsPerIdentifier(): void
    {
        // Lock user1
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::recordAttempt('user1', '127.0.0.1', false);
        }

        $this->assertTrue(RateLimiter::isAccountLocked('user1'));
        $this->assertFalse(RateLimiter::isAccountLocked('user2'));
    }
}
