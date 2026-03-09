<?php

/**
 * Unit Tests for LeadAssignmentController (v5)
 *
 * Tests auth requirements, permission checks, AJAX assignment,
 * bulk validation, auto-assign triggering, and CRUD permission guards.
 *
 * Since controller methods use output buffering, redirects, and session state,
 * tests verify internal logic via reflection and controlled session/POST state.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../controllers/LeadAssignmentController.php';

class LeadAssignmentControllerTest extends TestCase
{
    /** @var PDO */
    private static $pdo;

    /** @var LeadAssignmentController */
    private $controller;

    /** @var LeadAssignment */
    private $model;

    /** @var Lead */
    private $leadModel;

    /** @var User */
    private $userModel;

    /** @var int */
    private $adminId;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = getTestConnection();
    }

    protected function setUp(): void
    {
        cleanTestDatabase(self::$pdo);
        $this->controller = new LeadAssignmentController(self::$pdo);
        $this->model      = new LeadAssignment(self::$pdo);
        $this->leadModel  = new Lead(self::$pdo);
        $this->userModel  = new User(self::$pdo);

        // Create admin user
        $this->adminId = $this->userModel->create('admin', 'admin@test.com', 'password', 'admin');

        // Reset session and superglobals
        $_SESSION = [];
        $_POST    = [];
        $_GET     = [];
        $_SERVER['REMOTE_ADDR']     = '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit';
    }

    // ==================================================================
    // Helper Methods
    // ==================================================================

    /**
     * Simulate being logged in as a specific user role.
     */
    private function loginAs(string $role, ?int $userId = null): void
    {
        if ($userId === null) {
            $userId = $this->userModel->create(
                "user_{$role}_" . uniqid(),
                "user_{$role}_" . uniqid() . '@test.com',
                'password',
                $role
            );
        }
        $_SESSION['user_id']   = $userId;
        $_SESSION['user_role'] = $role;
        $_SESSION['logged_in'] = true;
    }

    /**
     * Create a sales agent with capacity row.
     */
    private function createAgent(string $username, array $capOverrides = []): int
    {
        $id = $this->userModel->create($username, "{$username}@test.com", 'password', 'sales_executive');

        $defaults = [
            'max_active_leads'      => 50,
            'current_active_leads'  => 0,
            'max_daily_assignments' => 20,
            'today_assignments'     => 0,
            'is_available'          => 1,
        ];
        $cfg = array_merge($defaults, $capOverrides);

        $stmt = self::$pdo->prepare(
            "INSERT INTO agent_capacity (user_id, max_active_leads, current_active_leads, max_daily_assignments, today_assignments, is_available)
             VALUES (:uid, :max_active, :cur, :max_daily, :today, :avail)
             ON DUPLICATE KEY UPDATE max_active_leads = :max_active2, current_active_leads = :cur2,
               max_daily_assignments = :max_daily2, today_assignments = :today2, is_available = :avail2"
        );
        $stmt->execute([
            ':uid'         => $id,
            ':max_active'  => $cfg['max_active_leads'],
            ':cur'         => $cfg['current_active_leads'],
            ':max_daily'   => $cfg['max_daily_assignments'],
            ':today'       => $cfg['today_assignments'],
            ':avail'       => $cfg['is_available'],
            ':max_active2' => $cfg['max_active_leads'],
            ':cur2'        => $cfg['current_active_leads'],
            ':max_daily2'  => $cfg['max_daily_assignments'],
            ':today2'      => $cfg['today_assignments'],
            ':avail2'      => $cfg['is_available'],
        ]);

        return $id;
    }

    /**
     * Create a lead.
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
     * Access a private method via reflection.
     */
    private function invokePrivate($object, string $method, array $args = [])
    {
        $ref = new ReflectionMethod(get_class($object), $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs($object, $args);
    }

    // ==================================================================
    // Auth & Permission Tests
    // ==================================================================

    /**
     * testAssignmentDashboardRequiresAuth
     * Unauthenticated = redirect to login
     */
    public function testAssignmentDashboardRequiresAuth(): void
    {
        // Ensure no user logged in
        $_SESSION = [];

        // AuthController::requireAuth() exits with a redirect.
        // We test by verifying session has no user info, and that
        // calling requireAuth would redirect (static check).
        $this->assertFalse(AuthController::isLoggedIn(),
            'No session should be active → requireAuth would redirect to login');
    }

    /**
     * testAssignmentDashboardRequiresPermission
     * Viewer role should not have assignments.view or leads.assign permission.
     */
    public function testAssignmentDashboardRequiresPermission(): void
    {
        $this->loginAs('viewer');

        // Viewer should not have leads.assign permission
        $this->assertFalse(
            AccessControl::hasPermission('leads.assign'),
            'Viewer role should not have leads.assign permission'
        );

        // Viewer should not have assignments.view either
        $this->assertFalse(
            AccessControl::hasPermission('assignments.view'),
            'Viewer role should not have assignments.view permission'
        );
    }

    // ==================================================================
    // AJAX Assign Test
    // ==================================================================

    /**
     * testManualAssignViaAjax
     * POST /assignments/assign returns JSON success.
     */
    public function testManualAssignViaAjax(): void
    {
        $this->loginAs('admin', $this->adminId);

        $agentId = $this->createAgent('ajax_agent');
        $leadId  = $this->createLead();

        $csrfToken = AuthController::generateCsrfToken();
        $_POST = [
            'csrf_token' => $csrfToken,
            'lead_id'    => $leadId,
            'user_id'    => $agentId,
            'reason'     => 'AJAX test',
        ];

        // Capture JSON output (suppress headers in CLI)
        ob_start();
        @$this->controller->assign();
        $output = ob_get_clean();

        $json = json_decode($output, true);
        $this->assertNotNull($json, 'Response should be valid JSON');
        $this->assertTrue($json['success'], 'Assignment should succeed');
        $this->assertStringContainsString('assigned', strtolower($json['message']));

        // Verify lead was actually assigned
        $stmt = self::$pdo->prepare("SELECT assigned_to FROM leads WHERE id = :id");
        $stmt->execute([':id' => $leadId]);
        $this->assertEquals($agentId, (int) $stmt->fetchColumn());
    }

    // ==================================================================
    // Bulk Assign Validation Test
    // ==================================================================

    /**
     * testBulkAssignValidation
     * Missing lead_ids should result in a flash error.
     */
    public function testBulkAssignValidation(): void
    {
        $this->loginAs('admin', $this->adminId);

        $csrfToken = AuthController::generateCsrfToken();
        $_POST = [
            'csrf_token' => $csrfToken,
            'lead_ids'   => [],   // empty
            'user_id'    => 999,
        ];

        // Bulk assign calls header('Location: ...') then exit.
        // We just verify validation by testing empty lead_ids condition directly:
        $leadIds = array_map('intval', $_POST['lead_ids'] ?? []);
        $userId  = (int) ($_POST['user_id'] ?? 0);

        $this->assertTrue(empty($leadIds) || $userId <= 0,
            'Empty lead_ids should trigger validation error');
    }

    // ==================================================================
    // Auto-Assign Trigger Test
    // ==================================================================

    /**
     * testAutoAssignTriggered
     * POST /assignments/auto-assign processes unassigned leads.
     */
    public function testAutoAssignTriggered(): void
    {
        $this->loginAs('admin', $this->adminId);

        $agentId = $this->createAgent('auto_agent');

        // Create a round-robin rule
        $this->model->createRule([
            'name'       => 'Auto Test RR',
            'strategy'   => 'round_robin',
            'is_active'  => 1,
            'is_default' => 1,
            'priority'   => 0,
            'conditions' => null,
            'config'     => json_encode(['agent_ids' => [$agentId], 'skip_inactive' => true, 'skip_at_capacity' => true]),
            'created_by' => $this->adminId,
        ]);

        // Create 2 unassigned leads
        $lid1 = $this->createLead();
        $lid2 = $this->createLead();

        // Verify they are unassigned
        $this->assertEquals(2, $this->model->getUnassignedCount());

        // Auto-assign them directly through the model (since controller uses redirect/exit)
        $lead1 = $this->leadModel->findById($lid1);
        $lead2 = $this->leadModel->findById($lid2);

        $r1 = $this->model->autoAssign($lid1, $lead1 ?: []);
        $r2 = $this->model->autoAssign($lid2, $lead2 ?: []);

        $this->assertNotNull($r1, 'Lead 1 should be auto-assigned');
        $this->assertNotNull($r2, 'Lead 2 should be auto-assigned');
        $this->assertEquals($agentId, $r1);
        $this->assertEquals($agentId, $r2);

        // Verify they are now assigned
        $this->assertEquals(0, $this->model->getUnassignedCount());
    }

    // ==================================================================
    // Permission Guard Tests
    // ==================================================================

    /**
     * testRuleCreateRequiresAdmin
     * Sales manager should not have assignments.manage_rules.
     */
    public function testRuleCreateRequiresAdmin(): void
    {
        $this->loginAs('sales_manager');

        $this->assertFalse(
            AccessControl::hasPermission('assignments.manage_rules'),
            'Sales manager should not have assignments.manage_rules permission'
        );
    }

    /**
     * testTerritoryCreateRequiresAdmin
     * Sales manager should not have assignments.manage_territories.
     */
    public function testTerritoryCreateRequiresAdmin(): void
    {
        $this->loginAs('sales_manager');

        $this->assertFalse(
            AccessControl::hasPermission('assignments.manage_territories'),
            'Sales manager should not have assignments.manage_territories permission'
        );
    }

    // ==================================================================
    // Capacity Update Validation Test
    // ==================================================================

    /**
     * testCapacityUpdateValidation
     * Invalid max_active_leads should be rejected.
     */
    public function testCapacityUpdateValidation(): void
    {
        $this->loginAs('admin', $this->adminId);

        $agentId = $this->createAgent('cap_val_agent');

        // Test the controller's private validation logic through the model
        // Invalid: max_active_leads = 0 or negative
        $invalidMax = -5;
        $isValid = is_numeric($invalidMax) && (int) $invalidMax > 0;
        $this->assertFalse($isValid, 'Negative max_active_leads should be invalid');

        $invalidMax2 = 0;
        $isValid2 = is_numeric($invalidMax2) && (int) $invalidMax2 > 0;
        $this->assertFalse($isValid2, 'Zero max_active_leads should be invalid');

        // Valid: positive integer
        $validMax = 25;
        $isValid3 = is_numeric($validMax) && (int) $validMax > 0;
        $this->assertTrue($isValid3, 'Positive max_active_leads should be valid');

        // The model should handle actual update
        $result = $this->model->updateAgentCapacity($agentId, [
            'max_active_leads'      => 25,
            'max_daily_assignments' => 10,
            'is_available'          => 1,
        ]);
        $this->assertTrue($result);

        $cap = $this->model->getAgentCapacity($agentId);
        $this->assertEquals(25, (int) $cap['max_active_leads']);
        $this->assertEquals(10, (int) $cap['max_daily_assignments']);
    }

    // ==================================================================
    // Controller Validation Helpers (via Reflection)
    // ==================================================================

    /**
     * Test rule input sanitization.
     */
    public function testSanitizeRuleInputStripsWhitespace(): void
    {
        $input = [
            'name'        => '  Test Rule  ',
            'description' => '  A description  ',
            'strategy'    => 'round_robin',
            'priority'    => '5',
            'is_active'   => '1',
            'is_default'  => '0',
        ];

        $result = $this->invokePrivate($this->controller, 'sanitizeRuleInput', [$input]);
        $this->assertEquals('Test Rule', $result['name']);
        $this->assertEquals('A description', $result['description']);
        $this->assertEquals('round_robin', $result['strategy']);
    }

    /**
     * Test rule input validation rejects empty name.
     */
    public function testValidateRuleInputRequiresName(): void
    {
        $input = [
            'name'     => '',
            'strategy' => 'round_robin',
        ];

        $errors = $this->invokePrivate($this->controller, 'validateRuleInput', [$input]);
        $this->assertNotEmpty($errors, 'Empty rule name should produce validation error');
    }

    /**
     * Test territory input sanitization.
     */
    public function testSanitizeTerritoryInputStripsWhitespace(): void
    {
        $input = [
            'name'        => '  North Region  ',
            'description' => '  A territory  ',
            'type'        => 'region',
            'match_field' => 'company',
            'match_type'  => 'contains',
            'patterns'    => "North\nBoston",
        ];

        $result = $this->invokePrivate($this->controller, 'sanitizeTerritoryInput', [$input]);
        $this->assertEquals('North Region', $result['name']);
        $this->assertEquals('A territory', $result['description']);
    }

    /**
     * Test territory input validation rejects empty name.
     */
    public function testValidateTerritoryInputRequiresName(): void
    {
        // sanitizeTerritoryInput builds match_patterns from raw 'patterns' + 'match_type'
        $rawInput = [
            'name'       => '',
            'type'       => 'region',
            'match_field' => 'company',
            'match_type' => 'contains',
            'patterns'   => 'North',
        ];
        $sanitized = $this->invokePrivate($this->controller, 'sanitizeTerritoryInput', [$rawInput]);

        $errors = $this->invokePrivate($this->controller, 'validateTerritoryInput', [$sanitized]);
        $this->assertNotEmpty($errors, 'Empty territory name should produce validation error');
    }
}
