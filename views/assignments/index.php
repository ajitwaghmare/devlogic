<?php
/**
 * Assignment Dashboard View
 *
 * Shows summary cards, agent workload chart, active rules, recent history,
 * and quick actions for lead assignment management.
 *
 * @package LeadManagement\Views\Assignments
 */

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

require_once __DIR__ . '/../../helpers/AccessControl.php';
require_once __DIR__ . '/../../helpers/Flash.php';

$flash = Flash::get();
$agents = $capacities ?? [];

ob_start();
?>

<!-- Flash Message -->
<?php if ($flash): ?>
    <div class="alert alert-<?php echo ($flash['type'] ?? 'success') === 'error' ? 'error' : 'success'; ?>">
        <?php echo $e($flash['message'] ?? ''); ?>
    </div>
<?php endif; ?>

<!-- Summary Cards -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-value"><?php echo (int) ($stats['unassigned_count'] ?? 0); ?></div>
        <div class="stat-label">Unassigned Leads</div>
        <a href="<?php echo url('/assignments/unassigned'); ?>" class="stat-link">View All &rarr;</a>
    </div>
    <div class="stat-card">
        <div class="stat-value"><?php echo (int) ($stats['assigned_today'] ?? 0); ?></div>
        <div class="stat-label">Assigned Today</div>
    </div>
    <div class="stat-card">
        <div class="stat-value"><?php echo (int) ($stats['auto_assigned_today'] ?? 0); ?></div>
        <div class="stat-label">Auto-Assigned Today</div>
    </div>
    <div class="stat-card">
        <div class="stat-value"><?php echo (int) ($stats['manual_assigned_today'] ?? 0); ?></div>
        <div class="stat-label">Manually Assigned Today</div>
    </div>
</div>

<!-- Quick Actions -->
<div class="section-card" style="margin-bottom: 20px;">
    <div class="section-header">
        <h3>Quick Actions</h3>
    </div>
    <div class="section-body" style="display: flex; gap: 12px; flex-wrap: wrap;">
        <?php if (AccessControl::hasPermission('assignments.auto_assign')): ?>
        <form method="POST" action="<?php echo url('/assignments/auto-assign'); ?>" style="display:inline;"
              onsubmit="return confirm('This will auto-assign all unassigned leads. Continue?');">
            <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
            <button type="submit" class="btn btn-primary">&#9889; Auto-Assign Unassigned</button>
        </form>
        <?php endif; ?>
        <a href="<?php echo url('/assignments/unassigned'); ?>" class="btn btn-outline">View Unassigned Leads</a>
        <a href="<?php echo url('/assignments/rules'); ?>" class="btn btn-outline">Manage Rules</a>
        <a href="<?php echo url('/assignments/territories'); ?>" class="btn btn-outline">Manage Territories</a>
        <a href="<?php echo url('/assignments/capacity'); ?>" class="btn btn-outline">Agent Capacity</a>
    </div>
</div>

<!-- Reassign Agent Leads -->
<?php if (AccessControl::hasPermission('assignments.reassign')): ?>
<div class="section-card" style="margin-bottom: 20px;">
    <div class="section-header">
        <h3>Reassign Agent Leads</h3>
    </div>
    <div class="section-body">
        <form method="POST" action="<?php echo url('/assignments/reassign'); ?>" class="filters-form"
              onsubmit="return confirm('This will reassign all leads from the selected source agent to the target agent. Continue?');">
            <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
            <div class="filters-row">
                <div class="filter-group">
                    <label>From Agent</label>
                    <select name="from_user_id" required>
                        <option value="">-- Select Source Agent --</option>
                        <?php foreach ($agents as $agent): ?>
                            <option value="<?php echo (int) $agent['user_id']; ?>">
                                <?php echo $e($agent['first_name'] . ' ' . $agent['last_name']); ?>
                                (<?php echo (int) $agent['current_active_leads']; ?> active)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>To Agent</label>
                    <select name="to_user_id" required>
                        <option value="">-- Select Target Agent --</option>
                        <?php foreach ($agents as $agent): ?>
                            <option value="<?php echo (int) $agent['user_id']; ?>">
                                <?php echo $e($agent['first_name'] . ' ' . $agent['last_name']); ?>
                                (<?php echo (int) $agent['current_active_leads']; ?> active)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Reason (optional)</label>
                    <input type="text" name="reason" placeholder="Reason for reassignment">
                </div>
                <div class="filter-group" style="align-self: flex-end;">
                    <button type="submit" class="btn btn-warning">Reassign All</button>
                </div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Agent Workload Chart -->
<?php if (!empty($agents)): ?>
<div class="section-card" style="margin-bottom: 20px;">
    <div class="section-header">
        <h3>Agent Workload</h3>
    </div>
    <div class="section-body">
        <canvas id="workloadChart" height="<?php echo max(200, count($agents) * 40); ?>"></canvas>
    </div>
</div>
<?php endif; ?>

<!-- Active Assignment Rules -->
<div class="section-card" style="margin-bottom: 20px;">
    <div class="section-header">
        <h3>Active Assignment Rules</h3>
        <a href="<?php echo url('/assignments/rules'); ?>" class="btn btn-sm btn-outline">View All</a>
    </div>
    <div class="section-body">
        <?php if (empty($rules)): ?>
            <p class="text-muted">No assignment rules configured. <a href="<?php echo url('/assignments/rules/create'); ?>">Create one</a>.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Strategy</th>
                        <th>Priority</th>
                        <th>Default</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rules as $rule): ?>
                    <tr>
                        <td><?php echo $e($rule['name']); ?></td>
                        <td>
                            <?php
                            $strategyBadge = [
                                'round_robin' => 'badge-round-robin',
                                'load_based' => 'badge-load-based',
                                'territory_based' => 'badge-territory',
                                'manual' => 'badge-manual-assign',
                            ];
                            $cls = $strategyBadge[$rule['strategy']] ?? 'badge-manual-assign';
                            ?>
                            <span class="badge <?php echo $cls; ?>"><?php echo $e(ucwords(str_replace('_', ' ', $rule['strategy']))); ?></span>
                        </td>
                        <td><?php echo (int) $rule['priority']; ?></td>
                        <td><?php echo !empty($rule['is_default']) ? '&#9733;' : ''; ?></td>
                        <td>
                            <span class="badge <?php echo !empty($rule['is_active']) ? 'badge-success' : 'badge-secondary'; ?>">
                                <?php echo !empty($rule['is_active']) ? 'Active' : 'Inactive'; ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Recent Assignment History -->
<div class="section-card">
    <div class="section-header">
        <h3>Recent Assignment History</h3>
        <a href="<?php echo url('/assignments/history'); ?>" class="btn btn-sm btn-outline">View All</a>
    </div>
    <div class="section-body">
        <?php if (empty($recentHistory)): ?>
            <p class="text-muted">No assignment history yet.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Lead</th>
                        <th>From</th>
                        <th>To</th>
                        <th>Type</th>
                        <th>Rule</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentHistory as $h): ?>
                    <tr>
                        <td><?php echo $e(date('M j, g:ia', strtotime($h['assigned_at']))); ?></td>
                        <td>
                            <a href="<?php echo url('/leads/view/' . (int) $h['lead_id']); ?>">
                                Lead #<?php echo (int) $h['lead_id']; ?>
                            </a>
                        </td>
                        <td><?php echo $e($h['from_name'] ?? '—'); ?></td>
                        <td><?php echo $e($h['to_name'] ?? '—'); ?></td>
                        <td>
                            <?php
                            $typeBadge = [
                                'auto' => 'badge-auto',
                                'manual' => 'badge-manual-assign',
                                'bulk' => 'badge-bulk',
                                'reassign' => 'badge-reassign',
                            ];
                            $tc = $typeBadge[$h['assignment_type'] ?? ''] ?? 'badge-manual-assign';
                            ?>
                            <span class="badge <?php echo $tc; ?>"><?php echo $e(ucfirst($h['assignment_type'] ?? 'manual')); ?></span>
                        </td>
                        <td><?php echo $e($h['rule_name'] ?? '—'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Workload Chart JS -->
<?php if (!empty($agents)): ?>
<script>
window.addEventListener('DOMContentLoaded', function() {
    if (typeof Chart === 'undefined') return;
    var ctx = document.getElementById('workloadChart');
    if (!ctx) return;

    var agents = <?php echo json_encode(array_values($agents)); ?>;
    var labels = agents.map(function(a) { return (a.first_name || '') + ' ' + (a.last_name || ''); });
    var current = agents.map(function(a) { return parseInt(a.current_active_leads) || 0; });
    var max = agents.map(function(a) { return parseInt(a.max_active_leads) || 50; });

    var colors = current.map(function(c, i) {
        var pct = max[i] > 0 ? (c / max[i]) * 100 : 0;
        if (pct > 90) return '#e74c3c';
        if (pct > 70) return '#f39c12';
        return '#27ae60';
    });

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Active Leads',
                    data: current,
                    backgroundColor: colors,
                    barPercentage: 0.6,
                },
                {
                    label: 'Max Capacity',
                    data: max,
                    backgroundColor: 'rgba(0,0,0,0.08)',
                    barPercentage: 0.6,
                }
            ]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } },
            scales: {
                x: { beginAtZero: true, title: { display: true, text: 'Leads' } }
            }
        }
    });
});
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
