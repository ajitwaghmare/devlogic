<?php

/**
 * Unit Tests for Lead Model (v2 Schema)
 *
 * Tests lead CRUD operations, search/filter/pagination,
 * dashboard statistics, activity logging, notes, soft delete/restore, and scoring.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

class LeadModelTest extends TestCase
{
    /** @var PDO */
    private static $pdo;

    /** @var Lead */
    private $leadModel;

    /** @var int Test user ID for assigned_to / created_by */
    private $testUserId;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = getTestConnection();
    }

    protected function setUp(): void
    {
        cleanTestDatabase(self::$pdo);
        $this->leadModel = new Lead(self::$pdo);

        // Create a test user for foreign key references
        $userModel = new User(self::$pdo);
        $this->testUserId = $userModel->create('testadmin', 'admin@test.com', 'password', 'admin');
    }

    // ------------------------------------------------------------------
    // Helper: Create a lead with default data
    // ------------------------------------------------------------------

    private function createSampleLead(array $overrides = []): int
    {
        $data = array_merge([
            'first_name'  => 'John',
            'last_name'   => 'Doe',
            'email'       => 'john@example.com',
            'phone'       => '555-1234',
            'company'     => 'Acme Inc',
            'source'      => 'Website',
            'status'      => 'New',
            'priority'    => 'Medium',
            'notes'       => 'Sample lead notes',
            'assigned_to' => $this->testUserId,
            'created_by'  => $this->testUserId,
        ], $overrides);

        return $this->leadModel->create($data);
    }

    // ==================================================================
    // Lookup Table Helpers
    // ==================================================================

    public function testGetSourcesReturnsArray(): void
    {
        $sources = $this->leadModel->getSources();
        $this->assertIsArray($sources);
        $this->assertGreaterThan(0, count($sources));
        $this->assertArrayHasKey('name', $sources[0]);
    }

    public function testGetStatusesReturnsArray(): void
    {
        $statuses = $this->leadModel->getStatuses();
        $this->assertIsArray($statuses);
        $this->assertGreaterThan(0, count($statuses));
        $this->assertArrayHasKey('name', $statuses[0]);
        $this->assertArrayHasKey('pipeline_order', $statuses[0]);
    }

    public function testGetDefaultStatusIdReturnsFirst(): void
    {
        $statusId = $this->leadModel->getDefaultStatusId();
        $this->assertIsInt($statusId);
        $this->assertGreaterThan(0, $statusId);
        // Should be "New" (pipeline_order=1)
        $name = $this->leadModel->getStatusName($statusId);
        $this->assertEquals('New', $name);
    }

    public function testGetSourceIdByName(): void
    {
        $id = $this->leadModel->getSourceIdByName('Website');
        $this->assertIsInt($id);
        $this->assertGreaterThan(0, $id);
    }

    public function testGetStatusIdByName(): void
    {
        $id = $this->leadModel->getStatusIdByName('Converted');
        $this->assertIsInt($id);
        $this->assertGreaterThan(0, $id);
    }

    public function testGetSourceIdByNameReturnsNullForInvalid(): void
    {
        $this->assertNull($this->leadModel->getSourceIdByName('NonExistentSource'));
    }

    public function testGetStatusIdByNameReturnsNullForInvalid(): void
    {
        $this->assertNull($this->leadModel->getStatusIdByName('NonExistentStatus'));
    }

    // ==================================================================
    // CRUD Operations
    // ==================================================================

    // ------------------------------------------------------------------
    // Create Tests
    // ------------------------------------------------------------------

    public function testCreateLeadReturnsId(): void
    {
        $id = $this->createSampleLead();

        $this->assertIsInt($id);
        $this->assertGreaterThan(0, $id);
    }

    public function testCreateLeadStoresAllFields(): void
    {
        $id = $this->createSampleLead([
            'first_name' => 'Jane',
            'last_name'  => 'Smith',
            'email'      => 'jane@test.com',
            'phone'      => '555-9876',
            'company'    => 'Tech Corp',
            'source'     => 'Referral',
            'status'     => 'Contacted',
            'priority'   => 'High',
            'notes'      => 'Important client',
        ]);

        $lead = $this->leadModel->findById($id);

        $this->assertEquals('Jane', $lead['first_name']);
        $this->assertEquals('Smith', $lead['last_name']);
        $this->assertEquals('jane@test.com', $lead['email']);
        $this->assertEquals('555-9876', $lead['phone']);
        $this->assertEquals('Tech Corp', $lead['company']);
        $this->assertEquals('Referral', $lead['source_name']);
        $this->assertEquals('Contacted', $lead['status_name']);
        $this->assertEquals('High', $lead['priority']);
        $this->assertEquals('Important client', $lead['notes']);
    }

    public function testCreateLeadWithMinimalData(): void
    {
        $id = $this->leadModel->create([
            'first_name' => 'Minimal',
            'email'      => 'minimal@test.com',
        ]);

        $this->assertIsInt($id);
        $lead = $this->leadModel->findById($id);
        $this->assertEquals('Minimal', $lead['first_name']);
        $this->assertEquals('New', $lead['status_name']);     // default
        $this->assertEquals('Medium', $lead['priority']);     // default
    }

    public function testCreateLeadWithNullOptionalFields(): void
    {
        $id = $this->leadModel->create([
            'first_name'  => 'No Phone',
            'email'       => 'nophone@test.com',
            'phone'       => null,
            'company'     => null,
            'notes'       => null,
            'assigned_to' => null,
            'created_by'  => null,
        ]);

        $lead = $this->leadModel->findById($id);
        $this->assertNull($lead['phone']);
        $this->assertNull($lead['company']);
        $this->assertNull($lead['assigned_to']);
    }

    // ------------------------------------------------------------------
    // Read Tests
    // ------------------------------------------------------------------

    public function testFindByIdReturnsLead(): void
    {
        $id = $this->createSampleLead();

        $lead = $this->leadModel->findById($id);

        $this->assertIsArray($lead);
        $this->assertEquals($id, $lead['id']);
        $this->assertEquals('John', $lead['first_name']);
        $this->assertArrayHasKey('assigned_username', $lead);
        $this->assertArrayHasKey('created_username', $lead);
        $this->assertArrayHasKey('source_name', $lead);
        $this->assertArrayHasKey('status_name', $lead);
        $this->assertArrayHasKey('status_color', $lead);
    }

    public function testFindByIdReturnsFalseForNonexistent(): void
    {
        $result = $this->leadModel->findById(99999);
        $this->assertFalse($result);
    }

    public function testGetAllLeadsReturnsAll(): void
    {
        $this->createSampleLead(['email' => 'lead1@test.com']);
        $this->createSampleLead(['email' => 'lead2@test.com']);
        $this->createSampleLead(['email' => 'lead3@test.com']);

        $leads = $this->leadModel->getAllLeads();

        $this->assertIsArray($leads);
        $this->assertCount(3, $leads);
    }

    public function testGetAllLeadsReturnsEmptyArray(): void
    {
        $leads = $this->leadModel->getAllLeads();
        $this->assertIsArray($leads);
        $this->assertCount(0, $leads);
    }

    // ------------------------------------------------------------------
    // Update Tests
    // ------------------------------------------------------------------

    public function testUpdateLeadChangesFields(): void
    {
        $id = $this->createSampleLead();

        $result = $this->leadModel->update($id, [
            'first_name' => 'Updated',
            'last_name'  => 'Name',
            'email'      => 'updated@test.com',
            'phone'      => '555-0000',
            'company'    => 'New Company',
            'source'     => 'Referral',
            'status'     => 'Qualified',
            'priority'   => 'High',
            'notes'      => 'Updated notes',
        ]);

        $this->assertTrue($result);

        $lead = $this->leadModel->findById($id);
        $this->assertEquals('Updated', $lead['first_name']);
        $this->assertEquals('Name', $lead['last_name']);
        $this->assertEquals('updated@test.com', $lead['email']);
        $this->assertEquals('Qualified', $lead['status_name']);
        $this->assertEquals('High', $lead['priority']);
    }

    public function testUpdateStatusOnly(): void
    {
        $id = $this->createSampleLead();

        $result = $this->leadModel->updateStatus($id, 'Converted');

        $this->assertTrue($result);
        $lead = $this->leadModel->findById($id);
        $this->assertEquals('Converted', $lead['status_name']);
    }

    public function testUpdateStatusById(): void
    {
        $id = $this->createSampleLead();
        $statusId = $this->leadModel->getStatusIdByName('Negotiation');

        $result = $this->leadModel->updateStatusById($id, $statusId);

        $this->assertTrue($result);
        $lead = $this->leadModel->findById($id);
        $this->assertEquals('Negotiation', $lead['status_name']);
    }

    public function testUpdateScore(): void
    {
        $id = $this->createSampleLead();

        $this->leadModel->updateScore($id, 75);

        $lead = $this->leadModel->findById($id);
        $this->assertEquals(75, $lead['score']);
    }

    public function testUpdateScoreClampsRange(): void
    {
        $id = $this->createSampleLead();

        $this->leadModel->updateScore($id, 150);
        $lead = $this->leadModel->findById($id);
        $this->assertEquals(100, $lead['score']);

        $this->leadModel->updateScore($id, -10);
        $lead = $this->leadModel->findById($id);
        $this->assertEquals(0, $lead['score']);
    }

    // ------------------------------------------------------------------
    // Soft Delete & Restore Tests
    // ------------------------------------------------------------------

    public function testDeleteLeadSoftDeletes(): void
    {
        $id = $this->createSampleLead();

        $result = $this->leadModel->delete($id);

        $this->assertTrue($result);
        // Should not appear in normal findById
        $this->assertFalse($this->leadModel->findById($id));
    }

    public function testRestoreSoftDeletedLead(): void
    {
        $id = $this->createSampleLead();

        $this->leadModel->delete($id);
        $this->assertFalse($this->leadModel->findById($id));

        $this->leadModel->restore($id);
        $lead = $this->leadModel->findById($id);
        $this->assertIsArray($lead);
        $this->assertEquals($id, $lead['id']);
    }

    public function testHardDeletePermanentlyRemoves(): void
    {
        $id = $this->createSampleLead();

        $this->leadModel->hardDelete($id);

        // Cannot restore
        $this->leadModel->restore($id);
        $this->assertFalse($this->leadModel->findById($id));
    }

    public function testDeleteMultipleLeads(): void
    {
        $id1 = $this->createSampleLead(['email' => 'del1@test.com']);
        $id2 = $this->createSampleLead(['email' => 'del2@test.com']);
        $id3 = $this->createSampleLead(['email' => 'del3@test.com']);

        $count = $this->leadModel->deleteMultiple([$id1, $id3]);

        $this->assertEquals(2, $count);
        $this->assertFalse($this->leadModel->findById($id1));
        $this->assertIsArray($this->leadModel->findById($id2)); // $id2 still exists
        $this->assertFalse($this->leadModel->findById($id3));
    }

    public function testDeleteMultipleWithEmptyArrayReturnsZero(): void
    {
        $count = $this->leadModel->deleteMultiple([]);
        $this->assertEquals(0, $count);
    }

    // ------------------------------------------------------------------
    // Bulk Status Update Tests
    // ------------------------------------------------------------------

    public function testUpdateMultipleStatusChangesAllSelected(): void
    {
        $id1 = $this->createSampleLead(['email' => 'bulk1@test.com', 'status' => 'New']);
        $id2 = $this->createSampleLead(['email' => 'bulk2@test.com', 'status' => 'New']);
        $id3 = $this->createSampleLead(['email' => 'bulk3@test.com', 'status' => 'Contacted']);

        $count = $this->leadModel->updateMultipleStatus([$id1, $id2], 'Qualified');

        $this->assertEquals(2, $count);
        $this->assertEquals('Qualified', $this->leadModel->findById($id1)['status_name']);
        $this->assertEquals('Qualified', $this->leadModel->findById($id2)['status_name']);
        $this->assertEquals('Contacted', $this->leadModel->findById($id3)['status_name']); // unchanged
    }

    public function testUpdateMultipleStatusWithEmptyArrayReturnsZero(): void
    {
        $count = $this->leadModel->updateMultipleStatus([], 'Converted');
        $this->assertEquals(0, $count);
    }

    // ==================================================================
    // Notes
    // ==================================================================

    public function testAddNoteReturnsId(): void
    {
        $leadId = $this->createSampleLead();

        $noteId = $this->leadModel->addNote($leadId, $this->testUserId, 'A test note');

        $this->assertIsInt($noteId);
        $this->assertGreaterThan(0, $noteId);
    }

    public function testGetNotesReturnsAllForLead(): void
    {
        $leadId = $this->createSampleLead();

        $this->leadModel->addNote($leadId, $this->testUserId, 'Note 1');
        $this->leadModel->addNote($leadId, $this->testUserId, 'Note 2');

        $notes = $this->leadModel->getNotes($leadId);
        $this->assertCount(2, $notes);
    }

    public function testDeleteNoteRemovesIt(): void
    {
        $leadId = $this->createSampleLead();
        $noteId = $this->leadModel->addNote($leadId, $this->testUserId, 'To delete');

        $this->leadModel->deleteNote($noteId);

        $notes = $this->leadModel->getNotes($leadId);
        $this->assertCount(0, $notes);
    }

    public function testToggleNotePin(): void
    {
        $leadId = $this->createSampleLead();
        $noteId = $this->leadModel->addNote($leadId, $this->testUserId, 'Pin me');

        $this->leadModel->toggleNotePin($noteId);

        // Read directly to check pin status
        $stmt = self::$pdo->prepare("SELECT is_pinned FROM lead_notes WHERE id = ?");
        $stmt->execute([$noteId]);
        $this->assertEquals(1, $stmt->fetchColumn());
    }

    // ==================================================================
    // Search, Filter & Pagination
    // ==================================================================

    public function testGetFilteredReturnsCorrectStructure(): void
    {
        $this->createSampleLead();

        $result = $this->leadModel->getFiltered();

        $this->assertArrayHasKey('leads', $result);
        $this->assertArrayHasKey('total', $result);
        $this->assertArrayHasKey('pages', $result);
        $this->assertArrayHasKey('page', $result);
        $this->assertArrayHasKey('per_page', $result);
    }

    public function testGetFilteredDefaultPagination(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->createSampleLead(['email' => "lead{$i}@test.com"]);
        }

        $result = $this->leadModel->getFiltered();

        $this->assertEquals(15, $result['total']);
        $this->assertEquals(10, $result['per_page']);
        $this->assertEquals(2, $result['pages']);
        $this->assertEquals(1, $result['page']);
        $this->assertCount(10, $result['leads']);
    }

    public function testGetFilteredSecondPage(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->createSampleLead(['email' => "page{$i}@test.com"]);
        }

        $result = $this->leadModel->getFiltered(['page' => 2]);

        $this->assertEquals(2, $result['page']);
        $this->assertCount(5, $result['leads']);
    }

    public function testGetFilteredSearchByFirstName(): void
    {
        $this->createSampleLead(['first_name' => 'Alice', 'last_name' => 'Johnson', 'email' => 'alice@test.com']);
        $this->createSampleLead(['first_name' => 'Bob', 'last_name' => 'Smith', 'email' => 'bob@test.com']);
        $this->createSampleLead(['first_name' => 'Alice', 'last_name' => 'Williams', 'email' => 'alice2@test.com']);

        $result = $this->leadModel->getFiltered(['search' => 'Alice']);

        $this->assertEquals(2, $result['total']);
    }

    public function testGetFilteredSearchByEmail(): void
    {
        $this->createSampleLead(['first_name' => 'Test', 'email' => 'alice@acme.com']);
        $this->createSampleLead(['first_name' => 'Test', 'email' => 'bob@other.com']);

        $result = $this->leadModel->getFiltered(['search' => 'acme.com']);

        $this->assertEquals(1, $result['total']);
    }

    public function testGetFilteredByStatus(): void
    {
        $this->createSampleLead(['email' => 's1@test.com', 'status' => 'New']);
        $this->createSampleLead(['email' => 's2@test.com', 'status' => 'New']);
        $this->createSampleLead(['email' => 's3@test.com', 'status' => 'Converted']);

        $result = $this->leadModel->getFiltered(['status' => 'New']);

        $this->assertEquals(2, $result['total']);
    }

    public function testGetFilteredBySource(): void
    {
        $this->createSampleLead(['email' => 'src1@test.com', 'source' => 'Website']);
        $this->createSampleLead(['email' => 'src2@test.com', 'source' => 'Referral']);

        $result = $this->leadModel->getFiltered(['source' => 'Referral']);

        $this->assertEquals(1, $result['total']);
    }

    public function testGetFilteredByPriority(): void
    {
        $this->createSampleLead(['email' => 'p1@test.com', 'priority' => 'Low']);
        $this->createSampleLead(['email' => 'p2@test.com', 'priority' => 'High']);
        $this->createSampleLead(['email' => 'p3@test.com', 'priority' => 'High']);

        $result = $this->leadModel->getFiltered(['priority' => 'High']);

        $this->assertEquals(2, $result['total']);
    }

    public function testGetFilteredCombinedFilters(): void
    {
        $this->createSampleLead(['first_name' => 'Match', 'email' => 'match@test.com', 'status' => 'New', 'priority' => 'High']);
        $this->createSampleLead(['first_name' => 'NoMatch', 'email' => 'no1@test.com', 'status' => 'Converted', 'priority' => 'High']);
        $this->createSampleLead(['first_name' => 'NoMatch2', 'email' => 'no2@test.com', 'status' => 'New', 'priority' => 'Low']);

        $result = $this->leadModel->getFiltered([
            'status'   => 'New',
            'priority' => 'High',
        ]);

        $this->assertEquals(1, $result['total']);
    }

    public function testGetFilteredInvalidPerPageUsesDefault(): void
    {
        $this->createSampleLead();

        $result = $this->leadModel->getFiltered(['per_page' => 99]);

        $this->assertEquals(Lead::DEFAULT_PER_PAGE, $result['per_page']);
    }

    // ==================================================================
    // Dashboard Statistics
    // ==================================================================

    public function testGetTotalCountReturnsCorrectNumber(): void
    {
        $this->assertEquals(0, $this->leadModel->getTotalCount());

        $this->createSampleLead(['email' => 'tc1@test.com']);
        $this->createSampleLead(['email' => 'tc2@test.com']);

        $this->assertEquals(2, $this->leadModel->getTotalCount());
    }

    public function testGetCountByStatusReturnsGroupedCounts(): void
    {
        $this->createSampleLead(['email' => 'cs1@test.com', 'status' => 'New']);
        $this->createSampleLead(['email' => 'cs2@test.com', 'status' => 'New']);
        $this->createSampleLead(['email' => 'cs3@test.com', 'status' => 'Converted']);

        $counts = $this->leadModel->getCountByStatus();

        $this->assertEquals(2, $counts['New']);
        $this->assertEquals(1, $counts['Converted']);
    }

    public function testGetCountByStatusReturnsEmptyForNoLeads(): void
    {
        $counts = $this->leadModel->getCountByStatus();
        $this->assertIsArray($counts);
        $this->assertEmpty($counts);
    }

    public function testGetCountBySourceReturnsGroupedCounts(): void
    {
        $this->createSampleLead(['email' => 'so1@test.com', 'source' => 'Website']);
        $this->createSampleLead(['email' => 'so2@test.com', 'source' => 'Referral']);
        $this->createSampleLead(['email' => 'so3@test.com', 'source' => 'Website']);

        $counts = $this->leadModel->getCountBySource();

        $this->assertEquals(2, $counts['Website']);
        $this->assertEquals(1, $counts['Referral']);
    }

    public function testGetConversionRateWithNoLeads(): void
    {
        $rate = $this->leadModel->getConversionRate();
        $this->assertEquals(0.0, $rate);
    }

    public function testGetConversionRateCalculation(): void
    {
        // 2 Converted out of 10 = 20.0%
        for ($i = 0; $i < 8; $i++) {
            $this->createSampleLead(['email' => "regular{$i}@test.com", 'status' => 'New']);
        }
        $this->createSampleLead(['email' => 'conv1@test.com', 'status' => 'Converted']);
        $this->createSampleLead(['email' => 'conv2@test.com', 'status' => 'Converted']);

        $rate = $this->leadModel->getConversionRate();
        $this->assertEquals(20.0, $rate);
    }

    public function testGetRecentLeadsReturnsLimitedResults(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->createSampleLead(['email' => "recent{$i}@test.com"]);
        }

        $leads = $this->leadModel->getRecentLeads(5);
        $this->assertCount(5, $leads);
    }

    // ==================================================================
    // Activity Logging
    // ==================================================================

    public function testLogActivityCreatesRecord(): void
    {
        $leadId = $this->createSampleLead();

        $result = $this->leadModel->logActivity(
            $leadId,
            $this->testUserId,
            'lead_created',
            'Lead Created',
            'Test activity log'
        );

        $this->assertTrue($result);
    }

    public function testLogActivityWithNullUserId(): void
    {
        $leadId = $this->createSampleLead();

        $result = $this->leadModel->logActivity($leadId, null, 'system', 'System Action', 'Auto-generated');

        $this->assertTrue($result);
    }

    public function testGetActivitiesReturnsAllForLead(): void
    {
        $leadId = $this->createSampleLead();

        $this->leadModel->logActivity($leadId, $this->testUserId, 'lead_created', 'Created', 'Initial creation');
        $this->leadModel->logActivity($leadId, $this->testUserId, 'lead_updated', 'Updated', 'Changed status');
        $this->leadModel->logActivity($leadId, $this->testUserId, 'lead_viewed', 'Viewed', 'Viewed details');

        $activities = $this->leadModel->getActivities($leadId);

        $this->assertCount(3, $activities);
    }

    public function testGetActivitiesReturnsEmptyForNoActivities(): void
    {
        $leadId = $this->createSampleLead();

        $activities = $this->leadModel->getActivities($leadId);
        $this->assertIsArray($activities);
        $this->assertCount(0, $activities);
    }

    public function testGetActivitiesIncludesUsername(): void
    {
        $leadId = $this->createSampleLead();

        $this->leadModel->logActivity($leadId, $this->testUserId, 'test_action', 'Test Action', 'Details');

        $activities = $this->leadModel->getActivities($leadId);

        $this->assertArrayHasKey('username', $activities[0]);
        $this->assertEquals('testadmin', $activities[0]['username']);
    }

    // ==================================================================
    // Constants & Config
    // ==================================================================

    public function testPrioritiesConstantContainsExpectedValues(): void
    {
        $expected = ['Low', 'Medium', 'High', 'Urgent'];
        $this->assertEquals($expected, Lead::PRIORITIES);
    }

    public function testDefaultPerPageIs10(): void
    {
        $this->assertEquals(10, Lead::DEFAULT_PER_PAGE);
    }
}
