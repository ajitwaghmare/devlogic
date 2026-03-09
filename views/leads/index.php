<?php
/**
 * Leads Index View
 *
 * Displays the leads list with search, filters, sorting, pagination, and bulk actions.
 *
 * @package LeadManagement\Views\Leads
 */

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

// Build query string helper for sort links
$buildSortUrl = function ($column) use ($filters) {
    $params = $filters;
    $params['sort_by'] = $column;
    $params['sort_order'] = ($filters['sort_by'] === $column && $filters['sort_order'] === 'ASC') ? 'DESC' : 'ASC';
    unset($params['page']);
    return url('/leads') . '?' . http_build_query($params);
};

$sortIndicator = function ($column) use ($filters) {
    if ($filters['sort_by'] !== $column) return '';
    return $filters['sort_order'] === 'ASC' ? ' &#9650;' : ' &#9660;';
};

ob_start();
?>

<!-- Flash Message -->
<?php if (!empty($message)): ?>
    <div class="alert alert-<?php echo $messageType === 'error' ? 'error' : 'success'; ?>">
        <?php echo $e($message); ?>
    </div>
<?php endif; ?>

<!-- Search & Filters -->
<div class="section-card">
    <form method="GET" action="<?php echo url('/leads'); ?>" class="filters-form" id="filters-form">
        <div class="filters-row">
            <div class="filter-group filter-search">
                <input type="text" name="search" id="lead-search" placeholder="Search name, email, company..."
                       value="<?php echo $e($filters['search']); ?>">
            </div>
            <div class="filter-group">
                <select name="status">
                    <option value="">All Statuses</option>
                    <?php foreach ($statuses as $s): ?>
                        <option value="<?php echo $e($s['name']); ?>" <?php echo $filters['status'] === $s['name'] ? 'selected' : ''; ?>><?php echo $e($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <select name="source">
                    <option value="">All Sources</option>
                    <?php foreach ($sources as $s): ?>
                        <option value="<?php echo $e($s['name']); ?>" <?php echo $filters['source'] === $s['name'] ? 'selected' : ''; ?>><?php echo $e($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <select name="priority">
                    <option value="">All Priorities</option>
                    <?php foreach ($priorities as $p): ?>
                        <option value="<?php echo $e($p); ?>" <?php echo $filters['priority'] === $p ? 'selected' : ''; ?>><?php echo $e($p); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <input type="date" name="date_from" value="<?php echo $e($filters['date_from']); ?>" placeholder="From">
            </div>
            <div class="filter-group">
                <input type="date" name="date_to" value="<?php echo $e($filters['date_to']); ?>" placeholder="To">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                <a href="<?php echo url('/leads'); ?>" class="btn btn-outline btn-sm">Clear</a>
            </div>
        </div>

        <!-- Hidden sort fields -->
        <input type="hidden" name="sort_by" value="<?php echo $e($filters['sort_by']); ?>">
        <input type="hidden" name="sort_order" value="<?php echo $e($filters['sort_order']); ?>">
        <input type="hidden" name="per_page" value="<?php echo (int) $perPage; ?>">
    </form>
</div>

<!-- Toolbar -->
<div class="toolbar">
    <div class="toolbar-left">
        <a href="<?php echo url('/leads/create'); ?>" class="btn btn-primary">+ Add Lead</a>
        <span class="result-count"><?php echo $e($total); ?> lead(s) found</span>
    </div>
    <div class="toolbar-right">
        <label>Per page:
            <select id="per-page-select" onchange="document.querySelector('input[name=per_page]').value=this.value; document.getElementById('filters-form').submit();">
                <?php foreach ([10, 25, 50] as $pp): ?>
                    <option value="<?php echo $pp; ?>" <?php echo $perPage === $pp ? 'selected' : ''; ?>><?php echo $pp; ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
</div>

<!-- Bulk Actions Form -->
<form method="POST" action="<?php echo url('/leads/bulk'); ?>" id="bulk-form">
    <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">

    <!-- Bulk Action Bar (hidden until selections made) -->
    <div class="bulk-bar" id="bulk-bar" style="display:none;">
        <span id="bulk-count">0</span> selected &mdash;
        <select name="bulk_action" id="bulk-action">
            <option value="">Choose action...</option>
            <option value="delete">Delete Selected</option>
            <option value="status_update">Change Status</option>
        </select>
        <select name="bulk_status" id="bulk-status" style="display:none;">
            <?php foreach ($statuses as $s): ?>
                <option value="<?php echo $e($s['name']); ?>"><?php echo $e($s['name']); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-sm btn-danger" id="bulk-submit">Apply</button>
    </div>

    <!-- Leads Table -->
    <div class="table-responsive">
        <table class="leads-table">
            <thead>
                <tr>
                    <th class="col-checkbox"><input type="checkbox" id="select-all"></th>
                    <th><a href="<?php echo $buildSortUrl('first_name'); ?>">Name<?php echo $sortIndicator('first_name'); ?></a></th>
                    <th><a href="<?php echo $buildSortUrl('email'); ?>">Email<?php echo $sortIndicator('email'); ?></a></th>
                    <th>Phone</th>
                    <th><a href="<?php echo $buildSortUrl('company'); ?>">Company<?php echo $sortIndicator('company'); ?></a></th>
                    <th><a href="<?php echo $buildSortUrl('status_id'); ?>">Status<?php echo $sortIndicator('status_id'); ?></a></th>
                    <th><a href="<?php echo $buildSortUrl('source_id'); ?>">Source<?php echo $sortIndicator('source_id'); ?></a></th>
                    <th><a href="<?php echo $buildSortUrl('priority'); ?>">Priority<?php echo $sortIndicator('priority'); ?></a></th>
                    <th><a href="<?php echo $buildSortUrl('created_at'); ?>">Created<?php echo $sortIndicator('created_at'); ?></a></th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($leads)): ?>
                    <?php foreach ($leads as $lead): ?>
                    <tr>
                        <td><input type="checkbox" name="lead_ids[]" value="<?php echo (int) $lead['id']; ?>" class="lead-checkbox"></td>
                        <td>
                            <a href="<?php echo url('/leads/view/' . (int) $lead['id']); ?>"><?php echo $e(trim(($lead['first_name'] ?? '') . ' ' . ($lead['last_name'] ?? ''))); ?></a>
                        </td>
                        <td><?php echo $e($lead['email']); ?></td>
                        <td><?php echo $e($lead['phone'] ?? '-'); ?></td>
                        <td><?php echo $e($lead['company'] ?? '-'); ?></td>
                        <td>
                            <select class="status-select badge badge-<?php echo strtolower($lead['status_name'] ?? ''); ?>"
                                    data-lead-id="<?php echo (int) $lead['id']; ?>"
                                    data-original="<?php echo $e($lead['status_name'] ?? ''); ?>">
                                <?php foreach ($statuses as $s): ?>
                                    <option value="<?php echo $e($s['name']); ?>" <?php echo ($lead['status_name'] ?? '') === $s['name'] ? 'selected' : ''; ?>><?php echo $e($s['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td><?php echo $e($lead['source_name'] ?? '-'); ?></td>
                        <td><span class="priority-badge priority-<?php echo strtolower($lead['priority'] ?? 'medium'); ?>"><?php echo $e($lead['priority'] ?? 'Medium'); ?></span></td>
                        <td><?php echo $e(date('M d, Y', strtotime($lead['created_at']))); ?></td>
                        <td class="actions-cell">
                            <a href="<?php echo url('/leads/view/' . (int) $lead['id']); ?>" class="btn btn-xs btn-outline" title="View">&#128065;</a>
                            <a href="<?php echo url('/leads/edit/' . (int) $lead['id']); ?>" class="btn btn-xs btn-primary" title="Edit">&#9998;</a>
                            <button type="button" class="btn btn-xs btn-danger delete-btn"
                                    data-id="<?php echo (int) $lead['id']; ?>"
                                    data-name="<?php echo $e(trim(($lead['first_name'] ?? '') . ' ' . ($lead['last_name'] ?? ''))); ?>"
                                    title="Delete">&#10005;</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="10" class="text-center text-muted">No leads found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</form>

<!-- Pagination -->
<?php if ($pages > 1): ?>
<div class="pagination">
    <?php if ($page > 1): ?>
        <a href="<?php echo url('/leads') . '?' . http_build_query(array_merge($filters, ['page' => $page - 1])); ?>" class="btn btn-sm btn-outline">&laquo; Prev</a>
    <?php endif; ?>

    <?php
    // Show page numbers with ellipsis
    $range = 2;
    for ($i = 1; $i <= $pages; $i++):
        if ($i === 1 || $i === $pages || ($i >= $page - $range && $i <= $page + $range)):
    ?>
        <?php if ($i === $page): ?>
            <span class="btn btn-sm btn-primary"><?php echo $i; ?></span>
        <?php else: ?>
            <a href="<?php echo url('/leads') . '?' . http_build_query(array_merge($filters, ['page' => $i])); ?>" class="btn btn-sm btn-outline"><?php echo $i; ?></a>
        <?php endif; ?>
    <?php
        elseif ($i === $page - $range - 1 || $i === $page + $range + 1):
            echo '<span class="pagination-ellipsis">...</span>';
        endif;
    endfor;
    ?>

    <?php if ($page < $pages): ?>
        <a href="<?php echo url('/leads') . '?' . http_build_query(array_merge($filters, ['page' => $page + 1])); ?>" class="btn btn-sm btn-outline">Next &raquo;</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Delete Confirmation Modal -->
<div class="modal-overlay" id="delete-modal" style="display:none;">
    <div class="modal">
        <div class="modal-header">
            <h3>Confirm Delete</h3>
            <button class="modal-close" id="modal-close">&times;</button>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete lead <strong id="delete-lead-name"></strong>?</p>
            <p class="text-muted">This action cannot be undone.</p>
        </div>
        <div class="modal-footer">
            <button class="btn btn-outline" id="modal-cancel">Cancel</button>
            <form method="POST" id="delete-form" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
                <button type="submit" class="btn btn-danger">Delete</button>
            </form>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
