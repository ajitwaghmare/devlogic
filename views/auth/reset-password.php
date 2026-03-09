<?php
/**
 * Reset Password View
 *
 * Displays the password reset form with token validation.
 * Variables: $token (string), $email (string), $errors (array), $csrfToken (string).
 *
 * @package LeadManagement\Views\Auth
 */
require_once __DIR__ . '/../../helpers/Flash.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Lead Management System</title>
    <link rel="stylesheet" href="<?php echo url('/css/style.css'); ?>">
</head>
<body class="auth-page">
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <h1>LMS</h1>
                <p>Lead Management System</p>
            </div>

            <h2>Reset Password</h2>

            <?php if (Flash::hasMessages()): ?>
                <?php foreach (Flash::get() as $msg): ?>
                    <div class="alert alert-<?php echo htmlspecialchars($msg['type'], ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo $msg['message']; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <ul>
                        <?php foreach ($errors as $err): ?>
                            <li><?php echo htmlspecialchars($err, ENT_QUOTES, 'UTF-8'); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?php echo url('/reset-password'); ?>" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="email" value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="form-group">
                    <label for="password">New Password</label>
                    <input type="password" id="password" name="password" placeholder="Enter new password" required autofocus>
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
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter new password" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Reset Password</button>
            </form>

            <div class="auth-footer">
                <p><a href="<?php echo url('/login'); ?>">&larr; Back to Login</a></p>
            </div>
        </div>
    </div>

    <script src="<?php echo url('/js/app.js'); ?>"></script>
</body>
</html>
