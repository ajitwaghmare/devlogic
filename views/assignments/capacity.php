<?php
/**
 * Agent Capacity View
 *
 * Displays a table of all sales agents with their workload metrics,
 * capacity settings, and inline editing. Color-coded progress bars for
 * quick visual status.
 *
 * @package LeadManagement\Views\Assignments
 */

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

require_once __DIR__ . '/../../helpers/AccessControl.php';
require_once __DIR__ . '/../../helpers/Flash.php';

$flash = Flash::get();
$canManage = AccessControl::hasPermission('assignments.manage_capacity');

ob_start();
?>

<!-- Flash Message -->
<?php if ($flash): ?>
    <div class="alert alert-<?php echo ($flash['type'] ?? 'success') === 'error' ? 'error' : 'success'; ?>">
        <?php echo $e($flash['message'] ?? ''); ?>
    </div>
<?php endif; ?>

<div class="section-card">
    <div class="section-header">
        <h3>Agent Capacity</h3>
        <div>
            <?php if ($canManage): ?>
            <form method="POST" action="<?php echo url('/assignments/capacity/recalculate'); ?>" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
                <button type="submit" class="btn btn-sm btn-outline">&#8635; Recalculate All</button>
            </form>
            <?php endif; ?>
            <a href="<?php echo url('/assignments'); ?>" class="btn btn-sm btn-outline">&larr; Back</a>
        </div>
    </div>
    <div class="section-body">
        <?php if (empty($capacities)): ?>
            <p class="text-muted">No agent capacity data found. Run recalculation or ensure sales agents exist.</p>
        <?php else: ?>
            <table class="data-table" id="capacity-table">
                <thead>
                    <tr>
                        <th>Agent</th>
                        <th>Role</th>
                        <th>Active Leads / Max</th>
                        <th>Today / Daily Max</th>
                        <th>Available</th>
                        <th>Note</th>
                        <th>Last Assigned</th>
                        <?php if ($canManage): ?><th>Actions</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($capacities as $cap):
                        $current = (int) ($cap['current_active_leads'] ?? 0);
                        $max = (int) ($cap['max_active_leads'] ?? 50);
                        $pct = $max > 0 ? round(($current / $max) * 100) : 0;
                        $barClass = $pct > 90 ? 'high' : ($pct > 70 ? 'medium' : 'low');
                        $todayAssign = (int) ($cap['today_assignments'] ?? 0);
                        $dailyMax = (int) ($cap['max_daily_assignments'] ?? 20);
                    ?>
                    <tr data-user-id="<?php echo (int) $cap['user_id']; ?>">
                        <td><?php echo $e(trim(($cap['first_name'] ?? '') . ' ' . ($cap['last_name'] ?? ''))); ?></td>
                        <td><span class="badge badge-info"><?php echo $e(ucwords(str_replace('_', ' ', $cap['role'] ?? ''))); ?></span></td>
                        <td>
                            <div style="display:flex; align-items:center; gap:8px;">
                                <div class="capacity-bar" style="flex:1;">
                                    <div class="capacity-bar-fill <?php echo $barClass; ?>" style="width:<?php echo min(100, $pct); ?>%;"></div>
                                </div>
                                <span class="capacity-numbers"><?php echo $current; ?> / <span class="editable-max" data-field="max_active_leads"><?php echo $max; ?></span></span>
                            </div>
                        </td>
                        <td>
                            <?php echo $todayAssign; ?> / <span class="editable-daily" data-field="max_daily_assignments"><?php echo $dailyMax; ?></span>
                        </td>
                        <td>
                            <?php if ($canManage): ?>
                                <label class="toggle-switch">
                                    <input type="checkbox" class="availability-toggle" data-user-id="<?php echo (int) $cap['user_id']; ?>"
                                           <?php echo !empty($cap['is_available']) ? 'checked' : ''; ?>>
                                    <span class="toggle-slider"></span>
                                </label>
                            <?php else: ?>
                                <span class="badge <?php echo !empty($cap['is_available']) ? 'badge-success' : 'badge-danger'; ?>">
                                    <?php echo !empty($cap['is_available']) ? 'Yes' : 'No'; ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $e($cap['availability_note'] ?? '—'); ?></td>
                        <td><?php echo !empty($cap['last_assigned_at']) ? $e(date('M j, g:ia', strtotime($cap['last_assigned_at']))) : '—'; ?></td>
                        <?php if ($canManage): ?>
                        <td>
                            <button type="button" class="btn btn-sm btn-outline edit-capacity-btn"
                                    data-user-id="<?php echo (int) $cap['user_id']; ?>"
                                    data-max="<?php echo $max; ?>"
                                    data-daily="<?php echo $dailyMax; ?>"
                                    data-available="<?php echo !empty($cap['is_available']) ? '1' : '0'; ?>"
                                    data-note="<?php echo $e($cap['availability_note'] ?? ''); ?>">Edit</button>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Edit Capacity Modal -->
<?php if ($canManage): ?>
<div class="modal-overlay" id="capacity-modal" style="display:none;">
    <div class="modal">
        <div class="modal-header">
            <h3>Edit Agent Capacity</h3>
            <button class="modal-close" onclick="document.getElementById('capacity-modal').style.display='none'">&times;</button>
        </div>
        <div class="modal-body">
            <form id="capacity-form">
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
                <input type="hidden" name="user_id" id="cap-user-id">
                <div class="form-group">
                    <label>Max Active Leads</label>
                    <input type="number" name="max_active_leads" id="cap-max" min="1" max="500" required>
                </div>
                <div class="form-group">
                    <label>Max Daily Assignments</label>
                    <input type="number" name="max_daily_assignments" id="cap-daily" min="1" max="100" required>
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_available" id="cap-avail" value="1"> Available for Assignments
                    </label>
                </div>
                <div class="form-group">
                    <label>Availability Note</label>
                    <input type="text" name="availability_note" id="cap-note" placeholder="e.g., On vacation until Friday">
                </div>
            </form>
        </div>
        <div class="modal-footer">
            <button class="btn btn-outline" onclick="document.getElementById('capacity-modal').style.display='none'">Cancel</button>
            <button class="btn btn-primary" id="cap-save-btn">Save Changes</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var csrfToken = <?php echo json_encode($csrfToken); ?>;

    // Edit capacity modal
    document.querySelectorAll('.edit-capacity-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            document.getElementById('cap-user-id').value = btn.dataset.userId;
            document.getElementById('cap-max').value = btn.dataset.max;
            document.getElementById('cap-daily').value = btn.dataset.daily;
            document.getElementById('cap-avail').checked = btn.dataset.available === '1';
            document.getElementById('cap-note').value = btn.dataset.note;
            document.getElementById('capacity-modal').style.display = 'flex';
        });
    });

    // Save capacity
    document.getElementById('cap-save-btn').addEventListener('click', function() {
        var form = document.getElementById('capacity-form');
        var fd = new FormData(form);
        if (!fd.get('is_available')) fd.set('is_available', '0');

        fetch(BASE_URL + '/assignments/capacity/update', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    location.reload();
                } else {
                    alert(data.message || 'Failed to update.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    });

    // Availability toggle
    document.querySelectorAll('.availability-toggle').forEach(function(toggle) {
        toggle.addEventListener('change', function() {
            var fd = new FormData();
            fd.append('csrf_token', csrfToken);
            fd.append('user_id', toggle.dataset.userId);
            fd.append('is_available', toggle.checked ? '1' : '0');
            fd.append('max_active_leads', '50');
            fd.append('max_daily_assignments', '20');

            fetch(BASE_URL + '/assignments/capacity/update', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data.success) {
                        toggle.checked = !toggle.checked;
                        alert(data.message || 'Failed to update.');
                    }
                });
        });
    });
});
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
