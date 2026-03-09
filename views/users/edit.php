<?php
/**
 * Edit User View
 *
 * Form to edit an existing user (admin only).
 * Variables: $user, $errors (array), $allRoles, $csrfToken, $pageTitle.
 *
 * @package LeadManagement\Views\Users
 */

require_once __DIR__ . '/../../helpers/Flash.php';
require_once __DIR__ . '/../../helpers/AccessControl.php';

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

$isSelf = ($user['id'] === ($_SESSION['user_id'] ?? null));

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
        <h2>Edit User: <?php echo $e($user['username']); ?></h2>
        <a href="<?php echo url('/users'); ?>" class="btn btn-secondary">&larr; Back to Users</a>
    </div>

    <form method="POST" action="<?php echo url('/users/update/' . $user['id']); ?>" class="form-standard">
        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">

        <div class="form-row">
            <div class="form-group form-group-half">
                <label for="first_name">First Name <span class="required">*</span></label>
                <input type="text" id="first_name" name="first_name"
                       value="<?php echo $e($_POST['first_name'] ?? $user['first_name']); ?>" required minlength="2">
            </div>
            <div class="form-group form-group-half">
                <label for="last_name">Last Name <span class="required">*</span></label>
                <input type="text" id="last_name" name="last_name"
                       value="<?php echo $e($_POST['last_name'] ?? $user['last_name']); ?>" required minlength="2">
            </div>
        </div>

        <div class="form-group">
            <label>Username</label>
            <input type="text" value="<?php echo $e($user['username']); ?>" disabled class="input-disabled">
            <small class="text-muted">Username cannot be changed.</small>
        </div>

        <div class="form-row">
            <div class="form-group form-group-half">
                <label for="email">Email <span class="required">*</span></label>
                <input type="email" id="email" name="email"
                       value="<?php echo $e($_POST['email'] ?? $user['email']); ?>" required>
            </div>
            <div class="form-group form-group-half">
                <label for="phone">Phone</label>
                <input type="tel" id="phone" name="phone"
                       value="<?php echo $e($_POST['phone'] ?? $user['phone']); ?>">
            </div>
        </div>

        <div class="form-group">
            <label for="role">Role <span class="required">*</span></label>
            <select id="role" name="role" required <?php echo $isSelf ? 'disabled' : ''; ?>>
                <?php foreach ($allRoles as $rKey => $rLabel): ?>
                    <option value="<?php echo $e($rKey); ?>"
                            <?php echo ($_POST['role'] ?? $user['role']) === $rKey ? 'selected' : ''; ?>>
                        <?php echo $e($rLabel); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($isSelf): ?>
                <input type="hidden" name="role" value="<?php echo $e($user['role']); ?>">
                <small class="text-muted">You cannot change your own role.</small>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label class="checkbox-label">
                <input type="checkbox" name="is_active" value="1"
                       <?php echo ($_POST['is_active'] ?? $user['is_active']) ? 'checked' : ''; ?>
                       <?php echo $isSelf ? 'disabled' : ''; ?>>
                Account is active
            </label>
            <?php if ($isSelf): ?>
                <input type="hidden" name="is_active" value="1">
                <small class="text-muted">You cannot deactivate your own account.</small>
            <?php endif; ?>
        </div>

        <hr>
        <h3>Change Password <span class="text-muted">(leave blank to keep current)</span></h3>

        <div class="form-row">
            <div class="form-group form-group-half">
                <label for="password">New Password</label>
                <input type="password" id="password" name="password" placeholder="New password" minlength="8">
            </div>
            <div class="form-group form-group-half">
                <label for="confirm_password">Confirm Password</label>
                <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter password">
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Update User</button>
            <a href="<?php echo url('/users'); ?>" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
