<?php
/**
 * Lead Detail View
 *
 * Displays full lead information and activity timeline.
 * Variables: $lead (array), $activities (array), $csrfToken, $pageTitle, $currentPage.
 *
 * @package LeadManagement\Views\Leads
 */

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

require_once __DIR__ . '/../../helpers/AccessControl.php';

ob_start();
?>

<div class="section-card">
    <div class="section-header">
        <h3>Lead Details</h3>
        <div>
            <a href="<?php echo url('/leads/edit/' . (int) $lead['id']); ?>" class="btn btn-sm btn-primary">Edit</a>
            <a href="<?php echo url('/leads'); ?>" class="btn btn-sm btn-outline">&larr; Back</a>
        </div>
    </div>

    <div class="lead-detail">
        <div class="detail-grid">
            <div class="detail-row">
                <span class="detail-label">ID</span>
                <span class="detail-value">#<?php echo (int) $lead['id']; ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Name</span>
                <span class="detail-value"><?php echo $e(trim(($lead['first_name'] ?? '') . ' ' . ($lead['last_name'] ?? ''))); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Email</span>
                <span class="detail-value"><a href="mailto:<?php echo $e($lead['email']); ?>"><?php echo $e($lead['email']); ?></a></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Phone</span>
                <span class="detail-value"><?php echo $e($lead['phone'] ?? 'N/A'); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Company</span>
                <span class="detail-value"><?php echo $e($lead['company'] ?? 'N/A'); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Source</span>
                <span class="detail-value"><?php echo $e($lead['source_name'] ?? 'N/A'); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Status</span>
                <span class="detail-value">
                    <span class="badge badge-<?php echo strtolower($lead['status_name'] ?? ''); ?>"><?php echo $e($lead['status_name'] ?? 'N/A'); ?></span>
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Priority</span>
                <span class="detail-value">
                    <span class="priority-badge priority-<?php echo strtolower($lead['priority'] ?? 'medium'); ?>"><?php echo $e($lead['priority'] ?? 'Medium'); ?></span>
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Assigned To</span>
                <span class="detail-value"><?php echo $e($lead['assigned_username'] ?? 'Unassigned'); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Created By</span>
                <span class="detail-value"><?php echo $e($lead['created_username'] ?? 'N/A'); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Created At</span>
                <span class="detail-value"><?php echo $e(date('F j, Y g:i A', strtotime($lead['created_at']))); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Updated At</span>
                <span class="detail-value"><?php echo $e(date('F j, Y g:i A', strtotime($lead['updated_at']))); ?></span>
            </div>
        </div>

        <?php if (!empty($lead['notes'])): ?>
        <div class="detail-notes">
            <h4>Notes</h4>
            <p><?php echo nl2br($e($lead['notes'])); ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Activity Timeline -->
<div class="section-card">
    <h3>Activity Timeline</h3>

    <?php if (!empty($activities)): ?>
        <div class="timeline">
            <?php foreach ($activities as $activity): ?>
            <div class="timeline-item">
                <div class="timeline-dot"></div>
                <div class="timeline-content">
                    <div class="timeline-header">
                        <strong><?php echo $e($activity['subject']); ?></strong>
                        <span class="timeline-date"><?php echo $e(date('M d, Y g:i A', strtotime($activity['created_at']))); ?></span>
                    </div>
                    <?php if (!empty($activity['description'])): ?>
                        <p class="timeline-details"><?php echo $e($activity['description']); ?></p>
                    <?php endif; ?>
                    <span class="timeline-user">by <?php echo $e($activity['username'] ?? 'System'); ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="text-muted">No activity recorded yet.</p>
    <?php endif; ?>
</div>

<!-- Assignment History & Reassign -->
<?php if (AccessControl::hasPermission('leads.assign') && !empty($assignmentHistory)): ?>
<div class="section-card">
    <div class="section-header">
        <h3>Assignment History</h3>
        <?php if (!empty($assignmentAgents)): ?>
        <button type="button" class="btn btn-sm btn-warning" id="reassign-btn">Reassign</button>
        <?php endif; ?>
    </div>

    <div class="assignment-timeline">
        <?php foreach ($assignmentHistory as $h): ?>
        <div class="assignment-timeline-item">
            <div class="timeline-date"><?php echo $e(date('M j, Y g:ia', strtotime($h['assigned_at']))); ?></div>
            <div class="timeline-detail">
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
                <?php echo $e($h['from_name'] ?? 'Unassigned'); ?> &rarr; <?php echo $e($h['to_name'] ?? '—'); ?>
                <?php if (!empty($h['rule_name'])): ?>
                    <br><small class="text-muted">Rule: <?php echo $e($h['rule_name']); ?></small>
                <?php endif; ?>
                <?php if (!empty($h['reason'])): ?>
                    <br><small class="text-muted">Reason: <?php echo $e($h['reason']); ?></small>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Reassign Modal -->
<?php if (!empty($assignmentAgents)): ?>
<div class="modal-overlay" id="reassign-modal" style="display:none;">
    <div class="modal">
        <div class="modal-header">
            <h3>Reassign Lead</h3>
            <button class="modal-close" onclick="document.getElementById('reassign-modal').style.display='none'">&times;</button>
        </div>
        <div class="modal-body">
            <form id="reassign-form">
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
                <input type="hidden" name="lead_id" value="<?php echo (int) $lead['id']; ?>">
                <div class="form-group">
                    <label>Assign To</label>
                    <select name="user_id" required>
                        <option value="">-- Select Agent --</option>
                        <?php foreach ($assignmentAgents as $agent): ?>
                            <option value="<?php echo (int) $agent['id']; ?>">
                                <?php echo $e(trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? ''))); ?>
                                <?php if (isset($agent['current_active_leads'])): ?>
                                    (<?php echo (int) $agent['current_active_leads']; ?> active)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Reason (optional)</label>
                    <input type="text" name="reason" placeholder="Reason for reassignment">
                </div>
            </form>
        </div>
        <div class="modal-footer">
            <button class="btn btn-outline" onclick="document.getElementById('reassign-modal').style.display='none'">Cancel</button>
            <button class="btn btn-primary" id="reassign-save-btn">Reassign</button>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var reassignBtn = document.getElementById('reassign-btn');
    if (reassignBtn) {
        reassignBtn.addEventListener('click', function() {
            document.getElementById('reassign-modal').style.display = 'flex';
        });
    }
    var saveBtn = document.getElementById('reassign-save-btn');
    if (saveBtn) {
        saveBtn.addEventListener('click', function() {
            var form = document.getElementById('reassign-form');
            var fd = new FormData(form);
            fetch(BASE_URL + '/assignments/assign', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert(data.message || 'Reassignment failed.');
                    }
                })
                .catch(function() { alert('Request failed.'); });
        });
    }
});
</script>
<?php endif; ?>
<?php elseif (AccessControl::hasPermission('leads.assign')): ?>
<div class="section-card">
    <div class="section-header">
        <h3>Assignment History</h3>
    </div>
    <p class="text-muted" style="padding:16px;">No assignment history for this lead.</p>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
