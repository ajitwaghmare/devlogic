<?php

/**
 * Task Model
 *
 * Handles all database interactions for the tasks table.
 * Supports follow-up tasks, reminders, and to-dos linked to leads.
 *
 * @package LeadManagement\Models
 */
class Task
{
    /** @var PDO Database connection */
    private $db;

    /** @var array Valid task types */
    public const TYPES = ['follow_up', 'call', 'meeting', 'email', 'demo', 'other'];

    /** @var array Valid priority values */
    public const PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'];

    /** @var array Valid status values */
    public const STATUSES = ['pending', 'in_progress', 'completed', 'cancelled'];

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
     * Find a task by ID.
     *
     * @param int $id
     * @return array|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare(
            "SELECT t.*, l.first_name AS lead_first_name, l.last_name AS lead_last_name, l.email AS lead_email,
                    u1.username AS assigned_username, u2.username AS created_username
             FROM tasks t
             LEFT JOIN leads l ON t.lead_id = l.id
             LEFT JOIN users u1 ON t.assigned_to = u1.id
             LEFT JOIN users u2 ON t.created_by = u2.id
             WHERE t.id = :id AND t.deleted_at IS NULL"
        );
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Create a new task.
     *
     * @param array $data
     * @return int|false Task ID or false
     */
    public function create(array $data)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO tasks (lead_id, assigned_to, created_by, title, description, type, priority, status, due_date, reminder_at)
             VALUES (:lead_id, :assigned_to, :created_by, :title, :description, :type, :priority, :status, :due_date, :reminder_at)"
        );

        $success = $stmt->execute([
            ':lead_id'     => $data['lead_id'] ?? null,
            ':assigned_to' => $data['assigned_to'] ?? null,
            ':created_by'  => $data['created_by'] ?? null,
            ':title'       => $data['title'],
            ':description' => $data['description'] ?? null,
            ':type'        => $data['type'] ?? 'follow_up',
            ':priority'    => $data['priority'] ?? 'Medium',
            ':status'      => $data['status'] ?? 'pending',
            ':due_date'    => $data['due_date'] ?? null,
            ':reminder_at' => $data['reminder_at'] ?? null,
        ]);

        return $success ? (int) $this->db->lastInsertId() : false;
    }

    /**
     * Update a task.
     *
     * @param int   $id
     * @param array $data
     * @return bool
     */
    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE tasks SET
                title = :title,
                description = :description,
                type = :type,
                priority = :priority,
                status = :status,
                due_date = :due_date,
                reminder_at = :reminder_at,
                assigned_to = :assigned_to
             WHERE id = :id AND deleted_at IS NULL"
        );

        return $stmt->execute([
            ':title'       => $data['title'],
            ':description' => $data['description'] ?? null,
            ':type'        => $data['type'] ?? 'follow_up',
            ':priority'    => $data['priority'] ?? 'Medium',
            ':status'      => $data['status'] ?? 'pending',
            ':due_date'    => $data['due_date'] ?? null,
            ':reminder_at' => $data['reminder_at'] ?? null,
            ':assigned_to' => $data['assigned_to'] ?? null,
            ':id'          => $id,
        ]);
    }

    /**
     * Complete a task.
     *
     * @param int $id
     * @return bool
     */
    public function complete(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE tasks SET status = 'completed', completed_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL"
        );
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Cancel a task.
     *
     * @param int $id
     * @return bool
     */
    public function cancel(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE tasks SET status = 'cancelled' WHERE id = :id AND deleted_at IS NULL"
        );
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Soft-delete a task.
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE tasks SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL"
        );
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Get tasks for a specific lead.
     *
     * @param int $leadId
     * @return array
     */
    public function getByLeadId(int $leadId): array
    {
        $stmt = $this->db->prepare(
            "SELECT t.*, u.username AS assigned_username
             FROM tasks t
             LEFT JOIN users u ON t.assigned_to = u.id
             WHERE t.lead_id = :lead_id AND t.deleted_at IS NULL
             ORDER BY t.due_date ASC"
        );
        $stmt->execute([':lead_id' => $leadId]);
        return $stmt->fetchAll();
    }

    /**
     * Get tasks assigned to a user.
     *
     * @param int    $userId
     * @param string $status Optional status filter
     * @return array
     */
    public function getByUserId(int $userId, ?string $status = null): array
    {
        $sql = "SELECT t.*, l.first_name AS lead_first_name, l.last_name AS lead_last_name
                FROM tasks t
                LEFT JOIN leads l ON t.lead_id = l.id
                WHERE t.assigned_to = :user_id AND t.deleted_at IS NULL";
        $params = [':user_id' => $userId];

        if ($status !== null && in_array($status, self::STATUSES, true)) {
            $sql .= " AND t.status = :status";
            $params[':status'] = $status;
        }

        $sql .= " ORDER BY t.due_date ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Get overdue tasks.
     *
     * @param int|null $userId Optional: filter by assigned user
     * @return array
     */
    public function getOverdue(?int $userId = null): array
    {
        $sql = "SELECT t.*, l.first_name AS lead_first_name, l.last_name AS lead_last_name,
                       u.username AS assigned_username
                FROM tasks t
                LEFT JOIN leads l ON t.lead_id = l.id
                LEFT JOIN users u ON t.assigned_to = u.id
                WHERE t.due_date < NOW()
                  AND t.status IN ('pending', 'in_progress')
                  AND t.deleted_at IS NULL";
        $params = [];

        if ($userId !== null) {
            $sql .= " AND t.assigned_to = :user_id";
            $params[':user_id'] = $userId;
        }

        $sql .= " ORDER BY t.due_date ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Get upcoming tasks due within N days.
     *
     * @param int      $days
     * @param int|null $userId
     * @return array
     */
    public function getUpcoming(int $days = 7, ?int $userId = null): array
    {
        $sql = "SELECT t.*, l.first_name AS lead_first_name, l.last_name AS lead_last_name,
                       u.username AS assigned_username
                FROM tasks t
                LEFT JOIN leads l ON t.lead_id = l.id
                LEFT JOIN users u ON t.assigned_to = u.id
                WHERE t.due_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL :days DAY)
                  AND t.status IN ('pending', 'in_progress')
                  AND t.deleted_at IS NULL";
        $params = [':days' => $days];

        if ($userId !== null) {
            $sql .= " AND t.assigned_to = :user_id";
            $params[':user_id'] = $userId;
        }

        $sql .= " ORDER BY t.due_date ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Count open tasks for a user.
     *
     * @param int $userId
     * @return int
     */
    public function countOpenByUser(int $userId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM tasks
             WHERE assigned_to = :user_id AND status IN ('pending', 'in_progress') AND deleted_at IS NULL"
        );
        $stmt->execute([':user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }
}
