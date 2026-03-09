<?php

/**
 * Campaign Model
 *
 * Handles all database interactions for campaigns and campaign_leads tables.
 * Supports marketing campaign tracking, lead associations, and ROI analysis.
 *
 * @package LeadManagement\Models
 */
class Campaign
{
    /** @var PDO Database connection */
    private $db;

    /** @var array Valid campaign types */
    public const TYPES = ['email', 'social', 'ppc', 'event', 'webinar', 'content', 'other'];

    /** @var array Valid campaign statuses */
    public const STATUSES = ['draft', 'active', 'paused', 'completed', 'cancelled'];

    /**
     * Constructor.
     *
     * @param PDO $db
     */
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Find a campaign by ID.
     *
     * @param int $id
     * @return array|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare(
            "SELECT c.*, u.username AS created_username
             FROM campaigns c
             LEFT JOIN users u ON c.created_by = u.id
             WHERE c.id = :id AND c.deleted_at IS NULL"
        );
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Get all campaigns.
     *
     * @return array
     */
    public function getAll(): array
    {
        $stmt = $this->db->query(
            "SELECT c.*, u.username AS created_username,
                    (SELECT COUNT(*) FROM campaign_leads cl WHERE cl.campaign_id = c.id) AS lead_count
             FROM campaigns c
             LEFT JOIN users u ON c.created_by = u.id
             WHERE c.deleted_at IS NULL
             ORDER BY c.created_at DESC"
        );
        return $stmt->fetchAll();
    }

    /**
     * Create a new campaign.
     *
     * @param array $data
     * @return int|false Campaign ID or false
     */
    public function create(array $data)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO campaigns (name, description, type, status, budget, actual_cost, start_date, end_date, target_leads, created_by)
             VALUES (:name, :description, :type, :status, :budget, :actual_cost, :start_date, :end_date, :target_leads, :created_by)"
        );

        $success = $stmt->execute([
            ':name'         => $data['name'],
            ':description'  => $data['description'] ?? null,
            ':type'         => $data['type'],
            ':status'       => $data['status'] ?? 'draft',
            ':budget'       => $data['budget'] ?? null,
            ':actual_cost'  => $data['actual_cost'] ?? null,
            ':start_date'   => $data['start_date'] ?? null,
            ':end_date'     => $data['end_date'] ?? null,
            ':target_leads' => $data['target_leads'] ?? null,
            ':created_by'   => $data['created_by'] ?? null,
        ]);

        return $success ? (int) $this->db->lastInsertId() : false;
    }

    /**
     * Update a campaign.
     *
     * @param int   $id
     * @param array $data
     * @return bool
     */
    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE campaigns SET
                name = :name,
                description = :description,
                type = :type,
                status = :status,
                budget = :budget,
                actual_cost = :actual_cost,
                start_date = :start_date,
                end_date = :end_date,
                target_leads = :target_leads
             WHERE id = :id AND deleted_at IS NULL"
        );

        return $stmt->execute([
            ':name'         => $data['name'],
            ':description'  => $data['description'] ?? null,
            ':type'         => $data['type'],
            ':status'       => $data['status'] ?? 'draft',
            ':budget'       => $data['budget'] ?? null,
            ':actual_cost'  => $data['actual_cost'] ?? null,
            ':start_date'   => $data['start_date'] ?? null,
            ':end_date'     => $data['end_date'] ?? null,
            ':target_leads' => $data['target_leads'] ?? null,
            ':id'           => $id,
        ]);
    }

    /**
     * Soft-delete a campaign.
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE campaigns SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL"
        );
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Add a lead to a campaign.
     *
     * @param int         $campaignId
     * @param int         $leadId
     * @param string|null $responseStatus
     * @return bool
     */
    public function addLead(int $campaignId, int $leadId, ?string $responseStatus = null): bool
    {
        $stmt = $this->db->prepare(
            "INSERT IGNORE INTO campaign_leads (campaign_id, lead_id, response_status)
             VALUES (:campaign_id, :lead_id, :response_status)"
        );
        return $stmt->execute([
            ':campaign_id'     => $campaignId,
            ':lead_id'         => $leadId,
            ':response_status' => $responseStatus,
        ]);
    }

    /**
     * Remove a lead from a campaign.
     *
     * @param int $campaignId
     * @param int $leadId
     * @return bool
     */
    public function removeLead(int $campaignId, int $leadId): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM campaign_leads WHERE campaign_id = :campaign_id AND lead_id = :lead_id"
        );
        return $stmt->execute([
            ':campaign_id' => $campaignId,
            ':lead_id'     => $leadId,
        ]);
    }

    /**
     * Update lead response status in a campaign.
     *
     * @param int    $campaignId
     * @param int    $leadId
     * @param string $status
     * @return bool
     */
    public function updateLeadResponse(int $campaignId, int $leadId, string $status): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE campaign_leads SET response_status = :status
             WHERE campaign_id = :campaign_id AND lead_id = :lead_id"
        );
        return $stmt->execute([
            ':status'      => $status,
            ':campaign_id' => $campaignId,
            ':lead_id'     => $leadId,
        ]);
    }

    /**
     * Get all leads in a campaign.
     *
     * @param int $campaignId
     * @return array
     */
    public function getLeads(int $campaignId): array
    {
        $stmt = $this->db->prepare(
            "SELECT l.*, cl.response_status, cl.added_at
             FROM campaign_leads cl
             JOIN leads l ON cl.lead_id = l.id
             WHERE cl.campaign_id = :campaign_id AND l.deleted_at IS NULL
             ORDER BY cl.added_at DESC"
        );
        $stmt->execute([':campaign_id' => $campaignId]);
        return $stmt->fetchAll();
    }

    /**
     * Get campaigns for a specific lead.
     *
     * @param int $leadId
     * @return array
     */
    public function getCampaignsForLead(int $leadId): array
    {
        $stmt = $this->db->prepare(
            "SELECT c.*, cl.response_status, cl.added_at
             FROM campaign_leads cl
             JOIN campaigns c ON cl.campaign_id = c.id
             WHERE cl.lead_id = :lead_id AND c.deleted_at IS NULL
             ORDER BY cl.added_at DESC"
        );
        $stmt->execute([':lead_id' => $leadId]);
        return $stmt->fetchAll();
    }

    /**
     * Get campaign statistics (lead count, conversion count, ROI).
     *
     * @param int $campaignId
     * @return array
     */
    public function getStats(int $campaignId): array
    {
        $stmt = $this->db->prepare(
            "SELECT
                COUNT(cl.lead_id) AS total_leads,
                SUM(CASE WHEN cl.response_status = 'converted' THEN 1 ELSE 0 END) AS converted_leads,
                SUM(CASE WHEN cl.response_status = 'responded' THEN 1 ELSE 0 END) AS responded_leads
             FROM campaign_leads cl
             WHERE cl.campaign_id = :campaign_id"
        );
        $stmt->execute([':campaign_id' => $campaignId]);
        return $stmt->fetch();
    }
}
