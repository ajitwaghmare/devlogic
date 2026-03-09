<?php
/**
 * Assignment History View
 *
 * Displays a filterable, paginated log of all lead assignments,
 * reassignments, and auto-assignments.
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

<div class="section-card">
    <div class="section-header">
        <h3><?php echo $e($pageTitle); ?></h3>
        <a href="<?php echo url('/assignments'); ?>" class="btn btn-sm btn-outline">&larr; Back to Dashboard</a>
    </div>

    <?php if (!isset($lead)): ?>
    <!-- Filters -->
    <div class="section-body" style="border-bottom: 1px solid var(--gray-200);">
        <form method="GET" action="<?php echo url('/assignments/history'); ?>" class="filters-form">
            <div class="filters-row">
                <div class="filter-group">
                    <label>Assignment Type</label>
                    <select name="type">
                        <option value="">All Types</option>
                        <option value="auto" <?php echo ($_GET['type'] ?? '') === 'auto' ? 'selected' : ''; ?>>Auto</option>
                        <option value="manual" <?php echo ($_GET['type'] ?? '') === 'manual' ? 'selected' : ''; ?>>Manual</option>
                        <option value="bulk" <?php echo ($_GET['type'] ?? '') === 'bulk' ? 'selected' : ''; ?>>Bulk</option>
                        <option value="reassign" <?php echo ($_GET['type'] ?? '') === 'reassign' ? 'selected' : ''; ?>>Reassign</option>
                    </select>
                </div>
                <?php if (!empty($agents)): ?>
                <div class="filter-group">
                    <label>Agent</label>
                    <select name="agent_id">
                        <option value="">All Agents</option>
                        <?php foreach ($agents as $agent): ?>
                            <option value="<?php echo (int) $agent['id']; ?>" <?php echo ((int) ($_GET['agent_id'] ?? 0)) === (int) $agent['id'] ? 'selected' : ''; ?>>
                                <?php echo $e(trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? ''))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="filter-group" style="align-self: flex-end;">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="<?php echo url('/assignments/history'); ?>" class="btn btn-outline">Reset</a>
                </div>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="section-body">
        <?php if (empty($history)): ?>
            <p class="text-muted">No assignment history found.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date/Time</th>
                        <th>Lead</th>
                        <th>From Agent</th>
                        <th>To Agent</th>
                        <th>Type</th>
                        <th>Rule Applied</th>
                        <th>Reason</th>
                        <th>Assigned By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $h): ?>
                    <tr>
                        <td><?php echo $e(date('M j, Y g:ia', strtotime($h['assigned_at']))); ?></td>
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
                        <td><?php echo $e($h['reason'] ?? '—'); ?></td>
                        <td><?php echo $e($h['assigned_by_name'] ?? 'System'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
