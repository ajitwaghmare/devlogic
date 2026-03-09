<?php

/**
 * Lead Management System - Assignment REST API
 *
 * Provides JSON endpoints for lead assignment operations.
 * Authenticated via X-API-Key header.
 *
 * Endpoints:
 *   POST   /api/assignments.php?action=assign        Assign a lead
 *   POST   /api/assignments.php?action=auto-assign    Auto-assign a lead
 *   GET    /api/assignments.php?action=unassigned      Get unassigned leads
 *   GET    /api/assignments.php?action=capacity        Get agent capacity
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
$assignmentModel = new LeadAssignment($db);

// ---------------------------------------------------------------
// API Key Authentication
// ---------------------------------------------------------------
$apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';

if (empty($apiKey)) {
    sendJson(401, false, 'Missing API key. Provide X-API-Key header.');
}

$apiUser = $userModel->validateApiKey($apiKey);

if (!$apiUser) {
    sendJson(403, false, 'Invalid or inactive API key.');
}

// ---------------------------------------------------------------
// Route by method + action
// ---------------------------------------------------------------
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    if ($method === 'POST' && $action === 'assign') {
        handleAssign($assignmentModel, $leadModel, $apiUser);
    } elseif ($method === 'POST' && $action === 'auto-assign') {
        handleAutoAssign($assignmentModel, $leadModel, $apiUser);
    } elseif ($method === 'GET' && $action === 'unassigned') {
        handleGetUnassigned($assignmentModel);
    } elseif ($method === 'GET' && $action === 'capacity') {
        handleGetCapacity($assignmentModel);
    } else {
        sendJson(400, false, 'Invalid action. Valid actions: assign, auto-assign, unassigned, capacity');
    }
} catch (\Exception $e) {
    error_log('Assignment API error: ' . $e->getMessage());
    sendJson(500, false, 'Internal server error.');
}

// ---------------------------------------------------------------
// Handlers
// ---------------------------------------------------------------

/**
 * POST: Assign a lead to a user.
 *
 * @param LeadAssignment $model
 * @param Lead           $leadModel
 * @param array          $apiUser
 * @return void
 */
function handleAssign(LeadAssignment $model, Lead $leadModel, array $apiUser): void
{
    $input = getJsonInput();

    $leadId = (int) ($input['lead_id'] ?? 0);
    $userId = (int) ($input['user_id'] ?? 0);
    $reason = trim($input['reason'] ?? '');

    if ($leadId <= 0 || $userId <= 0) {
        sendJson(400, false, 'lead_id and user_id are required.');
    }

    $lead = $leadModel->findById($leadId);
    if (!$lead) {
        sendJson(404, false, "Lead with ID $leadId not found.");
    }

    $result = $model->manualAssign($leadId, $userId, $apiUser['id'], $reason);

    if ($result) {
        $updatedLead = $leadModel->findById($leadId);
        sendJson(200, true, 'Lead assigned successfully.', $updatedLead);
    }

    sendJson(500, false, 'Failed to assign lead.');
}

/**
 * POST: Auto-assign a specific lead.
 *
 * @param LeadAssignment $model
 * @param Lead           $leadModel
 * @param array          $apiUser
 * @return void
 */
function handleAutoAssign(LeadAssignment $model, Lead $leadModel, array $apiUser): void
{
    $input = getJsonInput();
    $leadId = (int) ($input['lead_id'] ?? 0);

    if ($leadId <= 0) {
        sendJson(400, false, 'lead_id is required.');
    }

    $lead = $leadModel->findById($leadId);
    if (!$lead) {
        sendJson(404, false, "Lead with ID $leadId not found.");
    }

    $assignedUserId = $model->autoAssign($leadId, $lead);

    if ($assignedUserId) {
        $updatedLead = $leadModel->findById($leadId);
        sendJson(200, true, 'Lead auto-assigned successfully.', $updatedLead);
    }

    sendJson(200, false, 'No matching rule or available agent found. Lead remains unassigned.');
}

/**
 * GET: Get list of unassigned leads.
 *
 * @param LeadAssignment $model
 * @return void
 */
function handleGetUnassigned(LeadAssignment $model): void
{
    $page = (int) ($_GET['page'] ?? 1);
    $limit = (int) ($_GET['limit'] ?? 20);

    $result = $model->getUnassignedLeads($page, $limit);

    sendJson(200, true, 'Unassigned leads retrieved.', $result);
}

/**
 * GET: Get agent capacity overview.
 *
 * @param LeadAssignment $model
 * @return void
 */
function handleGetCapacity(LeadAssignment $model): void
{
    $capacities = $model->getAllAgentCapacities();
    sendJson(200, true, 'Agent capacities retrieved.', $capacities);
}

// ---------------------------------------------------------------
// Utility Functions
// ---------------------------------------------------------------

/**
 * Send a JSON response and exit.
 *
 * @param int    $statusCode
 * @param bool   $success
 * @param string $message
 * @param mixed  $data
 * @return void
 */
function sendJson(int $statusCode, bool $success, string $message, $data = null): void
{
    http_response_code($statusCode);
    $response = ['success' => $success, 'message' => $message];
    if ($data !== null) {
        $response['data'] = $data;
    }
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Get JSON input from request body.
 *
 * @return array
 */
function getJsonInput(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        sendJson(400, false, 'Invalid JSON body.');
    }
    return $data;
}
