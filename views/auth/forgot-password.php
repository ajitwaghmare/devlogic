<?php
/**
 * Forgot Password View
 *
 * Displays the forgot password form with CSRF protection.
 * Variables: $csrfToken (string).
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
    <title>Forgot Password - Lead Management System</title>
    <link rel="stylesheet" href="<?php echo url('/css/style.css'); ?>">
</head>
<body class="auth-page">
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <h1>LMS</h1>
                <p>Lead Management System</p>
            </div>

            <h2>Forgot Password</h2>
            <p class="auth-subtitle">Enter your email address and we'll generate a password reset link.</p>

            <?php if (Flash::hasMessages()): ?>
                <?php foreach (Flash::get() as $msg): ?>
                    <div class="alert alert-<?php echo htmlspecialchars($msg['type'], ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo $msg['message']; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <form method="POST" action="<?php echo url('/forgot-password'); ?>" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" placeholder="Enter your email address"
                           value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                           required autofocus>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Send Reset Link</button>
            </form>

            <div class="auth-footer">
                <p><a href="<?php echo url('/login'); ?>">&larr; Back to Login</a></p>
            </div>
        </div>
    </div>
</body>
</html>
