<?php

/**
 * Lead Assignment Controller
 *
 * Manages all lead assignment operations: dashboard, manual/bulk/auto assignment,
 * assignment rules CRUD, territory management, agent capacity, and assignment history.
 *
 * @package LeadManagement\Controllers
 */

require_once __DIR__ . '/../models/LeadAssignment.php';
require_once __DIR__ . '/../models/Lead.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../helpers/AccessControl.php';
require_once __DIR__ . '/../helpers/AuditLog.php';
require_once __DIR__ . '/../helpers/Flash.php';

class LeadAssignmentController
{
    /** @var LeadAssignment Assignment model */
    private $assignmentModel;

    /** @var Lead Lead model */
    private $leadModel;

    /** @var User User model */
    private $userModel;

    /** @var PDO Database connection */
    private $db;

    /**
     * Constructor.
     *
     * @param PDO $db
     */
    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->assignmentModel = new LeadAssignment($db);
        $this->leadModel = new Lead($db);
        $this->userModel = new User($db);
    }

    // ====================================================================
    // ASSIGNMENT DASHBOARD
    // ====================================================================

    /**
     * Show the assignment dashboard with overview stats, workload chart,
     * active rules, and recent history.
     *
     * @return void
     */
    public function index(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.assign');

        $stats = $this->assignmentModel->getAssignmentStats();
        $rules = $this->assignmentModel->getRules();
        $recentHistory = $this->assignmentModel->getRecentHistory(20);
        $capacities = $this->assignmentModel->getAllAgentCapacities();
        $csrfToken = AuthController::generateCsrfToken();

        $pageTitle = 'Lead Assignments';
        $currentPage = 'assignments';

        require __DIR__ . '/../views/assignments/index.php';
    }

    // ====================================================================
    // UNASSIGNED LEADS
    // ====================================================================

    /**
     * Show list of unassigned leads with bulk assignment controls.
     *
     * @return void
     */
    public function unassigned(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.assign');

        $page = (int) ($_GET['page'] ?? 1);
        $result = $this->assignmentModel->getUnassignedLeads($page, 20);
        $agents = $this->assignmentModel->getAvailableAgents();
        $csrfToken = AuthController::generateCsrfToken();

        $leads = $result['leads'];
        $total = $result['total'];
        $pages = $result['pages'];

        $pageTitle = 'Unassigned Leads';
        $currentPage = 'assignments';

        require __DIR__ . '/../views/assignments/unassigned.php';
    }

    // ====================================================================
    // MANUAL ASSIGNMENT (AJAX)
    // ====================================================================

    /**
     * AJAX: Assign a single lead to a user.
     * POST body: lead_id, user_id, reason?
     *
     * @return void
     */
    public function assign(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.assign');

        header('Content-Type: application/json');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
            return;
        }

        $leadId = (int) ($_POST['lead_id'] ?? 0);
        $userId = (int) ($_POST['user_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');

        if ($leadId <= 0 || $userId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid lead or user ID.']);
            return;
        }

        $result = $this->assignmentModel->manualAssign($leadId, $userId, AuthController::getUserId(), $reason);

        if ($result) {
            $agent = $this->userModel->findById($userId);
            $agentName = $agent ? trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? '')) : 'Unknown';
            echo json_encode([
                'success' => true,
                'message' => 'Lead assigned successfully.',
                'agent_name' => $agentName ?: ($agent['username'] ?? 'Unknown'),
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to assign lead.']);
        }
    }

    // ====================================================================
    // BULK ASSIGNMENT
    // ====================================================================

    /**
     * Bulk assign selected leads to a user.
     *
     * @return void
     */
    public function bulkAssign(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.assign');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::set('Invalid request.', 'error');
            header('Location: ' . url('/assignments/unassigned'));
            exit;
        }

        $leadIds = array_map('intval', $_POST['lead_ids'] ?? []);
        $userId = (int) ($_POST['user_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');

        if (empty($leadIds) || $userId <= 0) {
            Flash::set('Please select leads and an agent.', 'error');
            header('Location: ' . url('/assignments/unassigned'));
            exit;
        }

        $result = $this->assignmentModel->bulkAssign($leadIds, $userId, AuthController::getUserId(), $reason);

        Flash::set("{$result['success']} lead(s) assigned successfully. {$result['failed']} failed.");
        header('Location: ' . url('/assignments/unassigned'));
        exit;
    }

    // ====================================================================
    // REASSIGNMENT
    // ====================================================================

    /**
     * Reassign all leads from one agent to another.
     *
     * @return void
     */
    public function reassign(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.reassign');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::set('Invalid request.', 'error');
            header('Location: ' . url('/assignments'));
            exit;
        }

        $fromUserId = (int) ($_POST['from_user_id'] ?? 0);
        $toUserId = (int) ($_POST['to_user_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');

        if ($fromUserId <= 0 || $toUserId <= 0 || $fromUserId === $toUserId) {
            Flash::set('Invalid source or target agent.', 'error');
            header('Location: ' . url('/assignments'));
            exit;
        }

        $count = $this->assignmentModel->reassignAll($fromUserId, $toUserId, AuthController::getUserId(), $reason);

        Flash::set("{$count} lead(s) reassigned successfully.");
        header('Location: ' . url('/assignments'));
        exit;
    }

    // ====================================================================
    // AUTO-ASSIGNMENT
    // ====================================================================

    /**
     * Trigger auto-assignment for all currently unassigned leads.
     *
     * @return void
     */
    public function autoAssignUnassigned(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.auto_assign');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::set('Invalid request.', 'error');
            header('Location: ' . url('/assignments'));
            exit;
        }

        // Get all unassigned leads
        $stmt = $this->db->query(
            "SELECT id FROM leads
             WHERE assigned_to IS NULL AND deleted_at IS NULL
               AND status_id NOT IN (SELECT id FROM lead_statuses WHERE is_won = 1 OR is_lost = 1)"
        );
        $unassignedLeads = $stmt->fetchAll();

        $assigned = 0;
        $failed = 0;

        foreach ($unassignedLeads as $row) {
            $leadRecord = $this->leadModel->findById((int) $row['id']);
            if ($leadRecord) {
                $result = $this->assignmentModel->autoAssign((int) $row['id'], $leadRecord);
                if ($result) {
                    $assigned++;
                } else {
                    $failed++;
                }
            }
        }

        $total = count($unassignedLeads);

        AuditLog::log('auto_assign_triggered', AuthController::getUserId(), 'leads', null, null, [
            'total_unassigned' => $total,
            'successfully_assigned' => $assigned,
            'failed' => $failed,
        ]);

        Flash::set("Auto-assignment complete: {$assigned} of {$total} leads assigned. {$failed} could not be assigned.");
        header('Location: ' . url('/assignments'));
        exit;
    }

    // ====================================================================
    // ASSIGNMENT HISTORY
    // ====================================================================

    /**
     * Show assignment history log with filters.
     *
     * @return void
     */
    public function history(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.assign');

        $type = $_GET['type'] ?? null;
        $agentId = !empty($_GET['agent_id']) ? (int) $_GET['agent_id'] : null;
        $limit = 50;

        $history = $this->assignmentModel->getRecentHistory($limit, $type, $agentId);
        $agents = $this->assignmentModel->getAvailableAgents();
        $csrfToken = AuthController::generateCsrfToken();

        $pageTitle = 'Assignment History';
        $currentPage = 'assignments';

        require __DIR__ . '/../views/assignments/history.php';
    }

    /**
     * Show assignment history for a specific lead.
     *
     * @param int $leadId
     * @return void
     */
    public function historyForLead(int $leadId): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.assign');

        $lead = $this->leadModel->findById($leadId);
        if (!$lead) {
            Flash::set('Lead not found.', 'error');
            header('Location: ' . url('/assignments/history'));
            exit;
        }

        $history = $this->assignmentModel->getHistoryForLead($leadId);
        $csrfToken = AuthController::generateCsrfToken();

        $pageTitle = 'Assignment History - Lead #' . $leadId;
        $currentPage = 'assignments';

        require __DIR__ . '/../views/assignments/history.php';
    }

    // ====================================================================
    // RULES CRUD
    // ====================================================================

    /**
     * List all assignment rules.
     *
     * @return void
     */
    public function rules(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.assign');

        $rules = $this->assignmentModel->getRules();
        $csrfToken = AuthController::generateCsrfToken();

        $pageTitle = 'Assignment Rules';
        $currentPage = 'assignments';

        require __DIR__ . '/../views/assignments/rules/index.php';
    }

    /**
     * Show create rule form.
     *
     * @return void
     */
    public function createRule(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_rules');

        $rule = [];
        $errors = [];
        $sources = $this->leadModel->getSources();
        $agents = $this->assignmentModel->getAvailableAgents();
        $csrfToken = AuthController::generateCsrfToken();

        $pageTitle = 'Create Assignment Rule';
        $currentPage = 'assignments';

        require __DIR__ . '/../views/assignments/rules/form.php';
    }

    /**
     * Store a new rule.
     *
     * @return void
     */
    public function storeRule(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_rules');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::set('Invalid request.', 'error');
            header('Location: ' . url('/assignments/rules/create'));
            exit;
        }

        $data = $this->sanitizeRuleInput($_POST);
        $data['created_by'] = AuthController::getUserId();

        $errors = $this->validateRuleInput($data);

        if (!empty($errors)) {
            $rule = $data;
            $sources = $this->leadModel->getSources();
            $agents = $this->assignmentModel->getAvailableAgents();
            $csrfToken = AuthController::generateCsrfToken();
            $pageTitle = 'Create Assignment Rule';
            $currentPage = 'assignments';
            require __DIR__ . '/../views/assignments/rules/form.php';
            return;
        }

        $ruleId = $this->assignmentModel->createRule($data);

        if ($ruleId) {
            Flash::set('Assignment rule created successfully.');
        } else {
            Flash::set('Failed to create rule.', 'error');
        }

        header('Location: ' . url('/assignments/rules'));
        exit;
    }

    /**
     * Show edit rule form.
     *
     * @param int $id
     * @return void
     */
    public function editRule(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_rules');

        $rule = $this->assignmentModel->getRuleById($id);
        if (!$rule) {
            Flash::set('Rule not found.', 'error');
            header('Location: ' . url('/assignments/rules'));
            exit;
        }

        $errors = [];
        $sources = $this->leadModel->getSources();
        $agents = $this->assignmentModel->getAvailableAgents();
        $csrfToken = AuthController::generateCsrfToken();

        $pageTitle = 'Edit Assignment Rule';
        $currentPage = 'assignments';

        require __DIR__ . '/../views/assignments/rules/form.php';
    }

    /**
     * Update a rule.
     *
     * @param int $id
     * @return void
     */
    public function updateRule(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_rules');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::set('Invalid request.', 'error');
            header('Location: ' . url("/assignments/rules/edit/{$id}"));
            exit;
        }

        $data = $this->sanitizeRuleInput($_POST);
        $errors = $this->validateRuleInput($data);

        if (!empty($errors)) {
            $rule = array_merge($this->assignmentModel->getRuleById($id) ?? [], $data);
            $rule['id'] = $id;
            $sources = $this->leadModel->getSources();
            $agents = $this->assignmentModel->getAvailableAgents();
            $csrfToken = AuthController::generateCsrfToken();
            $pageTitle = 'Edit Assignment Rule';
            $currentPage = 'assignments';
            require __DIR__ . '/../views/assignments/rules/form.php';
            return;
        }

        if ($this->assignmentModel->updateRule($id, $data)) {
            Flash::set('Assignment rule updated successfully.');
        } else {
            Flash::set('Failed to update rule.', 'error');
        }

        header('Location: ' . url('/assignments/rules'));
        exit;
    }

    /**
     * Delete a rule.
     *
     * @param int $id
     * @return void
     */
    public function deleteRule(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_rules');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::set('Invalid request.', 'error');
            header('Location: ' . url('/assignments/rules'));
            exit;
        }

        if ($this->assignmentModel->deleteRule($id)) {
            Flash::set('Assignment rule deleted.');
        } else {
            Flash::set('Failed to delete rule.', 'error');
        }

        header('Location: ' . url('/assignments/rules'));
        exit;
    }

    // ====================================================================
    // TERRITORIES CRUD
    // ====================================================================

    /**
     * List all territories.
     *
     * @return void
     */
    public function territories(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.assign');

        $territories = $this->assignmentModel->getTerritories();
        $csrfToken = AuthController::generateCsrfToken();

        $pageTitle = 'Territories';
        $currentPage = 'assignments';

        require __DIR__ . '/../views/assignments/territories/index.php';
    }

    /**
     * Show create territory form.
     *
     * @return void
     */
    public function createTerritory(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_territories');

        $territory = [];
        $errors = [];
        $csrfToken = AuthController::generateCsrfToken();

        $pageTitle = 'Create Territory';
        $currentPage = 'assignments';

        require __DIR__ . '/../views/assignments/territories/form.php';
    }

    /**
     * Store a territory.
     *
     * @return void
     */
    public function storeTerritory(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_territories');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::set('Invalid request.', 'error');
            header('Location: ' . url('/assignments/territories/create'));
            exit;
        }

        $data = $this->sanitizeTerritoryInput($_POST);
        $errors = $this->validateTerritoryInput($data);

        if (!empty($errors)) {
            $territory = $data;
            $csrfToken = AuthController::generateCsrfToken();
            $pageTitle = 'Create Territory';
            $currentPage = 'assignments';
            require __DIR__ . '/../views/assignments/territories/form.php';
            return;
        }

        $id = $this->assignmentModel->createTerritory($data);

        if ($id) {
            Flash::set('Territory created successfully.');
        } else {
            Flash::set('Failed to create territory.', 'error');
        }

        header('Location: ' . url('/assignments/territories'));
        exit;
    }

    /**
     * Show edit territory form.
     *
     * @param int $id
     * @return void
     */
    public function editTerritory(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_territories');

        $territory = $this->assignmentModel->getTerritoryById($id);
        if (!$territory) {
            Flash::set('Territory not found.', 'error');
            header('Location: ' . url('/assignments/territories'));
            exit;
        }

        // Add available agents for the agent management section
        $territory['available_agents'] = $this->assignmentModel->getAvailableAgents();

        $errors = [];
        $csrfToken = AuthController::generateCsrfToken();

        $pageTitle = 'Edit Territory';
        $currentPage = 'assignments';

        require __DIR__ . '/../views/assignments/territories/form.php';
    }

    /**
     * Update a territory.
     *
     * @param int $id
     * @return void
     */
    public function updateTerritory(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_territories');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::set('Invalid request.', 'error');
            header('Location: ' . url("/assignments/territories/edit/{$id}"));
            exit;
        }

        $data = $this->sanitizeTerritoryInput($_POST);
        $errors = $this->validateTerritoryInput($data);

        if (!empty($errors)) {
            $territory = array_merge($this->assignmentModel->getTerritoryById($id) ?? [], $data);
            $territory['id'] = $id;
            $csrfToken = AuthController::generateCsrfToken();
            $pageTitle = 'Edit Territory';
            $currentPage = 'assignments';
            require __DIR__ . '/../views/assignments/territories/form.php';
            return;
        }

        if ($this->assignmentModel->updateTerritory($id, $data)) {
            Flash::set('Territory updated successfully.');
        } else {
            Flash::set('Failed to update territory.', 'error');
        }

        header('Location: ' . url('/assignments/territories'));
        exit;
    }

    /**
     * Delete a territory.
     *
     * @param int $id
     * @return void
     */
    public function deleteTerritory(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_territories');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::set('Invalid request.', 'error');
            header('Location: ' . url('/assignments/territories'));
            exit;
        }

        if ($this->assignmentModel->deleteTerritory($id)) {
            Flash::set('Territory deleted.');
        } else {
            Flash::set('Failed to delete territory.', 'error');
        }

        header('Location: ' . url('/assignments/territories'));
        exit;
    }

    /**
     * Add/remove agents from a territory.
     *
     * @return void
     */
    public function manageAgents(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_territories');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::set('Invalid request.', 'error');
            header('Location: ' . url('/assignments/territories'));
            exit;
        }

        $action = $_POST['action'] ?? '';
        $territoryId = (int) ($_POST['territory_id'] ?? 0);
        $userId = (int) ($_POST['user_id'] ?? 0);

        if ($territoryId <= 0 || $userId <= 0) {
            Flash::set('Invalid territory or user.', 'error');
            header('Location: ' . url('/assignments/territories'));
            exit;
        }

        if ($action === 'add') {
            $isPrimary = !empty($_POST['is_primary']);
            $maxLeads = !empty($_POST['max_leads']) ? (int) $_POST['max_leads'] : null;
            $this->assignmentModel->addAgentToTerritory($territoryId, $userId, $isPrimary, $maxLeads);
            Flash::set('Agent added to territory.');
        } elseif ($action === 'remove') {
            $this->assignmentModel->removeAgentFromTerritory($territoryId, $userId);
            Flash::set('Agent removed from territory.');
        }

        header('Location: ' . url("/assignments/territories/edit/{$territoryId}"));
        exit;
    }

    // ====================================================================
    // CAPACITY MANAGEMENT
    // ====================================================================

    /**
     * Show agent capacity overview.
     *
     * @return void
     */
    public function capacity(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.assign');

        $capacities = $this->assignmentModel->getAllAgentCapacities();
        $csrfToken = AuthController::generateCsrfToken();

        $pageTitle = 'Agent Capacity';
        $currentPage = 'assignments';

        require __DIR__ . '/../views/assignments/capacity.php';
    }

    /**
     * Update agent capacity settings.
     *
     * @return void
     */
    public function updateCapacity(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_capacity');

        header('Content-Type: application/json');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
            return;
        }

        $userId = (int) ($_POST['user_id'] ?? 0);
        if ($userId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid user ID.']);
            return;
        }

        $settings = [
            'max_active_leads'      => max(1, (int) ($_POST['max_active_leads'] ?? 50)),
            'max_daily_assignments' => max(1, (int) ($_POST['max_daily_assignments'] ?? 20)),
            'is_available'          => !empty($_POST['is_available']) ? 1 : 0,
            'availability_note'     => trim($_POST['availability_note'] ?? ''),
        ];

        $result = $this->assignmentModel->updateAgentCapacity($userId, $settings);

        echo json_encode([
            'success' => $result,
            'message' => $result ? 'Capacity updated.' : 'Failed to update capacity.',
        ]);
    }

    /**
     * Recalculate all agent capacities.
     *
     * @return void
     */
    public function recalculate(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('assignments.manage_capacity');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            Flash::set('Invalid request.', 'error');
            header('Location: ' . url('/assignments/capacity'));
            exit;
        }

        $this->assignmentModel->recalculateAllCapacities();

        Flash::set('Agent capacities recalculated.');
        header('Location: ' . url('/assignments/capacity'));
        exit;
    }

    // ====================================================================
    // PRIVATE HELPERS
    // ====================================================================

    /**
     * Sanitize rule input from POST data.
     *
     * @param array $input
     * @return array
     */
    private function sanitizeRuleInput(array $input): array
    {
        // Build conditions JSON
        $conditions = [];
        if (!empty($input['source_ids'])) {
            $conditions['source_ids'] = array_map('intval', (array) $input['source_ids']);
        }
        if (!empty($input['priorities'])) {
            $conditions['priorities'] = (array) $input['priorities'];
        }
        if (!empty($input['capture_sources'])) {
            $conditions['capture_sources'] = (array) $input['capture_sources'];
        }

        // Build config JSON based on strategy
        $config = [];
        $strategy = $input['strategy'] ?? 'round_robin';

        if (!empty($input['agent_ids'])) {
            $config['agent_ids'] = array_map('intval', (array) $input['agent_ids']);
        }

        switch ($strategy) {
            case 'round_robin':
                $config['skip_inactive'] = !empty($input['skip_inactive']);
                $config['skip_at_capacity'] = !empty($input['skip_at_capacity']);
                break;
            case 'load_based':
                $config['max_active_leads'] = (int) ($input['config_max_active_leads'] ?? 50);
                $config['weight_by_priority'] = !empty($input['weight_by_priority']);
                break;
            case 'territory_based':
                $config['fallback_strategy'] = $input['fallback_strategy'] ?? 'round_robin';
                break;
            case 'manual':
                $config['notify_managers'] = !empty($input['notify_managers']);
                break;
        }

        return [
            'name'        => trim($input['name'] ?? ''),
            'description' => trim($input['description'] ?? ''),
            'strategy'    => $strategy,
            'is_active'   => isset($input['is_active']) ? 1 : 0,
            'is_default'  => !empty($input['is_default']) ? 1 : 0,
            'priority'    => (int) ($input['priority'] ?? 0),
            'conditions'  => !empty($conditions) ? $conditions : null,
            'config'      => !empty($config) ? $config : null,
        ];
    }

    /**
     * Validate rule input.
     *
     * @param array $data
     * @return array Errors
     */
    private function validateRuleInput(array $data): array
    {
        $errors = [];
        if (empty($data['name'])) {
            $errors[] = 'Rule name is required.';
        }
        if (!in_array($data['strategy'], ['round_robin', 'load_based', 'territory_based', 'manual'])) {
            $errors[] = 'Invalid strategy.';
        }
        return $errors;
    }

    /**
     * Sanitize territory input from POST data.
     *
     * @param array $input
     * @return array
     */
    private function sanitizeTerritoryInput(array $input): array
    {
        // Parse patterns from textarea (one per line)
        $patternsText = trim($input['patterns'] ?? '');
        $patterns = array_filter(array_map('trim', explode("\n", $patternsText)));
        $matchType = $input['match_type'] ?? 'contains';

        return [
            'name'           => trim($input['name'] ?? ''),
            'description'    => trim($input['description'] ?? ''),
            'type'           => $input['type'] ?? 'region',
            'match_field'    => $input['match_field'] ?? 'company',
            'match_patterns' => json_encode(['patterns' => array_values($patterns), 'match_type' => $matchType]),
            'is_active'      => isset($input['is_active']) ? 1 : 0,
        ];
    }

    /**
     * Validate territory input.
     *
     * @param array $data
     * @return array Errors
     */
    private function validateTerritoryInput(array $data): array
    {
        $errors = [];
        if (empty($data['name'])) {
            $errors[] = 'Territory name is required.';
        }
        $patterns = json_decode($data['match_patterns'], true);
        if (empty($patterns['patterns'])) {
            $errors[] = 'At least one match pattern is required.';
        }
        return $errors;
    }
}
