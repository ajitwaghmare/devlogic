<?php

/**
 * Unit Tests for Lead Assignment Model (v5)
 *
 * Tests all five assignment strategies, rule matching, capacity management,
 * territory matching, history recording, notifications, and CRUD operations.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

class LeadAssignmentTest extends TestCase
{
    /** @var PDO */
    private static $pdo;

    /** @var LeadAssignment */
    private $model;

    /** @var Lead */
    private $leadModel;

    /** @var User */
    private $userModel;

    /** @var int Admin user ID for created_by / assigned_by */
    private $adminId;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = getTestConnection();
    }

    protected function setUp(): void
    {
        cleanTestDatabase(self::$pdo);
        $this->model     = new LeadAssignment(self::$pdo);
        $this->leadModel = new Lead(self::$pdo);
        $this->userModel = new User(self::$pdo);

        // Create an admin user
        $this->adminId = $this->userModel->create('admin', 'admin@test.com', 'password', 'admin');
    }

    // ==================================================================
    // Helper Methods
    // ==================================================================

    /**
     * Create a sales agent user and initialise their capacity row.
     */
    private function createAgent(string $username, array $capacityOverrides = []): int
    {
        $id = $this->userModel->create($username, "{$username}@test.com", 'password', 'sales_executive');

        $defaults = [
            'max_active_leads'     => 50,
            'current_active_leads' => 0,
            'max_daily_assignments' => 20,
            'today_assignments'    => 0,
            'is_available'         => 1,
        ];
        $cfg = array_merge($defaults, $capacityOverrides);

        $stmt = self::$pdo->prepare(
            "INSERT INTO agent_capacity (user_id, max_active_leads, current_active_leads, max_daily_assignments, today_assignments, is_available)
             VALUES (:uid, :max_active, :cur_active, :max_daily, :today, :avail)
             ON DUPLICATE KEY UPDATE max_active_leads = :max_active2, current_active_leads = :cur_active2,
               max_daily_assignments = :max_daily2, today_assignments = :today2, is_available = :avail2"
        );
        $stmt->execute([
            ':uid'         => $id,
            ':max_active'  => $cfg['max_active_leads'],
            ':cur_active'  => $cfg['current_active_leads'],
            ':max_daily'   => $cfg['max_daily_assignments'],
            ':today'       => $cfg['today_assignments'],
            ':avail'       => $cfg['is_available'],
            ':max_active2' => $cfg['max_active_leads'],
            ':cur_active2' => $cfg['current_active_leads'],
            ':max_daily2'  => $cfg['max_daily_assignments'],
            ':today2'      => $cfg['today_assignments'],
            ':avail2'      => $cfg['is_available'],
        ]);

        return $id;
    }

    /**
     * Create a lead with defaults, no assigned_to by default.
     */
    private function createLead(array $overrides = []): int
    {
        $data = array_merge([
            'first_name'  => 'Test',
            'last_name'   => 'Lead',
            'email'       => 'lead' . uniqid() . '@example.com',
            'phone'       => '555-0000',
            'company'     => 'Test Corp',
            'source'      => 'Website',
            'status'      => 'New',
            'priority'    => 'Medium',
            'notes'       => '',
            'assigned_to' => null,
            'created_by'  => $this->adminId,
        ], $overrides);

        return $this->leadModel->create($data);
    }

    /**
     * Create a round-robin assignment rule.
     */
    private function createRoundRobinRule(array $agentIds = [], bool $default = true, int $priority = 0, array $conditions = []): int
    {
        $config = ['skip_inactive' => true, 'skip_at_capacity' => true];
        if (!empty($agentIds)) {
            $config['agent_ids'] = $agentIds;
        }

        return $this->model->createRule([
            'name'       => 'RR Rule ' . uniqid(),
            'strategy'   => 'round_robin',
            'is_active'  => 1,
            'is_default' => $default ? 1 : 0,
            'priority'   => $priority,
            'conditions' => !empty($conditions) ? json_encode($conditions) : null,
            'config'     => json_encode($config),
            'created_by' => $this->adminId,
        ]);
    }

    /**
     * Create a load-based assignment rule.
     */
    private function createLoadBasedRule(array $agentIds = [], int $priority = 10, array $conditions = []): int
    {
        $config = [];
        if (!empty($agentIds)) {
            $config['agent_ids'] = $agentIds;
        }

        return $this->model->createRule([
            'name'       => 'LB Rule ' . uniqid(),
            'strategy'   => 'load_based',
            'is_active'  => 1,
            'is_default' => 0,
            'priority'   => $priority,
            'conditions' => !empty($conditions) ? json_encode($conditions) : null,
            'config'     => json_encode($config),
            'created_by' => $this->adminId,
        ]);
    }

    // ==================================================================
    // Manual Assignment Tests
    // ==================================================================

    public function testManualAssignment(): void
    {
        $agentId = $this->createAgent('agent1');
        $leadId  = $this->createLead();

        $result = $this->model->manualAssign($leadId, $agentId, $this->adminId, 'Test manual');
        $this->assertTrue($result);

        // Verify leads.assigned_to is updated
        $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
        $stmt->execute([':id' => $leadId]);
        $this->assertEquals($agentId, (int) $stmt->fetchColumn());

        // Verify assignment_history created
        $history = $this->model->getHistoryForLead($leadId);
        $this->assertCount(1, $history);
        $this->assertEquals('manual', $history[0]['assignment_type']);
        $this->assertEquals($agentId, (int) $history[0]['assigned_to']);
    }

    public function testManualAssignmentUpdatesCapacity(): void
    {
        $agentId = $this->createAgent('agent1');
        $leadId  = $this->createLead();

        $this->model->manualAssign($leadId, $agentId, $this->adminId);

        $cap = $this->model->getAgentCapacity($agentId);
        $this->assertNotNull($cap);
        $this->assertGreaterThanOrEqual(1, (int) $cap['current_active_leads']);
    }

    // ==================================================================
    // Bulk Assignment Tests
    // ==================================================================

    public function testBulkAssignment(): void
    {
        $agentId = $this->createAgent('agent1');
        $leadIds = [];
        for ($i = 0; $i < 5; $i++) {
            $leadIds[] = $this->createLead();
        }

        $result = $this->model->bulkAssign($leadIds, $agentId, $this->adminId, 'Bulk test');
        $this->assertEquals(5, $result['success']);
        $this->assertEquals(0, $result['failed']);

        // Verify all leads assigned
        foreach ($leadIds as $lid) {
            $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
            $stmt->execute([':id' => $lid]);
            $this->assertEquals($agentId, (int) $stmt->fetchColumn());
        }

        // Verify 5 history records (one per lead via manualAssign)
        $stmt = self::$pdo->prepare("SELECT COUNT(*) FROM assignment_history WHERE assigned_to = :uid");
        $stmt->execute([':uid' => $agentId]);
        $this->assertEquals(5, (int) $stmt->fetchColumn());
    }

    // ==================================================================
    // Reassign All Tests
    // ==================================================================

    public function testReassignAll(): void
    {
        $agentA = $this->createAgent('agentA');
        $agentB = $this->createAgent('agentB');

        // Create 3 leads assigned to Agent A
        for ($i = 0; $i < 3; $i++) {
            $lid = $this->createLead();
            $this->model->manualAssign($lid, $agentA, $this->adminId);
        }

        // Reassign all from A to B
        $count = $this->model->reassignAll($agentA, $agentB, $this->adminId, 'Agent leave');
        $this->assertEquals(3, $count);

        // Verify no leads remain with Agent A
        $stmt = self::$pdo->prepare("SELECT COUNT(*) FROM leads WHERE assigned_to = :uid AND deleted_at IS NULL");
        $stmt->execute([':uid' => $agentA]);
        $this->assertEquals(0, (int) $stmt->fetchColumn());

        // Verify 3 leads now with Agent B
        $stmt->execute([':uid' => $agentB]);
        $this->assertEquals(3, (int) $stmt->fetchColumn());
    }

    // ==================================================================
    // Round-Robin Tests
    // ==================================================================

    public function testRoundRobinBasic(): void
    {
        $agents = [];
        for ($i = 1; $i <= 3; $i++) {
            $agents[] = $this->createAgent("rr_agent{$i}");
        }
        $ruleId = $this->createRoundRobinRule($agents);

        $assigned = [];
        for ($i = 0; $i < 3; $i++) {
            $leadId = $this->createLead();
            $leadData = ['source_id' => 1, 'priority' => 'Medium'];
            $result = $this->model->autoAssign($leadId, $leadData);
            $this->assertNotNull($result, "Lead {$i} should be assigned");
            $assigned[] = $result;
        }

        // Each agent should get exactly 1 lead
        foreach ($agents as $agentId) {
            $this->assertEquals(1, count(array_filter($assigned, function ($a) use ($agentId) { return $a === $agentId; })),
                "Agent {$agentId} should have exactly 1 assignment");
        }
    }

    public function testRoundRobinWrapsAround(): void
    {
        $agents = [];
        for ($i = 1; $i <= 3; $i++) {
            $agents[] = $this->createAgent("rr_wrap_agent{$i}");
        }
        $this->createRoundRobinRule($agents);

        $assigned = [];
        for ($i = 0; $i < 6; $i++) {
            $leadId = $this->createLead();
            $result = $this->model->autoAssign($leadId, ['source_id' => 1, 'priority' => 'Medium']);
            $this->assertNotNull($result);
            $assigned[] = $result;
        }

        // Each agent should get exactly 2 leads
        foreach ($agents as $agentId) {
            $this->assertEquals(2, count(array_filter($assigned, function ($a) use ($agentId) { return $a === $agentId; })),
                "Agent {$agentId} should have exactly 2 assignments after wrap-around");
        }
    }

    public function testRoundRobinSkipsInactiveAgent(): void
    {
        $agentA = $this->createAgent('rr_active_a');
        $agentB = $this->createAgent('rr_inactive_b');
        $agentC = $this->createAgent('rr_active_c');

        // Deactivate Agent B
        self::$pdo->prepare("UPDATE users SET is_active = 0 WHERE id = :id")->execute([':id' => $agentB]);

        $this->createRoundRobinRule([$agentA, $agentB, $agentC]);

        $assigned = [];
        for ($i = 0; $i < 4; $i++) {
            $leadId = $this->createLead();
            $result = $this->model->autoAssign($leadId, ['source_id' => 1, 'priority' => 'Medium']);
            $this->assertNotNull($result);
            $assigned[] = $result;
        }

        // Agent B should have 0 assignments
        $this->assertEquals(0, count(array_filter($assigned, function ($a) use ($agentB) { return $a === $agentB; })),
            "Inactive agent B should not receive any assignments");
        // A and C should share
        $this->assertEquals(2, count(array_filter($assigned, function ($a) use ($agentA) { return $a === $agentA; })));
        $this->assertEquals(2, count(array_filter($assigned, function ($a) use ($agentC) { return $a === $agentC; })));
    }

    public function testRoundRobinSkipsAtCapacity(): void
    {
        $agentA = $this->createAgent('rr_cap_a', ['max_active_leads' => 1, 'current_active_leads' => 1]);
        $agentB = $this->createAgent('rr_cap_b');

        $this->createRoundRobinRule([$agentA, $agentB]);

        $leadId = $this->createLead();
        $result = $this->model->autoAssign($leadId, ['source_id' => 1, 'priority' => 'Medium']);
        $this->assertNotNull($result);
        $this->assertEquals($agentB, $result, 'Agent A at capacity should be skipped');
    }

    public function testRoundRobinAllAtCapacity(): void
    {
        $agentA = $this->createAgent('rr_allcap_a', ['max_active_leads' => 1, 'current_active_leads' => 1]);
        $agentB = $this->createAgent('rr_allcap_b', ['max_active_leads' => 1, 'current_active_leads' => 1]);

        $this->createRoundRobinRule([$agentA, $agentB]);

        $leadId = $this->createLead();
        $result = $this->model->autoAssign($leadId, ['source_id' => 1, 'priority' => 'Medium']);
        $this->assertNull($result, 'All agents at capacity → should return null');

        // Lead should remain unassigned
        $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
        $stmt->execute([':id' => $leadId]);
        $this->assertNull($stmt->fetchColumn());
    }

    // ==================================================================
    // Load-Based Tests
    // ==================================================================

    public function testLoadBasedAssignsToLightestAgent(): void
    {
        $agentA = $this->createAgent('lb_heavy', ['current_active_leads' => 10]);
        $agentB = $this->createAgent('lb_light', ['current_active_leads' => 5]);

        $this->createLoadBasedRule([$agentA, $agentB]);

        $leadId = $this->createLead();
        $result = $this->model->autoAssign($leadId, ['source_id' => 1, 'priority' => 'Medium']);
        $this->assertNotNull($result);
        $this->assertEquals($agentB, $result, 'Lightest agent B (5 leads) should be chosen over A (10 leads)');
    }

    public function testLoadBasedRespectsMaxActiveLeads(): void
    {
        $agentA = $this->createAgent('lb_max_a', ['max_active_leads' => 5, 'current_active_leads' => 5]);
        $agentB = $this->createAgent('lb_max_b', ['current_active_leads' => 10]);

        $this->createLoadBasedRule([$agentA, $agentB]);

        $leadId = $this->createLead();
        $result = $this->model->autoAssign($leadId, ['source_id' => 1, 'priority' => 'Medium']);
        $this->assertNotNull($result);
        $this->assertEquals($agentB, $result, 'Agent A at max_active_leads is skipped');
    }

    public function testLoadBasedRespectsDailyLimit(): void
    {
        $agentA = $this->createAgent('lb_daily_a', ['max_daily_assignments' => 2, 'today_assignments' => 2]);
        $agentB = $this->createAgent('lb_daily_b', ['current_active_leads' => 10]);

        // Set last_assigned_at to today so today_assignments counts
        self::$pdo->prepare(
            "UPDATE agent_capacity SET last_assigned_at = CURRENT_TIMESTAMP WHERE user_id = :uid"
        )->execute([':uid' => $agentA]);

        $this->createLoadBasedRule([$agentA, $agentB]);

        $leadId = $this->createLead();
        $result = $this->model->autoAssign($leadId, ['source_id' => 1, 'priority' => 'Medium']);
        $this->assertNotNull($result);
        $this->assertEquals($agentB, $result, 'Agent A at daily limit is skipped');
    }

    // ==================================================================
    // Territory-Based Tests
    // ==================================================================

    public function testTerritoryMatchContains(): void
    {
        $agent = $this->createAgent('terr_north');

        // Create territory
        $terrId = $this->model->createTerritory([
            'name'           => 'North Territory',
            'type'           => 'region',
            'match_field'    => 'company',
            'match_patterns' => json_encode(['patterns' => ['North'], 'match_type' => 'contains']),
            'is_active'      => 1,
        ]);
        $this->model->addAgentToTerritory($terrId, $agent, true);

        // Create territory-based rule
        $ruleId = $this->model->createRule([
            'name'       => 'Territory Rule',
            'strategy'   => 'territory_based',
            'is_active'  => 1,
            'is_default' => 0,
            'priority'   => 10,
            'conditions' => null,
            'config'     => json_encode(['fallback_strategy' => 'round_robin']),
            'created_by' => $this->adminId,
        ]);

        $leadId = $this->createLead(['company' => 'North Corp']);
        $result = $this->model->autoAssign($leadId, [
            'company'   => 'North Corp',
            'source_id' => 1,
            'priority'  => 'Medium',
        ]);
        $this->assertNotNull($result);
        $this->assertEquals($agent, $result, 'Lead with company "North Corp" should match North territory');
    }

    public function testTerritoryMatchPrefix(): void
    {
        $agent = $this->createAgent('terr_prefix');

        $terrId = $this->model->createTerritory([
            'name'           => 'US 415 Area',
            'type'           => 'region',
            'match_field'    => 'phone',
            'match_patterns' => json_encode(['patterns' => ['+1415'], 'match_type' => 'prefix']),
            'is_active'      => 1,
        ]);
        $this->model->addAgentToTerritory($terrId, $agent, true);

        $ruleId = $this->model->createRule([
            'name'       => 'Territory Prefix Rule',
            'strategy'   => 'territory_based',
            'is_active'  => 1,
            'is_default' => 0,
            'priority'   => 10,
            'conditions' => null,
            'config'     => json_encode(['fallback_strategy' => 'round_robin']),
            'created_by' => $this->adminId,
        ]);

        $leadId = $this->createLead(['phone' => '+14155551234']);
        $result = $this->model->autoAssign($leadId, [
            'phone'     => '+14155551234',
            'source_id' => 1,
            'priority'  => 'Medium',
        ]);
        $this->assertNotNull($result);
        $this->assertEquals($agent, $result, 'Lead with phone "+14155551234" should match prefix "+1415"');
    }

    public function testTerritoryMatchSuffix(): void
    {
        $agent = $this->createAgent('terr_suffix');

        $terrId = $this->model->createTerritory([
            'name'           => 'West Coast Email',
            'type'           => 'region',
            'match_field'    => 'email_domain',
            'match_patterns' => json_encode(['patterns' => ['@westcoast.com'], 'match_type' => 'suffix']),
            'is_active'      => 1,
        ]);
        $this->model->addAgentToTerritory($terrId, $agent, true);

        $ruleId = $this->model->createRule([
            'name'       => 'Territory Suffix Rule',
            'strategy'   => 'territory_based',
            'is_active'  => 1,
            'is_default' => 0,
            'priority'   => 10,
            'conditions' => null,
            'config'     => json_encode(['fallback_strategy' => 'round_robin']),
            'created_by' => $this->adminId,
        ]);

        $leadId = $this->createLead(['email' => 'user@westcoast.com']);
        $result = $this->model->autoAssign($leadId, [
            'email'     => 'user@westcoast.com',
            'source_id' => 1,
            'priority'  => 'Medium',
        ]);
        $this->assertNotNull($result);
        $this->assertEquals($agent, $result, 'Lead email "user@westcoast.com" should match suffix "@westcoast.com"');
    }

    public function testTerritoryMatchRegex(): void
    {
        $agent = $this->createAgent('terr_regex');

        $terrId = $this->model->createTerritory([
            'name'           => 'Regex Territory',
            'type'           => 'custom',
            'match_field'    => 'company',
            'match_patterns' => json_encode(['patterns' => ['^(Alpha|Beta).*Corp$'], 'match_type' => 'regex']),
            'is_active'      => 1,
        ]);
        $this->model->addAgentToTerritory($terrId, $agent, true);

        $ruleId = $this->model->createRule([
            'name'       => 'Territory Regex Rule',
            'strategy'   => 'territory_based',
            'is_active'  => 1,
            'is_default' => 0,
            'priority'   => 10,
            'conditions' => null,
            'config'     => json_encode(['fallback_strategy' => 'round_robin']),
            'created_by' => $this->adminId,
        ]);

        $leadId = $this->createLead(['company' => 'Alpha Industries Corp']);
        $result = $this->model->autoAssign($leadId, [
            'company'   => 'Alpha Industries Corp',
            'source_id' => 1,
            'priority'  => 'Medium',
        ]);
        $this->assertNotNull($result);
        $this->assertEquals($agent, $result, 'Regex pattern should match "Alpha Industries Corp"');
    }

    public function testTerritoryFallbackToRoundRobin(): void
    {
        // Create agents for round-robin fallback
        $rrAgent = $this->createAgent('terr_fallback_rr');

        // Create a territory with no matching pattern for our lead
        $terrId = $this->model->createTerritory([
            'name'           => 'Unrelated Territory',
            'type'           => 'region',
            'match_field'    => 'company',
            'match_patterns' => json_encode(['patterns' => ['ZZZZZ_NOMATCH'], 'match_type' => 'contains']),
            'is_active'      => 1,
        ]);

        // Create territory-based rule with round-robin fallback
        $this->model->createRule([
            'name'       => 'Territory Fallback Rule',
            'strategy'   => 'territory_based',
            'is_active'  => 1,
            'is_default' => 0,
            'priority'   => 10,
            'conditions' => null,
            'config'     => json_encode(['fallback_strategy' => 'round_robin']),
            'created_by' => $this->adminId,
        ]);

        // Create a default RR rule for fallback to use
        $this->createRoundRobinRule([$rrAgent], true, 0);

        $leadId = $this->createLead(['company' => 'Totally Different LLC']);
        $result = $this->model->autoAssign($leadId, [
            'company'   => 'Totally Different LLC',
            'source_id' => 1,
            'priority'  => 'Medium',
        ]);

        // Should fall back to round-robin and assign to rrAgent
        $this->assertNotNull($result, 'Fallback round-robin should assign the lead');
        $this->assertEquals($rrAgent, $result);
    }

    public function testTerritoryPrimaryAgentPreferred(): void
    {
        $primaryAgent   = $this->createAgent('terr_primary');
        $secondaryAgent = $this->createAgent('terr_secondary');

        $terrId = $this->model->createTerritory([
            'name'           => 'Primary Test Territory',
            'type'           => 'region',
            'match_field'    => 'company',
            'match_patterns' => json_encode(['patterns' => ['PrimaryTest'], 'match_type' => 'contains']),
            'is_active'      => 1,
        ]);

        // Add secondary first, then primary
        $this->model->addAgentToTerritory($terrId, $secondaryAgent, false);
        $this->model->addAgentToTerritory($terrId, $primaryAgent, true);

        $this->model->createRule([
            'name'       => 'Primary Territory Rule',
            'strategy'   => 'territory_based',
            'is_active'  => 1,
            'is_default' => 0,
            'priority'   => 10,
            'conditions' => null,
            'config'     => json_encode(['fallback_strategy' => 'round_robin']),
            'created_by' => $this->adminId,
        ]);

        $leadId = $this->createLead(['company' => 'PrimaryTest Corp']);
        $result = $this->model->autoAssign($leadId, [
            'company'   => 'PrimaryTest Corp',
            'source_id' => 1,
            'priority'  => 'Medium',
        ]);
        $this->assertNotNull($result);
        $this->assertEquals($primaryAgent, $result, 'Primary agent should be chosen first');
    }

    // ==================================================================
    // Rule Condition Matching Tests
    // ==================================================================

    public function testRuleConditionMatchesSource(): void
    {
        $agentSpecific = $this->createAgent('cond_source_specific');
        $agentDefault  = $this->createAgent('cond_source_default');

        // Specific rule for source_id = 1 (Website)
        $this->createRoundRobinRule([$agentSpecific], false, 20, ['source_ids' => [1]]);
        // Default rule
        $this->createRoundRobinRule([$agentDefault], true, 0);

        $leadId = $this->createLead(['source' => 'Website']);
        $result = $this->model->autoAssign($leadId, ['source_id' => 1, 'priority' => 'Medium']);
        $this->assertNotNull($result);
        $this->assertEquals($agentSpecific, $result, 'Rule with source_ids=[1] should match source_id=1 lead');
    }

    public function testRuleConditionMatchesPriority(): void
    {
        $agentHigh   = $this->createAgent('cond_priority_high');
        $agentDefault = $this->createAgent('cond_priority_def');

        // Rule matching High priority only
        $this->createRoundRobinRule([$agentHigh], false, 20, ['priorities' => ['High']]);
        $this->createRoundRobinRule([$agentDefault], true, 0);

        $leadId = $this->createLead(['priority' => 'High']);
        $result = $this->model->autoAssign($leadId, ['source_id' => 1, 'priority' => 'High']);
        $this->assertNotNull($result);
        $this->assertEquals($agentHigh, $result, 'Rule with priorities=["High"] should match High priority lead');
    }

    public function testRuleConditionMatchesCaptureSource(): void
    {
        $agentWeb    = $this->createAgent('cond_capture_web');
        $agentDefault = $this->createAgent('cond_capture_def');

        // Rule matching web_form capture source
        $this->createRoundRobinRule([$agentWeb], false, 20, ['capture_sources' => ['web_form']]);
        $this->createRoundRobinRule([$agentDefault], true, 0);

        $leadId = $this->createLead();
        $result = $this->model->autoAssign($leadId, [
            'source_id'      => 1,
            'priority'       => 'Medium',
            'capture_source' => 'web_form',
        ]);
        $this->assertNotNull($result);
        $this->assertEquals($agentWeb, $result, 'Rule matching capture_sources=["web_form"] should apply');
    }

    public function testDefaultRuleAppliesWhenNoConditionsMatch(): void
    {
        $agentSpecific = $this->createAgent('def_fallback_specific');
        $agentDefault  = $this->createAgent('def_fallback_default');

        // Specific rule for source_id = 99 (does not exist in seed data)
        $this->createRoundRobinRule([$agentSpecific], false, 20, ['source_ids' => [99]]);
        // Default rule
        $this->createRoundRobinRule([$agentDefault], true, 0);

        $leadId = $this->createLead();
        $result = $this->model->autoAssign($leadId, ['source_id' => 1, 'priority' => 'Medium']);
        $this->assertNotNull($result);
        $this->assertEquals($agentDefault, $result, 'Default rule should be used when no conditions match');
    }

    public function testHigherPriorityRuleWins(): void
    {
        $agentLow  = $this->createAgent('pri_low');
        $agentHigh = $this->createAgent('pri_high');

        // Both rules match all leads (no conditions), but different priorities
        $this->createRoundRobinRule([$agentLow], false, 5);
        $this->createRoundRobinRule([$agentHigh], false, 20);

        $leadId = $this->createLead();
        $result = $this->model->autoAssign($leadId, ['source_id' => 1, 'priority' => 'Medium']);
        $this->assertNotNull($result);
        $this->assertEquals($agentHigh, $result, 'Higher priority rule should win');
    }

    // ==================================================================
    // Auto-Assign End-to-End Test
    // ==================================================================

    public function testAutoAssignSelectsCorrectRule(): void
    {
        $agent = $this->createAgent('e2e_agent');

        // Create a round-robin rule
        $this->createRoundRobinRule([$agent], true, 0);

        // Create a lead and auto-assign
        $leadId = $this->createLead();
        $leadData = [
            'first_name' => 'E2E',
            'last_name'  => 'Test',
            'source_id'  => 1,
            'priority'   => 'Medium',
        ];
        $result = $this->model->autoAssign($leadId, $leadData);

        $this->assertNotNull($result);
        $this->assertEquals($agent, $result);

        // Verify lead is updated
        $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
        $stmt->execute([':id' => $leadId]);
        $this->assertEquals($agent, (int) $stmt->fetchColumn());
    }

    // ==================================================================
    // History & Notification Tests
    // ==================================================================

    public function testAssignmentHistoryRecorded(): void
    {
        $agentId = $this->createAgent('hist_agent');
        $leadId  = $this->createLead();

        $this->model->manualAssign($leadId, $agentId, $this->adminId, 'History test');

        $stmt = self::$pdo->prepare("SELECT * FROM assignment_history WHERE lead_id = :lid");
        $stmt->execute([':lid' => $leadId]);
        $rows = $stmt->fetchAll();

        $this->assertCount(1, $rows);
        $this->assertEquals($agentId, (int) $rows[0]['assigned_to']);
        $this->assertEquals('manual', $rows[0]['assignment_type']);
        $this->assertEquals('History test', $rows[0]['reason']);
    }

    public function testAgentNotifiedOnAssignment(): void
    {
        $agentId = $this->createAgent('notify_agent');
        $leadId  = $this->createLead(['first_name' => 'Notify', 'last_name' => 'Test']);

        $this->model->manualAssign($leadId, $agentId, $this->adminId);

        // Check notification was created
        $stmt = self::$pdo->prepare(
            "SELECT * FROM notifications WHERE user_id = :uid AND type = 'lead_assigned'"
        );
        $stmt->execute([':uid' => $agentId]);
        $notif = $stmt->fetch();

        $this->assertNotFalse($notif, 'Notification should be created for the agent');
        $this->assertStringContainsString('Notify Test', $notif['message']);
    }

    // ==================================================================
    // Capacity Tests
    // ==================================================================

    public function testCapacityRecalculation(): void
    {
        $agentId = $this->createAgent('recap_agent');

        // Create 3 active leads assigned to this agent
        for ($i = 0; $i < 3; $i++) {
            $lid = $this->createLead(['assigned_to' => $agentId]);
        }

        // Manually set capacity to wrong value
        self::$pdo->prepare("UPDATE agent_capacity SET current_active_leads = 99 WHERE user_id = :uid")
            ->execute([':uid' => $agentId]);

        // Recalculate
        $this->model->recalculateCapacity($agentId);

        $cap = $this->model->getAgentCapacity($agentId);
        $this->assertEquals(3, (int) $cap['current_active_leads'],
            'Recalculated capacity should reflect actual active lead count');
    }

    // ==================================================================
    // Stats & Counts Tests
    // ==================================================================

    public function testGetUnassignedCount(): void
    {
        // Create 3 unassigned leads
        for ($i = 0; $i < 3; $i++) {
            $this->createLead(['assigned_to' => null]);
        }
        // Create 1 assigned lead
        $agent = $this->createAgent('count_agent');
        $this->createLead(['assigned_to' => $agent]);

        $count = $this->model->getUnassignedCount();
        $this->assertEquals(3, $count, 'Should return 3 unassigned leads');
    }

    public function testGetAssignmentStats(): void
    {
        $agent = $this->createAgent('stats_agent');
        $this->createRoundRobinRule([$agent], true, 0);

        // Create and auto-assign a lead
        $leadId = $this->createLead();
        $this->model->autoAssign($leadId, ['source_id' => 1, 'priority' => 'Medium']);

        // Manually assign another
        $leadId2 = $this->createLead();
        $this->model->manualAssign($leadId2, $agent, $this->adminId);

        $stats = $this->model->getAssignmentStats();
        $this->assertArrayHasKey('assigned_today', $stats);
        $this->assertArrayHasKey('auto_assigned_today', $stats);
        $this->assertArrayHasKey('manual_assigned_today', $stats);
        $this->assertArrayHasKey('unassigned_count', $stats);
        $this->assertGreaterThanOrEqual(2, $stats['assigned_today']);
    }

    // ==================================================================
    // CRUD Tests
    // ==================================================================

    public function testRuleCRUD(): void
    {
        // Create
        $ruleId = $this->model->createRule([
            'name'       => 'CRUD Test Rule',
            'description' => 'Testing CRUD',
            'strategy'   => 'round_robin',
            'is_active'  => 1,
            'is_default' => 0,
            'priority'   => 5,
            'conditions' => null,
            'config'     => json_encode(['skip_inactive' => true]),
            'created_by' => $this->adminId,
        ]);
        $this->assertIsInt($ruleId);

        // Read
        $rule = $this->model->getRuleById($ruleId);
        $this->assertNotNull($rule);
        $this->assertEquals('CRUD Test Rule', $rule['name']);
        $this->assertEquals('round_robin', $rule['strategy']);

        // Read list
        $rules = $this->model->getRules();
        $this->assertGreaterThanOrEqual(1, count($rules));

        // Update
        $updated = $this->model->updateRule($ruleId, [
            'name'        => 'Updated Rule',
            'description' => 'Updated desc',
            'strategy'    => 'load_based',
            'is_active'   => 0,
            'is_default'  => 0,
            'priority'    => 10,
            'conditions'  => null,
            'config'      => json_encode([]),
        ]);
        $this->assertTrue($updated);

        $rule = $this->model->getRuleById($ruleId);
        $this->assertEquals('Updated Rule', $rule['name']);
        $this->assertEquals('load_based', $rule['strategy']);

        // Delete (soft)
        $deleted = $this->model->deleteRule($ruleId);
        $this->assertTrue($deleted);

        $rule = $this->model->getRuleById($ruleId);
        $this->assertNull($rule, 'Deleted rule should not be returned');
    }

    public function testTerritoryCRUD(): void
    {
        // Create
        $terrId = $this->model->createTerritory([
            'name'           => 'CRUD Territory',
            'description'    => 'Testing territory CRUD',
            'type'           => 'state',
            'match_field'    => 'company',
            'match_patterns' => json_encode(['patterns' => ['TestState'], 'match_type' => 'contains']),
            'is_active'      => 1,
        ]);
        $this->assertIsInt($terrId);

        // Read
        $terr = $this->model->getTerritoryById($terrId);
        $this->assertNotNull($terr);
        $this->assertEquals('CRUD Territory', $terr['name']);

        // Read list
        $territories = $this->model->getTerritories();
        $this->assertGreaterThanOrEqual(1, count($territories));

        // Update
        $updated = $this->model->updateTerritory($terrId, [
            'name'           => 'Updated Territory',
            'description'    => 'Updated desc',
            'type'           => 'city',
            'match_field'    => 'phone',
            'match_patterns' => json_encode(['patterns' => ['555'], 'match_type' => 'prefix']),
            'is_active'      => 0,
        ]);
        $this->assertTrue($updated);

        $terr = $this->model->getTerritoryById($terrId);
        $this->assertEquals('Updated Territory', $terr['name']);
        $this->assertEquals('city', $terr['type']);

        // Delete (soft)
        $deleted = $this->model->deleteTerritory($terrId);
        $this->assertTrue($deleted);

        $terr = $this->model->getTerritoryById($terrId);
        $this->assertNull($terr, 'Deleted territory should not be returned');
    }

    public function testTerritoryAgentCRUD(): void
    {
        $terrId = $this->model->createTerritory([
            'name'           => 'Agent CRUD Territory',
            'type'           => 'region',
            'match_field'    => 'company',
            'match_patterns' => json_encode(['patterns' => ['AgentCRUD'], 'match_type' => 'contains']),
            'is_active'      => 1,
        ]);

        $agent1 = $this->createAgent('terr_crud_agent1');
        $agent2 = $this->createAgent('terr_crud_agent2');

        // Add agents
        $this->assertTrue($this->model->addAgentToTerritory($terrId, $agent1, true, 20));
        $this->assertTrue($this->model->addAgentToTerritory($terrId, $agent2, false, null));

        // Verify agents
        $terr = $this->model->getTerritoryById($terrId);
        $this->assertArrayHasKey('agents', $terr);
        $this->assertCount(2, $terr['agents']);

        // Verify primary flag
        $primaryAgents = array_filter($terr['agents'], function ($a) { return (int) $a['is_primary'] === 1; });
        $this->assertCount(1, $primaryAgents);

        // Remove agent
        $this->assertTrue($this->model->removeAgentFromTerritory($terrId, $agent2));

        $terr = $this->model->getTerritoryById($terrId);
        $this->assertCount(1, $terr['agents']);
    }
}
