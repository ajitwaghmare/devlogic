<?php
/**
 * Create Lead View
 *
 * Form for adding a new lead with all fields.
 * Variables: $lead (array, may be empty), $errors (array), $users (array),
 *            $statuses, $sources, $priorities, $csrfToken, $pageTitle, $currentPage.
 *
 * @package LeadManagement\Views\Leads
 */

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

ob_start();
?>

<div class="section-card">
    <div class="section-header">
        <h3>Add New Lead</h3>
        <a href="<?php echo url('/leads'); ?>" class="btn btn-sm btn-outline">&larr; Back to Leads</a>
    </div>

    <?php
    $flashMsg = $_SESSION['flash_message'] ?? '';
    $flashType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
    if (!empty($flashMsg)):
    ?>
        <div class="alert alert-<?php echo $flashType === 'error' ? 'error' : ($flashType === 'warning' ? 'warning' : 'success'); ?>">
            <?php echo $flashMsg; // Allow HTML for duplicate detection link ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?php echo $e($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?php echo url('/leads/store'); ?>" class="lead-form" id="lead-form">
        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
        <?php if (!empty($lead['force_create'])): ?>
            <input type="hidden" name="force_create" value="1">
        <?php endif; ?>

        <div class="form-row">
            <div class="form-group">
                <label for="first_name">First Name <span class="required">*</span></label>
                <input type="text" id="first_name" name="first_name" value="<?php echo $e($lead['first_name'] ?? ''); ?>" required placeholder="First name">
            </div>
            <div class="form-group">
                <label for="last_name">Last Name</label>
                <input type="text" id="last_name" name="last_name" value="<?php echo $e($lead['last_name'] ?? ''); ?>" placeholder="Last name">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="email">Email <span class="required">*</span></label>
                <input type="email" id="email" name="email" value="<?php echo $e($lead['email'] ?? ''); ?>" required placeholder="email@example.com">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="phone">Phone</label>
                <input type="text" id="phone" name="phone" value="<?php echo $e($lead['phone'] ?? ''); ?>" placeholder="+1 (555) 123-4567">
            </div>
            <div class="form-group">
                <label for="company">Company</label>
                <input type="text" id="company" name="company" value="<?php echo $e($lead['company'] ?? ''); ?>" placeholder="Company name">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="source_id">Source</label>
                <select id="source_id" name="source_id">
                    <?php foreach ($sources as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo (isset($lead['source_id']) && (int) $lead['source_id'] === (int) $s['id']) ? 'selected' : (!isset($lead['source_id']) && $s['name'] === 'Website' ? 'selected' : ''); ?>><?php echo $e($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="status_id">Status</label>
                <select id="status_id" name="status_id">
                    <?php foreach ($statuses as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo (isset($lead['status_id']) && (int) $lead['status_id'] === (int) $s['id']) ? 'selected' : (!isset($lead['status_id']) && $s['name'] === 'New' ? 'selected' : ''); ?>><?php echo $e($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="priority">Priority</label>
                <select id="priority" name="priority">
                    <?php foreach ($priorities as $p): ?>
                        <option value="<?php echo $e($p); ?>" <?php echo ($lead['priority'] ?? 'Medium') === $p ? 'selected' : ''; ?>><?php echo $e($p); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="assigned_to">Assigned To</label>
                <select id="assigned_to" name="assigned_to">
                    <option value="">-- Unassigned --</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?php echo (int) $user['id']; ?>" <?php echo ($lead['assigned_to'] ?? '') == $user['id'] ? 'selected' : ''; ?>>
                            <?php echo $e($user['username']); ?> (<?php echo $e($user['role']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="notes">Notes</label>
            <textarea id="notes" name="notes" rows="4" placeholder="Additional notes about this lead..."><?php echo $e($lead['notes'] ?? ''); ?></textarea>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save Lead</button>
            <a href="<?php echo url('/leads'); ?>" class="btn btn-outline">Cancel</a>
        </div>
    </form>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
