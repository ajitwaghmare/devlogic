<?php
/**
 * Registration View (v3)
 *
 * Displays the registration form with enhanced fields,
 * password strength meter, and pending approval notice.
 * Variables: $errors (array), $csrfToken (string).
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
    <title>Register - Lead Management System</title>
    <link rel="stylesheet" href="<?php echo url('/css/style.css'); ?>">
</head>
<body class="auth-page">
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <h1>LMS</h1>
                <p>Lead Management System</p>
            </div>

            <h2>Create Account</h2>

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

            <div class="alert alert-info">
                <strong>Note:</strong> After registration, your account will be reviewed by an administrator before you can log in.
            </div>

            <form method="POST" action="<?php echo url('/register'); ?>" class="auth-form" id="register-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="form-row">
                    <div class="form-group form-group-half">
                        <label for="first_name">First Name <span class="required">*</span></label>
                        <input type="text" id="first_name" name="first_name" placeholder="First name"
                               value="<?php echo htmlspecialchars($_POST['first_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                               required minlength="2" autofocus>
                    </div>
                    <div class="form-group form-group-half">
                        <label for="last_name">Last Name <span class="required">*</span></label>
                        <input type="text" id="last_name" name="last_name" placeholder="Last name"
                               value="<?php echo htmlspecialchars($_POST['last_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                               required minlength="2">
                    </div>
                </div>

                <div class="form-group">
                    <label for="username">Username <span class="required">*</span></label>
                    <input type="text" id="username" name="username" placeholder="Choose a username (letters, numbers, underscores)"
                           value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                           required minlength="3" maxlength="30" pattern="[a-zA-Z0-9_]+">
                </div>

                <div class="form-group">
                    <label for="email">Email <span class="required">*</span></label>
                    <input type="email" id="email" name="email" placeholder="Enter email address"
                           value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                           required>
                </div>

                <div class="form-group">
                    <label for="phone">Phone <span class="text-muted">(optional)</span></label>
                    <input type="tel" id="phone" name="phone" placeholder="e.g. +1234567890"
                           value="<?php echo htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="form-group">
                    <label for="password">Password <span class="required">*</span></label>
                    <input type="password" id="password" name="password" placeholder="Minimum 8 characters" required minlength="8">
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
                    <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                    <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter password" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Register</button>
            </form>

            <div class="auth-footer">
                <p>Already have an account? <a href="<?php echo url('/login'); ?>">Sign in here</a></p>
            </div>
        </div>
    </div>

    <script src="<?php echo url('/js/app.js'); ?>"></script>
</body>
</html>
