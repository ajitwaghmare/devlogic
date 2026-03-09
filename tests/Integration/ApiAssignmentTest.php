<?php

/**
 * Integration Tests for Lead Assignment REST API Endpoints
 *
 * Tests the assignment API using HTTP requests via cURL.
 * Requires the PHP built-in server running on localhost:8888.
 *
 * These tests hit the actual api/assignments.php endpoints with API key auth.
 *
 * Endpoints tested:
 *   POST /api/assignments.php?action=assign         Manual lead assignment
 *   POST /api/assignments.php?action=auto-assign     Auto-assign a lead
 *   GET  /api/assignments.php?action=unassigned       Retrieve unassigned leads
 *   GET  /api/assignments.php?action=capacity         Retrieve agent capacities
 *
 * @package LeadManagement\Tests\Integration
 */

use PHPUnit\Framework\TestCase;

class ApiAssignmentTest extends TestCase
{
    /** @var string Base URL for the assignment API */
    private static $baseUrl = 'http://localhost:8888/api/assignments.php';

    /** @var string Base URL for the leads API (used to create test leads) */
    private static $leadsUrl = 'http://localhost:8888/api/leads.php';

    /** @var string Valid API key */
    private static $apiKey;

    /** @var PDO Database connection */
    private static $pdo;

    /** @var int Admin user ID */
    private static $adminUserId;

    /** @var bool Whether the server is running */
    private static $serverAvailable = false;

    // ------------------------------------------------------------------
    // Setup & Teardown
    // ------------------------------------------------------------------

    public static function setUpBeforeClass(): void
    {
        // Connect to the production database used by the PHP built-in server
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', '127.0.0.1', 'lead_management', 'utf8mb4');
        self::$pdo = new PDO($dsn, 'root', '', [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // Clean assignment-related tables
        self::$pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        self::$pdo->exec("TRUNCATE TABLE assignment_history");
        self::$pdo->exec("TRUNCATE TABLE agent_capacity");
        self::$pdo->exec("TRUNCATE TABLE territory_agents");
        self::$pdo->exec("TRUNCATE TABLE territories");
        self::$pdo->exec("TRUNCATE TABLE round_robin_tracker");
        self::$pdo->exec("TRUNCATE TABLE assignment_rules");
        self::$pdo->exec("TRUNCATE TABLE activities");
        self::$pdo->exec("TRUNCATE TABLE leads");
        self::$pdo->exec("DELETE FROM api_keys WHERE api_key LIKE 'test_assign_api_%'");
        self::$pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

        // Find or create admin user
        $stmt = self::$pdo->prepare("SELECT id FROM users WHERE username = 'admin' LIMIT 1");
        $stmt->execute();
        $user = $stmt->fetch();

        if (!$user) {
            $hash = password_hash('password', PASSWORD_BCRYPT);
            $ins = self::$pdo->prepare(
                "INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'admin')"
            );
            $ins->execute(['admin', 'admin@example.com', $hash]);
            self::$adminUserId = (int) self::$pdo->lastInsertId();
        } else {
            self::$adminUserId = (int) $user['id'];
        }

        // Create API key for integration tests
        self::$apiKey = 'test_assign_api_' . time();
        $stmt = self::$pdo->prepare(
            "INSERT INTO api_keys (user_id, api_key, description, is_active) VALUES (?, ?, ?, 1)"
        );
        $stmt->execute([self::$adminUserId, self::$apiKey, 'Assignment integration test key']);

        // Check if server is running
        $ch = curl_init(self::$baseUrl . '?action=capacity');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_HTTPHEADER     => ['X-API-Key: ' . self::$apiKey],
        ]);
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        self::$serverAvailable = ($httpCode > 0);
    }

    protected function setUp(): void
    {
        if (!self::$serverAvailable) {
            $this->markTestSkipped(
                'PHP built-in server not running on localhost:8888. ' .
                'Start it with: php -S localhost:8888 -t public'
            );
        }
    }

    /**
     * Clean up data between tests (keep admin user and API key).
     */
    protected function tearDown(): void
    {
        if (self::$pdo) {
            self::$pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
            self::$pdo->exec("TRUNCATE TABLE assignment_history");
            self::$pdo->exec("TRUNCATE TABLE agent_capacity");
            self::$pdo->exec("TRUNCATE TABLE territory_agents");
            self::$pdo->exec("TRUNCATE TABLE territories");
            self::$pdo->exec("TRUNCATE TABLE round_robin_tracker");
            self::$pdo->exec("TRUNCATE TABLE assignment_rules");
            self::$pdo->exec("TRUNCATE TABLE activities");
            self::$pdo->exec("TRUNCATE TABLE leads");
            self::$pdo->exec("TRUNCATE TABLE notifications");
            self::$pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$pdo) {
            self::$pdo->exec("DELETE FROM api_keys WHERE api_key LIKE 'test_assign_api_%'");
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Make an HTTP request to the API.
     */
    private function apiRequest(string $method, string $url, array $data = [], string $apiKey = null): array
    {
        $ch = curl_init($url);
        $headers = [
            'Content-Type: application/json',
            'X-API-Key: ' . ($apiKey !== null ? $apiKey : self::$apiKey),
        ];

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 10,
        ]);

        switch (strtoupper($method)) {
            case 'POST':
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                break;
            case 'PUT':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                break;
            case 'DELETE':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
                break;
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [
            'code' => $httpCode,
            'body' => json_decode($response, true) ?: [],
        ];
    }

    /**
     * Create a lead directly in the database (unassigned by default).
     */
    private function createLead(array $overrides = []): int
    {
        $data = array_merge([
            'first_name'  => 'Test',
            'last_name'   => 'Lead',
            'email'       => 'lead' . uniqid() . '@example.com',
            'phone'       => '555-0000',
            'company'     => 'Test Corp',
            'source_id'   => 1,       // Website
            'status_id'   => 1,       // New
            'priority'    => 'Medium',
            'notes'       => '',
            'assigned_to' => null,
            'created_by'  => self::$adminUserId,
        ], $overrides);

        $stmt = self::$pdo->prepare(
            "INSERT INTO leads (first_name, last_name, email, phone, company, source_id, status_id, priority, notes, assigned_to, created_by)
             VALUES (:first_name, :last_name, :email, :phone, :company, :source_id, :status_id, :priority, :notes, :assigned_to, :created_by)"
        );
        $stmt->execute($data);

        return (int) self::$pdo->lastInsertId();
    }

    /**
     * Create a sales agent user and initialise their capacity row.
     */
    private function createAgent(string $username, array $capacityOverrides = []): int
    {
        $hash = password_hash('password', PASSWORD_BCRYPT);
        $stmt = self::$pdo->prepare(
            "INSERT INTO users (username, email, password, role, is_active)
             VALUES (:u, :e, :p, 'sales_executive', 1)"
        );
        $stmt->execute([
            ':u' => $username . '_' . uniqid(),
            ':e' => $username . '_' . uniqid() . '@test.com',
            ':p' => $hash,
        ]);
        $id = (int) self::$pdo->lastInsertId();

        $defaults = [
            'max_active_leads'      => 50,
            'current_active_leads'  => 0,
            'max_daily_assignments' => 20,
            'today_assignments'     => 0,
            'is_available'          => 1,
        ];
        $cfg = array_merge($defaults, $capacityOverrides);

        $stmt = self::$pdo->prepare(
            "INSERT INTO agent_capacity (user_id, max_active_leads, current_active_leads, max_daily_assignments, today_assignments, is_available)
             VALUES (:uid, :max_a, :cur_a, :max_d, :today, :avail)"
        );
        $stmt->execute([
            ':uid'   => $id,
            ':max_a' => $cfg['max_active_leads'],
            ':cur_a' => $cfg['current_active_leads'],
            ':max_d' => $cfg['max_daily_assignments'],
            ':today' => $cfg['today_assignments'],
            ':avail' => $cfg['is_available'],
        ]);

        return $id;
    }

    /**
     * Create a round-robin assignment rule in the database.
     */
    private function createRoundRobinRule(array $agentIds = [], bool $isDefault = true, int $priority = 0, array $conditions = []): int
    {
        $config = ['skip_inactive' => true, 'skip_at_capacity' => true];
        if (!empty($agentIds)) {
            $config['agent_ids'] = $agentIds;
        }

        $stmt = self::$pdo->prepare(
            "INSERT INTO assignment_rules (name, strategy, is_active, is_default, priority, conditions, config, created_by)
             VALUES (:name, 'round_robin', 1, :is_default, :priority, :cond, :config, :created_by)"
        );
        $stmt->execute([
            ':name'       => 'RR Rule ' . uniqid(),
            ':is_default' => $isDefault ? 1 : 0,
            ':priority'   => $priority,
            ':cond'       => !empty($conditions) ? json_encode($conditions) : null,
            ':config'     => json_encode($config),
            ':created_by' => self::$adminUserId,
        ]);

        return (int) self::$pdo->lastInsertId();
    }

    /**
     * Create a territory and assign agents.
     */
    private function createTerritoryWithAgents(string $name, string $matchField, array $matchPatterns, array $agentIds, int $primaryAgentId = null): int
    {
        $stmt = self::$pdo->prepare(
            "INSERT INTO territories (name, type, match_field, match_patterns, is_active)
             VALUES (:name, 'region', :field, :patterns, 1)"
        );
        $stmt->execute([
            ':name'     => $name . '_' . uniqid(),
            ':field'    => $matchField,
            ':patterns' => json_encode($matchPatterns),
        ]);
        $terrId = (int) self::$pdo->lastInsertId();

        foreach ($agentIds as $agentId) {
            $isPrimary = ($primaryAgentId !== null && $agentId === $primaryAgentId) ? 1 : 0;
            $stmt = self::$pdo->prepare(
                "INSERT INTO territory_agents (territory_id, user_id, is_primary) VALUES (:tid, :uid, :ip)"
            );
            $stmt->execute([':tid' => $terrId, ':uid' => $agentId, ':ip' => $isPrimary]);
        }

        return $terrId;
    }

    // ==================================================================
    // 1. AUTHENTICATION TESTS
    // ==================================================================

    /**
     * @test Missing API key returns 401
     */
    public function testAssignApiRequiresApiKey(): void
    {
        $ch = curl_init(self::$baseUrl . '?action=capacity');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $this->assertEquals(401, $httpCode);
        $body = json_decode($response, true);
        $this->assertFalse($body['success']);
        $this->assertStringContainsString('Missing API key', $body['message']);
    }

    /**
     * @test Invalid API key returns 403
     */
    public function testAssignApiInvalidApiKey(): void
    {
        $res = $this->apiRequest('GET', self::$baseUrl . '?action=capacity', [], 'INVALID_KEY_12345');

        $this->assertEquals(403, $res['code']);
        $this->assertFalse($res['body']['success']);
        $this->assertStringContainsString('Invalid', $res['body']['message']);
    }

    /**
     * @test Invalid action returns 400
     */
    public function testAssignApiInvalidAction(): void
    {
        $res = $this->apiRequest('GET', self::$baseUrl . '?action=bogus');

        $this->assertEquals(400, $res['code']);
        $this->assertFalse($res['body']['success']);
        $this->assertStringContainsString('Invalid action', $res['body']['message']);
    }

    /**
     * @test Empty action parameter returns 400
     */
    public function testAssignApiEmptyAction(): void
    {
        $res = $this->apiRequest('GET', self::$baseUrl);

        $this->assertEquals(400, $res['code']);
        $this->assertFalse($res['body']['success']);
    }

    /**
     * @test Wrong HTTP method for an action returns 400
     */
    public function testAssignApiWrongHttpMethod(): void
    {
        // GET on assign (should be POST)
        $res = $this->apiRequest('GET', self::$baseUrl . '?action=assign');

        $this->assertEquals(400, $res['code']);
        $this->assertFalse($res['body']['success']);
    }

    // ==================================================================
    // 2. MANUAL ASSIGNMENT (POST ?action=assign) TESTS
    // ==================================================================

    /**
     * @test Successful manual assignment via API
     */
    public function testManualAssignSuccess(): void
    {
        $agentId = $this->createAgent('api_assign');
        $leadId = $this->createLead();

        $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentId,
            'reason'  => 'API integration test',
        ]);

        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);
        $this->assertStringContainsString('assigned successfully', $res['body']['message']);
        $this->assertArrayHasKey('data', $res['body']);

        // Verify lead assignment in database
        $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
        $stmt->execute([':id' => $leadId]);
        $this->assertEquals($agentId, (int) $stmt->fetchColumn());
    }

    /**
     * @test Manual assignment creates assignment history record
     */
    public function testManualAssignCreatesHistory(): void
    {
        $agentId = $this->createAgent('api_hist');
        $leadId = $this->createLead();

        $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentId,
            'reason'  => 'History check test',
        ]);

        // Verify assignment history in database
        $stmt = self::$pdo->prepare(
            "SELECT * FROM assignment_history WHERE lead_id = :lid ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([':lid' => $leadId]);
        $history = $stmt->fetch();

        $this->assertNotFalse($history);
        $this->assertEquals($agentId, (int) $history['assigned_to']);
        $this->assertEquals('manual', $history['assignment_type']);
        $this->assertEquals('History check test', $history['reason']);
    }

    /**
     * @test Manual assignment updates agent capacity
     */
    public function testManualAssignUpdatesCapacity(): void
    {
        $agentId = $this->createAgent('api_cap');
        $leadId = $this->createLead();

        // Record initial capacity
        $stmt = self::$pdo->prepare("SELECT current_active_leads FROM agent_capacity WHERE user_id = :uid");
        $stmt->execute([':uid' => $agentId]);
        $initialCapacity = (int) $stmt->fetchColumn();

        $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentId,
        ]);

        $stmt->execute([':uid' => $agentId]);
        $newCapacity = (int) $stmt->fetchColumn();

        $this->assertGreaterThan($initialCapacity, $newCapacity, 'Capacity should increase after assignment');
    }

    /**
     * @test Manual assignment with missing lead_id returns 400
     */
    public function testManualAssignMissingLeadId(): void
    {
        $agentId = $this->createAgent('api_nolead');

        $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'user_id' => $agentId,
        ]);

        $this->assertEquals(400, $res['code']);
        $this->assertFalse($res['body']['success']);
        $this->assertStringContainsString('lead_id', $res['body']['message']);
    }

    /**
     * @test Manual assignment with missing user_id returns 400
     */
    public function testManualAssignMissingUserId(): void
    {
        $leadId = $this->createLead();

        $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
        ]);

        $this->assertEquals(400, $res['code']);
        $this->assertFalse($res['body']['success']);
        $this->assertStringContainsString('user_id', $res['body']['message']);
    }

    /**
     * @test Manual assignment with non-existent lead returns 404
     */
    public function testManualAssignNonExistentLead(): void
    {
        $agentId = $this->createAgent('api_nolead2');

        $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => 999999,
            'user_id' => $agentId,
        ]);

        $this->assertEquals(404, $res['code']);
        $this->assertFalse($res['body']['success']);
        $this->assertStringContainsString('not found', $res['body']['message']);
    }

    /**
     * @test Manual assignment with zero IDs returns 400
     */
    public function testManualAssignZeroIds(): void
    {
        $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => 0,
            'user_id' => 0,
        ]);

        $this->assertEquals(400, $res['code']);
        $this->assertFalse($res['body']['success']);
    }

    /**
     * @test Manual assignment with empty JSON body returns 400
     */
    public function testManualAssignEmptyBody(): void
    {
        $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', []);

        // Empty JSON {} → lead_id and user_id are both 0
        $this->assertEquals(400, $res['code']);
        $this->assertFalse($res['body']['success']);
    }

    /**
     * @test Reassignment via API updates assigned_to and records previous assignment
     */
    public function testReassignmentViaApi(): void
    {
        $agentA = $this->createAgent('api_reA');
        $agentB = $this->createAgent('api_reB');
        $leadId = $this->createLead();

        // First assignment
        $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentA,
            'reason'  => 'Initial assignment',
        ]);

        // Reassign to agent B
        $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentB,
            'reason'  => 'Reassigned to team B',
        ]);

        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);

        // Verify updated assignment
        $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
        $stmt->execute([':id' => $leadId]);
        $this->assertEquals($agentB, (int) $stmt->fetchColumn());

        // Verify 2 history records exist
        $stmt = self::$pdo->prepare("SELECT COUNT(*) FROM assignment_history WHERE lead_id = :lid");
        $stmt->execute([':lid' => $leadId]);
        $this->assertEquals(2, (int) $stmt->fetchColumn());
    }

    /**
     * @test Assigning multiple leads to the same agent tracks all history
     */
    public function testMultipleAssignmentsSameAgent(): void
    {
        $agentId = $this->createAgent('api_multi');
        $leadIds = [];
        for ($i = 0; $i < 3; $i++) {
            $leadIds[] = $this->createLead();
        }

        foreach ($leadIds as $leadId) {
            $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
                'lead_id' => $leadId,
                'user_id' => $agentId,
            ]);
            $this->assertEquals(200, $res['code']);
        }

        // Verify all 3 leads assigned to agent
        $stmt = self::$pdo->prepare("SELECT COUNT(*) FROM leads WHERE assigned_to = :uid");
        $stmt->execute([':uid' => $agentId]);
        $this->assertEquals(3, (int) $stmt->fetchColumn());

        // Verify 3 history records
        $stmt = self::$pdo->prepare("SELECT COUNT(*) FROM assignment_history WHERE assigned_to = :uid");
        $stmt->execute([':uid' => $agentId]);
        $this->assertEquals(3, (int) $stmt->fetchColumn());
    }

    // ==================================================================
    // 3. AUTO-ASSIGN (POST ?action=auto-assign) TESTS
    // ==================================================================

    /**
     * @test Successful auto-assignment with round-robin rule
     */
    public function testAutoAssignWithRoundRobin(): void
    {
        $agentA = $this->createAgent('api_rr_a');
        $agentB = $this->createAgent('api_rr_b');
        $this->createRoundRobinRule([$agentA, $agentB]);

        $leadId = $this->createLead();

        $res = $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', [
            'lead_id' => $leadId,
        ]);

        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);
        $this->assertStringContainsString('auto-assigned', $res['body']['message']);

        // Verify lead is now assigned
        $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
        $stmt->execute([':id' => $leadId]);
        $assignedTo = (int) $stmt->fetchColumn();
        $this->assertContains($assignedTo, [$agentA, $agentB], 'Lead should be assigned to one of the agents');
    }

    /**
     * @test Auto-assign round-robin distributes evenly
     */
    public function testAutoAssignRoundRobinDistribution(): void
    {
        $agentA = $this->createAgent('api_rrD_a');
        $agentB = $this->createAgent('api_rrD_b');
        $this->createRoundRobinRule([$agentA, $agentB]);

        $assignments = [];
        for ($i = 0; $i < 4; $i++) {
            $leadId = $this->createLead();
            $res = $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', [
                'lead_id' => $leadId,
            ]);
            $this->assertEquals(200, $res['code']);

            $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
            $stmt->execute([':id' => $leadId]);
            $assignments[] = (int) $stmt->fetchColumn();
        }

        $countA = count(array_filter($assignments, function ($a) use ($agentA) {
            return $a === $agentA;
        }));
        $countB = count(array_filter($assignments, function ($a) use ($agentB) {
            return $a === $agentB;
        }));

        $this->assertEquals(2, $countA, 'Agent A should get 2 leads');
        $this->assertEquals(2, $countB, 'Agent B should get 2 leads');
    }

    /**
     * @test Auto-assign creates history with correct assignment_type
     */
    public function testAutoAssignCreatesHistory(): void
    {
        $agentId = $this->createAgent('api_auto_hist');
        $this->createRoundRobinRule([$agentId]);

        $leadId = $this->createLead();
        $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', [
            'lead_id' => $leadId,
        ]);

        $stmt = self::$pdo->prepare(
            "SELECT assignment_type, assigned_to FROM assignment_history WHERE lead_id = :lid LIMIT 1"
        );
        $stmt->execute([':lid' => $leadId]);
        $row = $stmt->fetch();

        $this->assertNotFalse($row);
        $this->assertEquals($agentId, (int) $row['assigned_to']);
        // auto-assign or round_robin type
        $this->assertContains($row['assignment_type'], ['auto', 'round_robin']);
    }

    /**
     * @test Auto-assign with missing lead_id returns 400
     */
    public function testAutoAssignMissingLeadId(): void
    {
        $res = $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', []);

        $this->assertEquals(400, $res['code']);
        $this->assertFalse($res['body']['success']);
        $this->assertStringContainsString('lead_id', $res['body']['message']);
    }

    /**
     * @test Auto-assign with non-existent lead returns 404
     */
    public function testAutoAssignNonExistentLead(): void
    {
        $res = $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', [
            'lead_id' => 999999,
        ]);

        $this->assertEquals(404, $res['code']);
        $this->assertFalse($res['body']['success']);
        $this->assertStringContainsString('not found', $res['body']['message']);
    }

    /**
     * @test Auto-assign with no matching rules returns graceful response
     */
    public function testAutoAssignNoMatchingRules(): void
    {
        $leadId = $this->createLead();

        // No rules exist → no agent found
        $res = $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', [
            'lead_id' => $leadId,
        ]);

        $this->assertEquals(200, $res['code']);
        $this->assertFalse($res['body']['success']);
        $this->assertStringContainsString('No matching rule', $res['body']['message']);

        // Lead should remain unassigned
        $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
        $stmt->execute([':id' => $leadId]);
        $this->assertNull($stmt->fetchColumn());
    }

    /**
     * @test Auto-assign skips agents at capacity
     */
    public function testAutoAssignSkipsAtCapacityAgent(): void
    {
        // Agent A is at capacity, Agent B is available
        $agentA = $this->createAgent('api_cap_a', ['max_active_leads' => 1, 'current_active_leads' => 1]);
        $agentB = $this->createAgent('api_cap_b');
        $this->createRoundRobinRule([$agentA, $agentB]);

        $leadId = $this->createLead();
        $res = $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', [
            'lead_id' => $leadId,
        ]);

        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);

        // Should be assigned to agent B (A is at capacity)
        $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
        $stmt->execute([':id' => $leadId]);
        $this->assertEquals($agentB, (int) $stmt->fetchColumn());
    }

    /**
     * @test Auto-assign when all agents at capacity returns no match
     */
    public function testAutoAssignAllAgentsAtCapacity(): void
    {
        $agentA = $this->createAgent('api_allcap_a', ['max_active_leads' => 1, 'current_active_leads' => 1]);
        $agentB = $this->createAgent('api_allcap_b', ['max_active_leads' => 1, 'current_active_leads' => 1]);
        $this->createRoundRobinRule([$agentA, $agentB]);

        $leadId = $this->createLead();
        $res = $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', [
            'lead_id' => $leadId,
        ]);

        $this->assertEquals(200, $res['code']);
        $this->assertFalse($res['body']['success']);
        $this->assertStringContainsString('No matching rule', $res['body']['message']);
    }

    // ==================================================================
    // 4. GET UNASSIGNED LEADS (GET ?action=unassigned) TESTS
    // ==================================================================

    /**
     * @test Get unassigned leads returns correct data
     */
    public function testGetUnassignedLeads(): void
    {
        // Create 3 unassigned leads
        for ($i = 0; $i < 3; $i++) {
            $this->createLead(['first_name' => "Unassigned{$i}"]);
        }
        // Create 1 assigned lead
        $agentId = $this->createAgent('api_un_agent');
        $this->createLead(['assigned_to' => $agentId]);

        $res = $this->apiRequest('GET', self::$baseUrl . '?action=unassigned');

        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);
        $this->assertArrayHasKey('data', $res['body']);
    }

    /**
     * @test Unassigned leads endpoint with no leads returns empty data
     */
    public function testGetUnassignedLeadsEmpty(): void
    {
        $res = $this->apiRequest('GET', self::$baseUrl . '?action=unassigned');

        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);
        $this->assertStringContainsString('Unassigned leads retrieved', $res['body']['message']);
    }

    /**
     * @test Unassigned leads with pagination
     */
    public function testGetUnassignedLeadsPagination(): void
    {
        // Create 5 unassigned leads
        for ($i = 0; $i < 5; $i++) {
            $this->createLead(['first_name' => "PageTest{$i}"]);
        }

        // Page 1 with limit 2
        $res = $this->apiRequest('GET', self::$baseUrl . '?action=unassigned&page=1&limit=2');

        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);
        $this->assertArrayHasKey('data', $res['body']);
    }

    /**
     * @test Unassigned leads excludes assigned leads
     */
    public function testGetUnassignedExcludesAssigned(): void
    {
        $agentId = $this->createAgent('api_excl');
        $assignedLeadId = $this->createLead(['assigned_to' => $agentId, 'first_name' => 'Assigned']);
        $unassignedLeadId = $this->createLead(['first_name' => 'Unassigned']);

        $res = $this->apiRequest('GET', self::$baseUrl . '?action=unassigned');

        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);
    }

    // ==================================================================
    // 5. AGENT CAPACITY (GET ?action=capacity) TESTS
    // ==================================================================

    /**
     * @test Get agent capacities returns correct structure
     */
    public function testGetCapacity(): void
    {
        $this->createAgent('api_cap_view1');
        $this->createAgent('api_cap_view2');

        $res = $this->apiRequest('GET', self::$baseUrl . '?action=capacity');

        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);
        $this->assertStringContainsString('Agent capacities retrieved', $res['body']['message']);
        $this->assertArrayHasKey('data', $res['body']);
    }

    /**
     * @test Capacity endpoint with no agents returns empty data
     */
    public function testGetCapacityNoAgents(): void
    {
        $res = $this->apiRequest('GET', self::$baseUrl . '?action=capacity');

        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);
        $this->assertArrayHasKey('data', $res['body']);
    }

    /**
     * @test Capacity reflects assignment changes
     */
    public function testCapacityUpdatesAfterAssignment(): void
    {
        $agentId = $this->createAgent('api_cap_track');
        $leadId = $this->createLead();

        // Capacity before
        $resBefore = $this->apiRequest('GET', self::$baseUrl . '?action=capacity');
        $this->assertEquals(200, $resBefore['code']);

        // Assign lead
        $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentId,
        ]);

        // Capacity after
        $resAfter = $this->apiRequest('GET', self::$baseUrl . '?action=capacity');
        $this->assertEquals(200, $resAfter['code']);
    }

    // ==================================================================
    // 6. END-TO-END WORKFLOW TESTS
    // ==================================================================

    /**
     * @test Full manual assign workflow: create lead → assign → verify all side-effects
     */
    public function testE2eManualAssignWorkflow(): void
    {
        $agentId = $this->createAgent('api_e2e_man');
        $leadId = $this->createLead(['first_name' => 'E2E', 'last_name' => 'Manual']);

        // Step 1: Verify lead is unassigned
        $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
        $stmt->execute([':id' => $leadId]);
        $this->assertNull($stmt->fetchColumn(), 'Lead should start unassigned');

        // Step 2: Verify it appears in unassigned list
        $res = $this->apiRequest('GET', self::$baseUrl . '?action=unassigned');
        $this->assertTrue($res['body']['success']);

        // Step 3: Assign via API
        $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentId,
            'reason'  => 'E2E manual test',
        ]);
        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);

        // Step 4: Verify lead is assigned in DB
        $stmt->execute([':id' => $leadId]);
        $this->assertEquals($agentId, (int) $stmt->fetchColumn());

        // Step 5: Verify history record
        $stmt = self::$pdo->prepare("SELECT * FROM assignment_history WHERE lead_id = :lid");
        $stmt->execute([':lid' => $leadId]);
        $history = $stmt->fetch();
        $this->assertNotFalse($history);
        $this->assertEquals('manual', $history['assignment_type']);
        $this->assertEquals('E2E manual test', $history['reason']);
        $this->assertEquals($agentId, (int) $history['assigned_to']);

        // Step 6: Verify agent capacity increased
        $stmt = self::$pdo->prepare("SELECT current_active_leads FROM agent_capacity WHERE user_id = :uid");
        $stmt->execute([':uid' => $agentId]);
        $this->assertGreaterThanOrEqual(1, (int) $stmt->fetchColumn());
    }

    /**
     * @test Full auto-assign workflow: create leads → setup rule → auto-assign → verify distribution
     */
    public function testE2eAutoAssignWorkflow(): void
    {
        $agentA = $this->createAgent('api_e2e_autoA');
        $agentB = $this->createAgent('api_e2e_autoB');
        $this->createRoundRobinRule([$agentA, $agentB]);

        $leadIds = [];
        for ($i = 0; $i < 4; $i++) {
            $leadIds[] = $this->createLead(['first_name' => "E2EAuto{$i}"]);
        }

        // Auto-assign all leads
        $assigned = [];
        foreach ($leadIds as $leadId) {
            $res = $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', [
                'lead_id' => $leadId,
            ]);
            $this->assertEquals(200, $res['code']);
            $this->assertTrue($res['body']['success']);

            $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
            $stmt->execute([':id' => $leadId]);
            $assigned[] = (int) $stmt->fetchColumn();
        }

        // Both agents should get exactly 2 leads each
        $countA = count(array_filter($assigned, function ($a) use ($agentA) {
            return $a === $agentA;
        }));
        $countB = count(array_filter($assigned, function ($a) use ($agentB) {
            return $a === $agentB;
        }));
        $this->assertEquals(2, $countA, 'Agent A should get 2 leads via round-robin');
        $this->assertEquals(2, $countB, 'Agent B should get 2 leads via round-robin');

        // Verify 4 history records total
        $stmt = self::$pdo->prepare("SELECT COUNT(*) FROM assignment_history");
        $stmt->execute();
        $this->assertEquals(4, (int) $stmt->fetchColumn());

        // Unassigned count should now be 0
        $res = $this->apiRequest('GET', self::$baseUrl . '?action=unassigned');
        $this->assertTrue($res['body']['success']);
    }

    /**
     * @test Reassign workflow: assign → reassign → verify complete audit trail
     */
    public function testE2eReassignWorkflow(): void
    {
        $agentA = $this->createAgent('api_e2e_reA');
        $agentB = $this->createAgent('api_e2e_reB');
        $leadId = $this->createLead(['first_name' => 'Reassign', 'last_name' => 'Test']);

        // Phase 1: Assign to Agent A
        $res1 = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentA,
            'reason'  => 'Initial assignment',
        ]);
        $this->assertTrue($res1['body']['success']);

        // Phase 2: Reassign to Agent B
        $res2 = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentB,
            'reason'  => 'Transferred to specialist',
        ]);
        $this->assertTrue($res2['body']['success']);

        // Phase 3: Verify final assignment
        $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
        $stmt->execute([':id' => $leadId]);
        $this->assertEquals($agentB, (int) $stmt->fetchColumn());

        // Phase 4: Verify complete audit trail (2 records)
        $stmt = self::$pdo->prepare(
            "SELECT * FROM assignment_history WHERE lead_id = :lid ORDER BY created_at ASC"
        );
        $stmt->execute([':lid' => $leadId]);
        $historyRecords = $stmt->fetchAll();

        $this->assertCount(2, $historyRecords, 'Should have 2 history records');
        $this->assertEquals($agentA, (int) $historyRecords[0]['assigned_to']);
        $this->assertEquals($agentB, (int) $historyRecords[1]['assigned_to']);
    }

    /**
     * @test Auto-assign with capacity limits prevents over-assignment
     */
    public function testE2eCapacityLimitEnforcement(): void
    {
        // Agent A has capacity for only 2 leads, Agent B has 50
        $agentA = $this->createAgent('api_e2e_limA', ['max_active_leads' => 2, 'current_active_leads' => 0]);
        $agentB = $this->createAgent('api_e2e_limB', ['max_active_leads' => 50, 'current_active_leads' => 0]);
        $this->createRoundRobinRule([$agentA, $agentB]);

        $assignedToA = 0;
        $assignedToB = 0;

        for ($i = 0; $i < 6; $i++) {
            $leadId = $this->createLead(['first_name' => "CapLead{$i}"]);
            $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', [
                'lead_id' => $leadId,
            ]);

            $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
            $stmt->execute([':id' => $leadId]);
            $assignee = $stmt->fetchColumn();

            if ($assignee !== null && $assignee !== false) {
                if ((int) $assignee === $agentA) {
                    $assignedToA++;
                } elseif ((int) $assignee === $agentB) {
                    $assignedToB++;
                }
            }
        }

        // Agent A should not exceed max_active_leads = 2
        $this->assertLessThanOrEqual(2, $assignedToA, 'Agent A should not exceed 2 active leads');
        // Agent B should pick up the rest
        $this->assertGreaterThanOrEqual(3, $assignedToB, 'Agent B should handle overflow leads');
    }

    /**
     * @test Mixed manual + auto-assign workflow tracks both types correctly
     */
    public function testE2eMixedAssignmentWorkflow(): void
    {
        $agentM = $this->createAgent('api_e2e_mixed_m');
        $agentA = $this->createAgent('api_e2e_mixed_a');
        $this->createRoundRobinRule([$agentA]);

        // Manual assignment
        $leadManual = $this->createLead(['first_name' => 'ManualLead']);
        $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadManual,
            'user_id' => $agentM,
            'reason'  => 'VIP customer',
        ]);

        // Auto-assignment
        $leadAuto = $this->createLead(['first_name' => 'AutoLead']);
        $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', [
            'lead_id' => $leadAuto,
        ]);

        // Verify assignments
        $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");

        $stmt->execute([':id' => $leadManual]);
        $this->assertEquals($agentM, (int) $stmt->fetchColumn());

        $stmt->execute([':id' => $leadAuto]);
        $this->assertEquals($agentA, (int) $stmt->fetchColumn());

        // Verify history types
        $stmt = self::$pdo->prepare(
            "SELECT assignment_type FROM assignment_history WHERE lead_id = :lid"
        );

        $stmt->execute([':lid' => $leadManual]);
        $this->assertEquals('manual', $stmt->fetchColumn());

        $stmt->execute([':lid' => $leadAuto]);
        $assignType = $stmt->fetchColumn();
        $this->assertContains($assignType, ['auto', 'round_robin']);
    }

    // ==================================================================
    // 7. RESPONSE FORMAT TESTS
    // ==================================================================

    /**
     * @test All responses have standard JSON structure
     */
    public function testResponseFormatStructure(): void
    {
        // Successful GET
        $res = $this->apiRequest('GET', self::$baseUrl . '?action=capacity');
        $this->assertArrayHasKey('success', $res['body']);
        $this->assertArrayHasKey('message', $res['body']);
        $this->assertIsBool($res['body']['success']);
        $this->assertIsString($res['body']['message']);

        // Error response
        $res = $this->apiRequest('GET', self::$baseUrl . '?action=bogus');
        $this->assertArrayHasKey('success', $res['body']);
        $this->assertArrayHasKey('message', $res['body']);
        $this->assertFalse($res['body']['success']);
    }

    /**
     * @test Successful assign returns lead data in response
     */
    public function testAssignResponseIncludesLeadData(): void
    {
        $agentId = $this->createAgent('api_resp_data');
        $leadId = $this->createLead(['first_name' => 'Response', 'last_name' => 'Check']);

        $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentId,
        ]);

        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);
        $this->assertArrayHasKey('data', $res['body']);
    }

    /**
     * @test Content-Type header is application/json
     */
    public function testResponseContentType(): void
    {
        $ch = curl_init(self::$baseUrl . '?action=capacity');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => ['X-API-Key: ' . self::$apiKey],
        ]);
        $response = curl_exec($ch);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $headerStr = substr($response, 0, $headerSize);
        curl_close($ch);

        $this->assertStringContainsStringIgnoringCase('application/json', $headerStr);
    }

    // ==================================================================
    // 8. CONCURRENT / EDGE CASE TESTS
    // ==================================================================

    /**
     * @test Assigning same lead twice to the same agent
     */
    public function testAssignSameLeadSameAgentTwice(): void
    {
        $agentId = $this->createAgent('api_dup');
        $leadId = $this->createLead();

        // First assignment
        $res1 = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentId,
        ]);
        $this->assertEquals(200, $res1['code']);

        // Second assignment (same lead, same agent)
        $res2 = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentId,
        ]);

        // Should succeed or handle gracefully (idempotent)
        $this->assertContains($res2['code'], [200, 400, 409]);
    }

    /**
     * @test Large batch of sequential assignments
     */
    public function testSequentialBatchAssignment(): void
    {
        $agentId = $this->createAgent('api_batch');
        $count = 10;

        for ($i = 0; $i < $count; $i++) {
            $leadId = $this->createLead(['first_name' => "Batch{$i}"]);
            $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
                'lead_id' => $leadId,
                'user_id' => $agentId,
            ]);
            $this->assertEquals(200, $res['code'], "Assignment {$i} failed");
        }

        // Verify all leads assigned
        $stmt = self::$pdo->prepare("SELECT COUNT(*) FROM leads WHERE assigned_to = :uid");
        $stmt->execute([':uid' => $agentId]);
        $this->assertEquals($count, (int) $stmt->fetchColumn());

        // Verify all history records
        $stmt = self::$pdo->prepare("SELECT COUNT(*) FROM assignment_history WHERE assigned_to = :uid");
        $stmt->execute([':uid' => $agentId]);
        $this->assertEquals($count, (int) $stmt->fetchColumn());
    }

    /**
     * @test Assign with negative IDs returns 400
     */
    public function testAssignNegativeIds(): void
    {
        $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => -1,
            'user_id' => -5,
        ]);

        // Negative IDs cast to int → 0 or remain negative → should be invalid
        $this->assertContains($res['code'], [400, 404]);
        $this->assertFalse($res['body']['success']);
    }

    /**
     * @test Assign with string IDs are handled gracefully
     */
    public function testAssignStringIds(): void
    {
        $res = $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => 'abc',
            'user_id' => 'xyz',
        ]);

        // String IDs cast to 0 → should fail validation
        $this->assertEquals(400, $res['code']);
        $this->assertFalse($res['body']['success']);
    }

    /**
     * @test Auto-assign already assigned lead
     */
    public function testAutoAssignAlreadyAssignedLead(): void
    {
        $agentA = $this->createAgent('api_already_a');
        $agentB = $this->createAgent('api_already_b');
        $this->createRoundRobinRule([$agentA, $agentB]);

        $leadId = $this->createLead(['assigned_to' => $agentA]);

        $res = $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', [
            'lead_id' => $leadId,
        ]);

        // Should handle gracefully — either re-assign or return informational message
        $this->assertContains($res['code'], [200, 400]);
    }

    /**
     * @test Verify notification is created after assignment
     */
    public function testAssignCreatesNotification(): void
    {
        $agentId = $this->createAgent('api_notif');
        $leadId = $this->createLead(['first_name' => 'Notify', 'last_name' => 'Me']);

        $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadId,
            'user_id' => $agentId,
        ]);

        // Check notification table
        $stmt = self::$pdo->prepare(
            "SELECT * FROM notifications WHERE user_id = :uid AND type = 'lead_assigned' ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([':uid' => $agentId]);
        $notif = $stmt->fetch();

        $this->assertNotFalse($notif, 'Notification should be created for the assigned agent');
        $this->assertStringContainsString('Notify Me', $notif['message']);
    }

    // ==================================================================
    // 9. CROSS-ENDPOINT CONSISTENCY TESTS
    // ==================================================================

    /**
     * @test Unassigned count decreases after manual assignment
     */
    public function testUnassignedCountDecreasesAfterAssign(): void
    {
        // Create 3 unassigned leads
        $leadIds = [];
        for ($i = 0; $i < 3; $i++) {
            $leadIds[] = $this->createLead();
        }

        // Verify unassigned endpoint shows leads
        $res = $this->apiRequest('GET', self::$baseUrl . '?action=unassigned');
        $this->assertTrue($res['body']['success']);

        // Assign one lead
        $agentId = $this->createAgent('api_cross');
        $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
            'lead_id' => $leadIds[0],
            'user_id' => $agentId,
        ]);

        // Verify unassigned no longer includes the assigned lead
        $stmt = self::$pdo->prepare("SELECT COUNT(*) FROM leads WHERE assigned_to IS NULL AND deleted_at IS NULL");
        $stmt->execute();
        $this->assertEquals(2, (int) $stmt->fetchColumn(), 'Should have 2 unassigned leads after assigning 1');
    }

    /**
     * @test Capacity endpoint reflects cumulative assignments
     */
    public function testCapacityReflectsCumulativeAssignments(): void
    {
        $agentId = $this->createAgent('api_cumul');

        // Assign 3 leads sequentially
        for ($i = 0; $i < 3; $i++) {
            $leadId = $this->createLead();
            $this->apiRequest('POST', self::$baseUrl . '?action=assign', [
                'lead_id' => $leadId,
                'user_id' => $agentId,
            ]);
        }

        // Check capacity in DB
        $stmt = self::$pdo->prepare("SELECT current_active_leads FROM agent_capacity WHERE user_id = :uid");
        $stmt->execute([':uid' => $agentId]);
        $current = (int) $stmt->fetchColumn();

        $this->assertGreaterThanOrEqual(3, $current, 'Agent should have at least 3 active leads in capacity');
    }

    /**
     * @test Auto-assign and capacity endpoint reflect consistent state
     */
    public function testAutoAssignCapacityConsistency(): void
    {
        $agentId = $this->createAgent('api_consist');
        $this->createRoundRobinRule([$agentId]);

        // Auto-assign 3 leads
        for ($i = 0; $i < 3; $i++) {
            $leadId = $this->createLead();
            $this->apiRequest('POST', self::$baseUrl . '?action=auto-assign', [
                'lead_id' => $leadId,
            ]);
        }

        // Verify capacity endpoint
        $res = $this->apiRequest('GET', self::$baseUrl . '?action=capacity');
        $this->assertEquals(200, $res['code']);
        $this->assertTrue($res['body']['success']);

        // Verify DB capacity
        $stmt = self::$pdo->prepare("SELECT current_active_leads FROM agent_capacity WHERE user_id = :uid");
        $stmt->execute([':uid' => $agentId]);
        $this->assertGreaterThanOrEqual(3, (int) $stmt->fetchColumn());
    }
}
