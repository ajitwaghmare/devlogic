<?php

/**
 * Unit Tests for LeadController Validation & Helper Logic (v2 Schema)
 *
 * Since LeadController methods use output buffering, redirects,
 * and session state, these tests verify the controller's internal
 * logic (validation, sanitization, change detection) via reflection.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

// Load the controller (requires AuthController which is already loaded via bootstrap)
require_once __DIR__ . '/../../controllers/LeadController.php';

class LeadControllerTest extends TestCase
{
    /** @var PDO */
    private static $pdo;

    /** @var LeadController */
    private $controller;

    /** @var Lead */
    private $leadModel;

    /** @var int */
    private $testUserId;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = getTestConnection();
    }

    protected function setUp(): void
    {
        cleanTestDatabase(self::$pdo);
        $this->controller = new LeadController(self::$pdo);
        $this->leadModel = new Lead(self::$pdo);

        $userModel = new User(self::$pdo);
        $this->testUserId = $userModel->create('testadmin', 'admin@test.com', 'password', 'admin');
    }

    /**
     * Helper: Access a private method via reflection.
     */
    private function invokePrivate($object, string $method, array $args = [])
    {
        $ref = new ReflectionMethod(get_class($object), $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs($object, $args);
    }

    // ------------------------------------------------------------------
    // Input Sanitization Tests
    // ------------------------------------------------------------------

    public function testSanitizeLeadInputTrimsWhitespace(): void
    {
        $input = [
            'first_name' => '  John  ',
            'last_name'  => '  Doe  ',
            'email'      => '  john@test.com  ',
            'phone'      => '  555-1234  ',
            'company'    => '  Acme Inc  ',
            'notes'      => '  Some notes  ',
            'priority'   => 'Medium',
        ];

        $result = $this->invokePrivate($this->controller, 'sanitizeLeadInput', [$input]);

        $this->assertEquals('John', $result['first_name']);
        $this->assertEquals('Doe', $result['last_name']);
        $this->assertEquals('john@test.com', $result['email']);
        $this->assertEquals('555-1234', $result['phone']);
        $this->assertEquals('Acme Inc', $result['company']);
        $this->assertEquals('Some notes', $result['notes']);
    }

    public function testSanitizeLeadInputHandlesMissingFields(): void
    {
        $result = $this->invokePrivate($this->controller, 'sanitizeLeadInput', [[]]);

        $this->assertEquals('', $result['first_name']);
        $this->assertEquals('', $result['last_name']);
        $this->assertEquals('', $result['email']);
        $this->assertEquals('', $result['phone']);
        $this->assertEquals('', $result['company']);
        $this->assertEquals('Medium', $result['priority']);
        $this->assertNull($result['assigned_to']);
    }

    public function testSanitizeLeadInputPreservesValidValues(): void
    {
        $sourceId = $this->leadModel->getSourceIdByName('Referral');
        $statusId = $this->leadModel->getStatusIdByName('Qualified');

        $input = [
            'first_name'  => 'Alice',
            'email'       => 'alice@test.com',
            'source_id'   => (string) $sourceId,
            'status_id'   => (string) $statusId,
            'priority'    => 'High',
            'assigned_to' => '5',
        ];

        $result = $this->invokePrivate($this->controller, 'sanitizeLeadInput', [$input]);

        $this->assertEquals($sourceId, $result['source_id']);
        $this->assertEquals($statusId, $result['status_id']);
        $this->assertEquals('High', $result['priority']);
        $this->assertEquals('5', $result['assigned_to']);
    }

    // ------------------------------------------------------------------
    // Input Validation Tests
    // ------------------------------------------------------------------

    public function testValidateLeadInputWithValidData(): void
    {
        $data = [
            'first_name' => 'John',
            'email'      => 'john@example.com',
            'priority'   => 'Medium',
        ];

        $errors = $this->invokePrivate($this->controller, 'validateLeadInput', [$data]);

        $this->assertEmpty($errors);
    }

    public function testValidateLeadInputEmptyFirstNameReturnsError(): void
    {
        $data = [
            'first_name' => '',
            'email'      => 'john@example.com',
        ];

        $errors = $this->invokePrivate($this->controller, 'validateLeadInput', [$data]);

        $this->assertNotEmpty($errors);
        $this->assertContains('First name is required.', $errors);
    }

    public function testValidateLeadInputInvalidEmailReturnsError(): void
    {
        $data = [
            'first_name' => 'John',
            'email'      => 'not-an-email',
        ];

        $errors = $this->invokePrivate($this->controller, 'validateLeadInput', [$data]);

        $this->assertContains('A valid email is required.', $errors);
    }

    public function testValidateLeadInputInvalidSourceIdReturnsError(): void
    {
        $data = [
            'first_name' => 'John',
            'email'      => 'john@test.com',
            'source_id'  => 99999,
        ];

        $errors = $this->invokePrivate($this->controller, 'validateLeadInput', [$data]);

        $this->assertContains('Invalid source.', $errors);
    }

    public function testValidateLeadInputInvalidStatusIdReturnsError(): void
    {
        $data = [
            'first_name' => 'John',
            'email'      => 'john@test.com',
            'status_id'  => 99999,
        ];

        $errors = $this->invokePrivate($this->controller, 'validateLeadInput', [$data]);

        $this->assertContains('Invalid status.', $errors);
    }

    public function testValidateLeadInputInvalidPriorityReturnsError(): void
    {
        $data = [
            'first_name' => 'John',
            'email'      => 'john@test.com',
            'priority'   => 'SuperHigh',
        ];

        $errors = $this->invokePrivate($this->controller, 'validateLeadInput', [$data]);

        $this->assertContains('Invalid priority.', $errors);
    }

    public function testValidateLeadInputAllValidPriorities(): void
    {
        foreach (Lead::PRIORITIES as $priority) {
            $data = [
                'first_name' => 'Test',
                'email'      => 'test@test.com',
                'priority'   => $priority,
            ];
            $errors = $this->invokePrivate($this->controller, 'validateLeadInput', [$data]);
            $this->assertNotContains('Invalid priority.', $errors, "Priority '$priority' should be valid");
        }
    }

    // ------------------------------------------------------------------
    // Change Detection Tests
    // ------------------------------------------------------------------

    public function testDetectChangesFindsModifiedFields(): void
    {
        $existing = [
            'first_name'      => 'Old',
            'last_name'       => 'Name',
            'email'           => 'old@test.com',
            'phone'           => '111-1111',
            'company'         => 'Old Corp',
            'job_title'       => null,
            'website'         => null,
            'source_id'       => '1',
            'status_id'       => '1',
            'priority'        => 'Low',
            'estimated_value' => null,
            'notes'           => 'Old notes',
            'assigned_to'     => '1',
        ];

        $newData = [
            'first_name'      => 'New',
            'last_name'       => 'Name',       // unchanged
            'email'           => 'new@test.com',
            'phone'           => '111-1111',    // unchanged
            'company'         => 'Old Corp',    // unchanged
            'job_title'       => 'CEO',
            'website'         => 'https://example.com',
            'source_id'       => '2',
            'status_id'       => '3',
            'priority'        => 'High',
            'estimated_value' => '5000',
            'notes'           => 'New notes',
            'assigned_to'     => '2',
        ];

        $changes = $this->invokePrivate($this->controller, 'detectChanges', [$existing, $newData]);

        // first_name, email, job_title, website, source_id, status_id, priority, estimated_value, notes, assigned_to = 10 changes
        $this->assertCount(10, $changes);
        $this->assertContains("first_name: 'Old' → 'New'", $changes);
    }

    public function testDetectChangesReturnsEmptyWhenNoChanges(): void
    {
        $data = [
            'first_name'      => 'Same',
            'last_name'       => 'Person',
            'email'           => 'same@test.com',
            'phone'           => '555-0000',
            'company'         => 'Same Corp',
            'job_title'       => 'Dev',
            'website'         => null,
            'source_id'       => '1',
            'status_id'       => '1',
            'priority'        => 'Medium',
            'estimated_value' => null,
            'notes'           => 'Same notes',
            'assigned_to'     => '1',
        ];

        $changes = $this->invokePrivate($this->controller, 'detectChanges', [$data, $data]);

        $this->assertEmpty($changes);
    }

    // ------------------------------------------------------------------
    // Flash Message Tests
    // ------------------------------------------------------------------

    public function testFlashSetsSessionMessage(): void
    {
        $this->invokePrivate($this->controller, 'flash', ['Test message']);

        $this->assertEquals('Test message', $_SESSION['flash_message']);
        $this->assertEquals('success', $_SESSION['flash_type']);
    }

    public function testFlashSetsErrorType(): void
    {
        $this->invokePrivate($this->controller, 'flash', ['Error occurred', 'error']);

        $this->assertEquals('Error occurred', $_SESSION['flash_message']);
        $this->assertEquals('error', $_SESSION['flash_type']);
    }

    // ------------------------------------------------------------------
    // Integration: Controller + Model CRUD Flow
    // ------------------------------------------------------------------

    public function testControllerCreateAndRetrieveLead(): void
    {
        $data = [
            'first_name'  => 'Controller',
            'last_name'   => 'Test',
            'email'       => 'ctrl@test.com',
            'phone'       => '555-0001',
            'company'     => 'Ctrl Corp',
            'source'      => 'Website',
            'status'      => 'New',
            'priority'    => 'Medium',
            'notes'       => 'Test note',
            'assigned_to' => $this->testUserId,
            'created_by'  => $this->testUserId,
        ];

        $leadId = $this->leadModel->create($data);
        $this->assertIsInt($leadId);

        $lead = $this->leadModel->findById($leadId);
        $this->assertEquals('Controller', $lead['first_name']);
        $this->assertEquals('Test', $lead['last_name']);
        $this->assertEquals('testadmin', $lead['assigned_username']);
    }

    public function testControllerUpdateLeadFlow(): void
    {
        $leadId = $this->leadModel->create([
            'first_name' => 'Before',
            'last_name'  => 'Update',
            'email'      => 'before@test.com',
            'created_by' => $this->testUserId,
        ]);

        $existing = $this->leadModel->findById($leadId);
        $newData = [
            'first_name'      => 'After',
            'last_name'       => 'Update',
            'email'           => 'after@test.com',
            'phone'           => '555-9999',
            'company'         => 'Updated Corp',
            'job_title'       => null,
            'website'         => null,
            'source'          => 'Referral',
            'status'          => 'Qualified',
            'priority'        => 'High',
            'estimated_value' => null,
            'notes'           => 'Updated',
            'assigned_to'     => null,
        ];

        $this->leadModel->update($leadId, $newData);

        $changes = $this->invokePrivate($this->controller, 'detectChanges', [$existing, $newData]);
        $this->assertNotEmpty($changes);

        $this->leadModel->logActivity($leadId, $this->testUserId, 'lead_updated', 'Updated', implode(', ', $changes));

        $activities = $this->leadModel->getActivities($leadId);
        $this->assertCount(1, $activities);
    }

    public function testControllerDeleteLeadFlow(): void
    {
        $leadId = $this->leadModel->create([
            'first_name' => 'To',
            'last_name'  => 'Delete',
            'email'      => 'delete@test.com',
            'created_by' => $this->testUserId,
        ]);

        $lead = $this->leadModel->findById($leadId);
        $this->assertIsArray($lead);

        $this->leadModel->delete($leadId);
        $this->assertFalse($this->leadModel->findById($leadId));
    }

    public function testControllerBulkDeleteFlow(): void
    {
        $ids = [];
        for ($i = 0; $i < 5; $i++) {
            $ids[] = $this->leadModel->create([
                'first_name' => "Bulk",
                'last_name'  => "$i",
                'email'      => "bulk{$i}@test.com",
                'created_by' => $this->testUserId,
            ]);
        }

        $toDelete = [$ids[0], $ids[2], $ids[4]];
        $count = $this->leadModel->deleteMultiple($toDelete);

        $this->assertEquals(3, $count);
        $this->assertEquals(2, $this->leadModel->getTotalCount());
    }

    public function testControllerBulkStatusUpdateFlow(): void
    {
        $ids = [];
        for ($i = 0; $i < 4; $i++) {
            $ids[] = $this->leadModel->create([
                'first_name' => "Status",
                'last_name'  => "$i",
                'email'      => "status{$i}@test.com",
                'status'     => 'New',
                'created_by' => $this->testUserId,
            ]);
        }

        $toUpdate = [$ids[1], $ids[3]];
        $count = $this->leadModel->updateMultipleStatus($toUpdate, 'Converted');

        $this->assertEquals(2, $count);
        $this->assertEquals('Converted', $this->leadModel->findById($ids[1])['status_name']);
        $this->assertEquals('Converted', $this->leadModel->findById($ids[3])['status_name']);
        $this->assertEquals('New', $this->leadModel->findById($ids[0])['status_name']); // unchanged
    }
}
