<?php
/**
 * Sidebar Partial (v3)
 *
 * Navigation sidebar with RBAC-based menu items.
 * Highlights the active page based on $currentPage variable.
 *
 * @package LeadManagement\Views\Partials
 */

require_once __DIR__ . '/../../helpers/AccessControl.php';

$currentPage = $currentPage ?? '';
$userRole    = $_SESSION['user_role'] ?? '';
$fullName    = $_SESSION['full_name'] ?? ($_SESSION['username'] ?? 'Guest');
$username    = $_SESSION['username'] ?? 'Guest';
?>
<!-- Sidebar overlay for mobile -->
<div class="sidebar-overlay" id="sidebar-overlay"></div>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <h2 class="sidebar-logo">LMS</h2>
        <span class="sidebar-subtitle">Lead Management</span>
    </div>

    <nav class="sidebar-nav">
        <ul>
            <li>
                <a href="<?php echo url('/'); ?>" class="<?php echo $currentPage === 'dashboard' ? 'active' : ''; ?>">
                    <span class="nav-icon">&#9632;</span>
                    <span class="nav-text">Dashboard</span>
                </a>
            </li>

            <?php if (AccessControl::hasPermission('leads.view_all') || AccessControl::hasPermission('leads.view_own')): ?>
            <li>
                <a href="<?php echo url('/leads'); ?>" class="<?php echo $currentPage === 'leads' ? 'active' : ''; ?>">
                    <span class="nav-icon">&#9733;</span>
                    <span class="nav-text">Leads</span>
                </a>
            </li>
            <?php endif; ?>

            <?php if (AccessControl::hasPermission('leads.create')): ?>
            <li>
                <a href="<?php echo url('/leads/create'); ?>">
                    <span class="nav-icon">&#43;</span>
                    <span class="nav-text">Add Lead</span>
                </a>
            </li>
            <?php endif; ?>

            <?php if (AccessControl::hasPermission('leads.import')): ?>
            <li>
                <a href="<?php echo url('/leads/import'); ?>" class="<?php echo $currentPage === 'import' ? 'active' : ''; ?>">
                    <span class="nav-icon">&#8593;</span>
                    <span class="nav-text">Import Leads</span>
                </a>
            </li>
            <?php endif; ?>

            <?php if (AccessControl::hasPermission('leads.assign') || AccessControl::hasPermission('assignments.view')): ?>
            <li class="nav-section-title">Assignments</li>
            <li>
                <a href="<?php echo url('/assignments'); ?>" class="<?php echo $currentPage === 'assignments' ? 'active' : ''; ?>">
                    <span class="nav-icon">&#128203;</span>
                    <span class="nav-text">Overview</span>
                </a>
            </li>
            <li>
                <a href="<?php echo url('/assignments/unassigned'); ?>">
                    <span class="nav-icon">&#9888;</span>
                    <span class="nav-text">Unassigned Leads</span>
                </a>
            </li>
            <li>
                <a href="<?php echo url('/assignments/rules'); ?>">
                    <span class="nav-icon">&#9881;</span>
                    <span class="nav-text">Rules</span>
                </a>
            </li>
            <li>
                <a href="<?php echo url('/assignments/territories'); ?>">
                    <span class="nav-icon">&#127758;</span>
                    <span class="nav-text">Territories</span>
                </a>
            </li>
            <li>
                <a href="<?php echo url('/assignments/capacity'); ?>">
                    <span class="nav-icon">&#128200;</span>
                    <span class="nav-text">Agent Capacity</span>
                </a>
            </li>
            <li>
                <a href="<?php echo url('/assignments/history'); ?>">
                    <span class="nav-icon">&#128337;</span>
                    <span class="nav-text">History</span>
                </a>
            </li>
            <?php endif; ?>

            <?php if (AccessControl::hasPermission('users.create')): ?>
            <li class="nav-section-title">Administration</li>
            <li>
                <a href="<?php echo url('/users'); ?>" class="<?php echo $currentPage === 'users' ? 'active' : ''; ?>">
                    <span class="nav-icon">&#9775;</span>
                    <span class="nav-text">User Management</span>
                </a>
            </li>
            <?php endif; ?>

            <li class="nav-section-title">Account</li>
            <li>
                <a href="<?php echo url('/profile'); ?>" class="<?php echo $currentPage === 'profile' ? 'active' : ''; ?>">
                    <span class="nav-icon">&#9998;</span>
                    <span class="nav-text">My Profile</span>
                </a>
            </li>
            <li>
                <a href="<?php echo url('/profile/change-password'); ?>">
                    <span class="nav-icon">&#128274;</span>
                    <span class="nav-text">Change Password</span>
                </a>
            </li>
        </ul>
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <span class="user-avatar"><?php echo strtoupper(substr($username, 0, 1)); ?></span>
            <div class="user-info">
                <span class="user-name"><?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="user-role">
                    <span class="badge badge-sm badge-<?php echo htmlspecialchars(AccessControl::getRoleBadgeClass($userRole), ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo htmlspecialchars(AccessControl::getRoleLabel($userRole), ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </span>
            </div>
        </div>
        <a href="<?php echo url('/logout'); ?>" class="sidebar-logout">Logout</a>
    </div>
</aside>
