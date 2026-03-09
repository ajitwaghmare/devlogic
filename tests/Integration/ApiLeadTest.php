<?php

/**
 * Integration Tests for REST API Endpoints
 *
 * Tests the lead CRUD API using HTTP requests via cURL.
 * Requires the PHP built-in server running on localhost:8888.
 *
 * These tests hit the actual api/leads.php endpoints with API key auth.
 *
 * @package LeadManagement\Tests\Integration
 */

use PHPUnit\Framework\TestCase;

class ApiLeadTest extends TestCase
{
    /** @var string Base URL for the API */
    private static $baseUrl = 'http://localhost:8888/api/leads.php';

    /** @var string Valid API key */
    private static $apiKey;

    /** @var PDO */
    private static $pdo;

    /** @var bool Whether the server is running */
    private static $serverAvailable = false;

    public static function setUpBeforeClass(): void
    {
        // API server uses the production database (lead_management),
        // so we connect directly to it for setup/teardown.
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', '127.0.0.1', 'lead_management', 'utf8mb4');
        self::$pdo = new PDO($dsn, 'root', '', [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // Clean lead-related tables (preserve admin user for other tests)
        self::$pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        self::$pdo->exec("TRUNCATE TABLE lead_activities");
        self::$pdo->exec("TRUNCATE TABLE leads");
        self::$pdo->exec("DELETE FROM api_keys WHERE api_key LIKE 'test_api_key_%'");
        self::$pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

        // Find or create test user
        $stmt = self::$pdo->prepare("SELECT id FROM users WHERE username = 'admin' LIMIT 1");
        $stmt->execute();
        $user = $stmt->fetch();

        if (!$user) {
            $hash = password_hash('password', PASSWORD_BCRYPT);
            $ins = self::$pdo->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'admin')");
            $ins->execute(['admin', 'admin@example.com', $hash]);
            $userId = (int) self::$pdo->lastInsertId();
        } else {
            $userId = (int) $user['id'];
        }

        // Create API key
        self::$apiKey = 'test_api_key_integration_' . time();
        $stmt = self::$pdo->prepare(
            "INSERT INTO api_keys (user_id, api_key, description, is_active) VALUES (?, ?, ?, 1)"
        );
        $stmt->execute([$userId, self::$apiKey, 'Integration test key']);

        // Check if server is running
        $ch = curl_init(self::$baseUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_HTTPHEADER     => ['X-API-Key: ' . self::$apiKey],
        ]);
        $response = curl_exec($ch);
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
     * Clean up leads between tests (but keep user and API key).
     */
    protected function tearDown(): void
    {
        if (self::$pdo) {
            self::$pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
            self::$pdo->exec("TRUNCATE TABLE lead_activities");
            self::$pdo->exec("TRUNCATE TABLE leads");
            self::$pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        }
    }

    // ------------------------------------------------------------------
    // Helper: Make API HTTP request
    // ------------------------------------------------------------------

    private function apiRequest(string $method, string $url, array $data = [], string $apiKey = null): array
    {
        $ch = curl_init($url);
        $headers = [
            'Content-Type: application/json',
            'X-API-Key: ' . ($apiKey ?: self::$apiKey),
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
     * Helper: Create a lead via API and return the response.
     */
    private function createLeadViaApi(array $overrides = []): array
    {
        $data = array_merge([
            'name'     => 'API Test Lead',
            'email'    => 'api-lead-' . uniqid() . '@test.com',
            'phone'    => '555-0001',
            'company'  => 'API Corp',
            'source'   => 'Website',
            'status'   => 'New',
            'priority' => 'Medium',
            'notes'    => 'Created via API test',
        ], $overrides);

        return $this->apiRequest('POST', self::$baseUrl, $data);
    }

    // ==================================================================
    // Authentication Tests
    // ==================================================================

    public function testApiRequiresApiKey(): void
    {
        $ch = curl_init(self::$baseUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $body = json_decode($response, true);

        $this->assertEquals(401, $httpCode);
        $this->assertFalse($body['success']);
        $this->assertStringContainsString('API key', $body['message']);
    }

    public function testApiRejectsInvalidApiKey(): void
    {
        $result = $this->apiRequest('GET', self::$baseUrl, [], 'totally_invalid_key');

        $this->assertEquals(403, $result['code']);
        $this->assertFalse($result['body']['success']);
    }

    // ==================================================================
    // GET Endpoints
    // ==================================================================

    public function testGetListReturnsEmptyArray(): void
    {
        $result = $this->apiRequest('GET', self::$baseUrl);

        $this->assertEquals(200, $result['code']);
        $this->assertTrue($result['body']['success']);
        $this->assertEmpty($result['body']['data']['leads']);
        $this->assertEquals(0, $result['body']['data']['total']);
    }

    public function testGetListReturnsLeads(): void
    {
        $this->createLeadViaApi(['name' => 'Lead A']);
        $this->createLeadViaApi(['name' => 'Lead B']);

        $result = $this->apiRequest('GET', self::$baseUrl);

        $this->assertEquals(200, $result['code']);
        $this->assertEquals(2, $result['body']['data']['total']);
        $this->assertCount(2, $result['body']['data']['leads']);
    }

    public function testGetListPagination(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->createLeadViaApi(['name' => "Lead $i"]);
        }

        $result = $this->apiRequest('GET', self::$baseUrl . '?page=1&limit=10');

        $this->assertEquals(200, $result['code']);
        $this->assertEquals(15, $result['body']['data']['total']);
        $this->assertCount(10, $result['body']['data']['leads']);
        $this->assertEquals(2, $result['body']['data']['pages']);
    }

    public function testGetListFilterByStatus(): void
    {
        $this->createLeadViaApi(['name' => 'New Lead', 'status' => 'New']);
        $this->createLeadViaApi(['name' => 'Converted Lead', 'status' => 'Converted']);

        $result = $this->apiRequest('GET', self::$baseUrl . '?status=New');

        $this->assertEquals(200, $result['code']);
        $this->assertEquals(1, $result['body']['data']['total']);
        $this->assertEquals('New', $result['body']['data']['leads'][0]['status']);
    }

    public function testGetListSearchByName(): void
    {
        $this->createLeadViaApi(['name' => 'Alice Johnson']);
        $this->createLeadViaApi(['name' => 'Bob Smith']);

        $result = $this->apiRequest('GET', self::$baseUrl . '?search=Alice');

        $this->assertEquals(200, $result['code']);
        $this->assertEquals(1, $result['body']['data']['total']);
    }

    public function testGetSingleLead(): void
    {
        $createResult = $this->createLeadViaApi(['name' => 'Single Lead']);
        $leadId = $createResult['body']['data']['id'];

        $result = $this->apiRequest('GET', self::$baseUrl . "?id=$leadId");

        $this->assertEquals(200, $result['code']);
        $this->assertTrue($result['body']['success']);
        $this->assertEquals('Single Lead', $result['body']['data']['name']);
    }

    public function testGetSingleLeadNotFound(): void
    {
        $result = $this->apiRequest('GET', self::$baseUrl . '?id=99999');

        $this->assertEquals(404, $result['code']);
        $this->assertFalse($result['body']['success']);
    }

    // ==================================================================
    // POST (Create) Endpoint
    // ==================================================================

    public function testCreateLeadViaApi(): void
    {
        $result = $this->createLeadViaApi([
            'name'     => 'New API Lead',
            'email'    => 'newapi@test.com',
            'company'  => 'API Corp',
            'priority' => 'High',
        ]);

        $this->assertEquals(201, $result['code']);
        $this->assertTrue($result['body']['success']);
        $this->assertEquals('New API Lead', $result['body']['data']['name']);
        $this->assertArrayHasKey('id', $result['body']['data']);
    }

    public function testCreateLeadValidationRequiresName(): void
    {
        $result = $this->apiRequest('POST', self::$baseUrl, [
            'email' => 'noname@test.com',
        ]);

        $this->assertEquals(400, $result['code']);
        $this->assertFalse($result['body']['success']);
        $this->assertStringContainsString('Validation failed', $result['body']['message']);
    }

    public function testCreateLeadValidationRequiresValidEmail(): void
    {
        $result = $this->apiRequest('POST', self::$baseUrl, [
            'name'  => 'Test',
            'email' => 'invalid-email',
        ]);

        $this->assertEquals(400, $result['code']);
    }

    public function testCreateLeadValidationRejectsInvalidStatus(): void
    {
        $result = $this->apiRequest('POST', self::$baseUrl, [
            'name'   => 'Test',
            'email'  => 'test@test.com',
            'status' => 'InvalidStatus',
        ]);

        $this->assertEquals(400, $result['code']);
    }

    public function testCreateLeadValidationRejectsInvalidSource(): void
    {
        $result = $this->apiRequest('POST', self::$baseUrl, [
            'name'   => 'Test',
            'email'  => 'test@test.com',
            'source' => 'InvalidSource',
        ]);

        $this->assertEquals(400, $result['code']);
    }

    public function testCreateLeadValidationRejectsInvalidPriority(): void
    {
        $result = $this->apiRequest('POST', self::$baseUrl, [
            'name'     => 'Test',
            'email'    => 'test@test.com',
            'priority' => 'Urgent',
        ]);

        $this->assertEquals(400, $result['code']);
    }

    public function testCreateLeadWithAllFields(): void
    {
        $result = $this->createLeadViaApi([
            'name'     => 'Full Lead',
            'email'    => 'full@test.com',
            'phone'    => '555-FULL',
            'company'  => 'Full Corp',
            'source'   => 'Referral',
            'status'   => 'Contacted',
            'priority' => 'High',
            'notes'    => 'Comprehensive lead',
        ]);

        $this->assertEquals(201, $result['code']);
        $data = $result['body']['data'];
        $this->assertEquals('Full Lead', $data['name']);
        $this->assertEquals('Referral', $data['source']);
        $this->assertEquals('Contacted', $data['status']);
        $this->assertEquals('High', $data['priority']);
    }

    // ==================================================================
    // PUT (Update) Endpoint
    // ==================================================================

    public function testUpdateLeadViaApi(): void
    {
        $createResult = $this->createLeadViaApi(['name' => 'Before Update']);
        $leadId = $createResult['body']['data']['id'];

        $result = $this->apiRequest('PUT', self::$baseUrl . "?id=$leadId", [
            'name'   => 'After Update',
            'status' => 'Qualified',
        ]);

        $this->assertEquals(200, $result['code']);
        $this->assertTrue($result['body']['success']);
        $this->assertEquals('After Update', $result['body']['data']['name']);
        $this->assertEquals('Qualified', $result['body']['data']['status']);
    }

    public function testUpdateLeadPartialUpdate(): void
    {
        $createResult = $this->createLeadViaApi([
            'name'     => 'Partial Test',
            'email'    => 'partial@test.com',
            'priority' => 'Low',
        ]);
        $leadId = $createResult['body']['data']['id'];

        // Only update priority, keep other fields
        $result = $this->apiRequest('PUT', self::$baseUrl . "?id=$leadId", [
            'priority' => 'High',
        ]);

        $this->assertEquals(200, $result['code']);
        $this->assertEquals('Partial Test', $result['body']['data']['name']); // unchanged
        $this->assertEquals('High', $result['body']['data']['priority']);     // changed
    }

    public function testUpdateLeadNotFound(): void
    {
        $result = $this->apiRequest('PUT', self::$baseUrl . '?id=99999', [
            'name' => 'Ghost',
        ]);

        $this->assertEquals(404, $result['code']);
    }

    public function testUpdateLeadRequiresId(): void
    {
        $result = $this->apiRequest('PUT', self::$baseUrl, [
            'name' => 'No ID',
        ]);

        $this->assertEquals(400, $result['code']);
    }

    // ==================================================================
    // DELETE Endpoint
    // ==================================================================

    public function testDeleteLeadViaApi(): void
    {
        $createResult = $this->createLeadViaApi(['name' => 'To Delete']);
        $leadId = $createResult['body']['data']['id'];

        $result = $this->apiRequest('DELETE', self::$baseUrl . "?id=$leadId");

        $this->assertEquals(200, $result['code']);
        $this->assertTrue($result['body']['success']);

        // Verify deleted
        $getResult = $this->apiRequest('GET', self::$baseUrl . "?id=$leadId");
        $this->assertEquals(404, $getResult['code']);
    }

    public function testDeleteLeadNotFound(): void
    {
        $result = $this->apiRequest('DELETE', self::$baseUrl . '?id=99999');

        $this->assertEquals(404, $result['code']);
    }

    public function testDeleteLeadRequiresId(): void
    {
        $result = $this->apiRequest('DELETE', self::$baseUrl);

        $this->assertEquals(400, $result['code']);
    }

    // ==================================================================
    // Activity Logging via API
    // ==================================================================

    public function testCreateLeadLogsActivity(): void
    {
        $createResult = $this->createLeadViaApi(['name' => 'Activity Test']);
        $leadId = $createResult['body']['data']['id'];

        // Check activity in database directly
        $stmt = self::$pdo->prepare("SELECT * FROM lead_activities WHERE lead_id = ?");
        $stmt->execute([$leadId]);
        $activities = $stmt->fetchAll();

        $this->assertGreaterThanOrEqual(1, count($activities));
        $this->assertStringContainsString('API', $activities[0]['action']);
    }

    public function testUpdateLeadLogsActivity(): void
    {
        $createResult = $this->createLeadViaApi(['name' => 'Log Update']);
        $leadId = $createResult['body']['data']['id'];

        $this->apiRequest('PUT', self::$baseUrl . "?id=$leadId", [
            'status' => 'Converted',
        ]);

        $stmt = self::$pdo->prepare(
            "SELECT COUNT(*) FROM lead_activities WHERE lead_id = ? AND action LIKE '%Updated%'"
        );
        $stmt->execute([$leadId]);
        $count = (int) $stmt->fetchColumn();

        $this->assertGreaterThanOrEqual(1, $count);
    }

    // ==================================================================
    // Response Format Tests
    // ==================================================================

    public function testApiResponseContainsSuccessField(): void
    {
        $result = $this->apiRequest('GET', self::$baseUrl);

        $this->assertArrayHasKey('success', $result['body']);
        $this->assertArrayHasKey('message', $result['body']);
    }

    public function testApiResponseContentTypeIsJson(): void
    {
        $ch = curl_init(self::$baseUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_HTTPHEADER     => ['X-API-Key: ' . self::$apiKey],
            CURLOPT_TIMEOUT        => 10,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        $this->assertStringContainsString('application/json', strtolower($response));
    }
}
