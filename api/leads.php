<?php

/**
 * Lead Management System - REST API
 *
 * Provides JSON endpoints for lead CRUD operations.
 * Supports GET, POST, PUT, DELETE methods.
 * Authenticated via X-API-Key header.
 *
 * Endpoints:
 *   GET    /api/leads.php              List leads (supports ?status=, ?search=, ?page=, ?limit=)
 *   GET    /api/leads.php?id={id}      Get single lead
 *   POST   /api/leads.php              Create lead
 *   PUT    /api/leads.php?id={id}      Update lead
 *   DELETE /api/leads.php?id={id}      Delete lead
 *
 * @package LeadManagement\API
 */

// ---------------------------------------------------------------
// Headers
// ---------------------------------------------------------------
header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

// ---------------------------------------------------------------
// Bootstrap
// ---------------------------------------------------------------
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Lead.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/LeadAssignment.php';
require_once __DIR__ . '/../helpers/AuditLog.php';

$db = Database::getConnection();
$leadModel = new Lead($db);
$userModel = new User($db);

// ---------------------------------------------------------------
// API Key Authentication
// ---------------------------------------------------------------
$apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';

if (empty($apiKey)) {
    sendResponse(401, false, 'Missing API key. Provide X-API-Key header.');
}

$apiUser = $userModel->validateApiKey($apiKey);

if (!$apiUser) {
    sendResponse(403, false, 'Invalid or inactive API key.');
}

// ---------------------------------------------------------------
// Routing
// ---------------------------------------------------------------
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;

// Detect batch endpoint: /api/leads/batch
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$isBatch = (strpos($requestUri, '/api/leads/batch') !== false);

try {
    if ($isBatch && $method === 'POST') {
        handleBatchCreate($leadModel, $apiUser);
    } elseif ($method === 'GET') {
        if ($id) {
            handleGetSingle($leadModel, $id);
        } else {
            handleGetList($leadModel);
        }
    } elseif ($method === 'POST') {
        handleCreate($leadModel, $apiUser);
    } elseif ($method === 'PUT') {
        if (!$id) {
            sendResponse(400, false, 'Missing lead ID. Use ?id={id} query parameter.');
        }
        handleUpdate($leadModel, $id, $apiUser);
    } elseif ($method === 'DELETE') {
        if (!$id) {
            sendResponse(400, false, 'Missing lead ID. Use ?id={id} query parameter.');
        }
        handleDelete($leadModel, $id, $apiUser);
    } else {
        sendResponse(405, false, 'Method not allowed. Use GET, POST, PUT, or DELETE.');
    }
} catch (Exception $e) {
    error_log('API Error: ' . $e->getMessage());
    sendResponse(500, false, 'Internal server error.');
}

// ---------------------------------------------------------------
// Handler Functions
// ---------------------------------------------------------------

/**
 * GET: Retrieve a single lead by ID.
 *
 * @param Lead $model
 * @param int  $id
 */
function handleGetSingle(Lead $model, int $id): void
{
    $lead = $model->findById($id);

    if (!$lead) {
        sendResponse(404, false, "Lead with ID $id not found.");
    }

    sendResponse(200, true, 'Lead retrieved.', $lead);
}

/**
 * GET: Retrieve a list of leads with optional filters and pagination.
 *
 * @param Lead $model
 */
function handleGetList(Lead $model): void
{
    $filters = [
        'search'     => trim($_GET['search'] ?? ''),
        'status'     => $_GET['status'] ?? '',
        'source'     => $_GET['source'] ?? '',
        'priority'   => $_GET['priority'] ?? '',
        'sort_by'    => $_GET['sort_by'] ?? 'created_at',
        'sort_order' => $_GET['sort_order'] ?? 'DESC',
        'page'       => (int) ($_GET['page'] ?? 1),
        'per_page'   => (int) ($_GET['limit'] ?? Lead::DEFAULT_PER_PAGE),
    ];

    $result = $model->getFiltered($filters);

    sendResponse(200, true, 'Leads retrieved.', [
        'leads'    => $result['leads'],
        'total'    => $result['total'],
        'page'     => $result['page'],
        'per_page' => $result['per_page'],
        'pages'    => $result['pages'],
    ]);
}

/**
 * POST: Create a new lead.
 *
 * @param Lead  $model
 * @param array $apiUser Authenticated user from API key
 */
function handleCreate(Lead $model, array $apiUser): void
{
    $input = getJsonInput();

    // Validate required fields
    $errors = validateLeadInput($input);
    if (!empty($errors)) {
        sendResponse(400, false, 'Validation failed.', ['errors' => $errors]);
    }

    // Duplicate check
    $checkDuplicate = !empty($input['check_duplicate']);
    $forceCreate = !empty($input['force_create']);

    if ($checkDuplicate && !$forceCreate) {
        $existing = $model->findByEmail(trim($input['email']));
        if ($existing) {
            sendResponse(409, false, 'A lead with this email already exists.', [
                'existing_lead_id' => (int) $existing['id'],
            ]);
        }
    }

    $captureSource = $input['capture_source'] ?? 'api';

    $data = [
        'name'           => trim($input['name']),
        'email'          => trim($input['email']),
        'phone'          => trim($input['phone'] ?? ''),
        'company'        => trim($input['company'] ?? ''),
        'source'         => $input['source'] ?? 'Website',
        'status'         => $input['status'] ?? 'New',
        'priority'       => $input['priority'] ?? 'Medium',
        'notes'          => trim($input['notes'] ?? ''),
        'assigned_to'    => $input['assigned_to'] ?? null,
        'created_by'     => $apiUser['id'],
        'capture_source' => $captureSource,
    ];

    $leadId = $model->create($data);

    if ($leadId) {
        $model->logActivity($leadId, $apiUser['id'], 'lead_created', 'Lead Created (API)',
            "Created via API by {$apiUser['username']}.",
            ['capture_source' => $captureSource]);

        // Auto-assign if no agent was specified
        if (empty($data['assigned_to'])) {
            $assignmentModel = new LeadAssignment($db);
            $createdLead = $model->findById($leadId);
            if ($createdLead) {
                $assignmentModel->autoAssign($leadId, $createdLead);
            }
        }

        $lead = $model->findById($leadId);
        sendResponse(201, true, 'Lead created.', $lead);
    }

    sendResponse(500, false, 'Failed to create lead.');
}

/**
 * POST: Batch create leads.
 *
 * @param Lead  $model
 * @param array $apiUser
 */
function handleBatchCreate(Lead $model, array $apiUser): void
{
    $input = getJsonInput();

    if (!isset($input['leads']) || !is_array($input['leads'])) {
        sendResponse(400, false, 'Request must contain a "leads" array.');
    }

    $leads = $input['leads'];
    if (count($leads) > 100) {
        sendResponse(400, false, 'Maximum 100 leads per batch.');
    }

    if (empty($leads)) {
        sendResponse(400, false, 'No leads provided.');
    }

    $results = [];
    $createdCount = 0;
    $failedCount = 0;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    foreach ($leads as $index => $leadInput) {
        $errors = validateLeadInput($leadInput);

        if (!empty($errors)) {
            $failedCount++;
            $results[] = [
                'index'   => $index,
                'success' => false,
                'errors'  => $errors,
            ];
            continue;
        }

        // Duplicate check if requested
        $checkDuplicate = !empty($leadInput['check_duplicate']);
        $forceCreate = !empty($leadInput['force_create']);
        if ($checkDuplicate && !$forceCreate) {
            $existing = $model->findByEmail(trim($leadInput['email']));
            if ($existing) {
                $failedCount++;
                $results[] = [
                    'index'   => $index,
                    'success' => false,
                    'errors'  => ['Duplicate email: existing lead #' . $existing['id']],
                ];
                continue;
            }
        }

        $captureSource = $leadInput['capture_source'] ?? 'api';

        $data = [
            'name'           => trim($leadInput['name']),
            'email'          => trim($leadInput['email']),
            'phone'          => trim($leadInput['phone'] ?? ''),
            'company'        => trim($leadInput['company'] ?? ''),
            'source'         => $leadInput['source'] ?? 'Website',
            'status'         => $leadInput['status'] ?? 'New',
            'priority'       => $leadInput['priority'] ?? 'Medium',
            'notes'          => trim($leadInput['notes'] ?? ''),
            'assigned_to'    => $leadInput['assigned_to'] ?? null,
            'created_by'     => $apiUser['id'],
            'capture_source' => $captureSource,
        ];

        $leadId = $model->create($data);

        if ($leadId) {
            $createdCount++;
            $model->logActivity($leadId, $apiUser['id'], 'lead_created', 'Lead Created (API Batch)',
                "Batch import via API by {$apiUser['username']}.",
                ['capture_source' => $captureSource, 'batch_index' => $index]);

            // Auto-assign if no agent was specified
            if (empty($data['assigned_to'])) {
                $assignmentModel = new LeadAssignment($db);
                $createdLead = $model->findById($leadId);
                if ($createdLead) {
                    $assignmentModel->autoAssign($leadId, $createdLead);
                }
            }

            $results[] = [
                'index'   => $index,
                'success' => true,
                'id'      => $leadId,
                'message' => 'Created',
            ];
        } else {
            $failedCount++;
            $results[] = [
                'index'   => $index,
                'success' => false,
                'errors'  => ['Failed to create lead.'],
            ];
        }
    }

    // Audit log
    AuditLog::log('lead_batch_created', $apiUser['id'], 'leads', null, null, [
        'count'   => $createdCount,
        'failed'  => $failedCount,
        'total'   => count($leads),
        'ip'      => $ip,
    ]);

    sendResponse(200, true, 'Batch processed.', [
        'total'   => count($leads),
        'created' => $createdCount,
        'failed'  => $failedCount,
        'results' => $results,
    ]);
}

/**
 * PUT: Update an existing lead.
 *
 * @param Lead  $model
 * @param int   $id
 * @param array $apiUser
 */
function handleUpdate(Lead $model, int $id, array $apiUser): void
{
    $existing = $model->findById($id);
    if (!$existing) {
        sendResponse(404, false, "Lead with ID $id not found.");
    }

    $input = getJsonInput();

    // Merge with existing data for partial updates
    $data = [
        'name'        => trim($input['name'] ?? $existing['name']),
        'email'       => trim($input['email'] ?? $existing['email']),
        'phone'       => trim($input['phone'] ?? $existing['phone'] ?? ''),
        'company'     => trim($input['company'] ?? $existing['company'] ?? ''),
        'source'      => $input['source'] ?? $existing['source'],
        'status'      => $input['status'] ?? $existing['status'],
        'priority'    => $input['priority'] ?? $existing['priority'],
        'notes'       => trim($input['notes'] ?? $existing['notes'] ?? ''),
        'assigned_to' => $input['assigned_to'] ?? $existing['assigned_to'],
    ];

    if ($model->update($id, $data)) {
        $model->logActivity($id, $apiUser['id'], 'Lead Updated (API)', "Updated via API by {$apiUser['username']}.");
        $lead = $model->findById($id);
        sendResponse(200, true, 'Lead updated.', $lead);
    }

    sendResponse(500, false, 'Failed to update lead.');
}

/**
 * DELETE: Delete a lead by ID.
 *
 * @param Lead  $model
 * @param int   $id
 * @param array $apiUser
 */
function handleDelete(Lead $model, int $id, array $apiUser): void
{
    $existing = $model->findById($id);
    if (!$existing) {
        sendResponse(404, false, "Lead with ID $id not found.");
    }

    if ($model->delete($id)) {
        sendResponse(200, true, "Lead #$id deleted.");
    }

    sendResponse(500, false, 'Failed to delete lead.');
}

// ---------------------------------------------------------------
// Utility Functions
// ---------------------------------------------------------------

/**
 * Parse JSON body from request.
 *
 * @return array
 */
function getJsonInput(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);

    if (!is_array($data)) {
        sendResponse(400, false, 'Invalid or missing JSON body.');
    }

    return $data;
}

/**
 * Validate required lead input fields.
 *
 * @param array $input
 * @return array Errors
 */
function validateLeadInput(array $input): array
{
    $errors = [];

    if (empty(trim($input['name'] ?? ''))) {
        $errors[] = 'name is required.';
    }
    if (empty(trim($input['email'] ?? '')) || !filter_var($input['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email is required.';
    }
    if (!empty($input['priority']) && !in_array($input['priority'], Lead::PRIORITIES, true)) {
        $errors[] = 'Invalid priority value.';
    }

    return $errors;
}

/**
 * Send a JSON response and exit.
 *
 * @param int         $statusCode HTTP status code
 * @param bool        $success    Success flag
 * @param string      $message    Response message
 * @param mixed|null  $data       Response data
 */
function sendResponse(int $statusCode, bool $success, string $message, $data = null): void
{
    http_response_code($statusCode);

    $response = [
        'success' => $success,
        'message' => $message,
    ];

    if ($data !== null) {
        $response['data'] = $data;
    }

    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}
