<?php
/**
 * Header Partial
 *
 * Top navigation bar with hamburger menu toggle, page title, and user controls.
 *
 * @package LeadManagement\Views\Partials
 */
?>
<header class="top-header">
    <button class="hamburger" id="hamburger-btn" aria-label="Toggle sidebar">
        <span></span>
        <span></span>
        <span></span>
    </button>

    <h1 class="page-title"><?php echo htmlspecialchars($pageTitle ?? 'Dashboard', ENT_QUOTES, 'UTF-8'); ?></h1>

    <div class="header-actions">
        <span class="header-user">
            <?php echo htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
        </span>
        <a href="<?php echo url('/logout'); ?>" class="btn btn-sm btn-outline">Logout</a>
    </div>
</header>
