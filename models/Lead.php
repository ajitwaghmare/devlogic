<?php

/**
 * Lead Model (v2)
 *
 * Handles all database interactions for leads, lead_notes, and activities tables.
 * Uses normalized lookup tables (lead_sources, lead_statuses) instead of ENUMs.
 * Supports soft deletes, lead scoring, full-text search, and comprehensive activity logging.
 *
 * @package LeadManagement\Models
 */
class Lead
{
    /** @var PDO Database connection */
    private $db;

    /** @var array Valid priority values */
    public const PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'];

    /** @var int Default page size */
    public const DEFAULT_PER_PAGE = 10;

    /**
     * Constructor - accepts a PDO connection.
     *
     * @param PDO $db
     */
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    // ------------------------------------------------------------------
    // Lookup Table Helpers
    // ------------------------------------------------------------------

    /**
     * Get all active lead sources.
     *
     * @return array
     */
    public function getSources(): array
    {
        $stmt = $this->db->query(
            "SELECT id, name, description FROM lead_sources WHERE is_active = 1 ORDER BY display_order ASC"
        );
        return $stmt->fetchAll();
    }

    /**
     * Get all active lead statuses.
     *
     * @return array
     */
    public function getStatuses(): array
    {
        $stmt = $this->db->query(
            "SELECT id, name, slug, color, pipeline_order, is_won, is_lost
             FROM lead_statuses WHERE is_active = 1 ORDER BY pipeline_order ASC"
        );
        return $stmt->fetchAll();
    }

    /**
     * Get the default status ID (first pipeline stage, typically "New").
     *
     * @return int
     */
    public function getDefaultStatusId(): int
    {
        $stmt = $this->db->query(
            "SELECT id FROM lead_statuses WHERE is_active = 1 ORDER BY pipeline_order ASC LIMIT 1"
        );
        return (int) $stmt->fetchColumn();
    }

    /**
     * Get source name by ID.
     *
     * @param int|null $sourceId
     * @return string|null
     */
    public function getSourceName(?int $sourceId): ?string
    {
        if ($sourceId === null) {
            return null;
        }
        $stmt = $this->db->prepare("SELECT name FROM lead_sources WHERE id = :id");
        $stmt->execute([':id' => $sourceId]);
        $result = $stmt->fetchColumn();
        return $result !== false ? $result : null;
    }

    /**
     * Get status name by ID.
     *
     * @param int $statusId
     * @return string|null
     */
    public function getStatusName(int $statusId): ?string
    {
        $stmt = $this->db->prepare("SELECT name FROM lead_statuses WHERE id = :id");
        $stmt->execute([':id' => $statusId]);
        $result = $stmt->fetchColumn();
        return $result !== false ? $result : null;
    }

    /**
     * Get source ID by name.
     *
     * @param string $name
     * @return int|null
     */
    public function getSourceIdByName(string $name): ?int
    {
        $stmt = $this->db->prepare("SELECT id FROM lead_sources WHERE name = :name");
        $stmt->execute([':name' => $name]);
        $result = $stmt->fetchColumn();
        return $result !== false ? (int) $result : null;
    }

    /**
     * Get status ID by name.
     *
     * @param string $name
     * @return int|null
     */
    public function getStatusIdByName(string $name): ?int
    {
        $stmt = $this->db->prepare("SELECT id FROM lead_statuses WHERE name = :name");
        $stmt->execute([':name' => $name]);
        $result = $stmt->fetchColumn();
        return $result !== false ? (int) $result : null;
    }

    // ------------------------------------------------------------------
    // CRUD Operations
    // ------------------------------------------------------------------

    /**
     * Find a lead by email address (excluding soft-deleted).
     *
     * @param string $email
     * @return array|null Lead data or null if not found
     */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT l.*, ls.name AS source_name, lst.name AS status_name
             FROM leads l
             LEFT JOIN lead_sources ls ON l.source_id = ls.id
             LEFT JOIN lead_statuses lst ON l.status_id = lst.id
             WHERE l.email = :email AND l.deleted_at IS NULL
             ORDER BY l.created_at DESC LIMIT 1"
        );
        $stmt->execute([':email' => $email]);
        $result = $stmt->fetch();
        return $result !== false ? $result : null;
    }

    /**
     * Retrieve all leads (no pagination, excludes soft-deleted).
     *
     * @return array
     */
    public function getAllLeads(): array
    {
        $sql = "SELECT l.*, ls.name AS source_name, lst.name AS status_name, lst.color AS status_color,
                       u.username AS assigned_username
                FROM leads l
                LEFT JOIN lead_sources ls ON l.source_id = ls.id
                LEFT JOIN lead_statuses lst ON l.status_id = lst.id
                LEFT JOIN users u ON l.assigned_to = u.id
                WHERE l.deleted_at IS NULL
                ORDER BY l.created_at DESC";
        $stmt = $this->db->query($sql);
        return $stmt->fetchAll();
    }

    /**
     * Get a single lead by ID (excludes soft-deleted).
     *
     * @param int $id
     * @return array|false
     */
    public function findById(int $id)
    {
        $sql = "SELECT l.*, ls.name AS source_name, lst.name AS status_name, lst.color AS status_color,
                       lst.slug AS status_slug, lst.is_won, lst.is_lost,
                       u.username AS assigned_username, c.username AS created_username
                FROM leads l
                LEFT JOIN lead_sources ls ON l.source_id = ls.id
                LEFT JOIN lead_statuses lst ON l.status_id = lst.id
                LEFT JOIN users u ON l.assigned_to = u.id
                LEFT JOIN users c ON l.created_by = c.id
                WHERE l.id = :id AND l.deleted_at IS NULL";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Create a new lead.
     *
     * @param array $data Associative array of lead fields
     * @return int|false New lead ID or false on failure
     */
    public function create(array $data)
    {
        $sql = "INSERT INTO leads (first_name, last_name, email, phone, company, job_title, website,
                    source_id, status_id, priority, score, estimated_value, notes, assigned_to, created_by, capture_source)
                VALUES (:first_name, :last_name, :email, :phone, :company, :job_title, :website,
                    :source_id, :status_id, :priority, :score, :estimated_value, :notes, :assigned_to, :created_by, :capture_source)";

        $stmt = $this->db->prepare($sql);

        // Resolve status_id: use provided status_id, or look up by name, or use default
        $statusId = $data['status_id'] ?? null;
        if ($statusId === null && !empty($data['status'])) {
            $statusId = $this->getStatusIdByName($data['status']);
        }
        if ($statusId === null) {
            $statusId = $this->getDefaultStatusId();
        }

        // Resolve source_id: use provided source_id, or look up by name
        $sourceId = $data['source_id'] ?? null;
        if ($sourceId === null && !empty($data['source'])) {
            $sourceId = $this->getSourceIdByName($data['source']);
        }

        // Resolve capture_source
        $captureSource = $data['capture_source'] ?? 'manual';
        $validCaptureSources = ['manual', 'web_form', 'api', 'csv_import'];
        if (!in_array($captureSource, $validCaptureSources, true)) {
            $captureSource = 'manual';
        }

        $success = $stmt->execute([
            ':first_name'      => $data['first_name'] ?? ($data['name'] ?? ''),
            ':last_name'       => $data['last_name'] ?? null,
            ':email'           => $data['email'],
            ':phone'           => $data['phone'] ?? null,
            ':company'         => $data['company'] ?? null,
            ':job_title'       => $data['job_title'] ?? null,
            ':website'         => $data['website'] ?? null,
            ':source_id'       => $sourceId,
            ':status_id'       => (int) $statusId,
            ':priority'        => $data['priority'] ?? 'Medium',
            ':score'           => (int) ($data['score'] ?? 0),
            ':estimated_value' => $data['estimated_value'] ?? null,
            ':notes'           => $data['notes'] ?? null,
            ':assigned_to'     => !empty($data['assigned_to']) ? (int) $data['assigned_to'] : null,
            ':created_by'      => !empty($data['created_by']) ? (int) $data['created_by'] : null,
            ':capture_source'  => $captureSource,
        ]);

        return $success ? (int) $this->db->lastInsertId() : false;
    }

    /**
     * Update an existing lead.
     *
     * @param int   $id   Lead ID
     * @param array $data Associative array of fields to update
     * @return bool
     */
    public function update(int $id, array $data): bool
    {
        // Resolve status_id
        $statusId = $data['status_id'] ?? null;
        if ($statusId === null && !empty($data['status'])) {
            $statusId = $this->getStatusIdByName($data['status']);
        }
        if ($statusId === null) {
            // Keep existing status
            $existing = $this->findById($id);
            $statusId = $existing ? $existing['status_id'] : $this->getDefaultStatusId();
        }

        // Resolve source_id
        $sourceId = $data['source_id'] ?? null;
        if ($sourceId === null && !empty($data['source'])) {
            $sourceId = $this->getSourceIdByName($data['source']);
        }

        $sql = "UPDATE leads SET
                    first_name = :first_name,
                    last_name = :last_name,
                    email = :email,
                    phone = :phone,
                    company = :company,
                    job_title = :job_title,
                    website = :website,
                    source_id = :source_id,
                    status_id = :status_id,
                    priority = :priority,
                    score = :score,
                    estimated_value = :estimated_value,
                    notes = :notes,
                    assigned_to = :assigned_to
                WHERE id = :id AND deleted_at IS NULL";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':first_name'      => $data['first_name'] ?? ($data['name'] ?? ''),
            ':last_name'       => $data['last_name'] ?? null,
            ':email'           => $data['email'],
            ':phone'           => $data['phone'] ?? null,
            ':company'         => $data['company'] ?? null,
            ':job_title'       => $data['job_title'] ?? null,
            ':website'         => $data['website'] ?? null,
            ':source_id'       => $sourceId,
            ':status_id'       => (int) $statusId,
            ':priority'        => $data['priority'] ?? 'Medium',
            ':score'           => (int) ($data['score'] ?? 0),
            ':estimated_value' => $data['estimated_value'] ?? null,
            ':notes'           => $data['notes'] ?? null,
            ':assigned_to'     => !empty($data['assigned_to']) ? (int) $data['assigned_to'] : null,
            ':id'              => $id,
        ]);
    }

    /**
     * Update only the status of a lead (by status_id).
     *
     * @param int $id
     * @param int $statusId
     * @return bool
     */
    public function updateStatusById(int $id, int $statusId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE leads SET status_id = :status_id WHERE id = :id AND deleted_at IS NULL"
        );
        return $stmt->execute([':status_id' => $statusId, ':id' => $id]);
    }

    /**
     * Update the status of a lead (by status name for backward compatibility).
     *
     * @param int    $id
     * @param string $status Status name
     * @return bool
     */
    public function updateStatus(int $id, string $status): bool
    {
        $statusId = $this->getStatusIdByName($status);
        if ($statusId === null) {
            return false;
        }
        return $this->updateStatusById($id, $statusId);
    }

    /**
     * Update lead score.
     *
     * @param int $id    Lead ID
     * @param int $score New score (0-100)
     * @return bool
     */
    public function updateScore(int $id, int $score): bool
    {
        $score = max(0, min(100, $score));
        $stmt = $this->db->prepare("UPDATE leads SET score = :score WHERE id = :id AND deleted_at IS NULL");
        return $stmt->execute([':score' => $score, ':id' => $id]);
    }

    /**
     * Soft-delete a lead by ID.
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE leads SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL"
        );
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Hard-delete a lead (permanent removal, for testing).
     *
     * @param int $id
     * @return bool
     */
    public function hardDelete(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM leads WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Restore a soft-deleted lead.
     *
     * @param int $id
     * @return bool
     */
    public function restore(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE leads SET deleted_at = NULL WHERE id = :id AND deleted_at IS NOT NULL"
        );
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Soft-delete multiple leads by IDs.
     *
     * @param array $ids Array of lead IDs
     * @return int Number of soft-deleted rows
     */
    public function deleteMultiple(array $ids): int
    {
        if (empty($ids)) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "UPDATE leads SET deleted_at = CURRENT_TIMESTAMP WHERE id IN ($placeholders) AND deleted_at IS NULL"
        );
        $stmt->execute(array_values($ids));
        return $stmt->rowCount();
    }

    /**
     * Update status for multiple leads (by status name).
     *
     * @param array  $ids    Array of lead IDs
     * @param string $status New status name
     * @return int Number of updated rows
     */
    public function updateMultipleStatus(array $ids, string $status): int
    {
        if (empty($ids)) {
            return 0;
        }

        $statusId = $this->getStatusIdByName($status);
        if ($statusId === null) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $params = array_values($ids);
        array_unshift($params, $statusId);

        $stmt = $this->db->prepare(
            "UPDATE leads SET status_id = ? WHERE id IN ($placeholders) AND deleted_at IS NULL"
        );
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    // ------------------------------------------------------------------
    // Search, Filter & Pagination
    // ------------------------------------------------------------------

    /**
     * Get leads with search, filters, sorting, and pagination.
     *
     * @param array $filters Associative array of filter parameters
     * @return array ['leads' => [...], 'total' => int, 'pages' => int, 'page' => int, 'per_page' => int]
     */
    public function getFiltered(array $filters = []): array
    {
        $where = ['l.deleted_at IS NULL'];
        $params = [];

        // Text search across first_name, last_name, email, company
        if (!empty($filters['search'])) {
            $searchTerm = '%' . $filters['search'] . '%';
            $where[] = "(l.first_name LIKE :search OR l.last_name LIKE :search2 OR l.email LIKE :search3 OR l.company LIKE :search4)";
            $params[':search']  = $searchTerm;
            $params[':search2'] = $searchTerm;
            $params[':search3'] = $searchTerm;
            $params[':search4'] = $searchTerm;
        }

        // Status filter (by status_id or status name)
        if (!empty($filters['status_id'])) {
            $where[] = "l.status_id = :status_id";
            $params[':status_id'] = (int) $filters['status_id'];
        } elseif (!empty($filters['status'])) {
            $statusId = $this->getStatusIdByName($filters['status']);
            if ($statusId !== null) {
                $where[] = "l.status_id = :status_id";
                $params[':status_id'] = $statusId;
            }
        }

        // Source filter (by source_id or source name)
        if (!empty($filters['source_id'])) {
            $where[] = "l.source_id = :source_id";
            $params[':source_id'] = (int) $filters['source_id'];
        } elseif (!empty($filters['source'])) {
            $sourceId = $this->getSourceIdByName($filters['source']);
            if ($sourceId !== null) {
                $where[] = "l.source_id = :source_id";
                $params[':source_id'] = $sourceId;
            }
        }

        // Priority filter
        if (!empty($filters['priority']) && in_array($filters['priority'], self::PRIORITIES, true)) {
            $where[] = "l.priority = :priority";
            $params[':priority'] = $filters['priority'];
        }

        // Date range filter
        if (!empty($filters['date_from'])) {
            $where[] = "l.created_at >= :date_from";
            $params[':date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = "l.created_at <= :date_to";
            $params[':date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        // Score range filter
        if (isset($filters['min_score']) && $filters['min_score'] !== '') {
            $where[] = "l.score >= :min_score";
            $params[':min_score'] = (int) $filters['min_score'];
        }
        if (isset($filters['max_score']) && $filters['max_score'] !== '') {
            $where[] = "l.score <= :max_score";
            $params[':max_score'] = (int) $filters['max_score'];
        }

        // Assigned to filter
        if (!empty($filters['assigned_to'])) {
            $where[] = "l.assigned_to = :assigned_to";
            $params[':assigned_to'] = (int) $filters['assigned_to'];
        }

        $whereClause = 'WHERE ' . implode(' AND ', $where);

        // Sorting
        $allowedSortColumns = ['id', 'first_name', 'last_name', 'email', 'company', 'status_id', 'source_id', 'priority', 'score', 'created_at', 'updated_at'];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSortColumns, true) ? $filters['sort_by'] : 'created_at';
        $sortOrder = (strtoupper($filters['sort_order'] ?? 'DESC') === 'ASC') ? 'ASC' : 'DESC';

        // Count total results
        $countSql = "SELECT COUNT(*) FROM leads l $whereClause";
        $countStmt = $this->db->prepare($countSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        // Pagination
        $perPage = (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE);
        $perPage = in_array($perPage, [10, 25, 50], true) ? $perPage : self::DEFAULT_PER_PAGE;
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min((int) ($filters['page'] ?? 1), $totalPages));
        $offset = ($page - 1) * $perPage;

        // Fetch paginated results
        $sql = "SELECT l.*, ls.name AS source_name, lst.name AS status_name, lst.color AS status_color,
                       u.username AS assigned_username
                FROM leads l
                LEFT JOIN lead_sources ls ON l.source_id = ls.id
                LEFT JOIN lead_statuses lst ON l.status_id = lst.id
                LEFT JOIN users u ON l.assigned_to = u.id
                $whereClause
                ORDER BY l.$sortBy $sortOrder
                LIMIT $perPage OFFSET $offset";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return [
            'leads'    => $stmt->fetchAll(),
            'total'    => $total,
            'pages'    => $totalPages,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    // ------------------------------------------------------------------
    // Dashboard & Statistics
    // ------------------------------------------------------------------

    /**
     * Get total number of active leads.
     *
     * @return int
     */
    public function getTotalCount(): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM leads WHERE deleted_at IS NULL")->fetchColumn();
    }

    /**
     * Get lead counts grouped by status name.
     *
     * @return array ['New' => 5, 'Contacted' => 3, ...]
     */
    public function getCountByStatus(): array
    {
        $stmt = $this->db->query(
            "SELECT lst.name AS status, COUNT(*) as count
             FROM leads l
             JOIN lead_statuses lst ON l.status_id = lst.id
             WHERE l.deleted_at IS NULL
             GROUP BY lst.name, lst.pipeline_order
             ORDER BY lst.pipeline_order ASC"
        );
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[$row['status']] = (int) $row['count'];
        }
        return $result;
    }

    /**
     * Get lead counts grouped by source name.
     *
     * @return array ['Website' => 10, 'Referral' => 5, ...]
     */
    public function getCountBySource(): array
    {
        $stmt = $this->db->query(
            "SELECT ls.name AS source, COUNT(*) as count
             FROM leads l
             JOIN lead_sources ls ON l.source_id = ls.id
             WHERE l.deleted_at IS NULL
             GROUP BY ls.name, ls.display_order
             ORDER BY ls.display_order ASC"
        );
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[$row['source']] = (int) $row['count'];
        }
        return $result;
    }

    /**
     * Get number of new leads created today.
     *
     * @return int
     */
    public function getNewLeadsToday(): int
    {
        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM leads WHERE DATE(created_at) = CURDATE() AND deleted_at IS NULL"
        );
        return (int) $stmt->fetchColumn();
    }

    /**
     * Get leads added this week.
     *
     * @return int
     */
    public function getLeadsThisWeek(): int
    {
        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM leads WHERE YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1) AND deleted_at IS NULL"
        );
        return (int) $stmt->fetchColumn();
    }

    /**
     * Get leads added this month.
     *
     * @return int
     */
    public function getLeadsThisMonth(): int
    {
        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM leads
             WHERE YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE()) AND deleted_at IS NULL"
        );
        return (int) $stmt->fetchColumn();
    }

    /**
     * Get conversion rate (won leads / total * 100).
     *
     * @return float
     */
    public function getConversionRate(): float
    {
        $total = $this->getTotalCount();
        if ($total === 0) {
            return 0.0;
        }

        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM leads l
             JOIN lead_statuses lst ON l.status_id = lst.id
             WHERE lst.is_won = 1 AND l.deleted_at IS NULL"
        );
        $converted = (int) $stmt->fetchColumn();

        return round(($converted / $total) * 100, 1);
    }

    /**
     * Get the most recent leads.
     *
     * @param int $limit Number of leads to return
     * @return array
     */
    public function getRecentLeads(int $limit = 10): array
    {
        $stmt = $this->db->prepare(
            "SELECT l.*, ls.name AS source_name, lst.name AS status_name, lst.color AS status_color,
                    u.username AS assigned_username
             FROM leads l
             LEFT JOIN lead_sources ls ON l.source_id = ls.id
             LEFT JOIN lead_statuses lst ON l.status_id = lst.id
             LEFT JOIN users u ON l.assigned_to = u.id
             WHERE l.deleted_at IS NULL
             ORDER BY l.created_at DESC
             LIMIT :limit"
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Get leads with upcoming follow-ups.
     *
     * @param int      $userId Optional: filter by assigned_to
     * @param int      $limit  Number of leads to return
     * @return array
     */
    public function getUpcomingFollowUps(?int $userId = null, int $limit = 10): array
    {
        $sql = "SELECT l.*, lst.name AS status_name, lst.color AS status_color
                FROM leads l
                LEFT JOIN lead_statuses lst ON l.status_id = lst.id
                WHERE l.next_follow_up_at IS NOT NULL
                  AND l.next_follow_up_at >= NOW()
                  AND l.deleted_at IS NULL";

        $params = [];
        if ($userId !== null) {
            $sql .= " AND l.assigned_to = :user_id";
            $params[':user_id'] = $userId;
        }

        $sql .= " ORDER BY l.next_follow_up_at ASC LIMIT :limit";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // ------------------------------------------------------------------
    // Activity Logging (uses activities table)
    // ------------------------------------------------------------------

    /**
     * Log an activity for a lead.
     *
     * @param int         $leadId
     * @param int|null    $userId
     * @param string      $type       Activity type (e.g., 'lead_created', 'status_change')
     * @param string      $subject    Short summary
     * @param string|null $description Detailed description
     * @param array|null  $metadata   Structured data (old/new values, etc.)
     * @return bool
     */
    public function logActivity(int $leadId, ?int $userId, string $type, string $subject, ?string $description = null, ?array $metadata = null): bool
    {
        $stmt = $this->db->prepare(
            "INSERT INTO activities (lead_id, user_id, type, subject, description, metadata, ip_address)
             VALUES (:lead_id, :user_id, :type, :subject, :description, :metadata, :ip_address)"
        );
        return $stmt->execute([
            ':lead_id'     => $leadId,
            ':user_id'     => $userId,
            ':type'        => $type,
            ':subject'     => $subject,
            ':description' => $description,
            ':metadata'    => $metadata !== null ? json_encode($metadata) : null,
            ':ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    }

    /**
     * Get all activities for a specific lead.
     *
     * @param int $leadId
     * @return array
     */
    public function getActivities(int $leadId): array
    {
        $stmt = $this->db->prepare(
            "SELECT a.*, u.username
             FROM activities a
             LEFT JOIN users u ON a.user_id = u.id
             WHERE a.lead_id = :lead_id
             ORDER BY a.created_at DESC"
        );
        $stmt->execute([':lead_id' => $leadId]);
        return $stmt->fetchAll();
    }

    // ------------------------------------------------------------------
    // Lead Notes
    // ------------------------------------------------------------------

    /**
     * Add a note to a lead.
     *
     * @param int    $leadId
     * @param int    $userId
     * @param string $content
     * @param bool   $isPinned
     * @return int|false Note ID or false
     */
    public function addNote(int $leadId, int $userId, string $content, bool $isPinned = false)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO lead_notes (lead_id, user_id, content, is_pinned) VALUES (:lead_id, :user_id, :content, :is_pinned)"
        );
        $success = $stmt->execute([
            ':lead_id'   => $leadId,
            ':user_id'   => $userId,
            ':content'   => $content,
            ':is_pinned' => $isPinned ? 1 : 0,
        ]);
        return $success ? (int) $this->db->lastInsertId() : false;
    }

    /**
     * Get all notes for a lead (pinned first).
     *
     * @param int $leadId
     * @return array
     */
    public function getNotes(int $leadId): array
    {
        $stmt = $this->db->prepare(
            "SELECT ln.*, u.username
             FROM lead_notes ln
             LEFT JOIN users u ON ln.user_id = u.id
             WHERE ln.lead_id = :lead_id AND ln.deleted_at IS NULL
             ORDER BY ln.is_pinned DESC, ln.created_at DESC"
        );
        $stmt->execute([':lead_id' => $leadId]);
        return $stmt->fetchAll();
    }

    /**
     * Delete a note (soft delete).
     *
     * @param int $noteId
     * @return bool
     */
    public function deleteNote(int $noteId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE lead_notes SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL"
        );
        return $stmt->execute([':id' => $noteId]);
    }

    /**
     * Get lead counts grouped by capture source.
     *
     * @return array ['manual' => 5, 'web_form' => 3, ...]
     */
    public function getCountByCaptureSource(): array
    {
        $stmt = $this->db->query(
            "SELECT capture_source, COUNT(*) as count
             FROM leads
             WHERE deleted_at IS NULL
             GROUP BY capture_source
             ORDER BY count DESC"
        );
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[$row['capture_source']] = (int) $row['count'];
        }
        return $result;
    }

    /**
     * Toggle pin status on a note.
     *
     * @param int $noteId
     * @return bool
     */
    public function toggleNotePin(int $noteId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE lead_notes SET is_pinned = NOT is_pinned WHERE id = :id AND deleted_at IS NULL"
        );
        return $stmt->execute([':id' => $noteId]);
    }

    // ------------------------------------------------------------------
    // Enhanced Dashboard Statistics
    // ------------------------------------------------------------------

    /**
     * Get number of new leads created yesterday.
     *
     * @return int
     */
    public function getNewLeadsYesterday(): int
    {
        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM leads
             WHERE DATE(created_at) = CURDATE() - INTERVAL 1 DAY AND deleted_at IS NULL"
        );
        return (int) $stmt->fetchColumn();
    }

    /**
     * Get total lead count created before the start of the current month.
     * Used for month-over-month trend comparison.
     *
     * @return int
     */
    public function getLastMonthTotalCount(): int
    {
        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM leads
             WHERE created_at < DATE_FORMAT(CURDATE(), '%Y-%m-01') AND deleted_at IS NULL"
        );
        return (int) $stmt->fetchColumn();
    }

    /**
     * Get loss rate (lost leads / total * 100).
     *
     * @return float
     */
    public function getLossRate(): float
    {
        $total = $this->getTotalCount();
        if ($total === 0) {
            return 0.0;
        }

        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM leads l
             JOIN lead_statuses lst ON l.status_id = lst.id
             WHERE lst.is_lost = 1 AND l.deleted_at IS NULL"
        );
        $lost = (int) $stmt->fetchColumn();

        return round(($lost / $total) * 100, 1);
    }

    /**
     * Get daily lead creation counts for the last N days.
     * Fills gaps for days with zero leads created.
     *
     * @param int $days Number of days to look back
     * @return array [['date' => 'YYYY-MM-DD', 'count' => N], ...]
     */
    public function getLeadsTrendDaily(int $days = 30): array
    {
        $stmt = $this->db->prepare(
            "SELECT DATE(created_at) AS date, COUNT(*) AS count
             FROM leads
             WHERE created_at >= CURDATE() - INTERVAL :days DAY AND deleted_at IS NULL
             GROUP BY DATE(created_at)
             ORDER BY date ASC"
        );
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->execute();

        // Index results by date for quick lookup
        $dbResults = [];
        foreach ($stmt->fetchAll() as $row) {
            $dbResults[$row['date']] = (int) $row['count'];
        }

        // Fill in all days (including zero-count days)
        $result = [];
        $startDate = new \DateTime("-{$days} days");
        $endDate = new \DateTime('today');
        $interval = new \DateInterval('P1D');
        $period = new \DatePeriod($startDate, $interval, $endDate->modify('+1 day'));

        foreach ($period as $date) {
            $dateStr = $date->format('Y-m-d');
            $result[] = [
                'date'  => $dateStr,
                'count' => $dbResults[$dateStr] ?? 0,
            ];
        }

        return $result;
    }

    /**
     * Get lead counts grouped by priority.
     *
     * @return array ['Low' => N, 'Medium' => N, 'High' => N, 'Urgent' => N]
     */
    public function getCountByPriority(): array
    {
        $stmt = $this->db->query(
            "SELECT priority, COUNT(*) AS count
             FROM leads
             WHERE deleted_at IS NULL
             GROUP BY priority
             ORDER BY FIELD(priority, 'Low', 'Medium', 'High', 'Urgent')"
        );
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[$row['priority']] = (int) $row['count'];
        }
        return $result;
    }

    /**
     * Get agent performance stats: assigned leads, conversions, avg score.
     *
     * @return array [['username' => '...', 'assigned_count' => N, 'converted_count' => N, 'avg_score' => F], ...]
     */
    public function getAgentPerformance(): array
    {
        $stmt = $this->db->query(
            "SELECT u.username,
                    COUNT(l.id) AS assigned_count,
                    SUM(CASE WHEN lst.is_won = 1 THEN 1 ELSE 0 END) AS converted_count,
                    ROUND(AVG(l.score), 1) AS avg_score
             FROM users u
             LEFT JOIN leads l ON l.assigned_to = u.id AND l.deleted_at IS NULL
             LEFT JOIN lead_statuses lst ON l.status_id = lst.id
             WHERE u.is_active = 1 AND u.deleted_at IS NULL
             GROUP BY u.id, u.username
             HAVING assigned_count > 0
             ORDER BY converted_count DESC, assigned_count DESC"
        );
        return $stmt->fetchAll();
    }

    /**
     * Get status colors mapped by status name for chart rendering.
     *
     * @return array ['New' => '#3498db', 'Contacted' => '#f39c12', ...]
     */
    public function getStatusColors(): array
    {
        $stmt = $this->db->query(
            "SELECT name, color FROM lead_statuses WHERE is_active = 1 ORDER BY pipeline_order ASC"
        );
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[$row['name']] = $row['color'];
        }
        return $result;
    }
}