<?php

/**
 * Database Connection Configuration
 *
 * Provides a singleton PDO connection to the lead_management MySQL database.
 * All queries use PDO prepared statements for security.
 *
 * @package LeadManagement\Config
 */

/** @var string Database host */
define('DB_HOST', '127.0.0.1');

/** @var string Database name */
define('DB_NAME', 'lead_management');

/** @var string Database username */
define('DB_USER', 'root');

/** @var string Database password */
define('DB_PASS', '');

/** @var string Database charset */
define('DB_CHARSET', 'utf8mb4');

/**
 * Class Database
 *
 * Singleton wrapper for PDO database connections.
 * Supports persistent connections for high-concurrency environments.
 */
class Database
{
    /** @var PDO|null Singleton PDO instance */
    private static $instance = null;

    /**
     * Get the singleton PDO connection instance.
     *
     * @return PDO
     * @throws PDOException If connection fails
     */
    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                DB_HOST,
                DB_NAME,
                DB_CHARSET
            );

            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_PERSISTENT         => false, // Set to true for persistent connections in production
            ];

            // MYSQL_ATTR_INIT_COMMAND is only available with pdo_mysql
            if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
                $options[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET NAMES " . DB_CHARSET;
            }

            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                error_log('Database connection failed: ' . $e->getMessage());
                die('Database connection failed. Please check the configuration.');
            }
        }

        return self::$instance;
    }

    /**
     * Reset the singleton instance (useful for testing or reconnection).
     *
     * @return void
     */
    public static function resetConnection(): void
    {
        self::$instance = null;
    }

    /**
     * Set the singleton instance (useful for testing to inject test connection).
     *
     * @param PDO $pdo
     * @return void
     */
    public static function setConnection(PDO $pdo): void
    {
        self::$instance = $pdo;
    }

    /** Prevent cloning of the singleton */
    private function __clone() {}

    /** Prevent unserialization of the singleton */
    public function __wakeup()
    {
        throw new \Exception("Cannot unserialize singleton");
    }
}
