<?php

/**
 * Lead Capture Controller
 *
 * Handles public-facing lead capture form (no auth required).
 * Supports website form submissions, CSRF protection, honeypot spam trap,
 * rate limiting, UTM source tracking, and embeddable JS snippet.
 *
 * @package LeadManagement\Controllers
 */

require_once __DIR__ . '/../models/Lead.php';
require_once __DIR__ . '/../models/LeadAssignment.php';
require_once __DIR__ . '/../helpers/AuditLog.php';
require_once __DIR__ . '/../helpers/RateLimiter.php';

class LeadCaptureController
{
    /** @var Lead Lead model instance */
    private $leadModel;

    /** @var PDO Database connection */
    private $db;

    /**
     * Constructor.
     *
     * @param PDO $db
     */
    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->leadModel = new Lead($db);
    }

    /**
     * Display the public lead capture form.
     *
     * @return void
     */
    public function showForm(): void
    {
        // Generate CSRF token for the standalone form
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $csrfToken = $this->generateCsrfToken();

        // UTM source parameter
        $utmSource = trim($_GET['source'] ?? $_GET['utm_source'] ?? '');
        $theme = trim($_GET['theme'] ?? 'light');

        require __DIR__ . '/../views/lead-form/form.php';
    }

    /**
     * Process the public form submission.
     *
     * @return void
     */
    public function submit(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $isAjax = $this->isAjaxRequest();

        // 1. CSRF validation
        if (!$this->validateCsrfToken($_POST['csrf_token'] ?? '')) {
            if ($isAjax) {
                $this->jsonResponse(403, false, 'Invalid request token. Please reload the form.');
            }
            $this->redirectWithError('Invalid request. Please try again.');
            return;
        }

        // 2. Honeypot check (bot trap)
        if (!empty($_POST['website_url'])) {
            // Bot detected - silently accept (don't reveal the trap)
            if ($isAjax) {
                $this->jsonResponse(200, true, 'Thank you! We\'ll be in touch.');
            }
            header('Location: ' . url('/lead-form/thank-you'));
            exit;
        }

        // 3. Rate limiting
        if (RateLimiter::isWebFormLimited($ip)) {
            if ($isAjax) {
                $this->jsonResponse(429, false, 'Too many submissions. Please try again later.');
            }
            $this->redirectWithError('Too many submissions. Please try again later.');
            return;
        }

        // 4. Sanitize input
        $name = trim(htmlspecialchars(strip_tags($_POST['name'] ?? ''), ENT_QUOTES, 'UTF-8'));
        $email = trim($_POST['email'] ?? '');
        $phone = trim(htmlspecialchars(strip_tags($_POST['phone'] ?? ''), ENT_QUOTES, 'UTF-8'));
        $company = trim(htmlspecialchars(strip_tags($_POST['company'] ?? ''), ENT_QUOTES, 'UTF-8'));
        $message = trim(htmlspecialchars(strip_tags($_POST['message'] ?? ''), ENT_QUOTES, 'UTF-8'));
        $utmSource = trim(htmlspecialchars(strip_tags($_POST['source'] ?? ''), ENT_QUOTES, 'UTF-8'));

        // 5. Validate
        $errors = [];
        if (strlen($name) < 2 || strlen($name) > 100) {
            $errors[] = 'Name must be between 2 and 100 characters.';
        }
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $errors[] = 'A valid email address is required.';
        }
        if (!empty($phone) && (strlen($phone) > 20 || !preg_match('/^[\d\s\-\+\(\)]+$/', $phone))) {
            $errors[] = 'Phone format is invalid.';
        }
        if (strlen($company) > 150) {
            $errors[] = 'Company name is too long.';
        }
        if (strlen($message) > 2000) {
            $errors[] = 'Message is too long (max 2000 characters).';
        }

        if (!empty($errors)) {
            if ($isAjax) {
                $this->jsonResponse(400, false, implode(' ', $errors));
            }
            $this->redirectWithError(implode(' ', $errors));
            return;
        }

        // 6. Resolve source
        $source = 'Website';
        if (!empty($utmSource)) {
            $sourceId = $this->leadModel->getSourceIdByName($utmSource);
            if ($sourceId !== null) {
                $source = $utmSource;
            }
        }

        // 7. Split name into first/last
        $nameParts = explode(' ', $name, 2);
        $firstName = $nameParts[0];
        $lastName = isset($nameParts[1]) ? $nameParts[1] : '';

        // 8. Create lead
        $leadData = [
            'first_name'     => $firstName,
            'last_name'      => $lastName,
            'email'          => $email,
            'phone'          => $phone ?: null,
            'company'        => $company ?: null,
            'source'         => $source,
            'notes'          => $message ?: null,
            'assigned_to'    => null,
            'created_by'     => null,
            'capture_source' => 'web_form',
        ];

        $leadId = $this->leadModel->create($leadData);

        if ($leadId) {
            // Log activity
            $this->leadModel->logActivity(
                $leadId,
                null,
                'lead_captured',
                'Website Form Submission',
                "Lead captured from website form. Name: $name, Email: $email",
                ['capture_source' => 'web_form', 'ip' => $ip, 'utm_source' => $utmSource ?: null]
            );

            // Audit log
            AuditLog::log('lead_captured_web', null, 'leads', $leadId, null, [
                'source' => 'website_form',
                'ip' => $ip,
                'email' => $email,
            ]);

            // Auto-assign the captured lead
            $assignmentModel = new LeadAssignment($this->db);
            $createdLead = $this->leadModel->findById($leadId);
            if ($createdLead) {
                $assignmentModel->autoAssign($leadId, $createdLead);
            }

            if ($isAjax) {
                $this->jsonResponse(200, true, 'Thank you! We\'ll be in touch.');
            }

            header('Location: ' . url('/lead-form/thank-you'));
            exit;
        }

        // Creation failed
        if ($isAjax) {
            $this->jsonResponse(500, false, 'Something went wrong. Please try again.');
        }
        $this->redirectWithError('Something went wrong. Please try again.');
    }

    /**
     * Display the thank-you page after successful submission.
     *
     * @return void
     */
    public function thankYou(): void
    {
        require __DIR__ . '/../views/lead-form/thank-you.php';
    }

    /**
     * Serve the embeddable JavaScript snippet.
     *
     * @return void
     */
    public function embedScript(): void
    {
        header('Content-Type: application/javascript; charset=UTF-8');
        header('Cache-Control: public, max-age=3600');

        $baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
            . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('');

        echo <<<JS
(function() {
    'use strict';

    var script = document.currentScript;
    var source = script ? (script.getAttribute('data-source') || '') : '';
    var theme = script ? (script.getAttribute('data-theme') || 'light') : 'light';

    var iframe = document.createElement('iframe');
    iframe.src = '{$baseUrl}/lead-form?source=' + encodeURIComponent(source) + '&theme=' + encodeURIComponent(theme);
    iframe.style.cssText = 'width:100%;border:none;min-height:500px;max-width:600px;';
    iframe.setAttribute('frameborder', '0');
    iframe.setAttribute('scrolling', 'no');
    iframe.setAttribute('title', 'Contact Form');

    // Auto-resize iframe based on content
    window.addEventListener('message', function(event) {
        if (event.data && event.data.type === 'lms-form-resize') {
            iframe.style.height = event.data.height + 'px';
        }
    });

    if (script && script.parentNode) {
        script.parentNode.insertBefore(iframe, script);
    } else {
        document.body.appendChild(iframe);
    }
})();
JS;
        exit;
    }

    // ------------------------------------------------------------------
    // Private Helpers
    // ------------------------------------------------------------------

    /**
     * Generate a CSRF token for the standalone form.
     *
     * @return string
     */
    private function generateCsrfToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $_SESSION['lead_form_csrf'] = $token;
        return $token;
    }

    /**
     * Validate the CSRF token from the form submission.
     *
     * @param string $token
     * @return bool
     */
    private function validateCsrfToken(string $token): bool
    {
        if (empty($token) || empty($_SESSION['lead_form_csrf'])) {
            return false;
        }
        $valid = hash_equals($_SESSION['lead_form_csrf'], $token);
        unset($_SESSION['lead_form_csrf']);
        return $valid;
    }

    /**
     * Check if the request is an AJAX/JSON request.
     *
     * @return bool
     */
    private function isAjaxRequest(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xhr = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
        return stripos($accept, 'application/json') !== false || strtolower($xhr) === 'xmlhttprequest';
    }

    /**
     * Send a JSON response and exit.
     *
     * @param int    $status
     * @param bool   $success
     * @param string $message
     * @return void
     */
    private function jsonResponse(int $status, bool $success, string $message): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => $success, 'message' => $message]);
        exit;
    }

    /**
     * Redirect back to the form with an error message.
     *
     * @param string $error
     * @return void
     */
    private function redirectWithError(string $error): void
    {
        $_SESSION['lead_form_error'] = $error;
        header('Location: ' . url('/lead-form'));
        exit;
    }
}
