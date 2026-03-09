<?php
/**
 * Users Index View
 *
 * Displays user list with search, filters, and role counts.
 * Variables: $users, $totalUsers, $totalPages, $page, $perPage,
 *            $search, $role, $status, $userCounts, $allRoles, $pageTitle.
 *
 * @package LeadManagement\Views\Users
 */

require_once __DIR__ . '/../../helpers/Flash.php';
require_once __DIR__ . '/../../helpers/AccessControl.php';

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

ob_start();
?>

<!-- Flash Messages -->
<?php if (Flash::hasMessages()): ?>
    <?php foreach (Flash::get() as $msg): ?>
        <div class="alert alert-<?php echo $e($msg['type']); ?>">
            <?php echo $msg['message']; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<!-- Stats Cards -->
<div class="stats-row">
    <div class="stat-card">
        <div class="stat-value"><?php echo $totalUsers; ?></div>
        <div class="stat-label">Total Users</div>
    </div>
    <?php foreach ($allRoles as $roleKey => $roleLabel): ?>
        <div class="stat-card">
            <div class="stat-value"><?php echo $userCounts[$roleKey] ?? 0; ?></div>
            <div class="stat-label"><?php echo $e($roleLabel); ?></div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Search & Filters -->
<div class="section-card">
    <form method="GET" action="<?php echo url('/users'); ?>" class="filters-form">
        <div class="filters-row">
            <div class="filter-group filter-search">
                <input type="text" name="search" placeholder="Search name, username, email..."
                       value="<?php echo $e($search); ?>">
            </div>
            <div class="filter-group">
                <select name="role">
                    <option value="">All Roles</option>
                    <?php foreach ($allRoles as $rKey => $rLabel): ?>
                        <option value="<?php echo $e($rKey); ?>" <?php echo ($role ?? '') === $rKey ? 'selected' : ''; ?>>
                            <?php echo $e($rLabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <select name="status">
                    <option value="">All Statuses</option>
                    <option value="1" <?php echo ($status ?? '') === '1' ? 'selected' : ''; ?>>Active</option>
                    <option value="0" <?php echo ($status ?? '') === '0' ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <div class="filter-group">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?php echo url('/users'); ?>" class="btn btn-secondary">Reset</a>
            </div>
        </div>
    </form>
</div>

<!-- Actions -->
<div class="section-header">
    <h2>Users (<?php echo $totalUsers; ?>)</h2>
    <a href="<?php echo url('/users/create'); ?>" class="btn btn-primary">+ New User</a>
</div>

<!-- Users Table -->
<div class="section-card">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Last Login</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr><td colspan="7" class="text-center">No users found.</td></tr>
                <?php else: ?>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td>
                                <strong><?php echo $e($u['first_name'] . ' ' . $u['last_name']); ?></strong>
                            </td>
                            <td><?php echo $e($u['username']); ?></td>
                            <td><?php echo $e($u['email']); ?></td>
                            <td>
                                <span class="badge badge-<?php echo $e(AccessControl::getRoleBadgeClass($u['role'])); ?>">
                                    <?php echo $e(AccessControl::getRoleLabel($u['role'])); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($u['is_active']): ?>
                                    <span class="badge badge-success">Active</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo $u['last_login_at'] ? date('M j, Y g:i A', strtotime($u['last_login_at'])) : '<span class="text-muted">Never</span>'; ?>
                            </td>
                            <td class="actions-cell">
                                <a href="<?php echo url('/users/edit/' . $u['id']); ?>" class="btn btn-sm btn-secondary">Edit</a>

                                <?php if ($u['id'] !== ($_SESSION['user_id'] ?? null)): ?>
                                    <form method="POST" action="<?php echo url('/users/toggle-active/' . $u['id']); ?>" style="display:inline;">
                                        <button type="submit" class="btn btn-sm <?php echo $u['is_active'] ? 'btn-warning' : 'btn-success'; ?>"
                                                onclick="return confirm('<?php echo $u['is_active'] ? 'Deactivate' : 'Activate'; ?> this user?')">
                                            <?php echo $u['is_active'] ? 'Deactivate' : 'Activate'; ?>
                                        </button>
                                    </form>

                                    <form method="POST" action="<?php echo url('/users/delete/' . $u['id']); ?>" style="display:inline;">
                                        <button type="submit" class="btn btn-sm btn-danger"
                                                onclick="return confirm('Are you sure you want to delete this user? This action cannot be undone.')">
                                            Delete
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
                <a href="<?php echo url('/users') . '?' . http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" class="btn btn-sm btn-secondary">&laquo; Previous</a>
            <?php endif; ?>

            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                <a href="<?php echo url('/users') . '?' . http_build_query(array_merge($_GET, ['page' => $i])); ?>"
                   class="btn btn-sm <?php echo $i === $page ? 'btn-primary' : 'btn-secondary'; ?>">
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>

            <?php if ($page < $totalPages): ?>
                <a href="<?php echo url('/users') . '?' . http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" class="btn btn-sm btn-secondary">Next &raquo;</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
