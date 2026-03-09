<?php
/**
 * Public Lead Capture Form (Standalone)
 *
 * A clean, responsive, public-facing form for capturing leads.
 * This view is NOT wrapped in the admin layout — it is fully standalone.
 *
 * Variables: $csrfToken, $utmSource, $theme
 *
 * @package LeadManagement\Views\LeadForm
 */

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

$error = $_SESSION['lead_form_error'] ?? '';
unset($_SESSION['lead_form_error']);

$themeClass = ($theme ?? 'light') === 'dark' ? 'lms-dark' : 'lms-light';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us</title>
    <style>
        :root {
            --lms-primary: #4f46e5;
            --lms-primary-hover: #4338ca;
            --lms-bg: #ffffff;
            --lms-text: #1f2937;
            --lms-text-muted: #6b7280;
            --lms-border: #d1d5db;
            --lms-input-bg: #f9fafb;
            --lms-error: #dc2626;
            --lms-error-bg: #fef2f2;
            --lms-success: #16a34a;
            --lms-radius: 8px;
            --lms-font: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        }
        .lms-dark {
            --lms-bg: #1f2937;
            --lms-text: #f9fafb;
            --lms-text-muted: #9ca3af;
            --lms-border: #4b5563;
            --lms-input-bg: #374151;
            --lms-error-bg: #451a1a;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: var(--lms-font);
            background: var(--lms-bg);
            color: var(--lms-text);
            line-height: 1.6;
            padding: 20px;
        }
        .lms-form-container {
            max-width: 520px;
            margin: 0 auto;
            padding: 32px;
            border-radius: var(--lms-radius);
            background: var(--lms-bg);
        }
        .lms-form-container h2 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 4px;
        }
        .lms-form-container .lms-subtitle {
            color: var(--lms-text-muted);
            font-size: 0.9rem;
            margin-bottom: 24px;
        }
        .lms-error-banner {
            background: var(--lms-error-bg);
            color: var(--lms-error);
            padding: 12px 16px;
            border-radius: var(--lms-radius);
            margin-bottom: 20px;
            font-size: 0.875rem;
            border: 1px solid var(--lms-error);
        }
        .lms-field {
            margin-bottom: 16px;
        }
        .lms-field label {
            display: block;
            font-size: 0.875rem;
            font-weight: 600;
            margin-bottom: 6px;
        }
        .lms-field label .lms-req {
            color: var(--lms-error);
        }
        .lms-field input,
        .lms-field textarea {
            width: 100%;
            padding: 10px 14px;
            border: 1px solid var(--lms-border);
            border-radius: var(--lms-radius);
            font-size: 0.95rem;
            font-family: var(--lms-font);
            background: var(--lms-input-bg);
            color: var(--lms-text);
            transition: border-color 0.2s;
        }
        .lms-field input:focus,
        .lms-field textarea:focus {
            outline: none;
            border-color: var(--lms-primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }
        .lms-field textarea {
            resize: vertical;
            min-height: 80px;
        }
        .lms-row {
            display: flex;
            gap: 16px;
        }
        .lms-row .lms-field {
            flex: 1;
        }
        .lms-honeypot {
            position: absolute;
            left: -9999px;
            top: -9999px;
            opacity: 0;
            height: 0;
            width: 0;
            overflow: hidden;
        }
        .lms-submit-btn {
            width: 100%;
            padding: 12px 24px;
            background: var(--lms-primary);
            color: #fff;
            border: none;
            border-radius: var(--lms-radius);
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
            margin-top: 8px;
        }
        .lms-submit-btn:hover {
            background: var(--lms-primary-hover);
        }
        .lms-submit-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        .lms-privacy {
            text-align: center;
            margin-top: 16px;
            font-size: 0.8rem;
            color: var(--lms-text-muted);
        }
        @media (max-width: 480px) {
            .lms-row { flex-direction: column; gap: 0; }
            .lms-form-container { padding: 20px 16px; }
        }
    </style>
</head>
<body class="<?php echo $e($themeClass); ?>">
    <div class="lms-form-container">
        <h2>Get in Touch</h2>
        <p class="lms-subtitle">Fill out the form below and we'll get back to you shortly.</p>

        <?php if (!empty($error)): ?>
            <div class="lms-error-banner"><?php echo $e($error); ?></div>
        <?php endif; ?>

        <form method="POST" action="<?php echo url('/lead-form/submit'); ?>" id="lms-capture-form" novalidate>
            <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
            <input type="hidden" name="source" value="<?php echo $e($utmSource ?? ''); ?>">

            <!-- Honeypot (hidden from humans, catches bots) -->
            <div class="lms-honeypot" aria-hidden="true">
                <label for="website_url">Website</label>
                <input type="text" name="website_url" id="website_url" tabindex="-1" autocomplete="off">
            </div>

            <div class="lms-field">
                <label for="name">Full Name <span class="lms-req">*</span></label>
                <input type="text" id="name" name="name" required minlength="2" maxlength="100" placeholder="John Doe" autocomplete="name">
            </div>

            <div class="lms-row">
                <div class="lms-field">
                    <label for="email">Email <span class="lms-req">*</span></label>
                    <input type="email" id="email" name="email" required maxlength="150" placeholder="john@example.com" autocomplete="email">
                </div>
                <div class="lms-field">
                    <label for="phone">Phone</label>
                    <input type="tel" id="phone" name="phone" maxlength="20" placeholder="+1 (555) 123-4567" autocomplete="tel">
                </div>
            </div>

            <div class="lms-field">
                <label for="company">Company</label>
                <input type="text" id="company" name="company" maxlength="150" placeholder="Acme Inc." autocomplete="organization">
            </div>

            <div class="lms-field">
                <label for="message">Message</label>
                <textarea id="message" name="message" maxlength="2000" placeholder="How can we help you?" rows="3"></textarea>
            </div>

            <button type="submit" class="lms-submit-btn" id="lms-submit-btn">Send Message</button>

            <p class="lms-privacy">We respect your privacy. Your information will not be shared.</p>
        </form>
    </div>

    <script>
    (function() {
        var form = document.getElementById('lms-capture-form');
        var btn = document.getElementById('lms-submit-btn');
        if (form) {
            form.addEventListener('submit', function() {
                btn.disabled = true;
                btn.textContent = 'Sending...';
            });
        }
        // Notify parent iframe of height for auto-resize
        function sendHeight() {
            if (window.parent !== window) {
                window.parent.postMessage({
                    type: 'lms-form-resize',
                    height: document.body.scrollHeight
                }, '*');
            }
        }
        sendHeight();
        window.addEventListener('resize', sendHeight);
    })();
    </script>
</body>
</html>
