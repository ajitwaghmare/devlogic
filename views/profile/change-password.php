<?php
/**
 * Change Password View
 *
 * Form to change user's own password.
 * Variables: $errors (array), $csrfToken, $pageTitle.
 *
 * @package LeadManagement\Views\Profile
 */

require_once __DIR__ . '/../../helpers/Flash.php';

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

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $err): ?>
                <li><?php echo $e($err); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="section-card">
    <div class="section-header">
        <h2>Change Password</h2>
        <a href="<?php echo url('/profile'); ?>" class="btn btn-secondary">&larr; Back to Profile</a>
    </div>

    <form method="POST" action="<?php echo url('/profile/change-password'); ?>" class="form-standard" style="max-width: 500px;">
        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">

        <div class="form-group">
            <label for="current_password">Current Password <span class="required">*</span></label>
            <input type="password" id="current_password" name="current_password" placeholder="Enter current password" required>
        </div>

        <div class="form-group">
            <label for="new_password">New Password <span class="required">*</span></label>
            <input type="password" id="password" name="new_password" placeholder="Enter new password" required minlength="8">
            <div class="password-strength" id="password-strength">
                <div class="strength-bar" id="strength-bar"></div>
            </div>
            <small class="strength-text" id="strength-text"></small>
        </div>

        <div class="password-requirements">
            <p><strong>Password must contain:</strong></p>
            <ul>
                <li id="req-length" class="req-unmet">At least 8 characters</li>
                <li id="req-upper" class="req-unmet">One uppercase letter</li>
                <li id="req-lower" class="req-unmet">One lowercase letter</li>
                <li id="req-digit" class="req-unmet">One digit</li>
                <li id="req-special" class="req-unmet">One special character (!@#$%^&*()_+-=)</li>
            </ul>
        </div>

        <div class="form-group">
            <label for="confirm_password">Confirm New Password <span class="required">*</span></label>
            <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter new password" required>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Change Password</button>
            <a href="<?php echo url('/profile'); ?>" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
