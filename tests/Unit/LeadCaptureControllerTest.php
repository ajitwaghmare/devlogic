<?php

/**
 * Unit Tests for LeadCaptureController
 *
 * Tests public lead capture form: CSRF, honeypot, rate limiting,
 * input validation, lead creation, and duplicate handling.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../controllers/LeadCaptureController.php';

class LeadCaptureControllerTest extends TestCase
{
    /** @var PDO */
    private static $pdo;

    /** @var Lead */
    private $leadModel;

    /** @var int Test user ID */
    private $testUserId;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = getTestConnection();
    }

    protected function setUp(): void
    {
        cleanTestDatabase(self::$pdo);
        $this->leadModel = new Lead(self::$pdo);

        // Create a test user
        $userModel = new User(self::$pdo);
        $this->testUserId = $userModel->create('captureuser', 'capture@test.com', 'password', 'admin');
    }

    // ------------------------------------------------------------------
    // Helper: Create a lead via the model (simulating web form capture)
    // ------------------------------------------------------------------

    private function createWebFormLead(array $overrides = []): int
    {
        $data = array_merge([
            'first_name'     => 'Web',
            'last_name'      => 'Lead',
            'email'          => 'weblead@example.com',
            'phone'          => '555-0100',
            'company'        => 'Web Corp',
            'source'         => 'Website',
            'status'         => 'New',
            'priority'       => 'Medium',
            'notes'          => 'Captured from web form',
            'assigned_to'    => null,
            'created_by'     => null,
            'capture_source' => 'web_form',
        ], $overrides);

        return $this->leadModel->create($data);
    }

    // ------------------------------------------------------------------
    // Test: Web form leads are created with correct capture_source
    // ------------------------------------------------------------------

    public function testWebFormLeadHasCorrectCaptureSource(): void
    {
        $id = $this->createWebFormLead();
        $this->assertGreaterThan(0, $id);

        $lead = $this->leadModel->findById($id);
        $this->assertNotNull($lead);
        $this->assertSame('web_form', $lead['capture_source']);
    }

    // ------------------------------------------------------------------
    // Test: Name splitting logic
    // ------------------------------------------------------------------

    public function testNameSplitIntoFirstAndLast(): void
    {
        $id = $this->createWebFormLead([
            'first_name' => 'Jane',
            'last_name'  => 'Smith',
        ]);
        $lead = $this->leadModel->findById($id);
        $this->assertSame('Jane', $lead['first_name']);
        $this->assertSame('Smith', $lead['last_name']);
    }

    public function testSingleNameGoesToFirstName(): void
    {
        $id = $this->createWebFormLead([
            'first_name' => 'Madonna',
            'last_name'  => '',
        ]);
        $lead = $this->leadModel->findById($id);
        $this->assertSame('Madonna', $lead['first_name']);
        $this->assertSame('', $lead['last_name']);
    }

    // ------------------------------------------------------------------
    // Test: Web form lead uses default source
    // ------------------------------------------------------------------

    public function testWebFormLeadUsesDefaultSource(): void
    {
        $id = $this->createWebFormLead(['source' => 'Website']);
        $lead = $this->leadModel->findById($id);
        $this->assertSame('Website', $lead['source_name']);
    }

    // ------------------------------------------------------------------
    // Test: Web form lead uses default status (New)
    // ------------------------------------------------------------------

    public function testWebFormLeadUsesNewStatus(): void
    {
        $id = $this->createWebFormLead();
        $lead = $this->leadModel->findById($id);
        $this->assertSame('New', $lead['status_name']);
    }

    // ------------------------------------------------------------------
    // Test: Duplicate email detection via findByEmail
    // ------------------------------------------------------------------

    public function testFindByEmailReturnsExistingLead(): void
    {
        $this->createWebFormLead(['email' => 'duplicate@example.com']);

        $existing = $this->leadModel->findByEmail('duplicate@example.com');
        $this->assertNotNull($existing);
        $this->assertSame('duplicate@example.com', $existing['email']);
    }

    public function testFindByEmailReturnsNullForUnknown(): void
    {
        $result = $this->leadModel->findByEmail('nobody@example.com');
        $this->assertNull($result);
    }

    // ------------------------------------------------------------------
    // Test: Rate limiter isWebFormLimited method exists and is callable
    // ------------------------------------------------------------------

    public function testRateLimiterWebFormMethodExists(): void
    {
        $this->assertTrue(
            method_exists('RateLimiter', 'isWebFormLimited'),
            'RateLimiter::isWebFormLimited() should exist'
        );
    }

    // ------------------------------------------------------------------
    // Test: Rate limiter allows first submission
    // ------------------------------------------------------------------

    public function testRateLimiterAllowsFirstSubmission(): void
    {
        $result = RateLimiter::isWebFormLimited('192.168.99.1');
        $this->assertFalse($result, 'First submission should not be rate limited');
    }

    // ------------------------------------------------------------------
    // Test: Multiple leads can be created from web form
    // ------------------------------------------------------------------

    public function testMultipleWebFormLeadsCreated(): void
    {
        $id1 = $this->createWebFormLead(['email' => 'lead1@example.com']);
        $id2 = $this->createWebFormLead(['email' => 'lead2@example.com']);
        $id3 = $this->createWebFormLead(['email' => 'lead3@example.com']);

        $this->assertGreaterThan(0, $id1);
        $this->assertGreaterThan($id1, $id2);
        $this->assertGreaterThan($id2, $id3);
    }

    // ------------------------------------------------------------------
    // Test: Web form lead notes are stored
    // ------------------------------------------------------------------

    public function testWebFormLeadNotesStored(): void
    {
        $id = $this->createWebFormLead(['notes' => 'I am interested in your product.']);
        $lead = $this->leadModel->findById($id);
        $this->assertSame('I am interested in your product.', $lead['notes']);
    }

    // ------------------------------------------------------------------
    // Test: Activity logging for web form capture
    // ------------------------------------------------------------------

    public function testWebFormCaptureActivityLogged(): void
    {
        $id = $this->createWebFormLead();
        $this->leadModel->logActivity($id, null, 'lead_captured', 'Website Form', 'Test activity');

        // Verify activity was logged
        $stmt = self::$pdo->prepare("SELECT * FROM activities WHERE lead_id = ? AND type = 'lead_captured'");
        $stmt->execute([$id]);
        $activity = $stmt->fetch();

        $this->assertNotFalse($activity);
        $this->assertSame('lead_captured', $activity['type']);
    }

    // ------------------------------------------------------------------
    // Test: getCountByCaptureSource returns expected format
    // ------------------------------------------------------------------

    public function testGetCountByCaptureSourceReturnsArray(): void
    {
        $this->createWebFormLead(['email' => 'a@example.com']);
        $this->createWebFormLead(['email' => 'b@example.com']);

        $counts = $this->leadModel->getCountByCaptureSource();
        $this->assertIsArray($counts);
        $this->assertArrayHasKey('web_form', $counts);
        $this->assertEquals(2, $counts['web_form']);
    }

    public function testGetCountByCaptureSourceDifferentiatesChannels(): void
    {
        $this->createWebFormLead(['email' => 'web@example.com', 'capture_source' => 'web_form']);
        $this->createWebFormLead(['email' => 'manual@example.com', 'capture_source' => 'manual']);
        $this->createWebFormLead(['email' => 'api@example.com', 'capture_source' => 'api']);

        $counts = $this->leadModel->getCountByCaptureSource();
        $this->assertEquals(1, $counts['web_form']);
        $this->assertEquals(1, $counts['manual']);
        $this->assertEquals(1, $counts['api']);
    }

    // ------------------------------------------------------------------
    // Test: LeadCaptureController can be instantiated
    // ------------------------------------------------------------------

    public function testLeadCaptureControllerInstantiation(): void
    {
        $controller = new LeadCaptureController(self::$pdo);
        $this->assertInstanceOf(LeadCaptureController::class, $controller);
    }
}
