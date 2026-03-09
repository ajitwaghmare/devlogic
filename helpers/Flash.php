<?php

/**
 * Flash Message Helper
 *
 * Provides session-based flash messages for one-time display.
 * Messages persist only until the next page load.
 *
 * Types: success, error, warning, info
 *
 * @package LeadManagement\Helpers
 */
class Flash
{
    /**
     * Set a flash message in the session.
     *
     * @param string $type    Message type: success|error|warning|info
     * @param string $message The message text
     * @return void
     */
    public static function set(string $type, string $message): void
    {
        $_SESSION['flash_messages'][] = [
            'type'    => $type,
            'message' => $message,
        ];
    }

    /**
     * Retrieve and clear all flash messages.
     *
     * @return array List of ['type' => string, 'message' => string]
     */
    public static function get(): array
    {
        $messages = $_SESSION['flash_messages'] ?? [];
        unset($_SESSION['flash_messages']);
        return $messages;
    }

    /**
     * Check if there are any pending flash messages.
     *
     * @return bool
     */
    public static function hasMessages(): bool
    {
        return !empty($_SESSION['flash_messages']);
    }

    /**
     * Set a success flash message.
     *
     * @param string $message
     * @return void
     */
    public static function success(string $message): void
    {
        self::set('success', $message);
    }

    /**
     * Set an error flash message.
     *
     * @param string $message
     * @return void
     */
    public static function error(string $message): void
    {
        self::set('error', $message);
    }

    /**
     * Set a warning flash message.
     *
     * @param string $message
     * @return void
     */
    public static function warning(string $message): void
    {
        self::set('warning', $message);
    }

    /**
     * Set an info flash message.
     *
     * @param string $message
     * @return void
     */
    public static function info(string $message): void
    {
        self::set('info', $message);
    }
}
