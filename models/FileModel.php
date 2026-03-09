<?php

/**
 * File Model
 *
 * Handles all database interactions for the files table.
 * Manages file attachments linked to leads, notes, or communications.
 *
 * @package LeadManagement\Models
 */
class FileModel
{
    /** @var PDO Database connection */
    private $db;

    /** @var array Valid categories */
    public const CATEGORIES = ['proposal', 'contract', 'invoice', 'screenshot', 'document', 'other'];

    /** @var array Allowed MIME types */
    public const ALLOWED_MIME_TYPES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'image/jpeg',
        'image/png',
        'image/gif',
    ];

    /** @var int Maximum file size in bytes (10 MB) */
    public const MAX_FILE_SIZE = 10485760;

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
     * Find a file by ID.
     *
     * @param int $id
     * @return array|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare(
            "SELECT f.*, u.username AS uploaded_by_username
             FROM files f
             LEFT JOIN users u ON f.uploaded_by = u.id
             WHERE f.id = :id AND f.deleted_at IS NULL"
        );
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    /**
     * Create a file record.
     *
     * @param array $data
     * @return int|false File ID or false
     */
    public function create(array $data)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO files (lead_id, uploaded_by, file_name, file_path, file_size, mime_type, category, entity_type, entity_id)
             VALUES (:lead_id, :uploaded_by, :file_name, :file_path, :file_size, :mime_type, :category, :entity_type, :entity_id)"
        );

        $success = $stmt->execute([
            ':lead_id'     => $data['lead_id'] ?? null,
            ':uploaded_by' => $data['uploaded_by'] ?? null,
            ':file_name'   => $data['file_name'],
            ':file_path'   => $data['file_path'],
            ':file_size'   => $data['file_size'],
            ':mime_type'   => $data['mime_type'],
            ':category'    => $data['category'] ?? null,
            ':entity_type' => $data['entity_type'] ?? null,
            ':entity_id'   => $data['entity_id'] ?? null,
        ]);

        return $success ? (int) $this->db->lastInsertId() : false;
    }

    /**
     * Soft-delete a file.
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE files SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL"
        );
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Get files for a lead.
     *
     * @param int $leadId
     * @return array
     */
    public function getByLeadId(int $leadId): array
    {
        $stmt = $this->db->prepare(
            "SELECT f.*, u.username AS uploaded_by_username
             FROM files f
             LEFT JOIN users u ON f.uploaded_by = u.id
             WHERE f.lead_id = :lead_id AND f.deleted_at IS NULL
             ORDER BY f.created_at DESC"
        );
        $stmt->execute([':lead_id' => $leadId]);
        return $stmt->fetchAll();
    }

    /**
     * Get files by polymorphic entity.
     *
     * @param string $entityType
     * @param int    $entityId
     * @return array
     */
    public function getByEntity(string $entityType, int $entityId): array
    {
        $stmt = $this->db->prepare(
            "SELECT f.*, u.username AS uploaded_by_username
             FROM files f
             LEFT JOIN users u ON f.uploaded_by = u.id
             WHERE f.entity_type = :entity_type AND f.entity_id = :entity_id AND f.deleted_at IS NULL
             ORDER BY f.created_at DESC"
        );
        $stmt->execute([
            ':entity_type' => $entityType,
            ':entity_id'   => $entityId,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * Validate file upload data.
     *
     * @param string $mimeType
     * @param int    $fileSize
     * @return array Array of error messages (empty if valid)
     */
    public function validate(string $mimeType, int $fileSize): array
    {
        $errors = [];

        if (!in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            $errors[] = 'File type not allowed.';
        }

        if ($fileSize > self::MAX_FILE_SIZE) {
            $errors[] = 'File size exceeds the maximum allowed size of 10 MB.';
        }

        return $errors;
    }
}
