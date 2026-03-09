<?php

/**
 * Lead Controller
 * 
 * Manages lead operations by coordinating between
 * the Lead model and the application views.
 */

require_once __DIR__ . '/../models/Lead.php';

class LeadController
{
    private $leadModel;

    /**
     * Constructor - initializes the Lead model with a database connection.
     *
     * @param mysqli $conn
     */
    public function __construct($conn)
    {
        $this->leadModel = new Lead($conn);
    }

    /**
     * Retrieve all leads for display.
     *
     * @return array List of all leads
     */
    public function listLeads()
    {
        return $this->leadModel->getAllLeads();
    }

    /**
     * Process form submission to create a new lead.
     * Reads name, email, and phone from POST data.
     *
     * @return bool True on success, false on failure
     */
    public function createLead()
    {
        $name  = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        // Validate required fields
        if (empty($name) || empty($email) || empty($phone)) {
            return false;
        }

        return $this->leadModel->addLead($name, $email, $phone);
    }

    /**
     * Process form submission to update a lead's status.
     * Reads id and status from POST data.
     *
     * @return bool True on success, false on failure
     */
    public function updateStatus()
    {
        $id     = intval($_POST['id'] ?? 0);
        $status = trim($_POST['status'] ?? '');

        // Validate required fields
        if ($id <= 0 || empty($status)) {
            return false;
        }

        return $this->leadModel->updateLeadStatus($id, $status);
    }
}
