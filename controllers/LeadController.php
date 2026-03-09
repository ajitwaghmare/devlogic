<?php

/**
 * Lead Controller
 *
 * Manages all lead CRUD operations, search, filtering, pagination,
 * bulk actions, and activity logging through the Lead model.
 *
 * @package LeadManagement\Controllers
 */

require_once __DIR__ . '/../models/Lead.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/LeadAssignment.php';
require_once __DIR__ . '/../controllers/AuthController.php';

class LeadController
{
    /** @var Lead Lead model instance */
    private $leadModel;

    /** @var User User model instance */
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
        $this->leadModel = new Lead($db);
        $this->userModel = new User($db);
    }

    /**
     * Display the leads list with search, filters, and pagination.
     *
     * @return void
     */
    public function index(): void
    {
        AuthController::requireAuth();

        // Collect filter parameters from GET
        $filters = [
            'search'     => trim($_GET['search'] ?? ''),
            'status'     => $_GET['status'] ?? '',
            'source'     => $_GET['source'] ?? '',
            'priority'   => $_GET['priority'] ?? '',
            'date_from'  => $_GET['date_from'] ?? '',
            'date_to'    => $_GET['date_to'] ?? '',
            'sort_by'    => $_GET['sort_by'] ?? 'created_at',
            'sort_order' => $_GET['sort_order'] ?? 'DESC',
            'page'       => (int) ($_GET['page'] ?? 1),
            'per_page'   => (int) ($_GET['per_page'] ?? Lead::DEFAULT_PER_PAGE),
        ];

        $result = $this->leadModel->getFiltered($filters);

        $leads    = $result['leads'];
        $total    = $result['total'];
        $pages    = $result['pages'];
        $page     = $result['page'];
        $perPage  = $result['per_page'];

        // For the status/source/priority filter dropdowns (from DB lookup tables)
        $statuses   = $this->leadModel->getStatuses();
        $sources    = $this->leadModel->getSources();
        $priorities = Lead::PRIORITIES;

        $csrfToken = AuthController::generateCsrfToken();

        // Flash message
        $message = $_SESSION['flash_message'] ?? '';
        $messageType = $_SESSION['flash_type'] ?? 'success';
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);

        $pageTitle = 'Leads';
        $currentPage = 'leads';

        require __DIR__ . '/../views/leads/index.php';
    }

    /**
     * Display the create lead form.
     *
     * @return void
     */
    public function create(): void
    {
        AuthController::requireAuth();

        $lead = [];
        $errors = [];
        $users = $this->userModel->getAllUsers();
        $statuses   = $this->leadModel->getStatuses();
        $sources    = $this->leadModel->getSources();
        $priorities = Lead::PRIORITIES;
        $csrfToken  = AuthController::generateCsrfToken();

        $pageTitle = 'Add New Lead';
        $currentPage = 'leads';

        require __DIR__ . '/../views/leads/create.php';
    }

    /**
     * Process the create lead form submission.
     *
     * @return void
     */
    public function store(): void
    {
        AuthController::requireAuth();

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->flash('Invalid request. Please try again.', 'error');
            header('Location: ' . url('/leads/create'));
            exit;
        }

        $data = $this->sanitizeLeadInput($_POST);
        $data['created_by'] = AuthController::getUserId();
        $data['capture_source'] = 'manual';

        $errors = $this->validateLeadInput($data);

        if (!empty($errors)) {
            $lead = $data;
            $users = $this->userModel->getAllUsers();
            $statuses   = $this->leadModel->getStatuses();
            $sources    = $this->leadModel->getSources();
            $priorities = Lead::PRIORITIES;
            $csrfToken  = AuthController::generateCsrfToken();
            $pageTitle  = 'Add New Lead';
            $currentPage = 'leads';
            require __DIR__ . '/../views/leads/create.php';
            return;
        }

        // Duplicate detection by email
        $forceCreate = !empty($_POST['force_create']);
        if (!$forceCreate && !empty($data['email'])) {
            $existing = $this->leadModel->findByEmail($data['email']);
            if ($existing) {
                $existingId = (int) $existing['id'];
                $existingName = trim(($existing['first_name'] ?? '') . ' ' . ($existing['last_name'] ?? ''));
                $viewUrl = url('/leads/view/' . $existingId);
                $this->flash(
                    "A lead with this email already exists: <a href=\"$viewUrl\">$existingName (Lead #$existingId)</a>. Submit again to create anyway.",
                    'warning'
                );

                $lead = $data;
                $lead['force_create'] = 1;
                $users = $this->userModel->getAllUsers();
                $statuses   = $this->leadModel->getStatuses();
                $sources    = $this->leadModel->getSources();
                $priorities = Lead::PRIORITIES;
                $csrfToken  = AuthController::generateCsrfToken();
                $pageTitle  = 'Add New Lead';
                $currentPage = 'leads';
                require __DIR__ . '/../views/leads/create.php';
                return;
            }
        }

        $leadId = $this->leadModel->create($data);

        if ($leadId) {
            // Log activity
            $leadName = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
            $this->leadModel->logActivity(
                $leadId,
                AuthController::getUserId(),
                'lead_created',
                'Lead Created',
                "Lead '$leadName' was created."
            );

            // Auto-assign if no agent was selected
            if (empty($data['assigned_to'])) {
                $assignmentModel = new LeadAssignment($this->db);
                $createdLead = $this->leadModel->findById($leadId);
                if ($createdLead) {
                    $assignmentModel->autoAssign($leadId, $createdLead);
                }
            }

            $this->flash('Lead added successfully!');
            header('Location: ' . url('/leads'));
            exit;
        }

        $this->flash('Failed to create lead.', 'error');
        header('Location: ' . url('/leads/create'));
        exit;
    }

    /**
     * Display the edit lead form.
     *
     * @param int $id Lead ID
     * @return void
     */
    public function edit(int $id): void
    {
        AuthController::requireAuth();

        $lead = $this->leadModel->findById($id);

        if (!$lead) {
            $this->flash('Lead not found.', 'error');
            header('Location: ' . url('/leads'));
            exit;
        }

        $errors = [];
        $users = $this->userModel->getAllUsers();
        $statuses   = $this->leadModel->getStatuses();
        $sources    = $this->leadModel->getSources();
        $priorities = Lead::PRIORITIES;
        $csrfToken  = AuthController::generateCsrfToken();

        $pageTitle = 'Edit Lead';
        $currentPage = 'leads';

        require __DIR__ . '/../views/leads/edit.php';
    }

    /**
     * Process the edit lead form submission.
     *
     * @param int $id Lead ID
     * @return void
     */
    public function update(int $id): void
    {
        AuthController::requireAuth();

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->flash('Invalid request.', 'error');
            header('Location: ' . url("/leads/edit/$id"));
            exit;
        }

        $existingLead = $this->leadModel->findById($id);
        if (!$existingLead) {
            $this->flash('Lead not found.', 'error');
            header('Location: ' . url('/leads'));
            exit;
        }

        $data = $this->sanitizeLeadInput($_POST);
        $errors = $this->validateLeadInput($data);

        if (!empty($errors)) {
            $lead = array_merge($existingLead, $data);
            $lead['id'] = $id;
            $users = $this->userModel->getAllUsers();
            $statuses   = $this->leadModel->getStatuses();
            $sources    = $this->leadModel->getSources();
            $priorities = Lead::PRIORITIES;
            $csrfToken  = AuthController::generateCsrfToken();
            $pageTitle  = 'Edit Lead';
            $currentPage = 'leads';
            require __DIR__ . '/../views/leads/edit.php';
            return;
        }

        if ($this->leadModel->update($id, $data)) {
            // Log changes
            $changes = $this->detectChanges($existingLead, $data);
            if (!empty($changes)) {
                $this->leadModel->logActivity(
                    $id,
                    AuthController::getUserId(),
                    'lead_updated',
                    'Lead Updated',
                    "Changes: " . implode(', ', $changes)
                );
            }

            $this->flash('Lead updated successfully!');
        } else {
            $this->flash('Failed to update lead.', 'error');
        }

        header('Location: ' . url('/leads'));
        exit;
    }

    /**
     * Display a single lead's detail page with activity timeline.
     *
     * @param int $id Lead ID
     * @return void
     */
    public function view(int $id): void
    {
        AuthController::requireAuth();

        $lead = $this->leadModel->findById($id);

        if (!$lead) {
            $this->flash('Lead not found.', 'error');
            header('Location: ' . url('/leads'));
            exit;
        }

        $activities = $this->leadModel->getActivities($id);
        $notes      = $this->leadModel->getNotes($id);
        $csrfToken  = AuthController::generateCsrfToken();

        // Assignment history for this lead
        $assignmentHistory = [];
        $assignmentAgents = [];
        if (AccessControl::hasPermission('leads.assign')) {
            $assignmentModel = new LeadAssignment($this->db);
            $assignmentHistory = $assignmentModel->getHistoryForLead($id);
            $assignmentAgents = $assignmentModel->getAvailableAgents();
        }

        $leadDisplayName = trim(($lead['first_name'] ?? '') . ' ' . ($lead['last_name'] ?? ''));
        $pageTitle = 'Lead Details - ' . htmlspecialchars($leadDisplayName, ENT_QUOTES, 'UTF-8');
        $currentPage = 'leads';

        require __DIR__ . '/../views/leads/view.php';
    }

    /**
     * Delete a lead by ID.
     *
     * @param int $id Lead ID
     * @return void
     */
    public function delete(int $id): void
    {
        AuthController::requireAuth();

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->flash('Invalid request.', 'error');
            header('Location: ' . url('/leads'));
            exit;
        }

        $lead = $this->leadModel->findById($id);

        if ($lead && $this->leadModel->delete($id)) {
            $this->flash('Lead deleted successfully!');
        } else {
            $this->flash('Failed to delete lead.', 'error');
        }

        header('Location: ' . url('/leads'));
        exit;
    }

    /**
     * Handle bulk actions (delete or status update).
     *
     * @return void
     */
    public function bulk(): void
    {
        AuthController::requireAuth();

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->flash('Invalid request.', 'error');
            header('Location: ' . url('/leads'));
            exit;
        }

        $action = $_POST['bulk_action'] ?? '';
        $ids = array_map('intval', $_POST['lead_ids'] ?? []);

        if (empty($ids)) {
            $this->flash('No leads selected.', 'error');
            header('Location: ' . url('/leads'));
            exit;
        }

        switch ($action) {
            case 'delete':
                $count = $this->leadModel->deleteMultiple($ids);
                $this->flash("$count lead(s) deleted successfully!");
                break;

            case 'status_update':
                $status = $_POST['bulk_status'] ?? '';
                $statusId = $this->leadModel->getStatusIdByName($status);
                if ($statusId !== null) {
                    $count = $this->leadModel->updateMultipleStatus($ids, $status);
                    $this->flash("$count lead(s) status updated to $status!");
                } else {
                    $this->flash('Invalid status.', 'error');
                }
                break;

            default:
                $this->flash('Invalid action.', 'error');
        }

        header('Location: ' . url('/leads'));
        exit;
    }

    /**
     * AJAX endpoint: Update lead status without page reload.
     * Returns JSON response.
     *
     * @return void
     */
    public function ajaxUpdateStatus(): void
    {
        AuthController::requireAuth();

        header('Content-Type: application/json');

        $id     = (int) ($_POST['id'] ?? 0);
        $status = trim($_POST['status'] ?? '');

        $statusId = ($id > 0 && $status !== '') ? $this->leadModel->getStatusIdByName($status) : null;
        if ($id <= 0 || $statusId === null) {
            echo json_encode(['success' => false, 'message' => 'Invalid parameters.']);
            return;
        }

        $lead = $this->leadModel->findById($id);
        if (!$lead) {
            echo json_encode(['success' => false, 'message' => 'Lead not found.']);
            return;
        }

        $oldStatus = $lead['status_name'] ?? 'Unknown';

        if ($this->leadModel->updateStatusById($id, $statusId)) {
            // Log activity
            $this->leadModel->logActivity(
                $id,
                AuthController::getUserId(),
                'status_changed',
                'Status Changed',
                "Status changed from '$oldStatus' to '$status'."
            );

            echo json_encode(['success' => true, 'message' => 'Status updated successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update status.']);
        }
    }

    // ------------------------------------------------------------------
    // Private Helper Methods
    // ------------------------------------------------------------------

    /**
     * Sanitize lead input from POST data.
     *
     * @param array $input Raw POST data
     * @return array Sanitized data
     */
    private function sanitizeLeadInput(array $input): array
    {
        return [
            'first_name'      => trim($input['first_name'] ?? ''),
            'last_name'       => trim($input['last_name'] ?? ''),
            'email'           => trim($input['email'] ?? ''),
            'phone'           => trim($input['phone'] ?? ''),
            'company'         => trim($input['company'] ?? ''),
            'job_title'       => trim($input['job_title'] ?? ''),
            'website'         => trim($input['website'] ?? ''),
            'source_id'       => !empty($input['source_id']) ? (int) $input['source_id'] : null,
            'source'          => $input['source'] ?? null,
            'status_id'       => !empty($input['status_id']) ? (int) $input['status_id'] : null,
            'status'          => $input['status'] ?? null,
            'priority'        => $input['priority'] ?? 'Medium',
            'estimated_value' => $input['estimated_value'] ?? null,
            'notes'           => trim($input['notes'] ?? ''),
            'assigned_to'     => $input['assigned_to'] ?? null,
        ];
    }

    /**
     * Validate lead input data.
     *
     * @param array $data Sanitized lead data
     * @return array Array of error messages (empty if valid)
     */
    private function validateLeadInput(array $data): array
    {
        $errors = [];

        if (empty($data['first_name'])) {
            $errors[] = 'First name is required.';
        }
        if (empty($data['email']) || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email is required.';
        }
        // Validate source against DB lookup table
        if (!empty($data['source_id'])) {
            $sourceName = $this->leadModel->getSourceName((int) $data['source_id']);
            if ($sourceName === null) {
                $errors[] = 'Invalid source.';
            }
        }
        // Validate status against DB lookup table
        if (!empty($data['status_id'])) {
            $statusName = $this->leadModel->getStatusName((int) $data['status_id']);
            if ($statusName === null) {
                $errors[] = 'Invalid status.';
            }
        }
        if (!empty($data['priority']) && !in_array($data['priority'], Lead::PRIORITIES, true)) {
            $errors[] = 'Invalid priority.';
        }

        return $errors;
    }

    /**
     * Detect which fields changed between existing and new data.
     *
     * @param array $existing Existing lead record
     * @param array $newData  New data from form
     * @return array Array of changed field descriptions
     */
    private function detectChanges(array $existing, array $newData): array
    {
        $changes = [];
        $fields = ['first_name', 'last_name', 'email', 'phone', 'company', 'job_title', 'website',
                   'source_id', 'status_id', 'priority', 'estimated_value', 'notes', 'assigned_to'];

        foreach ($fields as $field) {
            $oldVal = $existing[$field] ?? '';
            $newVal = $newData[$field] ?? '';

            if ((string) $oldVal !== (string) $newVal) {
                $changes[] = "$field: '$oldVal' → '$newVal'";
            }
        }

        return $changes;
    }

    /**
     * Set a flash message in the session.
     *
     * @param string $message
     * @param string $type    'success' or 'error'
     * @return void
     */
    private function flash(string $message, string $type = 'success'): void
    {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type']    = $type;
    }
}
