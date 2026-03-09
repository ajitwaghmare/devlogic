<?php
/**
 * Edit Lead View
 *
 * Form for editing an existing lead. Pre-filled with current data.
 * Variables: $lead (array), $errors (array), $users (array),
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
        <h3>Edit Lead #<?php echo (int) $lead['id']; ?></h3>
        <div>
            <a href="<?php echo url('/leads/view/' . (int) $lead['id']); ?>" class="btn btn-sm btn-outline">View</a>
            <a href="<?php echo url('/leads'); ?>" class="btn btn-sm btn-outline">&larr; Back</a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?php echo $e($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?php echo url('/leads/update/' . (int) $lead['id']); ?>" class="lead-form" id="lead-form">
        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">

        <div class="form-row">
            <div class="form-group">
                <label for="first_name">First Name <span class="required">*</span></label>
                <input type="text" id="first_name" name="first_name" value="<?php echo $e($lead['first_name'] ?? ''); ?>" required>
            </div>
            <div class="form-group">
                <label for="last_name">Last Name</label>
                <input type="text" id="last_name" name="last_name" value="<?php echo $e($lead['last_name'] ?? ''); ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="email">Email <span class="required">*</span></label>
                <input type="email" id="email" name="email" value="<?php echo $e($lead['email']); ?>" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="phone">Phone</label>
                <input type="text" id="phone" name="phone" value="<?php echo $e($lead['phone'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label for="company">Company</label>
                <input type="text" id="company" name="company" value="<?php echo $e($lead['company'] ?? ''); ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="source_id">Source</label>
                <select id="source_id" name="source_id">
                    <?php foreach ($sources as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo ((int) ($lead['source_id'] ?? 0) === (int) $s['id']) ? 'selected' : ''; ?>><?php echo $e($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="status_id">Status</label>
                <select id="status_id" name="status_id">
                    <?php foreach ($statuses as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo ((int) ($lead['status_id'] ?? 0) === (int) $s['id']) ? 'selected' : ''; ?>><?php echo $e($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="priority">Priority</label>
                <select id="priority" name="priority">
                    <?php foreach ($priorities as $p): ?>
                        <option value="<?php echo $e($p); ?>" <?php echo ($lead['priority'] ?? '') === $p ? 'selected' : ''; ?>><?php echo $e($p); ?></option>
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
            <textarea id="notes" name="notes" rows="4"><?php echo $e($lead['notes'] ?? ''); ?></textarea>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Update Lead</button>
            <a href="<?php echo url('/leads'); ?>" class="btn btn-outline">Cancel</a>
        </div>
    </form>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
