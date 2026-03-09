<?php
/**
 * Create User View
 *
 * Form to create a new user (admin only).
 * Variables: $errors (array), $allRoles, $csrfToken, $pageTitle.
 *
 * @package LeadManagement\Views\Users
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
        <h2>Create New User</h2>
        <a href="<?php echo url('/users'); ?>" class="btn btn-secondary">&larr; Back to Users</a>
    </div>

    <form method="POST" action="<?php echo url('/users/store'); ?>" class="form-standard">
        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">

        <div class="form-row">
            <div class="form-group form-group-half">
                <label for="first_name">First Name <span class="required">*</span></label>
                <input type="text" id="first_name" name="first_name" placeholder="First name"
                       value="<?php echo $e($_POST['first_name'] ?? ''); ?>" required minlength="2">
            </div>
            <div class="form-group form-group-half">
                <label for="last_name">Last Name <span class="required">*</span></label>
                <input type="text" id="last_name" name="last_name" placeholder="Last name"
                       value="<?php echo $e($_POST['last_name'] ?? ''); ?>" required minlength="2">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group form-group-half">
                <label for="username">Username <span class="required">*</span></label>
                <input type="text" id="username" name="username" placeholder="Username"
                       value="<?php echo $e($_POST['username'] ?? ''); ?>" required minlength="3" maxlength="30" pattern="[a-zA-Z0-9_]+">
            </div>
            <div class="form-group form-group-half">
                <label for="email">Email <span class="required">*</span></label>
                <input type="email" id="email" name="email" placeholder="Email address"
                       value="<?php echo $e($_POST['email'] ?? ''); ?>" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group form-group-half">
                <label for="phone">Phone</label>
                <input type="tel" id="phone" name="phone" placeholder="e.g. +1234567890"
                       value="<?php echo $e($_POST['phone'] ?? ''); ?>">
            </div>
            <div class="form-group form-group-half">
                <label for="role">Role <span class="required">*</span></label>
                <select id="role" name="role" required>
                    <?php foreach ($allRoles as $rKey => $rLabel): ?>
                        <option value="<?php echo $e($rKey); ?>" <?php echo ($_POST['role'] ?? 'viewer') === $rKey ? 'selected' : ''; ?>>
                            <?php echo $e($rLabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group form-group-half">
                <label for="password">Password <span class="required">*</span></label>
                <input type="password" id="password" name="password" placeholder="Minimum 8 characters" required minlength="8">
            </div>
            <div class="form-group form-group-half">
                <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter password" required>
            </div>
        </div>

        <div class="form-group">
            <label class="checkbox-label">
                <input type="checkbox" name="is_active" value="1" <?php echo (isset($_POST['is_active']) || !isset($_POST['csrf_token'])) ? 'checked' : ''; ?>>
                Account is active (user can log in immediately)
            </label>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Create User</button>
            <a href="<?php echo url('/users'); ?>" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
