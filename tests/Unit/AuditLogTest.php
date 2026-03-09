<?php

/**
 * Unit Tests for AuditLog Helper
 *
 * Tests audit log writing, authEvent convenience, IP detection,
 * and JSON payload handling.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

class AuditLogTest extends TestCase
{
    /** @var PDO */
    private static $pdo;

    /** @var int ID of the test user created for FK compliance */
    private static $testUserId;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = getTestConnection();

        // Create a test user so audit_logs FK (user_id → users.id) is satisfied
        self::$pdo->exec("DELETE FROM audit_logs");
        self::$pdo->exec("DELETE FROM users");
        self::$pdo->exec("INSERT INTO users (username, email, password, role, is_active) VALUES
            ('audit_test', 'audit@test.com', '" . password_hash('Test1234!', PASSWORD_DEFAULT) . "', 'admin', 1)");
        self::$testUserId = (int) self::$pdo->lastInsertId();
    }

    protected function setUp(): void
    {
        self::$pdo->exec("DELETE FROM audit_logs");
        // Reset superglobals
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit Test Agent';
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);
    }

    // ------------------------------------------------------------------
    // log()
    // ------------------------------------------------------------------

    public function testLogInsertsRow(): void
    {
        AuditLog::log('test_action', self::$testUserId, 'users', self::$testUserId);

        $stmt = self::$pdo->query("SELECT COUNT(*) as cnt FROM audit_logs");
        $this->assertEquals(1, $stmt->fetch()['cnt']);
    }

    public function testLogStoresCorrectFields(): void
    {
        AuditLog::log('user_update', self::$testUserId, 'users', 10, ['old' => 'val'], ['new' => 'val']);

        $stmt = self::$pdo->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertEquals(self::$testUserId, $row['user_id']);
        $this->assertEquals('user_update', $row['action']);
        $this->assertEquals('users', $row['table_name']);
        $this->assertEquals(10, $row['record_id']);
        $this->assertNotNull($row['old_values']);
        $this->assertNotNull($row['new_values']);

        $old = json_decode($row['old_values'], true);
        $new = json_decode($row['new_values'], true);
        $this->assertEquals('val', $old['old']);
        $this->assertEquals('val', $new['new']);
    }

    public function testLogWithNullUserId(): void
    {
        AuditLog::log('auth_login_failed', null, 'users', null);

        $stmt = self::$pdo->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertNull($row['user_id']);
        $this->assertEquals('auth_login_failed', $row['action']);
    }

    public function testLogWithNullOldAndNewValues(): void
    {
        AuditLog::log('simple_action', self::$testUserId, 'users', self::$testUserId);

        $stmt = self::$pdo->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertNull($row['old_values']);
        $this->assertNull($row['new_values']);
    }

    public function testLogCapturesIpAddress(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.168.1.100';

        AuditLog::log('test_ip', self::$testUserId, 'users', self::$testUserId);

        $stmt = self::$pdo->query("SELECT ip_address FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertEquals('192.168.1.100', $row['ip_address']);
    }

    public function testLogUsesForwardedForIp(): void
    {
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '10.0.0.1, 172.16.0.1';

        AuditLog::log('test_forwarded', self::$testUserId, 'users', self::$testUserId);

        $stmt = self::$pdo->query("SELECT ip_address FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertEquals('10.0.0.1', $row['ip_address']);
    }

    public function testLogCapturesUserAgent(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Test';

        AuditLog::log('test_ua', self::$testUserId, 'users', self::$testUserId);

        $stmt = self::$pdo->query("SELECT user_agent FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertEquals('Mozilla/5.0 Test', $row['user_agent']);
    }

    public function testLogSetsCreatedAtTimestamp(): void
    {
        AuditLog::log('test_time', self::$testUserId, 'users', self::$testUserId);

        $stmt = self::$pdo->query("SELECT created_at FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertNotEmpty($row['created_at']);
        // Should be recent (within last 5 seconds)
        $createdAt = strtotime($row['created_at']);
        $this->assertGreaterThan(time() - 5, $createdAt);
    }

    // ------------------------------------------------------------------
    // authEvent()
    // ------------------------------------------------------------------

    public function testAuthEventUsesUsersTable(): void
    {
        AuditLog::authEvent('auth_login', self::$testUserId, self::$testUserId, ['ip' => '1.2.3.4']);

        $stmt = self::$pdo->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertEquals('auth_login', $row['action']);
        $this->assertEquals('users', $row['table_name']);
        $this->assertEquals(1, $row['record_id']);
    }

    public function testAuthEventWithNullDetails(): void
    {
        AuditLog::authEvent('auth_logout', self::$testUserId, self::$testUserId);

        $stmt = self::$pdo->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertNull($row['new_values']);
        $this->assertNull($row['old_values']);
    }

    public function testAuthEventWithDetails(): void
    {
        AuditLog::authEvent('auth_register', self::$testUserId, self::$testUserId, [
            'username' => 'newuser',
            'email' => 'new@test.com',
        ]);

        $stmt = self::$pdo->query("SELECT new_values FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $details = json_decode($row['new_values'], true);
        $this->assertEquals('newuser', $details['username']);
        $this->assertEquals('new@test.com', $details['email']);
    }

    // ------------------------------------------------------------------
    // Various auth event action strings
    // ------------------------------------------------------------------

    /**
     * @dataProvider authActionProvider
     */
    public function testAuthEventAcceptsVariousActions(string $action): void
    {
        AuditLog::authEvent($action, self::$testUserId, self::$testUserId);

        $stmt = self::$pdo->query("SELECT action FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertEquals($action, $row['action']);

        // Clean up for next iteration
        self::$pdo->exec("DELETE FROM audit_logs");
    }

    public function authActionProvider(): array
    {
        return [
            ['auth_login'],
            ['auth_login_failed'],
            ['auth_logout'],
            ['auth_register'],
            ['auth_password_reset_request'],
            ['auth_password_reset'],
            ['auth_account_locked'],
            ['auth_access_denied'],
            ['auth_password_change'],
        ];
    }

    // ------------------------------------------------------------------
    // Edge cases
    // ------------------------------------------------------------------

    public function testLogWithLongActionName(): void
    {
        $longAction = str_repeat('a', 100); // varchar(100) limit
        AuditLog::log($longAction, self::$testUserId, 'users', self::$testUserId);

        $stmt = self::$pdo->query("SELECT action FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertEquals($longAction, $row['action']);
    }

    public function testMultipleLogEntriesAreOrdered(): void
    {
        AuditLog::log('action_1', self::$testUserId, 'users', self::$testUserId);
        AuditLog::log('action_2', self::$testUserId, 'users', self::$testUserId);
        AuditLog::log('action_3', self::$testUserId, 'users', self::$testUserId);

        $stmt = self::$pdo->query("SELECT action FROM audit_logs ORDER BY id ASC");
        $rows = $stmt->fetchAll();

        $this->assertCount(3, $rows);
        $this->assertEquals('action_1', $rows[0]['action']);
        $this->assertEquals('action_2', $rows[1]['action']);
        $this->assertEquals('action_3', $rows[2]['action']);
    }

    public function testLogWithEmptyUserAgent(): void
    {
        unset($_SERVER['HTTP_USER_AGENT']);

        AuditLog::log('no_ua', self::$testUserId, 'users', self::$testUserId);

        $stmt = self::$pdo->query("SELECT user_agent FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertEquals('', $row['user_agent']);
    }

    public function testLogDefaultsRecordIdToZero(): void
    {
        AuditLog::log('no_record', self::$testUserId, 'users');

        $stmt = self::$pdo->query("SELECT record_id FROM audit_logs ORDER BY id DESC LIMIT 1");
        $row = $stmt->fetch();

        $this->assertEquals(0, $row['record_id']);
    }
}
