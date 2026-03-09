<?php
/**
 * Lead Capture Thank You Page (Standalone)
 *
 * Displayed after a successful form submission.
 * Standalone page — no admin layout dependency.
 *
 * @package LeadManagement\Views\LeadForm
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thank You</title>
    <style>
        :root {
            --lms-primary: #4f46e5;
            --lms-bg: #ffffff;
            --lms-text: #1f2937;
            --lms-text-muted: #6b7280;
            --lms-success: #16a34a;
            --lms-font: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: var(--lms-font);
            background: var(--lms-bg);
            color: var(--lms-text);
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 20px;
        }
        .thank-you-container {
            text-align: center;
            max-width: 480px;
        }
        .thank-you-icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: #ecfdf5;
            color: var(--lms-success);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            margin-bottom: 24px;
        }
        .thank-you-container h1 {
            font-size: 1.75rem;
            font-weight: 700;
            margin-bottom: 12px;
        }
        .thank-you-container p {
            color: var(--lms-text-muted);
            font-size: 1.05rem;
            line-height: 1.6;
            margin-bottom: 24px;
        }
        .thank-you-link {
            display: inline-block;
            color: var(--lms-primary);
            text-decoration: none;
            font-weight: 600;
            font-size: 0.95rem;
        }
        .thank-you-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="thank-you-container">
        <div class="thank-you-icon">&#10003;</div>
        <h1>Thank You!</h1>
        <p>Your message has been received. Our team will review your inquiry and get back to you shortly.</p>
        <a href="<?php echo function_exists('url') ? url('/lead-form') : '/lead-form'; ?>" class="thank-you-link">&larr; Submit another inquiry</a>
    </div>

    <script>
    // Notify parent iframe of height for auto-resize
    if (window.parent !== window) {
        window.parent.postMessage({
            type: 'lms-form-resize',
            height: document.body.scrollHeight
        }, '*');
    }
    </script>
</body>
</html>
