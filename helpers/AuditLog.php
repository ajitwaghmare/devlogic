<?php

/**
 * Audit Log Helper
 *
 * Centralized logging for authentication and system events.
 * Writes to the audit_logs table with IP, user agent, and JSON payloads.
 *
 * @package LeadManagement\Helpers
 */

require_once __DIR__ . '/../config/database.php';

class AuditLog
{
    /**
     * Log an event to the audit_logs table.
     *
     * @param string     $action    Action identifier (e.g., 'auth_login', 'auth_register')
     * @param int|null   $userId    User performing the action (null for unauthenticated)
     * @param string     $tableName The DB table related to the event
     * @param int|null   $recordId  The record ID related to the event
     * @param array|null $oldValues Previous state (JSON-encoded)
     * @param array|null $newValues New state (JSON-encoded)
     * @return void
     */
    public static function log(
        string $action,
        ?int $userId = null,
        string $tableName = 'users',
        ?int $recordId = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent, created_at)
                 VALUES (:user_id, :action, :table_name, :record_id, :old_values, :new_values, :ip, :ua, CURRENT_TIMESTAMP)"
            );
            $stmt->execute([
                ':user_id'    => $userId,
                ':action'     => $action,
                ':table_name' => $tableName,
                ':record_id'  => $recordId ?? 0,
                ':old_values' => $oldValues ? json_encode($oldValues) : null,
                ':new_values' => $newValues ? json_encode($newValues) : null,
                ':ip'         => self::getClientIp(),
                ':ua'         => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            ]);
        } catch (\PDOException $e) {
            // Silently fail — audit logging should never break the app
            error_log('AuditLog::log failed: ' . $e->getMessage());
        }
    }

    /**
     * Log an authentication event.
     *
     * @param string     $action  Auth action (e.g., 'auth_login', 'auth_login_failed')
     * @param int|null   $userId  User ID (if known)
     * @param int|null   $recordId Record ID of the user involved
     * @param array|null $details Additional context as new_values
     * @return void
     */
    public static function authEvent(
        string $action,
        ?int $userId = null,
        ?int $recordId = null,
        ?array $details = null
    ): void {
        self::log($action, $userId, 'users', $recordId, null, $details);
    }

    /**
     * Get the client's IP address, handling proxies.
     *
     * @return string
     */
    private static function getClientIp(): string
    {
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            return trim($ips[0]);
        }
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}
