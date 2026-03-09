<?php

/**
 * Communication Model
 *
 * Handles all database interactions for the communications table.
 * Logs emails, calls, meetings, SMS, and other interactions with leads.
 *
 * @package LeadManagement\Models
 */
class Communication
{
    /** @var PDO Database connection */
    private $db;

    /** @var array Valid communication types */
    public const TYPES = ['email', 'phone_call', 'meeting', 'sms', 'video_call', 'in_person'];

    /** @var array Valid direction values */
    public const DIRECTIONS = ['inbound', 'outbound'];

    /** @var array Valid outcome values */
    public const OUTCOMES = ['answered', 'voicemail', 'no_answer', 'interested', 'not_interested', 'follow_up_scheduled'];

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
     * Find a communication by ID.
     *
     * @param int $id
     * @return array|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare(
            "SELECT c.*, l.first_name AS lead_first_name, l.last_name AS lead_last_name,
                    u.username AS user_username
             FROM communications c
             LEFT JOIN leads l ON c.lead_id = l.id
             LEFT JOIN users u ON c.user_id = u.id
             WHERE c.id = :id"
        );
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Create a new communication record.
     *
     * @param array $data
     * @return int|false Communication ID or false
     */
    public function create(array $data)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO communications (lead_id, user_id, type, direction, subject, body, duration_seconds, outcome, scheduled_at, communicated_at)
             VALUES (:lead_id, :user_id, :type, :direction, :subject, :body, :duration_seconds, :outcome, :scheduled_at, :communicated_at)"
        );

        $success = $stmt->execute([
            ':lead_id'          => $data['lead_id'],
            ':user_id'          => $data['user_id'] ?? null,
            ':type'             => $data['type'],
            ':direction'        => $data['direction'] ?? 'outbound',
            ':subject'          => $data['subject'] ?? null,
            ':body'             => $data['body'] ?? null,
            ':duration_seconds' => $data['duration_seconds'] ?? null,
            ':outcome'          => $data['outcome'] ?? null,
            ':scheduled_at'     => $data['scheduled_at'] ?? null,
            ':communicated_at'  => $data['communicated_at'] ?? date('Y-m-d H:i:s'),
        ]);

        return $success ? (int) $this->db->lastInsertId() : false;
    }

    /**
     * Update a communication record.
     *
     * @param int   $id
     * @param array $data
     * @return bool
     */
    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE communications SET
                type = :type,
                direction = :direction,
                subject = :subject,
                body = :body,
                duration_seconds = :duration_seconds,
                outcome = :outcome,
                scheduled_at = :scheduled_at,
                communicated_at = :communicated_at
             WHERE id = :id"
        );

        return $stmt->execute([
            ':type'             => $data['type'],
            ':direction'        => $data['direction'] ?? 'outbound',
            ':subject'          => $data['subject'] ?? null,
            ':body'             => $data['body'] ?? null,
            ':duration_seconds' => $data['duration_seconds'] ?? null,
            ':outcome'          => $data['outcome'] ?? null,
            ':scheduled_at'     => $data['scheduled_at'] ?? null,
            ':communicated_at'  => $data['communicated_at'] ?? date('Y-m-d H:i:s'),
            ':id'               => $id,
        ]);
    }

    /**
     * Delete a communication record.
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM communications WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Get all communications for a lead.
     *
     * @param int         $leadId
     * @param string|null $type Optional type filter
     * @return array
     */
    public function getByLeadId(int $leadId, ?string $type = null): array
    {
        $sql = "SELECT c.*, u.username AS user_username
                FROM communications c
                LEFT JOIN users u ON c.user_id = u.id
                WHERE c.lead_id = :lead_id";
        $params = [':lead_id' => $leadId];

        if ($type !== null && in_array($type, self::TYPES, true)) {
            $sql .= " AND c.type = :type";
            $params[':type'] = $type;
        }

        $sql .= " ORDER BY c.communicated_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Get communications by user.
     *
     * @param int $userId
     * @param int $limit
     * @return array
     */
    public function getByUserId(int $userId, int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            "SELECT c.*, l.first_name AS lead_first_name, l.last_name AS lead_last_name
             FROM communications c
             LEFT JOIN leads l ON c.lead_id = l.id
             WHERE c.user_id = :user_id
             ORDER BY c.communicated_at DESC
             LIMIT :limit"
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Count communications for a lead.
     *
     * @param int $leadId
     * @return int
     */
    public function countByLeadId(int $leadId): int
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM communications WHERE lead_id = :lead_id");
        $stmt->execute([':lead_id' => $leadId]);
        return (int) $stmt->fetchColumn();
    }
}
