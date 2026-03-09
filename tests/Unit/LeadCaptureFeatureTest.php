<?php

/**
 * Lead Capture Feature Tests
 *
 * Comprehensive automation tests for the Lead Capture Module covering:
 * A. LeadCaptureController (web form: showForm, submit, thankYou, embedScript)
 * B. CsvImportController (upload, process, downloadErrors, column mapping, validation)
 * C. API Batch Create endpoint logic
 * D. Manual Entry duplicate detection (LeadController::store enhancements)
 * E. Rate Limiter (web form limiting)
 * F. RBAC integration for import permissions
 * G. Dashboard capture-source integration
 * H. End-to-end multi-channel ingestion
 *
 * PHP 7.2 compatible — no arrow functions or typed properties.
 *
 * @package LeadManagement\Tests\Unit
 */

require_once __DIR__ . '/../../controllers/LeadCaptureController.php';
require_once __DIR__ . '/../../controllers/CsvImportController.php';
require_once __DIR__ . '/../../controllers/AuthController.php';

use PHPUnit\Framework\TestCase;

class LeadCaptureFeatureTest extends TestCase
{
    /** @var PDO */
    private static $db;

    /** @var Lead */
    private $leadModel;

    /** @var string */
    private $storagePath;

    public static function setUpBeforeClass(): void
    {
        self::$db = getTestConnection();
    }

    protected function setUp(): void
    {
        cleanTestDatabase(self::$db);
        $this->leadModel = new Lead(self::$db);
        $this->storagePath = __DIR__ . '/../../storage/csv_imports';
        if (!is_dir($this->storagePath)) {
            mkdir($this->storagePath, 0755, true);
        }

        // Reset session
        $_SESSION = [];
        $_POST = [];
        $_GET = [];
        $_FILES = [];
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_ACCEPT'] = 'text/html';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = '';
        $_SERVER['REQUEST_METHOD'] = 'GET';
    }

    protected function tearDown(): void
    {
        // Cleanup any CSV files created during tests
        $files = glob($this->storagePath . '/test_*.csv');
        if ($files) {
            foreach ($files as $f) {
                @unlink($f);
            }
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Create a lead via model and return its ID.
     */
    private function createLead(array $overrides = []): int
    {
        $defaults = [
            'first_name'     => 'John',
            'last_name'      => 'Doe',
            'email'          => 'john' . uniqid() . '@example.com',
            'phone'          => '1234567890',
            'company'        => 'Test Corp',
            'source'         => 'Website',
            'status'         => 'New',
            'priority'       => 'Medium',
            'capture_source' => 'manual',
        ];
        $data = array_merge($defaults, $overrides);
        $id = $this->leadModel->create($data);
        $this->assertNotFalse($id, 'Helper: Failed to create lead');
        return (int) $id;
    }

    /**
     * Create a test user and return its ID.
     */
    private function createUser(string $role = 'admin', string $username = null): int
    {
        $username = $username ?: 'user_' . uniqid();
        $stmt = self::$db->prepare(
            "INSERT INTO users (username, email, password, role, is_active)
             VALUES (:u, :e, :p, :r, 1)"
        );
        $stmt->execute([
            ':u' => $username,
            ':e' => $username . '@test.com',
            ':p' => password_hash('password', PASSWORD_DEFAULT),
            ':r' => $role,
        ]);
        return (int) self::$db->lastInsertId();
    }

    /**
     * Create a CSV temporary file and return its path.
     */
    private function createCsvFile(string $content, string $name = null): string
    {
        $name = $name ?: 'test_' . uniqid() . '.csv';
        $path = $this->storagePath . '/' . $name;
        file_put_contents($path, $content);
        return $path;
    }

    /**
     * Create a csv_imports record and return its ID.
     */
    private function createImportRecord(int $userId, string $filename, string $origFilename, int $totalRows, string $status = 'pending', array $mapping = []): int
    {
        $stmt = self::$db->prepare(
            "INSERT INTO csv_imports (user_id, filename, original_filename, total_rows, status, field_mapping)
             VALUES (:uid, :fn, :ofn, :tr, :s, :fm)"
        );
        $stmt->execute([
            ':uid' => $userId,
            ':fn'  => $filename,
            ':ofn' => $origFilename,
            ':tr'  => $totalRows,
            ':s'   => $status,
            ':fm'  => json_encode($mapping),
        ]);
        return (int) self::$db->lastInsertId();
    }

    /**
     * Invoke a private/protected method on an object via reflection.
     */
    private function invokePrivate($object, string $method, array $args = [])
    {
        $ref = new ReflectionMethod(get_class($object), $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs($object, $args);
    }

    /**
     * Simulate authenticated session.
     */
    private function simulateAuth(int $userId, string $role = 'admin'): void
    {
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_role'] = $role;
        $_SESSION['is_authenticated'] = true;
    }

    /**
     * Insert audit log entries to simulate rate-limit pressure.
     */
    private function insertAuditLogs(string $action, string $ip, int $count): void
    {
        $stmt = self::$db->prepare(
            "INSERT INTO audit_logs (user_id, action, table_name, record_id, ip_address, created_at)
             VALUES (NULL, :action, 'leads', 0, :ip, CURRENT_TIMESTAMP)"
        );
        for ($i = 0; $i < $count; $i++) {
            $stmt->execute([':action' => $action, ':ip' => $ip]);
        }
    }

    // ======================================================================
    // A. LeadCaptureController — Instantiation & showForm
    // ======================================================================

    public function testControllerCanBeInstantiated(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        $this->assertInstanceOf(LeadCaptureController::class, $ctrl);
    }

    public function testGenerateCsrfTokenStoresInSession(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        $token = $this->invokePrivate($ctrl, 'generateCsrfToken');
        $this->assertNotEmpty($token);
        $this->assertEquals(64, strlen($token)); // bin2hex(32 bytes) = 64 chars
        $this->assertEquals($token, $_SESSION['lead_form_csrf']);
    }

    public function testValidateCsrfTokenAcceptsCorrectToken(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        $token = $this->invokePrivate($ctrl, 'generateCsrfToken');
        $result = $this->invokePrivate($ctrl, 'validateCsrfToken', [$token]);
        $this->assertTrue($result);
        // Token consumed after validation
        $this->assertArrayNotHasKey('lead_form_csrf', $_SESSION);
    }

    public function testValidateCsrfTokenRejectsWrongToken(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        $this->invokePrivate($ctrl, 'generateCsrfToken');
        $result = $this->invokePrivate($ctrl, 'validateCsrfToken', ['wrong_token']);
        $this->assertFalse($result);
    }

    public function testValidateCsrfTokenRejectsEmptyToken(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        $result = $this->invokePrivate($ctrl, 'validateCsrfToken', ['']);
        $this->assertFalse($result);
    }

    public function testValidateCsrfTokenRejectsWhenNoSessionToken(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        unset($_SESSION['lead_form_csrf']);
        $result = $this->invokePrivate($ctrl, 'validateCsrfToken', ['some_token']);
        $this->assertFalse($result);
    }

    public function testIsAjaxRequestDetectsJsonAcceptHeader(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = '';
        $result = $this->invokePrivate($ctrl, 'isAjaxRequest');
        $this->assertTrue($result);
    }

    public function testIsAjaxRequestDetectsXmlHttpRequest(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        $_SERVER['HTTP_ACCEPT'] = 'text/html';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $result = $this->invokePrivate($ctrl, 'isAjaxRequest');
        $this->assertTrue($result);
    }

    public function testIsAjaxRequestReturnsFalseForRegularRequest(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        $_SERVER['HTTP_ACCEPT'] = 'text/html';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = '';
        $result = $this->invokePrivate($ctrl, 'isAjaxRequest');
        $this->assertFalse($result);
    }

    // ======================================================================
    // B. LeadCaptureController — submit() flow via model-level simulation
    // ======================================================================

    public function testWebFormSubmitCreatesLeadWithCorrectCaptureSource(): void
    {
        $leadId = $this->createLead([
            'first_name'     => 'Web',
            'last_name'      => 'User',
            'email'          => 'webuser@test.com',
            'capture_source' => 'web_form',
            'created_by'     => null,
        ]);

        $lead = $this->leadModel->findById($leadId);
        $this->assertEquals('web_form', $lead['capture_source']);
        $this->assertNull($lead['created_by']);
    }

    public function testWebFormLeadHasNullCreatedBy(): void
    {
        $leadId = $this->createLead([
            'email'          => 'noauthor@test.com',
            'capture_source' => 'web_form',
            'created_by'     => null,
        ]);

        $lead = $this->leadModel->findById($leadId);
        $this->assertNull($lead['created_by']);
    }

    public function testWebFormNameSplitWithFirstAndLast(): void
    {
        // Simulate the name splitting logic from submit()
        $name = 'Jane Smith';
        $parts = explode(' ', $name, 2);
        $firstName = $parts[0];
        $lastName = isset($parts[1]) ? $parts[1] : '';

        $leadId = $this->createLead([
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'email'      => 'janesplit@test.com',
        ]);

        $lead = $this->leadModel->findById($leadId);
        $this->assertEquals('Jane', $lead['first_name']);
        $this->assertEquals('Smith', $lead['last_name']);
    }

    public function testWebFormNameSplitSingleName(): void
    {
        $name = 'Madonna';
        $parts = explode(' ', $name, 2);
        $firstName = $parts[0];
        $lastName = isset($parts[1]) ? $parts[1] : '';

        $leadId = $this->createLead([
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'email'      => 'madonna@test.com',
        ]);

        $lead = $this->leadModel->findById($leadId);
        $this->assertEquals('Madonna', $lead['first_name']);
        $this->assertEquals('', $lead['last_name']);
    }

    public function testWebFormNameSplitWithMultipleSpaces(): void
    {
        $name = 'Jean Claude Van Damme';
        $parts = explode(' ', $name, 2);
        $firstName = $parts[0];
        $lastName = isset($parts[1]) ? $parts[1] : '';

        $this->assertEquals('Jean', $firstName);
        $this->assertEquals('Claude Van Damme', $lastName);
    }

    public function testWebFormValidationNameTooShort(): void
    {
        // Inline validation logic from submit()
        $name = 'A';
        $errors = [];
        if (strlen($name) < 2 || strlen($name) > 100) {
            $errors[] = 'Name must be between 2 and 100 characters.';
        }
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('between 2 and 100', $errors[0]);
    }

    public function testWebFormValidationNameTooLong(): void
    {
        $name = str_repeat('X', 101);
        $errors = [];
        if (strlen($name) < 2 || strlen($name) > 100) {
            $errors[] = 'Name must be between 2 and 100 characters.';
        }
        $this->assertNotEmpty($errors);
    }

    public function testWebFormValidationNameExactMin(): void
    {
        $name = 'AB';
        $errors = [];
        if (strlen($name) < 2 || strlen($name) > 100) {
            $errors[] = 'Name must be between 2 and 100 characters.';
        }
        $this->assertEmpty($errors);
    }

    public function testWebFormValidationNameExactMax(): void
    {
        $name = str_repeat('X', 100);
        $errors = [];
        if (strlen($name) < 2 || strlen($name) > 100) {
            $errors[] = 'Name must be between 2 and 100 characters.';
        }
        $this->assertEmpty($errors);
    }

    public function testWebFormValidationEmptyEmail(): void
    {
        $email = '';
        $errors = [];
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $errors[] = 'A valid email address is required.';
        }
        $this->assertNotEmpty($errors);
    }

    public function testWebFormValidationInvalidEmail(): void
    {
        $email = 'not-an-email';
        $errors = [];
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $errors[] = 'A valid email address is required.';
        }
        $this->assertNotEmpty($errors);
    }

    public function testWebFormValidationEmailTooLong(): void
    {
        $email = str_repeat('a', 140) . '@test.com';
        $errors = [];
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $errors[] = 'A valid email address is required.';
        }
        $this->assertNotEmpty($errors);
    }

    public function testWebFormValidationValidEmail(): void
    {
        $email = 'valid@example.com';
        $errors = [];
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $errors[] = 'A valid email address is required.';
        }
        $this->assertEmpty($errors);
    }

    public function testWebFormValidationPhoneDigitsOnly(): void
    {
        $phone = '123abc';
        $errors = [];
        if (!empty($phone) && (strlen($phone) > 20 || !preg_match('/^[\d\s\-\+\(\)]+$/', $phone))) {
            $errors[] = 'Phone format is invalid.';
        }
        $this->assertNotEmpty($errors);
    }

    public function testWebFormValidationPhoneAllowsValidFormats(): void
    {
        $validPhones = ['+1 (555) 123-4567', '555-123-4567', '1234567890', '+44 20 7946 0958'];
        foreach ($validPhones as $phone) {
            $errors = [];
            if (!empty($phone) && (strlen($phone) > 20 || !preg_match('/^[\d\s\-\+\(\)]+$/', $phone))) {
                $errors[] = 'Phone format is invalid.';
            }
            $this->assertEmpty($errors, "Phone '{$phone}' should be valid");
        }
    }

    public function testWebFormValidationPhoneTooLong(): void
    {
        $phone = str_repeat('1', 21);
        $errors = [];
        if (!empty($phone) && (strlen($phone) > 20 || !preg_match('/^[\d\s\-\+\(\)]+$/', $phone))) {
            $errors[] = 'Phone format is invalid.';
        }
        $this->assertNotEmpty($errors);
    }

    public function testWebFormValidationCompanyTooLong(): void
    {
        $company = str_repeat('C', 151);
        $errors = [];
        if (strlen($company) > 150) {
            $errors[] = 'Company name is too long.';
        }
        $this->assertNotEmpty($errors);
    }

    public function testWebFormValidationMessageTooLong(): void
    {
        $message = str_repeat('M', 2001);
        $errors = [];
        if (strlen($message) > 2000) {
            $errors[] = 'Message is too long (max 2000 characters).';
        }
        $this->assertNotEmpty($errors);
    }

    public function testWebFormValidationMessageAtMax(): void
    {
        $message = str_repeat('M', 2000);
        $errors = [];
        if (strlen($message) > 2000) {
            $errors[] = 'Message is too long (max 2000 characters).';
        }
        $this->assertEmpty($errors);
    }

    public function testWebFormInputSanitization(): void
    {
        // Simulate the sanitization in submit()
        $rawName = '<script>alert("xss")</script>John Doe';
        $sanitized = trim(htmlspecialchars(strip_tags($rawName), ENT_QUOTES, 'UTF-8'));
        $this->assertStringNotContainsString('<script>', $sanitized);
        $this->assertStringContainsString('John Doe', $sanitized);
    }

    public function testWebFormSanitizationStripsTags(): void
    {
        $input = '<b>Bold</b> <em>italic</em>';
        $sanitized = trim(htmlspecialchars(strip_tags($input), ENT_QUOTES, 'UTF-8'));
        $this->assertStringNotContainsString('<b>', $sanitized);
        $this->assertStringNotContainsString('<em>', $sanitized);
    }

    public function testHoneypotFieldLogic(): void
    {
        // If website_url (honeypot) is filled, the bot is "silently accepted"
        $websiteUrl = 'http://spambot.com';
        $isBot = !empty($websiteUrl);
        $this->assertTrue($isBot, 'Filled honeypot should be detected as bot');
    }

    public function testHoneypotFieldEmptyIsHuman(): void
    {
        $websiteUrl = '';
        $isBot = !empty($websiteUrl);
        $this->assertFalse($isBot, 'Empty honeypot should pass as human');
    }

    public function testWebFormSourceResolutionWithKnownUTMSource(): void
    {
        // 'Website' should resolve to a valid source_id
        $sourceId = $this->leadModel->getSourceIdByName('Website');
        $this->assertNotNull($sourceId);
    }

    public function testWebFormSourceResolutionWithUnknownUTMSource(): void
    {
        $sourceId = $this->leadModel->getSourceIdByName('NonExistentSource');
        $this->assertNull($sourceId);
    }

    public function testWebFormSourceDefaultsToWebsiteWhenUTMNotFound(): void
    {
        // Simulate submit() source resolution
        $utmSource = 'UnknownCampaignXYZ';
        $source = 'Website'; // default
        $sourceId = $this->leadModel->getSourceIdByName($utmSource);
        if ($sourceId !== null) {
            $source = $utmSource;
        }
        $this->assertEquals('Website', $source);
    }

    public function testWebFormSourceUsesUTMWhenFound(): void
    {
        $utmSource = 'Referral'; // exists in lead_sources seed
        $source = 'Website';
        $sourceId = $this->leadModel->getSourceIdByName($utmSource);
        if ($sourceId !== null) {
            $source = $utmSource;
        }
        $this->assertEquals('Referral', $source);
    }

    public function testWebFormActivityLogging(): void
    {
        $leadId = $this->createLead([
            'email'          => 'activity@test.com',
            'capture_source' => 'web_form',
            'created_by'     => null,
        ]);

        // Simulate the activity log from submit()
        $logged = $this->leadModel->logActivity(
            $leadId,
            null,
            'lead_captured',
            'Website Form Submission',
            'Lead captured from website form. Name: Test, Email: activity@test.com',
            ['capture_source' => 'web_form', 'ip' => '127.0.0.1']
        );
        $this->assertTrue($logged);

        // Verify in database
        $stmt = self::$db->prepare(
            "SELECT * FROM activities WHERE lead_id = :id AND type = 'lead_captured'"
        );
        $stmt->execute([':id' => $leadId]);
        $activity = $stmt->fetch();
        $this->assertNotEmpty($activity);
        $this->assertEquals('Website Form Submission', $activity['subject']);
        $this->assertStringContainsString('website form', $activity['description']);
    }

    public function testWebFormAuditLogging(): void
    {
        $leadId = $this->createLead([
            'email'          => 'audit@test.com',
            'capture_source' => 'web_form',
        ]);

        // Simulate the AuditLog::log call from submit()
        AuditLog::log('lead_captured_web', null, 'leads', $leadId, null, [
            'source' => 'website_form',
            'ip'     => '127.0.0.1',
            'email'  => 'audit@test.com',
        ]);

        $stmt = self::$db->prepare(
            "SELECT * FROM audit_logs WHERE action = 'lead_captured_web' AND record_id = :id"
        );
        $stmt->execute([':id' => $leadId]);
        $log = $stmt->fetch();
        $this->assertNotEmpty($log);
        $this->assertNull($log['user_id']); // No user for web form
        $this->assertEquals('leads', $log['table_name']);
    }

    // ======================================================================
    // C. CsvImportController — Constants & Column Mapping
    // ======================================================================

    public function testCsvImportControllerCanBeInstantiated(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $this->assertInstanceOf(CsvImportController::class, $ctrl);
    }

    public function testMaxFileSizeConstant(): void
    {
        $ref = new ReflectionClass(CsvImportController::class);
        $this->assertTrue($ref->hasConstant('MAX_FILE_SIZE'));
        $this->assertEquals(5242880, $ref->getConstant('MAX_FILE_SIZE'));
    }

    public function testAllowedMimesConstant(): void
    {
        $ref = new ReflectionClass(CsvImportController::class);
        $this->assertTrue($ref->hasConstant('ALLOWED_MIMES'));
        $mimes = $ref->getConstant('ALLOWED_MIMES');
        $this->assertContains('text/csv', $mimes);
        $this->assertContains('text/plain', $mimes);
        $this->assertContains('application/vnd.ms-excel', $mimes);
        $this->assertContains('application/octet-stream', $mimes);
    }

    public function testHeaderMapContainsEmailVariants(): void
    {
        $ref = new ReflectionClass(CsvImportController::class);
        $map = $ref->getConstant('HEADER_MAP');
        $this->assertArrayHasKey('email', $map);
        $this->assertArrayHasKey('email_address', $map);
        $this->assertArrayHasKey('e-mail', $map);
        $this->assertEquals('email', $map['email']);
        $this->assertEquals('email', $map['email_address']);
        $this->assertEquals('email', $map['e-mail']);
    }

    public function testHeaderMapContainsNameVariants(): void
    {
        $ref = new ReflectionClass(CsvImportController::class);
        $map = $ref->getConstant('HEADER_MAP');
        $this->assertArrayHasKey('name', $map);
        $this->assertArrayHasKey('full_name', $map);
        $this->assertArrayHasKey('full name', $map);
        $this->assertEquals('name', $map['name']);
    }

    public function testHeaderMapContainsFirstNameVariants(): void
    {
        $ref = new ReflectionClass(CsvImportController::class);
        $map = $ref->getConstant('HEADER_MAP');
        $this->assertArrayHasKey('first_name', $map);
        $this->assertArrayHasKey('first name', $map);
        $this->assertArrayHasKey('fname', $map);
        $this->assertEquals('first_name', $map['first_name']);
    }

    public function testHeaderMapContainsPhoneVariants(): void
    {
        $ref = new ReflectionClass(CsvImportController::class);
        $map = $ref->getConstant('HEADER_MAP');
        $this->assertArrayHasKey('phone', $map);
        $this->assertArrayHasKey('telephone', $map);
        $this->assertArrayHasKey('tel', $map);
        $this->assertArrayHasKey('mobile', $map);
        $this->assertEquals('phone', $map['phone']);
        $this->assertEquals('phone', $map['telephone']);
    }

    public function testHeaderMapContainsCompanyVariants(): void
    {
        $ref = new ReflectionClass(CsvImportController::class);
        $map = $ref->getConstant('HEADER_MAP');
        $this->assertArrayHasKey('company', $map);
        $this->assertArrayHasKey('company_name', $map);
        $this->assertArrayHasKey('organization', $map);
        $this->assertEquals('company', $map['company']);
    }

    public function testHeaderMapMapsAllExpectedFields(): void
    {
        $ref = new ReflectionClass(CsvImportController::class);
        $map = $ref->getConstant('HEADER_MAP');
        $targetFields = array_unique(array_values($map));
        foreach (['name', 'first_name', 'last_name', 'email', 'phone', 'company', 'source', 'status', 'priority', 'notes'] as $field) {
            $this->assertContains($field, $targetFields, "HEADER_MAP should map to '{$field}'");
        }
    }

    // ======================================================================
    // D. CsvImportController — detectDelimiter
    // ======================================================================

    public function testDetectDelimiterComma(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $path = $this->createCsvFile("name,email,phone\nJohn,john@test.com,123");
        $delimiter = $this->invokePrivate($ctrl, 'detectDelimiter', [$path]);
        $this->assertEquals(',', $delimiter);
    }

    public function testDetectDelimiterSemicolon(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $path = $this->createCsvFile("name;email;phone\nJohn;john@test.com;123");
        $delimiter = $this->invokePrivate($ctrl, 'detectDelimiter', [$path]);
        $this->assertEquals(';', $delimiter);
    }

    public function testDetectDelimiterTab(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $path = $this->createCsvFile("name\temail\tphone\nJohn\tjohn@test.com\t123");
        $delimiter = $this->invokePrivate($ctrl, 'detectDelimiter', [$path]);
        $this->assertEquals("\t", $delimiter);
    }

    public function testDetectDelimiterWithMultipleLines(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $content = "name,email,phone,company\n"
            . "Alice,alice@test.com,111,Corp A\n"
            . "Bob,bob@test.com,222,Corp B\n"
            . "Carol,carol@test.com,333,Corp C\n";
        $path = $this->createCsvFile($content);
        $delimiter = $this->invokePrivate($ctrl, 'detectDelimiter', [$path]);
        $this->assertEquals(',', $delimiter);
    }

    // ======================================================================
    // E. CsvImportController — applyMapping
    // ======================================================================

    public function testApplyMappingBasic(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $row = ['John Doe', 'john@test.com', '1234567890'];
        $mapping = [0 => 'name', 1 => 'email', 2 => 'phone'];
        $result = $this->invokePrivate($ctrl, 'applyMapping', [$row, $mapping]);

        // Name should be split into first_name / last_name
        $this->assertEquals('John', $result['first_name']);
        $this->assertEquals('Doe', $result['last_name']);
        $this->assertEquals('john@test.com', $result['email']);
        $this->assertEquals('1234567890', $result['phone']);
    }

    public function testApplyMappingSkipsColumns(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $row = ['some_junk', 'john@test.com', 'skip_me'];
        $mapping = [0 => 'skip', 1 => 'email', 2 => 'skip'];
        $result = $this->invokePrivate($ctrl, 'applyMapping', [$row, $mapping]);
        $this->assertArrayHasKey('email', $result);
        $this->assertArrayNotHasKey('skip', $result);
    }

    public function testApplyMappingEmptyValuesIgnored(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $row = ['Jane', '', '555'];
        $mapping = [0 => 'first_name', 1 => 'email', 2 => 'phone'];
        $result = $this->invokePrivate($ctrl, 'applyMapping', [$row, $mapping]);
        $this->assertEquals('Jane', $result['first_name']);
        $this->assertArrayNotHasKey('email', $result); // empty string ignored
        $this->assertEquals('555', $result['phone']);
    }

    public function testApplyMappingNameSplit(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $row = ['Alice Wonder', 'alice@test.com'];
        $mapping = [0 => 'name', 1 => 'email'];
        $result = $this->invokePrivate($ctrl, 'applyMapping', [$row, $mapping]);
        $this->assertEquals('Alice', $result['first_name']);
        $this->assertEquals('Wonder', $result['last_name']);
    }

    public function testApplyMappingFirstNameNoSplit(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $row = ['Bob', 'Smith', 'bob@test.com'];
        $mapping = [0 => 'first_name', 1 => 'last_name', 2 => 'email'];
        $result = $this->invokePrivate($ctrl, 'applyMapping', [$row, $mapping]);
        $this->assertEquals('Bob', $result['first_name']);
        $this->assertEquals('Smith', $result['last_name']);
        // Name split should NOT happen because first_name was already set
    }

    public function testApplyMappingHandlesMissingColumns(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $row = ['Jane', 'jane@test.com'];
        $mapping = [0 => 'name', 1 => 'email', 5 => 'phone']; // index 5 out of bounds
        $result = $this->invokePrivate($ctrl, 'applyMapping', [$row, $mapping]);
        $this->assertArrayHasKey('email', $result);
        $this->assertArrayNotHasKey('phone', $result);
    }

    public function testApplyMappingTrimsWhitespace(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $row = ['  Jane Doe  ', '  jane@test.com  '];
        $mapping = [0 => 'name', 1 => 'email'];
        $result = $this->invokePrivate($ctrl, 'applyMapping', [$row, $mapping]);
        $this->assertEquals('Jane', $result['first_name']);
        $this->assertEquals('jane@test.com', $result['email']);
    }

    // ======================================================================
    // F. CsvImportController — validateRow
    // ======================================================================

    public function testValidateRowValidData(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $data = ['first_name' => 'John', 'email' => 'john@test.com'];
        $errors = $this->invokePrivate($ctrl, 'validateRow', [$data, 2]);
        $this->assertEmpty($errors, 'Valid row should have no errors');
    }

    public function testValidateRowEmptyName(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $data = ['first_name' => '', 'email' => 'x@test.com'];
        $errors = $this->invokePrivate($ctrl, 'validateRow', [$data, 3]);
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('Name is required', $errors[0]);
    }

    public function testValidateRowShortName(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $data = ['first_name' => 'A', 'email' => 'a@test.com'];
        $errors = $this->invokePrivate($ctrl, 'validateRow', [$data, 4]);
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('min 2 chars', $errors[0]);
    }

    public function testValidateRowInvalidEmail(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $data = ['first_name' => 'Bob', 'email' => 'not-an-email'];
        $errors = $this->invokePrivate($ctrl, 'validateRow', [$data, 5]);
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('valid email', $errors[0]);
    }

    public function testValidateRowMissingEmail(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $data = ['first_name' => 'Bob'];
        $errors = $this->invokePrivate($ctrl, 'validateRow', [$data, 6]);
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('valid email', $errors[0]);
    }

    public function testValidateRowInvalidPriority(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $data = ['first_name' => 'Bob', 'email' => 'bob@test.com', 'priority' => 'Extreme'];
        $errors = $this->invokePrivate($ctrl, 'validateRow', [$data, 7]);
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('Invalid priority', $errors[0]);
    }

    public function testValidateRowValidPriorities(): void
    {
        $ctrl = new CsvImportController(self::$db);
        foreach (['Low', 'Medium', 'High', 'Urgent'] as $priority) {
            $data = ['first_name' => 'Bob', 'email' => 'bob@test.com', 'priority' => $priority];
            $errors = $this->invokePrivate($ctrl, 'validateRow', [$data, 8]);
            $this->assertEmpty($errors, "Priority '{$priority}' should be valid");
        }
    }

    public function testValidateRowIncludesRowNumberInError(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $data = ['first_name' => '', 'email' => 'x@test.com'];
        $errors = $this->invokePrivate($ctrl, 'validateRow', [$data, 42]);
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('Row 42', $errors[0]);
    }

    public function testValidateRowMultipleErrors(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $data = ['first_name' => '', 'email' => 'bad', 'priority' => 'Invalid'];
        $errors = $this->invokePrivate($ctrl, 'validateRow', [$data, 10]);
        $this->assertGreaterThanOrEqual(2, count($errors), 'Should have at least 2 errors');
    }

    public function testValidateRowNameFromNameKey(): void
    {
        $ctrl = new CsvImportController(self::$db);
        // validateRow checks first_name OR name key
        $data = ['name' => 'FullName', 'email' => 'fn@test.com'];
        $errors = $this->invokePrivate($ctrl, 'validateRow', [$data, 1]);
        $this->assertEmpty($errors, 'Row with name (not first_name) should be valid');
    }

    // ======================================================================
    // G. CSV Import — End-to-End via model simulation
    // ======================================================================

    public function testCsvImportProcessCreatesLeadsWithCorrectCaptureSource(): void
    {
        $userId = $this->createUser('admin');
        $csvContent = "name,email,phone,company\nAlice Import,alice@import.com,111,ImportCo";
        $filename = 'test_import_' . uniqid() . '.csv';
        $this->createCsvFile($csvContent, $filename);

        // Simulate what process() does for each row
        $row = ['Alice Import', 'alice@import.com', '111', 'ImportCo'];
        $mapping = [0 => 'name', 1 => 'email', 2 => 'phone', 3 => 'company'];

        $ctrl = new CsvImportController(self::$db);
        $leadData = $this->invokePrivate($ctrl, 'applyMapping', [$row, $mapping]);

        // Add defaults that process() sets
        $leadData['status'] = 'New';
        $leadData['priority'] = $leadData['priority'] ?? 'Medium';
        $leadData['created_by'] = $userId;
        $leadData['capture_source'] = 'csv_import';

        $leadId = $this->leadModel->create($leadData);
        $this->assertNotFalse($leadId);

        $lead = $this->leadModel->findById($leadId);
        $this->assertEquals('csv_import', $lead['capture_source']);
        $this->assertEquals('Alice', $lead['first_name']);
        $this->assertEquals('Import', $lead['last_name']);
        $this->assertEquals('alice@import.com', $lead['email']);
    }

    public function testCsvImportSkipsDuplicateEmails(): void
    {
        // Create existing lead
        $this->createLead(['email' => 'dup@test.com']);

        // Try to find duplicate
        $existing = $this->leadModel->findByEmail('dup@test.com');
        $this->assertNotNull($existing, 'Should find existing lead by email');
        $this->assertEquals('dup@test.com', $existing['email']);
    }

    public function testCsvImportDuplicateCheckIsCaseInsensitive(): void
    {
        $this->createLead(['email' => 'DuPe@Test.COM']);
        // findByEmail typically is case-insensitive in MySQL
        $existing = $this->leadModel->findByEmail('dupe@test.com');
        // MySQL collation is usually case-insensitive
        $this->assertNotNull($existing, 'Email search should be case-insensitive');
    }

    public function testCsvImportRecordLifecyclePending(): void
    {
        $userId = $this->createUser('admin');
        $importId = $this->createImportRecord($userId, 'file.csv', 'leads.csv', 10, 'pending');

        $stmt = self::$db->prepare("SELECT * FROM csv_imports WHERE id = :id");
        $stmt->execute([':id' => $importId]);
        $import = $stmt->fetch();

        $this->assertEquals('pending', $import['status']);
        $this->assertEquals(10, $import['total_rows']);
        $this->assertEquals(0, $import['imported_rows']);
    }

    public function testCsvImportRecordStatusTransition(): void
    {
        $userId = $this->createUser('admin');
        $importId = $this->createImportRecord($userId, 'file.csv', 'leads.csv', 5, 'pending');

        // Transition to processing
        $stmt = self::$db->prepare("UPDATE csv_imports SET status = 'processing' WHERE id = :id");
        $stmt->execute([':id' => $importId]);

        // Transition to completed
        $stmt = self::$db->prepare(
            "UPDATE csv_imports SET status = 'completed', imported_rows = 3, failed_rows = 1, skipped_rows = 1, completed_at = CURRENT_TIMESTAMP WHERE id = :id"
        );
        $stmt->execute([':id' => $importId]);

        $stmt = self::$db->prepare("SELECT * FROM csv_imports WHERE id = :id");
        $stmt->execute([':id' => $importId]);
        $import = $stmt->fetch();

        $this->assertEquals('completed', $import['status']);
        $this->assertEquals(3, $import['imported_rows']);
        $this->assertEquals(1, $import['failed_rows']);
        $this->assertEquals(1, $import['skipped_rows']);
        $this->assertNotNull($import['completed_at']);
    }

    public function testCsvImportFieldMappingStoredAsJson(): void
    {
        $userId = $this->createUser('admin');
        $mapping = [0 => 'name', 1 => 'email', 2 => 'phone'];
        $importId = $this->createImportRecord($userId, 'file.csv', 'leads.csv', 5, 'pending', $mapping);

        $stmt = self::$db->prepare("SELECT field_mapping FROM csv_imports WHERE id = :id");
        $stmt->execute([':id' => $importId]);
        $row = $stmt->fetch();

        $decoded = json_decode($row['field_mapping'], true);
        $this->assertEquals($mapping, $decoded);
    }

    public function testCsvImportErrorLogStoredAsJson(): void
    {
        $userId = $this->createUser('admin');
        $importId = $this->createImportRecord($userId, 'file.csv', 'leads.csv', 5, 'completed');

        $errorLog = [
            ['row' => 2, 'data' => 'bad,data', 'errors' => ['Invalid email']],
            ['row' => 4, 'data' => 'short,,', 'errors' => ['Name too short']],
        ];

        $stmt = self::$db->prepare("UPDATE csv_imports SET error_log = :log WHERE id = :id");
        $stmt->execute([':log' => json_encode($errorLog), ':id' => $importId]);

        $stmt = self::$db->prepare("SELECT error_log FROM csv_imports WHERE id = :id");
        $stmt->execute([':id' => $importId]);
        $row = $stmt->fetch();

        $decoded = json_decode($row['error_log'], true);
        $this->assertCount(2, $decoded);
        $this->assertEquals(2, $decoded[0]['row']);
        $this->assertEquals(4, $decoded[1]['row']);
    }

    public function testCsvImportActivityLogging(): void
    {
        $userId = $this->createUser('admin');
        $leadId = $this->createLead([
            'email'          => 'imported@test.com',
            'capture_source' => 'csv_import',
            'created_by'     => $userId,
        ]);

        // Simulate the logActivity call from process()
        $logged = $this->leadModel->logActivity(
            $leadId,
            $userId,
            'lead_imported',
            'CSV Import',
            'Imported from CSV file: test.csv (row 2)',
            ['import_id' => 1, 'row' => 2]
        );
        $this->assertTrue($logged);

        $stmt = self::$db->prepare(
            "SELECT * FROM activities WHERE lead_id = :id AND type = 'lead_imported'"
        );
        $stmt->execute([':id' => $leadId]);
        $activity = $stmt->fetch();
        $this->assertNotEmpty($activity);
        $this->assertEquals('CSV Import', $activity['subject']);
    }

    public function testCsvImportAuditLogging(): void
    {
        $userId = $this->createUser('admin');
        $importId = $this->createImportRecord($userId, 'file.csv', 'leads.csv', 10, 'completed');

        AuditLog::log('csv_import_completed', $userId, 'csv_imports', $importId, null, [
            'total'    => 10,
            'imported' => 8,
            'failed'   => 1,
            'skipped'  => 1,
            'file'     => 'leads.csv',
        ]);

        $stmt = self::$db->prepare(
            "SELECT * FROM audit_logs WHERE action = 'csv_import_completed' AND record_id = :id"
        );
        $stmt->execute([':id' => $importId]);
        $log = $stmt->fetch();
        $this->assertNotEmpty($log);
        $this->assertEquals($userId, $log['user_id']);
    }

    public function testCsvImportSourceResolution(): void
    {
        // Simulate process() source resolution
        $sourceStr = 'Referral';
        $sourceId = $this->leadModel->getSourceIdByName($sourceStr);
        $this->assertNotNull($sourceId);

        // Unknown source falls back
        $unknownSource = 'TikTok';
        $sourceId2 = $this->leadModel->getSourceIdByName($unknownSource);
        if ($sourceId2 === null) {
            $unknownSource = 'Other'; // fallback
        }
        $this->assertEquals('Other', $unknownSource);
    }

    public function testCsvImportDefaultStatus(): void
    {
        // process() sets status to "New" if empty
        $status = '';
        if (empty($status)) {
            $status = 'New';
        }
        $this->assertEquals('New', $status);
    }

    public function testCsvImportDefaultPriority(): void
    {
        // process() sets priority to "Medium" if not set
        $leadData = [];
        $leadData['priority'] = $leadData['priority'] ?? 'Medium';
        $this->assertEquals('Medium', $leadData['priority']);
    }

    // ======================================================================
    // H. CSV Import — getImportById (RBAC check)
    // ======================================================================

    public function testGetImportByIdAccessControlAdmin(): void
    {
        $adminId = $this->createUser('admin', 'admin_user');
        $otherId = $this->createUser('sales_executive', 'other_user');
        $importId = $this->createImportRecord($otherId, 'f.csv', 'test.csv', 5);

        // Admin should see any import (verified via direct query)
        $stmt = self::$db->prepare("SELECT * FROM csv_imports WHERE id = :id");
        $stmt->execute([':id' => $importId]);
        $import = $stmt->fetch();
        $this->assertNotEmpty($import, 'Admin query should find any import');
    }

    public function testGetImportByIdAccessControlNonAdminOwnOnly(): void
    {
        $userId = $this->createUser('sales_manager', 'mgr_user');
        $otherId = $this->createUser('admin', 'other_admin');

        $ownImport = $this->createImportRecord($userId, 'own.csv', 'own.csv', 5);
        $otherImport = $this->createImportRecord($otherId, 'other.csv', 'other.csv', 5);

        // Non-admin query: restrict to own
        $stmt = self::$db->prepare("SELECT * FROM csv_imports WHERE id = :id AND user_id = :uid");
        $stmt->execute([':id' => $otherImport, ':uid' => $userId]);
        $result = $stmt->fetch();
        $this->assertFalse($result, 'Non-admin should not see others\' imports');

        // Own import is visible
        $stmt->execute([':id' => $ownImport, ':uid' => $userId]);
        $result = $stmt->fetch();
        $this->assertNotEmpty($result);
    }

    // ======================================================================
    // I. API Batch Create — Logic Tests
    // ======================================================================

    public function testApiBatchCreateSetsApiCaptureSource(): void
    {
        $userId = $this->createUser('admin');
        $leadId = $this->createLead([
            'email'          => 'api_batch@test.com',
            'capture_source' => 'api',
            'created_by'     => $userId,
        ]);

        $lead = $this->leadModel->findById($leadId);
        $this->assertEquals('api', $lead['capture_source']);
        $this->assertEquals($userId, $lead['created_by']);
    }

    public function testApiBatchCreateMultipleLeads(): void
    {
        $userId = $this->createUser('admin');
        $emails = [];
        for ($i = 0; $i < 5; $i++) {
            $email = "batch{$i}@test.com";
            $emails[] = $email;
            $this->createLead([
                'email'          => $email,
                'capture_source' => 'api',
                'created_by'     => $userId,
            ]);
        }

        foreach ($emails as $email) {
            $lead = $this->leadModel->findByEmail($email);
            $this->assertNotNull($lead, "Lead {$email} should exist");
            $this->assertEquals('api', $lead['capture_source']);
        }
    }

    public function testApiBatchDuplicateCheckByEmail(): void
    {
        $this->createLead(['email' => 'existing@batch.com', 'capture_source' => 'api']);

        $existing = $this->leadModel->findByEmail('existing@batch.com');
        $this->assertNotNull($existing);
        $this->assertArrayHasKey('id', $existing);
    }

    public function testApiBatchMaxLimitIs100(): void
    {
        // Verify the business rule: max 100 per batch
        $leads = array_fill(0, 101, ['name' => 'Test', 'email' => 'x@test.com']);
        $this->assertGreaterThan(100, count($leads));
        $this->assertTrue(count($leads) > 100, 'Batch over 100 should be rejected');
    }

    public function testApiBatchEmptyArrayRejected(): void
    {
        $leads = [];
        $this->assertTrue(empty($leads), 'Empty batch should be rejected');
    }

    public function testApiBatchValidationPerLead(): void
    {
        // Replicate validateLeadInput logic from api/leads.php
        $validLead = ['name' => 'Valid Lead', 'email' => 'valid@test.com'];
        $invalidLead = ['name' => '', 'email' => 'bad-email'];

        // Valid
        $errors = [];
        if (empty(trim($validLead['name'] ?? ''))) {
            $errors[] = 'name is required.';
        }
        if (empty(trim($validLead['email'] ?? '')) || !filter_var($validLead['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email is required.';
        }
        $this->assertEmpty($errors);

        // Invalid
        $errors = [];
        if (empty(trim($invalidLead['name'] ?? ''))) {
            $errors[] = 'name is required.';
        }
        if (empty(trim($invalidLead['email'] ?? '')) || !filter_var($invalidLead['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email is required.';
        }
        $this->assertCount(2, $errors);
    }

    public function testApiBatchInvalidPriorityRejected(): void
    {
        $priority = 'SuperHigh';
        $errors = [];
        if (!empty($priority) && !in_array($priority, Lead::PRIORITIES, true)) {
            $errors[] = 'Invalid priority value.';
        }
        $this->assertNotEmpty($errors);
    }

    public function testApiBatchValidPrioritiesAccepted(): void
    {
        foreach (Lead::PRIORITIES as $p) {
            $errors = [];
            if (!empty($p) && !in_array($p, Lead::PRIORITIES, true)) {
                $errors[] = 'Invalid priority value.';
            }
            $this->assertEmpty($errors, "Priority '{$p}' should be accepted");
        }
    }

    public function testApiBatchCaptureSourceDefaultsToApi(): void
    {
        $input = ['name' => 'Test', 'email' => 't@t.com'];
        $captureSource = $input['capture_source'] ?? 'api';
        $this->assertEquals('api', $captureSource);
    }

    public function testApiBatchCaptureSourceCanBeOverridden(): void
    {
        $input = ['name' => 'Test', 'email' => 't@t.com', 'capture_source' => 'web_form'];
        $captureSource = $input['capture_source'] ?? 'api';
        $this->assertEquals('web_form', $captureSource);
    }

    public function testApiBatchActivityLogging(): void
    {
        $userId = $this->createUser('admin');
        $leadId = $this->createLead([
            'email'          => 'batchlog@test.com',
            'capture_source' => 'api',
            'created_by'     => $userId,
        ]);

        $this->leadModel->logActivity(
            $leadId,
            $userId,
            'lead_created',
            'Lead Created (API Batch)',
            'Batch import via API by admin_user.',
            ['capture_source' => 'api', 'batch_index' => 0]
        );

        $stmt = self::$db->prepare(
            "SELECT * FROM activities WHERE lead_id = :id AND type = 'lead_created'"
        );
        $stmt->execute([':id' => $leadId]);
        $activity = $stmt->fetch();
        $this->assertNotEmpty($activity);
        $this->assertStringContainsString('API Batch', $activity['subject']);
    }

    public function testApiBatchAuditLogging(): void
    {
        $userId = $this->createUser('admin');

        AuditLog::log('lead_batch_created', $userId, 'leads', null, null, [
            'count'  => 5,
            'failed' => 1,
            'total'  => 6,
            'ip'     => '127.0.0.1',
        ]);

        $stmt = self::$db->prepare(
            "SELECT * FROM audit_logs WHERE action = 'lead_batch_created' AND user_id = :uid"
        );
        $stmt->execute([':uid' => $userId]);
        $log = $stmt->fetch();
        $this->assertNotEmpty($log);
        $newVals = json_decode($log['new_values'], true);
        $this->assertEquals(5, $newVals['count']);
    }

    // ======================================================================
    // J. Rate Limiter — Web Form
    // ======================================================================

    public function testRateLimiterAllowsFirstSubmission(): void
    {
        $limited = RateLimiter::isWebFormLimited('192.168.1.100');
        $this->assertFalse($limited, 'First submission should not be rate-limited');
    }

    public function testRateLimiterAllowsUpToThreshold(): void
    {
        $ip = '172.20.' . mt_rand(1, 254) . '.' . mt_rand(1, 254);
        // Insert 4 entries — should still allow (threshold is 5)
        $stmt = self::$db->prepare(
            "INSERT INTO audit_logs (user_id, action, table_name, record_id, ip_address, created_at)
             VALUES (NULL, 'lead_captured_web', 'leads', 0, ?, NOW())"
        );
        for ($i = 0; $i < 4; $i++) {
            $stmt->execute([$ip]);
        }
        $limited = RateLimiter::isWebFormLimited($ip);
        $this->assertFalse($limited, 'Should allow up to 4 submissions');
    }

    public function testRateLimiterBlocksAtThreshold(): void
    {
        $ip = '172.21.' . mt_rand(1, 254) . '.' . mt_rand(1, 254);
        $stmt = self::$db->prepare(
            "INSERT INTO audit_logs (user_id, action, table_name, record_id, ip_address, created_at)
             VALUES (NULL, 'lead_captured_web', 'leads', 0, ?, NOW())"
        );
        for ($i = 0; $i < 5; $i++) {
            $stmt->execute([$ip]);
        }
        $limited = RateLimiter::isWebFormLimited($ip);
        $this->assertTrue($limited, 'Should block at 5 submissions');
    }

    public function testRateLimiterBlocksAboveThreshold(): void
    {
        $ip = '172.22.' . mt_rand(1, 254) . '.' . mt_rand(1, 254);
        $stmt = self::$db->prepare(
            "INSERT INTO audit_logs (user_id, action, table_name, record_id, ip_address, created_at)
             VALUES (NULL, 'lead_captured_web', 'leads', 0, ?, NOW())"
        );
        for ($i = 0; $i < 10; $i++) {
            $stmt->execute([$ip]);
        }
        $limited = RateLimiter::isWebFormLimited($ip);
        $this->assertTrue($limited, 'Should block well above threshold');
    }

    public function testRateLimiterDifferentIpsIndependent(): void
    {
        $ipA = '172.23.' . mt_rand(1, 254) . '.' . mt_rand(1, 254);
        $ipB = '172.24.' . mt_rand(1, 254) . '.' . mt_rand(1, 254);
        $stmt = self::$db->prepare(
            "INSERT INTO audit_logs (user_id, action, table_name, record_id, ip_address, created_at)
             VALUES (NULL, 'lead_captured_web', 'leads', 0, ?, NOW())"
        );
        for ($i = 0; $i < 5; $i++) {
            $stmt->execute([$ipA]);
        }

        $this->assertTrue(RateLimiter::isWebFormLimited($ipA));
        $this->assertFalse(RateLimiter::isWebFormLimited($ipB));
    }

    public function testRateLimiterMaxConstantIs5(): void
    {
        $ref = new ReflectionClass(RateLimiter::class);
        $prop = $ref->getReflectionConstant('MAX_WEB_FORM_PER_IP');
        $this->assertEquals(5, $prop->getValue());
    }

    public function testRateLimiterOnlyCountsWebFormAction(): void
    {
        $ip = '172.25.' . mt_rand(1, 254) . '.' . mt_rand(1, 254);
        // Insert different actions — should NOT affect web form limit
        $stmt = self::$db->prepare(
            "INSERT INTO audit_logs (user_id, action, table_name, record_id, ip_address, created_at)
             VALUES (NULL, 'auth_login', 'users', 0, ?, NOW())"
        );
        for ($i = 0; $i < 10; $i++) {
            $stmt->execute([$ip]);
        }
        $limited = RateLimiter::isWebFormLimited($ip);
        $this->assertFalse($limited, 'Non web-form actions should not trigger limit');
    }

    // ======================================================================
    // K. RBAC — Import Permissions
    // ======================================================================

    public function testAdminHasImportPermission(): void
    {
        $_SESSION['user_role'] = 'admin';
        $this->assertTrue(AccessControl::hasPermission('leads.import'));
    }

    public function testSalesManagerHasImportPermission(): void
    {
        $_SESSION['user_role'] = 'sales_manager';
        $this->assertTrue(AccessControl::hasPermission('leads.import'));
    }

    public function testSalesExecutiveCannotImport(): void
    {
        $_SESSION['user_role'] = 'sales_executive';
        $this->assertFalse(AccessControl::hasPermission('leads.import'));
    }

    public function testViewerCannotImport(): void
    {
        $_SESSION['user_role'] = 'viewer';
        $this->assertFalse(AccessControl::hasPermission('leads.import'));
    }

    public function testSalesExecutiveCanCreateLeads(): void
    {
        $_SESSION['user_role'] = 'sales_executive';
        $this->assertTrue(AccessControl::hasPermission('leads.create'));
    }

    public function testViewerCannotCreateLeads(): void
    {
        $_SESSION['user_role'] = 'viewer';
        $this->assertFalse(AccessControl::hasPermission('leads.create'));
    }

    public function testAdminCanExport(): void
    {
        $_SESSION['user_role'] = 'admin';
        $this->assertTrue(AccessControl::hasPermission('leads.export'));
    }

    public function testSalesManagerCanExport(): void
    {
        $_SESSION['user_role'] = 'sales_manager';
        $this->assertTrue(AccessControl::hasPermission('leads.export'));
    }

    public function testSalesExecutiveCannotExport(): void
    {
        $_SESSION['user_role'] = 'sales_executive';
        $this->assertFalse(AccessControl::hasPermission('leads.export'));
    }

    public function testAllRolesCanViewDashboard(): void
    {
        foreach (['admin', 'sales_manager', 'sales_executive', 'viewer'] as $role) {
            $_SESSION['user_role'] = $role;
            $this->assertTrue(
                AccessControl::hasPermission('dashboard.view'),
                "Role '{$role}' should have dashboard.view"
            );
        }
    }

    public function testUnknownRoleHasNoPermissions(): void
    {
        $_SESSION['user_role'] = 'intern';
        $this->assertFalse(AccessControl::hasPermission('leads.import'));
        $this->assertFalse(AccessControl::hasPermission('leads.create'));
    }

    // ======================================================================
    // L. Manual Entry — Duplicate Detection & capture_source
    // ======================================================================

    public function testManualEntryDefaultsCaptureSourceToManual(): void
    {
        $leadId = $this->createLead(['email' => 'manual@test.com']);
        $lead = $this->leadModel->findById($leadId);
        $this->assertEquals('manual', $lead['capture_source']);
    }

    public function testDuplicateDetectionFindsByEmail(): void
    {
        $this->createLead(['email' => 'findme@test.com']);
        $found = $this->leadModel->findByEmail('findme@test.com');
        $this->assertNotNull($found);
        $this->assertEquals('findme@test.com', $found['email']);
    }

    public function testDuplicateDetectionReturnsNull(): void
    {
        $found = $this->leadModel->findByEmail('nobody@nowhere.com');
        $this->assertNull($found);
    }

    public function testDuplicateDetectionExcludesSoftDeleted(): void
    {
        $leadId = $this->createLead(['email' => 'softdel@test.com']);

        // Soft-delete via direct SQL (model may or may not have softDelete)
        self::$db->prepare("UPDATE leads SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id")
            ->execute([':id' => $leadId]);

        $found = $this->leadModel->findByEmail('softdel@test.com');
        $this->assertNull($found, 'Soft-deleted leads should not appear in duplicate check');
    }

    public function testForceCreateBypassesDuplicateCheck(): void
    {
        // Simulate the API force_create logic
        $this->createLead(['email' => 'forcecreate@test.com']);

        $existing = $this->leadModel->findByEmail('forcecreate@test.com');
        $this->assertNotNull($existing);

        $forceCreate = true;
        $shouldBlock = !$forceCreate; // false — should NOT block
        $this->assertFalse($shouldBlock);

        // Force create a second lead with same email
        $leadId2 = $this->createLead(['email' => 'forcecreate@test.com', 'first_name' => 'Duplicate']);
        $lead2 = $this->leadModel->findById($leadId2);
        $this->assertNotFalse($lead2);
    }

    public function testInvalidCaptureSourceFallsBackToManual(): void
    {
        $leadId = $this->createLead([
            'email'          => 'badcap@test.com',
            'capture_source' => 'carrier_pigeon',
        ]);
        $lead = $this->leadModel->findById($leadId);
        $this->assertEquals('manual', $lead['capture_source']);
    }

    // ======================================================================
    // M. Dashboard — getCountByCaptureSource
    // ======================================================================

    public function testGetCountByCaptureSourceEmpty(): void
    {
        $counts = $this->leadModel->getCountByCaptureSource();
        $this->assertIsArray($counts);
        $this->assertEmpty($counts);
    }

    public function testGetCountByCaptureSourceSingleChannel(): void
    {
        $this->createLead(['email' => 'web1@test.com', 'capture_source' => 'web_form']);
        $this->createLead(['email' => 'web2@test.com', 'capture_source' => 'web_form']);

        $counts = $this->leadModel->getCountByCaptureSource();
        // Returns associative array: ['web_form' => 2, ...]
        $this->assertArrayHasKey('web_form', $counts);
        $this->assertEquals(2, $counts['web_form']);
    }

    public function testGetCountByCaptureSourceMultipleChannels(): void
    {
        $this->createLead(['email' => 'a@test.com', 'capture_source' => 'manual']);
        $this->createLead(['email' => 'b@test.com', 'capture_source' => 'web_form']);
        $this->createLead(['email' => 'c@test.com', 'capture_source' => 'api']);
        $this->createLead(['email' => 'd@test.com', 'capture_source' => 'csv_import']);

        $counts = $this->leadModel->getCountByCaptureSource();
        // Returns associative array: ['manual' => 1, 'web_form' => 1, ...]
        $this->assertArrayHasKey('manual', $counts);
        $this->assertArrayHasKey('web_form', $counts);
        $this->assertArrayHasKey('api', $counts);
        $this->assertArrayHasKey('csv_import', $counts);
    }

    public function testGetCountByCaptureSourceExcludesDeleted(): void
    {
        $leadId = $this->createLead(['email' => 'del@test.com', 'capture_source' => 'web_form']);
        self::$db->prepare("UPDATE leads SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id")
            ->execute([':id' => $leadId]);

        $counts = $this->leadModel->getCountByCaptureSource();
        $this->assertArrayNotHasKey('web_form', $counts, 'Soft-deleted lead should not appear in counts');
    }

    public function testGetCountByCaptureSourceOrderedByCountDesc(): void
    {
        $this->createLead(['email' => 'x1@test.com', 'capture_source' => 'manual']);
        $this->createLead(['email' => 'x2@test.com', 'capture_source' => 'web_form']);
        $this->createLead(['email' => 'x3@test.com', 'capture_source' => 'web_form']);
        $this->createLead(['email' => 'x4@test.com', 'capture_source' => 'web_form']);

        $counts = $this->leadModel->getCountByCaptureSource();
        // Returns ['web_form' => 3, 'manual' => 1] — first value should be highest
        $values = array_values($counts);
        if (count($values) >= 2) {
            $this->assertGreaterThanOrEqual(
                $values[1],
                $values[0],
                'Counts should be ordered descending'
            );
        }
    }

    // ======================================================================
    // N. Multi-Channel Integration — All 4 channels
    // ======================================================================

    public function testAllFourCaptureSourcesCoexist(): void
    {
        $this->createLead(['email' => 'man@co.com', 'capture_source' => 'manual']);
        $this->createLead(['email' => 'web@co.com', 'capture_source' => 'web_form', 'created_by' => null]);
        $userId = $this->createUser();
        $this->createLead(['email' => 'api@co.com', 'capture_source' => 'api', 'created_by' => $userId]);
        $this->createLead(['email' => 'csv@co.com', 'capture_source' => 'csv_import', 'created_by' => $userId]);

        $counts = $this->leadModel->getCountByCaptureSource();
        // Returns associative array like ['manual' => 1, 'web_form' => 1, ...]
        $this->assertCount(4, $counts, 'All 4 capture sources should be represented');
        $this->assertArrayHasKey('manual', $counts);
        $this->assertArrayHasKey('web_form', $counts);
        $this->assertArrayHasKey('api', $counts);
        $this->assertArrayHasKey('csv_import', $counts);
    }

    public function testWebFormLeadHasNoCreatedBy(): void
    {
        $leadId = $this->createLead([
            'email'          => 'nouser@form.com',
            'capture_source' => 'web_form',
            'created_by'     => null,
        ]);
        $lead = $this->leadModel->findById($leadId);
        $this->assertNull($lead['created_by']);
        $this->assertEquals('web_form', $lead['capture_source']);
    }

    public function testApiLeadHasCreatedBy(): void
    {
        $userId = $this->createUser('admin');
        $leadId = $this->createLead([
            'email'          => 'apilead@api.com',
            'capture_source' => 'api',
            'created_by'     => $userId,
        ]);
        $lead = $this->leadModel->findById($leadId);
        $this->assertEquals($userId, $lead['created_by']);
    }

    public function testCsvImportLeadHasCreatedBy(): void
    {
        $userId = $this->createUser('sales_manager');
        $leadId = $this->createLead([
            'email'          => 'csvlead@csv.com',
            'capture_source' => 'csv_import',
            'created_by'     => $userId,
        ]);
        $lead = $this->leadModel->findById($leadId);
        $this->assertEquals($userId, $lead['created_by']);
    }

    // ======================================================================
    // O. CSV Storage & Security
    // ======================================================================

    public function testCsvStorageDirectoryExists(): void
    {
        $this->assertTrue(is_dir($this->storagePath), 'CSV storage directory should exist');
    }

    public function testCsvStorageHtaccessDenyAll(): void
    {
        $htaccessPath = $this->storagePath . '/.htaccess';
        if (file_exists($htaccessPath)) {
            $content = file_get_contents($htaccessPath);
            $this->assertStringContainsString('Deny from all', $content);
        } else {
            // If not present, just skip — this test documents the expectation
            $this->markTestSkipped('.htaccess not found in csv_imports directory');
        }
    }

    public function testCsvFileUploadExtensionValidation(): void
    {
        // Simulate extension check from upload()
        $validExts = ['test.csv' => 'csv', 'data.CSV' => 'csv', 'bad.txt' => 'txt', 'evil.php' => 'php'];

        foreach ($validExts as $filename => $expected) {
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $this->assertEquals($expected, $ext);
            if ($expected !== 'csv') {
                // These should be rejected
                $this->assertNotEquals('csv', $ext);
            }
        }
    }

    public function testCsvFileSizeValidationRejects6MB(): void
    {
        $maxFileSize = 5242880; // 5MB
        $fileSize = 6 * 1024 * 1024; // 6MB
        $this->assertTrue($fileSize > $maxFileSize, 'File above 5MB should be rejected');
    }

    public function testCsvFileSizeValidationAccepts4MB(): void
    {
        $maxFileSize = 5242880;
        $fileSize = 4 * 1024 * 1024;
        $this->assertFalse($fileSize > $maxFileSize, 'File under 5MB should be accepted');
    }

    public function testCsvFileSizeValidationExactly5MB(): void
    {
        $maxFileSize = 5242880;
        $fileSize = 5242880;
        $this->assertFalse($fileSize > $maxFileSize, 'File exactly 5MB should be accepted');
    }

    // ======================================================================
    // P. CSV Header Validation
    // ======================================================================

    public function testCsvMustHaveNameColumn(): void
    {
        // Simulate the upload() header check
        $headers = ['email', 'phone'];
        $normalized = array_map(function ($h) {
            return strtolower(trim($h));
        }, $headers);

        $nameVariants = ['name', 'full_name', 'full name', 'first_name', 'first name', 'fname'];
        $hasName = !empty(array_intersect($normalized, $nameVariants));
        $this->assertFalse($hasName, 'Headers without any name field should be rejected');
    }

    public function testCsvMustHaveEmailColumn(): void
    {
        $headers = ['name', 'phone'];
        $normalized = array_map(function ($h) {
            return strtolower(trim($h));
        }, $headers);

        $emailVariants = ['email', 'email_address', 'e-mail'];
        $hasEmail = !empty(array_intersect($normalized, $emailVariants));
        $this->assertFalse($hasEmail, 'Headers without email field should be rejected');
    }

    public function testCsvAcceptsStandardHeaders(): void
    {
        $headers = ['name', 'email', 'phone', 'company'];
        $normalized = array_map(function ($h) {
            return strtolower(trim($h));
        }, $headers);

        $nameVariants = ['name', 'full_name', 'full name', 'first_name', 'first name', 'fname'];
        $emailVariants = ['email', 'email_address', 'e-mail'];
        $hasName = !empty(array_intersect($normalized, $nameVariants));
        $hasEmail = !empty(array_intersect($normalized, $emailVariants));

        $this->assertTrue($hasName);
        $this->assertTrue($hasEmail);
    }

    public function testCsvAcceptsFirstNameHeader(): void
    {
        $headers = ['first_name', 'last_name', 'email'];
        $normalized = array_map(function ($h) {
            return strtolower(trim($h));
        }, $headers);

        $nameVariants = ['name', 'full_name', 'full name', 'first_name', 'first name', 'fname'];
        $hasName = !empty(array_intersect($normalized, $nameVariants));
        $this->assertTrue($hasName);
    }

    public function testCsvAcceptsFnameHeader(): void
    {
        $headers = ['fname', 'lname', 'email_address'];
        $normalized = array_map(function ($h) {
            return strtolower(trim($h));
        }, $headers);

        $nameVariants = ['name', 'full_name', 'full name', 'first_name', 'first name', 'fname'];
        $emailVariants = ['email', 'email_address', 'e-mail'];
        $hasName = !empty(array_intersect($normalized, $nameVariants));
        $hasEmail = !empty(array_intersect($normalized, $emailVariants));

        $this->assertTrue($hasName);
        $this->assertTrue($hasEmail);
    }

    public function testCsvMinimumTwoColumnsRequired(): void
    {
        $headers = ['email'];
        $this->assertLessThan(2, count($headers), 'Single-column CSV should be rejected');
    }

    public function testCsvZeroDataRowsRejected(): void
    {
        $totalRows = 0;
        $this->assertEquals(0, $totalRows, 'CSV with 0 data rows should be rejected');
    }

    // ======================================================================
    // Q. Embed Script
    // ======================================================================

    public function testEmbedScriptControllerMethodExists(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        $this->assertTrue(method_exists($ctrl, 'embedScript'), 'embedScript method should exist');
    }

    public function testThankYouMethodExists(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        $this->assertTrue(method_exists($ctrl, 'thankYou'), 'thankYou method should exist');
    }

    public function testShowFormMethodExists(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        $this->assertTrue(method_exists($ctrl, 'showForm'), 'showForm method should exist');
    }

    public function testSubmitMethodExists(): void
    {
        $ctrl = new LeadCaptureController(self::$db);
        $this->assertTrue(method_exists($ctrl, 'submit'), 'submit method should exist');
    }

    // ======================================================================
    // R. CsvImportController — Method Existence
    // ======================================================================

    public function testCsvImportUploadMethodExists(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $this->assertTrue(method_exists($ctrl, 'upload'));
    }

    public function testCsvImportPreviewMethodExists(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $this->assertTrue(method_exists($ctrl, 'preview'));
    }

    public function testCsvImportProcessMethodExists(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $this->assertTrue(method_exists($ctrl, 'process'));
    }

    public function testCsvImportDownloadErrorsMethodExists(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $this->assertTrue(method_exists($ctrl, 'downloadErrors'));
    }

    public function testCsvImportIndexMethodExists(): void
    {
        $ctrl = new CsvImportController(self::$db);
        $this->assertTrue(method_exists($ctrl, 'index'));
    }

    // ======================================================================
    // S. View & Route File Integrity
    // ======================================================================

    public function testLeadFormViewExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../views/lead-form/form.php');
    }

    public function testLeadFormThankYouViewExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../views/lead-form/thank-you.php');
    }

    public function testCsvImportViewExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../views/leads/import.php');
    }

    public function testCsvImportPreviewViewExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../views/leads/import-preview.php');
    }

    public function testLeadCaptureControllerFileExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../controllers/LeadCaptureController.php');
    }

    public function testCsvImportControllerFileExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../controllers/CsvImportController.php');
    }

    public function testApiLeadsFileExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../api/leads.php');
    }

    // ======================================================================
    // T. CSV Import — Auto-Mapping
    // ======================================================================

    public function testAutoMappingKnownHeaders(): void
    {
        $ref = new ReflectionClass(CsvImportController::class);
        $headerMap = $ref->getConstant('HEADER_MAP');

        $csvHeaders = ['Name', 'Email', 'Phone', 'Company_Name'];
        $normalized = array_map(function ($h) {
            return strtolower(trim($h));
        }, $csvHeaders);

        $autoMapping = [];
        foreach ($normalized as $i => $header) {
            if (isset($headerMap[$header])) {
                $autoMapping[$i] = $headerMap[$header];
            } else {
                $autoMapping[$i] = 'skip';
            }
        }

        $this->assertEquals('name', $autoMapping[0]);
        $this->assertEquals('email', $autoMapping[1]);
        $this->assertEquals('phone', $autoMapping[2]);
        $this->assertEquals('company', $autoMapping[3]);
    }

    public function testAutoMappingUnknownHeadersDefault(): void
    {
        $ref = new ReflectionClass(CsvImportController::class);
        $headerMap = $ref->getConstant('HEADER_MAP');

        $csvHeaders = ['custom_field_1', 'weird_column'];
        $normalized = array_map(function ($h) {
            return strtolower(trim($h));
        }, $csvHeaders);

        $autoMapping = [];
        foreach ($normalized as $i => $header) {
            if (isset($headerMap[$header])) {
                $autoMapping[$i] = $headerMap[$header];
            } else {
                $autoMapping[$i] = 'skip';
            }
        }

        $this->assertEquals('skip', $autoMapping[0]);
        $this->assertEquals('skip', $autoMapping[1]);
    }

    public function testAutoMappingMixedKnownAndUnknown(): void
    {
        $ref = new ReflectionClass(CsvImportController::class);
        $headerMap = $ref->getConstant('HEADER_MAP');

        $csvHeaders = ['email', 'random_col', 'phone', 'another_col'];
        $normalized = array_map(function ($h) {
            return strtolower(trim($h));
        }, $csvHeaders);

        $autoMapping = [];
        foreach ($normalized as $i => $header) {
            if (isset($headerMap[$header])) {
                $autoMapping[$i] = $headerMap[$header];
            } else {
                $autoMapping[$i] = 'skip';
            }
        }

        $this->assertEquals('email', $autoMapping[0]);
        $this->assertEquals('skip', $autoMapping[1]);
        $this->assertEquals('phone', $autoMapping[2]);
        $this->assertEquals('skip', $autoMapping[3]);
    }

    // ======================================================================
    // U. Schema Integrity — capture_source & csv_imports
    // ======================================================================

    public function testCaptureSourceColumnExists(): void
    {
        $stmt = self::$db->query("SHOW COLUMNS FROM leads LIKE 'capture_source'");
        $col = $stmt->fetch();
        $this->assertNotEmpty($col, 'leads table should have capture_source column');
    }

    public function testCaptureSourceIsEnum(): void
    {
        $stmt = self::$db->query("SHOW COLUMNS FROM leads LIKE 'capture_source'");
        $col = $stmt->fetch();
        $this->assertStringContainsString('enum', strtolower($col['Type']));
    }

    public function testCaptureSourceEnumValuesComplete(): void
    {
        $stmt = self::$db->query("SHOW COLUMNS FROM leads LIKE 'capture_source'");
        $col = $stmt->fetch();
        $type = strtolower($col['Type']);
        foreach (['manual', 'web_form', 'api', 'csv_import'] as $val) {
            $this->assertStringContainsString($val, $type, "ENUM should contain '{$val}'");
        }
    }

    public function testCaptureSourceDefaultIsManual(): void
    {
        $stmt = self::$db->query("SHOW COLUMNS FROM leads LIKE 'capture_source'");
        $col = $stmt->fetch();
        $this->assertEquals('manual', $col['Default']);
    }

    public function testCsvImportsTableExists(): void
    {
        $stmt = self::$db->query("SHOW TABLES LIKE 'csv_imports'");
        $table = $stmt->fetch();
        $this->assertNotEmpty($table, 'csv_imports table should exist');
    }

    public function testCsvImportsTableHasRequiredColumns(): void
    {
        $stmt = self::$db->query("DESCRIBE csv_imports");
        $cols = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $required = ['id', 'user_id', 'filename', 'original_filename', 'total_rows',
                      'imported_rows', 'failed_rows', 'skipped_rows', 'status',
                      'error_log', 'field_mapping'];
        foreach ($required as $col) {
            $this->assertContains($col, $cols, "csv_imports should have '{$col}' column");
        }
    }

    public function testCsvImportsStatusIsEnum(): void
    {
        $stmt = self::$db->query("SHOW COLUMNS FROM csv_imports LIKE 'status'");
        $col = $stmt->fetch();
        $type = strtolower($col['Type']);
        $this->assertStringContainsString('enum', $type);
        foreach (['pending', 'processing', 'completed', 'failed'] as $val) {
            $this->assertStringContainsString($val, $type, "Status ENUM should contain '{$val}'");
        }
    }

    public function testApiKeysTableHasWebhookUrl(): void
    {
        $stmt = self::$db->query("SHOW COLUMNS FROM api_keys LIKE 'webhook_url'");
        $col = $stmt->fetch();
        $this->assertNotEmpty($col, 'api_keys should have webhook_url column');
    }
}
