<?php

/**
 * Rate Limiter Helper
 *
 * Brute-force protection via login attempt tracking.
 * Supports per-account lockout and per-IP blocking.
 *
 * Rules:
 * - Per-account: 5 failed attempts in 15 min → lock 15 min
 * - Per-IP:     10 failed attempts in 15 min → block 30 min
 *
 * @package LeadManagement\Helpers
 */

require_once __DIR__ . '/../config/database.php';

class RateLimiter
{
    /** @var int Max failed attempts per account before lockout */
    private const MAX_ACCOUNT_ATTEMPTS = 5;

    /** @var int Max failed attempts per IP before blocking */
    private const MAX_IP_ATTEMPTS = 10;

    /** @var int Window in minutes for counting attempts */
    private const ATTEMPT_WINDOW_MINUTES = 15;

    /** @var int Account lockout duration in minutes */
    private const ACCOUNT_LOCKOUT_MINUTES = 15;

    /** @var int IP block duration in minutes */
    private const IP_BLOCK_MINUTES = 30;

    /** @var int Max registration attempts per IP per hour */
    private const MAX_REGISTRATION_PER_IP = 5;

    /** @var int Max password reset requests per email per hour */
    private const MAX_RESET_PER_EMAIL = 3;

    /** @var int Max web form submissions per IP per hour */
    private const MAX_WEB_FORM_PER_IP = 5;

    /**
     * Record a login attempt (success or failure).
     *
     * @param string $identifier Username or email used
     * @param string $ip         Client IP address
     * @param bool   $success    Whether login succeeded
     * @return void
     */
    public static function recordAttempt(string $identifier, string $ip, bool $success): void
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "INSERT INTO login_attempts (username_or_email, ip_address, attempted_at, success)
                 VALUES (:identifier, :ip, CURRENT_TIMESTAMP, :success)"
            );
            $stmt->execute([
                ':identifier' => strtolower($identifier),
                ':ip'         => $ip,
                ':success'    => $success ? 1 : 0,
            ]);
        } catch (\PDOException $e) {
            error_log('RateLimiter::recordAttempt failed: ' . $e->getMessage());
        }
    }

    /**
     * Check if an account is locked due to too many failed attempts.
     *
     * @param string $identifier Username or email
     * @return bool
     */
    public static function isAccountLocked(string $identifier): bool
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "SELECT COUNT(*) as fail_count
                 FROM login_attempts
                 WHERE username_or_email = :identifier
                   AND success = 0
                   AND attempted_at > DATE_SUB(NOW(), INTERVAL :window MINUTE)
                   AND attempted_at > COALESCE(
                       (SELECT MAX(attempted_at) FROM login_attempts
                        WHERE username_or_email = :identifier2 AND success = 1),
                       '1970-01-01'
                   )"
            );
            $stmt->execute([
                ':identifier'  => strtolower($identifier),
                ':identifier2' => strtolower($identifier),
                ':window'      => self::ACCOUNT_LOCKOUT_MINUTES,
            ]);
            $result = $stmt->fetch();
            return ($result['fail_count'] ?? 0) >= self::MAX_ACCOUNT_ATTEMPTS;
        } catch (\PDOException $e) {
            error_log('RateLimiter::isAccountLocked failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Check if an IP address is blocked due to too many failed attempts.
     *
     * @param string $ip Client IP address
     * @return bool
     */
    public static function isIpBlocked(string $ip): bool
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "SELECT COUNT(*) as fail_count
                 FROM login_attempts
                 WHERE ip_address = :ip
                   AND success = 0
                   AND attempted_at > DATE_SUB(NOW(), INTERVAL :window MINUTE)"
            );
            $stmt->execute([
                ':ip'     => $ip,
                ':window' => self::IP_BLOCK_MINUTES,
            ]);
            $result = $stmt->fetch();
            return ($result['fail_count'] ?? 0) >= self::MAX_IP_ATTEMPTS;
        } catch (\PDOException $e) {
            error_log('RateLimiter::isIpBlocked failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get remaining lockout minutes for an account.
     *
     * @param string $identifier Username or email
     * @return int Minutes remaining, 0 if not locked
     */
    public static function getRemainingLockoutMinutes(string $identifier): int
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "SELECT MAX(attempted_at) as last_attempt
                 FROM login_attempts
                 WHERE username_or_email = :identifier
                   AND success = 0
                   AND attempted_at > DATE_SUB(NOW(), INTERVAL :window MINUTE)"
            );
            $stmt->execute([
                ':identifier' => strtolower($identifier),
                ':window'     => self::ACCOUNT_LOCKOUT_MINUTES,
            ]);
            $result = $stmt->fetch();

            if ($result && $result['last_attempt']) {
                $lastAttempt = strtotime($result['last_attempt']);
                $unlockTime = $lastAttempt + (self::ACCOUNT_LOCKOUT_MINUTES * 60);
                $remaining = $unlockTime - time();
                return $remaining > 0 ? (int) ceil($remaining / 60) : 0;
            }
            return 0;
        } catch (\PDOException $e) {
            error_log('RateLimiter::getRemainingLockoutMinutes failed: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Clear all failed attempts for an identifier (on successful login).
     *
     * @param string $identifier Username or email
     * @return void
     */
    public static function clearAttempts(string $identifier): void
    {
        try {
            $db = Database::getConnection();
            // Instead of deleting, we record a successful attempt which resets the counter
            // The isAccountLocked query only counts failures after the last success
        } catch (\PDOException $e) {
            error_log('RateLimiter::clearAttempts failed: ' . $e->getMessage());
        }
    }

    /**
     * Check if registration is rate-limited for an IP.
     *
     * @param string $ip Client IP address
     * @return bool True if rate-limited
     */
    public static function isRegistrationLimited(string $ip): bool
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "SELECT COUNT(*) as reg_count
                 FROM audit_logs
                 WHERE action = 'auth_register'
                   AND ip_address = :ip
                   AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)"
            );
            $stmt->execute([':ip' => $ip]);
            $result = $stmt->fetch();
            return ($result['reg_count'] ?? 0) >= self::MAX_REGISTRATION_PER_IP;
        } catch (\PDOException $e) {
            error_log('RateLimiter::isRegistrationLimited failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Check if password reset is rate-limited for an email.
     *
     * @param string $email Email address
     * @return bool True if rate-limited
     */
    public static function isResetLimited(string $email): bool
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "SELECT COUNT(*) as reset_count
                 FROM password_resets
                 WHERE email = :email
                   AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)"
            );
            $stmt->execute([':email' => strtolower($email)]);
            $result = $stmt->fetch();
            return ($result['reset_count'] ?? 0) >= self::MAX_RESET_PER_EMAIL;
        } catch (\PDOException $e) {
            error_log('RateLimiter::isResetLimited failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Check if web form submissions are rate-limited for an IP.
     *
     * @param string $ip Client IP address
     * @return bool True if rate-limited
     */
    public static function isWebFormLimited(string $ip): bool
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "SELECT COUNT(*) as sub_count
                 FROM audit_logs
                 WHERE action = 'lead_captured_web'
                   AND ip_address = :ip
                   AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)"
            );
            $stmt->execute([':ip' => $ip]);
            $result = $stmt->fetch();
            return ($result['sub_count'] ?? 0) >= self::MAX_WEB_FORM_PER_IP;
        } catch (\PDOException $e) {
            error_log('RateLimiter::isWebFormLimited failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Cleanup old login attempts (call via cron or manual cleanup).
     * Removes attempts older than 24 hours.
     *
     * @return int Number of deleted rows
     */
    public static function cleanupOldAttempts(): int
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)"
            );
            $stmt->execute();
            return $stmt->rowCount();
        } catch (\PDOException $e) {
            error_log('RateLimiter::cleanupOldAttempts failed: ' . $e->getMessage());
            return 0;
        }
    }
}
