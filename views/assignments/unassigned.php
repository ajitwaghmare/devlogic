<?php
/**
 * Unassigned Leads View
 *
 * Lists leads with no assigned agent. Supports bulk assignment
 * and individual quick-assign actions.
 *
 * @package LeadManagement\Views\Assignments
 */

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

require_once __DIR__ . '/../../helpers/Flash.php';

$flash = Flash::get();

ob_start();
?>

<!-- Flash Message -->
<?php if ($flash): ?>
    <div class="alert alert-<?php echo ($flash['type'] ?? 'success') === 'error' ? 'error' : 'success'; ?>">
        <?php echo $e($flash['message'] ?? ''); ?>
    </div>
<?php endif; ?>

<!-- Header & Bulk Actions -->
<div class="section-card" style="margin-bottom: 20px;">
    <div class="section-header">
        <h3>Unassigned Leads (<?php echo (int) $total; ?>)</h3>
        <a href="<?php echo url('/assignments'); ?>" class="btn btn-sm btn-outline">&larr; Back to Dashboard</a>
    </div>
    <div class="section-body">
        <form method="POST" action="<?php echo url('/assignments/bulk-assign'); ?>" id="bulk-assign-form">
            <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
            <div class="filters-row" style="margin-bottom: 16px;">
                <div class="filter-group">
                    <label>Assign Selected To:</label>
                    <select name="user_id" id="bulk-assign-agent" required>
                        <option value="">-- Select Agent --</option>
                        <?php foreach ($agents as $agent): ?>
                            <option value="<?php echo (int) $agent['id']; ?>">
                                <?php echo $e(trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? ''))); ?>
                                <?php if (isset($agent['current_active_leads'])): ?>
                                    (<?php echo (int) $agent['current_active_leads']; ?> active)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Reason (optional):</label>
                    <input type="text" name="reason" placeholder="Assignment reason">
                </div>
                <div class="filter-group" style="align-self: flex-end;">
                    <button type="submit" class="btn btn-primary" id="bulk-assign-btn" disabled>Assign Selected</button>
                </div>
            </div>

            <?php if (empty($leads)): ?>
                <div class="alert alert-success">No unassigned leads found. All leads are assigned!</div>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width:40px;"><input type="checkbox" id="select-all"></th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Company</th>
                            <th>Source</th>
                            <th>Priority</th>
                            <th>Created</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($leads as $lead): ?>
                        <tr id="lead-row-<?php echo (int) $lead['id']; ?>">
                            <td><input type="checkbox" name="lead_ids[]" value="<?php echo (int) $lead['id']; ?>" class="lead-checkbox"></td>
                            <td>
                                <a href="<?php echo url('/leads/view/' . (int) $lead['id']); ?>">
                                    <?php echo $e(trim(($lead['first_name'] ?? '') . ' ' . ($lead['last_name'] ?? ''))); ?>
                                </a>
                            </td>
                            <td><?php echo $e($lead['email'] ?? ''); ?></td>
                            <td><?php echo $e($lead['company'] ?? '—'); ?></td>
                            <td><?php echo $e($lead['source_name'] ?? $lead['source'] ?? '—'); ?></td>
                            <td>
                                <?php
                                $priBadge = ['Low' => 'badge-secondary', 'Medium' => 'badge-info', 'High' => 'badge-warning', 'Urgent' => 'badge-danger'];
                                $pri = $lead['priority'] ?? 'Medium';
                                ?>
                                <span class="badge <?php echo $priBadge[$pri] ?? 'badge-info'; ?>"><?php echo $e($pri); ?></span>
                            </td>
                            <td><?php echo $e(date('M j, Y', strtotime($lead['created_at']))); ?></td>
                            <td>
                                <div class="assign-dropdown">
                                    <button type="button" class="btn btn-sm btn-primary quick-assign-btn"
                                            data-lead-id="<?php echo (int) $lead['id']; ?>">Assign</button>
                                    <div class="assign-dropdown-menu" id="assign-menu-<?php echo (int) $lead['id']; ?>">
                                        <?php foreach ($agents as $agent): ?>
                                        <div class="assign-dropdown-item"
                                             data-lead-id="<?php echo (int) $lead['id']; ?>"
                                             data-user-id="<?php echo (int) $agent['id']; ?>">
                                            <span><?php echo $e(trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? ''))); ?></span>
                                            <?php if (isset($agent['current_active_leads'])): ?>
                                                <span class="workload"><?php echo (int) $agent['current_active_leads']; ?> leads</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($pages > 1): ?>
                <div class="pagination" style="margin-top:16px;">
                    <?php if ($page > 1): ?>
                        <a href="<?php echo url('/assignments/unassigned?page=' . ($page - 1)); ?>" class="btn btn-sm btn-outline">&laquo; Prev</a>
                    <?php endif; ?>
                    <?php for ($i = 1; $i <= $pages; $i++): ?>
                        <?php if ($i === $page): ?>
                            <span class="btn btn-sm btn-primary"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="<?php echo url('/assignments/unassigned?page=' . $i); ?>" class="btn btn-sm btn-outline"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    <?php if ($page < $pages): ?>
                        <a href="<?php echo url('/assignments/unassigned?page=' . ($page + 1)); ?>" class="btn btn-sm btn-outline">Next &raquo;</a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Select all checkbox
    var selectAll = document.getElementById('select-all');
    var checkboxes = document.querySelectorAll('.lead-checkbox');
    var bulkBtn = document.getElementById('bulk-assign-btn');

    function updateBulkBtn() {
        var checked = document.querySelectorAll('.lead-checkbox:checked');
        bulkBtn.disabled = checked.length === 0;
    }

    if (selectAll) {
        selectAll.addEventListener('change', function() {
            checkboxes.forEach(function(cb) { cb.checked = selectAll.checked; });
            updateBulkBtn();
        });
    }
    checkboxes.forEach(function(cb) {
        cb.addEventListener('change', updateBulkBtn);
    });

    // Quick-assign dropdowns
    var csrfToken = <?php echo json_encode($csrfToken); ?>;

    document.querySelectorAll('.quick-assign-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            // Close other menus
            document.querySelectorAll('.assign-dropdown-menu.show').forEach(function(m) { m.classList.remove('show'); });
            var menu = document.getElementById('assign-menu-' + btn.dataset.leadId);
            if (menu) menu.classList.toggle('show');
        });
    });

    // Close dropdown on outside click
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.assign-dropdown')) {
            document.querySelectorAll('.assign-dropdown-menu.show').forEach(function(m) { m.classList.remove('show'); });
        }
    });

    // Agent selection in dropdown
    document.querySelectorAll('.assign-dropdown-item').forEach(function(item) {
        item.addEventListener('click', function() {
            var leadId = item.dataset.leadId;
            var userId = item.dataset.userId;

            var formData = new FormData();
            formData.append('csrf_token', csrfToken);
            formData.append('lead_id', leadId);
            formData.append('user_id', userId);

            fetch(BASE_URL + '/assignments/assign', { method: 'POST', body: formData })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.success) {
                        var row = document.getElementById('lead-row-' + leadId);
                        if (row) {
                            row.style.opacity = '0.5';
                            row.querySelector('.assign-dropdown').innerHTML = '<span class="badge badge-success">Assigned to ' + (data.agent_name || 'agent') + '</span>';
                        }
                    } else {
                        alert(data.message || 'Assignment failed.');
                    }
                })
                .catch(function() { alert('Request failed.'); });

            // Close dropdown
            document.querySelectorAll('.assign-dropdown-menu.show').forEach(function(m) { m.classList.remove('show'); });
        });
    });
});
</script>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
