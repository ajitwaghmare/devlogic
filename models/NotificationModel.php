<?php

/**
 * Notification Model
 *
 * Handles all database interactions for the notifications table.
 * Supports polymorphic linking via entity_type / entity_id.
 *
 * @package LeadManagement\Models
 */
class NotificationModel
{
    /** @var PDO Database connection */
    private $db;

    /** @var array Valid types */
    public const TYPES = [
        'lead_assigned',
        'task_due',
        'follow_up_reminder',
        'lead_status_changed',
        'new_note',
        'campaign_update',
        'system',
    ];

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
     * Find a notification by ID.
     *
     * @param int $id
     * @return array|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM notifications WHERE id = :id"
        );
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Create a notification.
     *
     * @param array $data
     * @return int|false Notification ID or false
     */
    public function create(array $data)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO notifications (user_id, type, title, message, entity_type, entity_id)
             VALUES (:user_id, :type, :title, :message, :entity_type, :entity_id)"
        );

        $success = $stmt->execute([
            ':user_id'     => $data['user_id'],
            ':type'        => $data['type'],
            ':title'       => $data['title'],
            ':message'     => $data['message'] ?? null,
            ':entity_type' => $data['entity_type'] ?? null,
            ':entity_id'   => $data['entity_id'] ?? null,
        ]);

        return $success ? (int) $this->db->lastInsertId() : false;
    }

    /**
     * Mark a notification as read.
     *
     * @param int $id
     * @return bool
     */
    public function markAsRead(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE notifications SET is_read = 1, read_at = CURRENT_TIMESTAMP WHERE id = :id"
        );
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Mark all notifications as read for a user.
     *
     * @param int $userId
     * @return bool
     */
    public function markAllAsRead(int $userId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE notifications SET is_read = 1, read_at = CURRENT_TIMESTAMP
             WHERE user_id = :user_id AND is_read = 0"
        );
        return $stmt->execute([':user_id' => $userId]);
    }

    /**
     * Get notifications for a user.
     *
     * @param int  $userId
     * @param bool $unreadOnly
     * @param int  $limit
     * @return array
     */
    public function getByUserId(int $userId, bool $unreadOnly = false, int $limit = 50): array
    {
        $sql = "SELECT * FROM notifications WHERE user_id = :user_id";
        if ($unreadOnly) {
            $sql .= " AND is_read = 0";
        }
        $sql .= " ORDER BY created_at DESC LIMIT :limit";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Get the count of unread notifications for a user.
     *
     * @param int $userId
     * @return int
     */
    public function countUnread(int $userId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0"
        );
        $stmt->execute([':user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Delete a notification.
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM notifications WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Delete old read notifications (cleanup).
     *
     * @param int $daysOld
     * @return int Number of deleted rows
     */
    public function deleteOldRead(int $daysOld = 30): int
    {
        $stmt = $this->db->prepare(
            "DELETE FROM notifications WHERE is_read = 1 AND read_at < DATE_SUB(NOW(), INTERVAL :days DAY)"
        );
        $stmt->execute([':days' => $daysOld]);
        return $stmt->rowCount();
    }
}
