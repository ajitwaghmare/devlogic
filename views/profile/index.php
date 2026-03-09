<?php
/**
 * Profile Index View
 *
 * Displays user profile information for editing.
 * Variables: $user, $errors (array), $csrfToken, $pageTitle.
 *
 * @package LeadManagement\Views\Profile
 */

require_once __DIR__ . '/../../helpers/Flash.php';
require_once __DIR__ . '/../../helpers/AccessControl.php';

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

<div class="profile-grid">
    <!-- Profile Info Card -->
    <div class="section-card">
        <div class="section-header">
            <h2>Profile Information</h2>
        </div>

        <div class="profile-meta">
            <div class="profile-meta-item">
                <span class="label">Username:</span>
                <span class="value"><?php echo $e($user['username']); ?></span>
            </div>
            <div class="profile-meta-item">
                <span class="label">Role:</span>
                <span class="badge badge-<?php echo $e(AccessControl::getRoleBadgeClass($user['role'])); ?>">
                    <?php echo $e(AccessControl::getRoleLabel($user['role'])); ?>
                </span>
            </div>
            <div class="profile-meta-item">
                <span class="label">Member since:</span>
                <span class="value"><?php echo date('F j, Y', strtotime($user['created_at'])); ?></span>
            </div>
            <div class="profile-meta-item">
                <span class="label">Last login:</span>
                <span class="value"><?php echo $user['last_login_at'] ? date('F j, Y g:i A', strtotime($user['last_login_at'])) : 'Never'; ?></span>
            </div>
        </div>
    </div>

    <!-- Edit Profile Form -->
    <div class="section-card">
        <div class="section-header">
            <h2>Edit Profile</h2>
        </div>

        <form method="POST" action="<?php echo url('/profile'); ?>" class="form-standard">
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
                <label for="email">Email <span class="required">*</span></label>
                <input type="email" id="email" name="email"
                       value="<?php echo $e($_POST['email'] ?? $user['email']); ?>" required>
            </div>

            <div class="form-group">
                <label for="phone">Phone</label>
                <input type="tel" id="phone" name="phone"
                       value="<?php echo $e($_POST['phone'] ?? $user['phone']); ?>">
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Update Profile</button>
                <a href="<?php echo url('/profile/change-password'); ?>" class="btn btn-secondary">Change Password</a>
            </div>
        </form>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
