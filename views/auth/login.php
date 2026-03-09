<?php
/**
 * Login View (v3)
 *
 * Displays the login form with CSRF protection, remember me,
 * forgot password link, and flash messages.
 * Variables: $error (string), $csrfToken (string).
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
    <title>Login - Lead Management System</title>
    <link rel="stylesheet" href="<?php echo url('/css/style.css'); ?>">
</head>
<body class="auth-page">
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <h1>LMS</h1>
                <p>Lead Management System</p>
            </div>

            <h2>Sign In</h2>

            <?php if (Flash::hasMessages()): ?>
                <?php foreach (Flash::get() as $msg): ?>
                    <div class="alert alert-<?php echo htmlspecialchars($msg['type'], ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo $msg['message']; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error">
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?php echo url('/login'); ?>" class="auth-form" id="login-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="form-group">
                    <label for="username">Username or Email</label>
                    <input type="text" id="username" name="username" placeholder="Enter username or email"
                           value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                           required autofocus>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Enter password" required>
                </div>

                <div class="form-row form-row-between">
                    <label class="checkbox-label">
                        <input type="checkbox" name="remember_me" value="1"> Remember me
                    </label>
                    <a href="<?php echo url('/forgot-password'); ?>" class="link-small">Forgot password?</a>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Login</button>
            </form>

            <div class="auth-footer">
                <p>Don't have an account? <a href="<?php echo url('/register'); ?>">Register here</a></p>
            </div>
        </div>
    </div>
</body>
</html>
