<?php
/**
 * Master Layout Template (v3)
 *
 * Wraps all page content with header, sidebar, and footer.
 * Includes flash messages and session timeout warning.
 * Variables expected: $pageTitle, $currentPage, $content (or included views set these).
 *
 * @package LeadManagement\Views\Layouts
 */

require_once __DIR__ . '/../../helpers/Flash.php';

$username = htmlspecialchars($_SESSION['username'] ?? 'Guest', ENT_QUOTES, 'UTF-8');
$userRole = htmlspecialchars($_SESSION['user_role'] ?? '', ENT_QUOTES, 'UTF-8');
$fullName = htmlspecialchars($_SESSION['full_name'] ?? $username, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle ?? 'Lead Management System', ENT_QUOTES, 'UTF-8'); ?> - LMS</title>
    <link rel="stylesheet" href="<?php echo url('/css/style.css'); ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
</head>
<body>
    <?php require __DIR__ . '/../partials/sidebar.php'; ?>

    <div class="main-wrapper">
        <?php require __DIR__ . '/../partials/header.php'; ?>

        <main class="main-content">
            <!-- Toast container for notifications -->
            <div id="toast-container"></div>

            <!-- Session timeout warning modal -->
            <div id="session-timeout-modal" class="modal" style="display:none;">
                <div class="modal-content">
                    <h3>Session Expiring</h3>
                    <p>Your session will expire in <span id="session-timeout-countdown">60</span> seconds due to inactivity.</p>
                    <div class="modal-actions">
                        <button id="session-extend-btn" class="btn btn-primary">Stay Logged In</button>
                        <a href="<?php echo url('/logout'); ?>" class="btn btn-secondary">Logout</a>
                    </div>
                </div>
            </div>

            <?php echo $content ?? ''; ?>
        </main>

        <?php require __DIR__ . '/../partials/footer.php'; ?>
    </div>

    <script>
    var BASE_URL = <?php echo json_encode(defined('BASE_URL') ? BASE_URL : ''); ?>;
    var SESSION_TIMEOUT = 1800; // 30 minutes in seconds
    var SESSION_WARNING = 120;  // Show warning at 2 minutes before timeout
    </script>
    <script src="<?php echo url('/js/app.js'); ?>"></script>
</body>
</html>
