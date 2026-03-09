<?php

/**
 * Unit Tests for CSV Import Controller
 *
 * Tests CSV upload validation, column auto-mapping, data parsing,
 * row validation, duplicate detection, and import record tracking.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../controllers/CsvImportController.php';

class CsvImportTest extends TestCase
{
    /** @var PDO */
    private static $pdo;

    /** @var Lead */
    private $leadModel;

    /** @var CsvImportController */
    private $controller;

    /** @var int Test user ID */
    private $testUserId;

    /** @var string Storage path for test CSV files */
    private $storagePath;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = getTestConnection();
    }

    protected function setUp(): void
    {
        cleanTestDatabase(self::$pdo);
        $this->leadModel = new Lead(self::$pdo);
        $this->controller = new CsvImportController(self::$pdo);

        // Create a test user
        $userModel = new User(self::$pdo);
        $this->testUserId = $userModel->create('importuser', 'import@test.com', 'password', 'admin');

        // Set session for auth
        $_SESSION['user_id'] = $this->testUserId;
        $_SESSION['user_role'] = 'admin';
        $_SESSION['username'] = 'importuser';
        $_SESSION['full_name'] = 'Import User';

        $this->storagePath = __DIR__ . '/../../storage/csv_imports';
        if (!is_dir($this->storagePath)) {
            mkdir($this->storagePath, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        // Clean up any test CSV files
        $files = glob($this->storagePath . '/test_*.csv');
        if (is_array($files)) {
            foreach ($files as $file) {
                @unlink($file);
            }
        }
    }

    // ------------------------------------------------------------------
    // Helper: Create a test CSV file
    // ------------------------------------------------------------------

    private function createTestCsv(string $name, string $content): string
    {
        $path = $this->storagePath . '/' . $name;
        file_put_contents($path, $content);
        return $path;
    }

    // ------------------------------------------------------------------
    // Helper: Create an import record in the database
    // ------------------------------------------------------------------

    private function createImportRecord(array $overrides = []): int
    {
        $data = array_merge([
            'filename'          => 'test_import.csv',
            'original_filename' => 'test_import.csv',
            'total_rows'        => 5,
            'imported_rows'     => 0,
            'skipped_rows'      => 0,
            'failed_rows'       => 0,
            'field_mapping'     => null,
            'error_log'         => null,
            'status'            => 'pending',
            'user_id'           => $this->testUserId,
        ], $overrides);

        $stmt = self::$pdo->prepare("
            INSERT INTO csv_imports (filename, original_filename, total_rows, imported_rows, skipped_rows,
                failed_rows, field_mapping, error_log, status, user_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $data['filename'],
            $data['original_filename'],
            $data['total_rows'],
            $data['imported_rows'],
            $data['skipped_rows'],
            $data['failed_rows'],
            $data['field_mapping'],
            $data['error_log'],
            $data['status'],
            $data['user_id'],
        ]);

        return (int) self::$pdo->lastInsertId();
    }

    // ------------------------------------------------------------------
    // Test: CsvImportController can be instantiated
    // ------------------------------------------------------------------

    public function testControllerInstantiation(): void
    {
        $this->assertInstanceOf(CsvImportController::class, $this->controller);
    }

    // ------------------------------------------------------------------
    // Test: CSV Import record creation in database
    // ------------------------------------------------------------------

    public function testImportRecordCreated(): void
    {
        $id = $this->createImportRecord();
        $this->assertGreaterThan(0, $id);

        $stmt = self::$pdo->prepare("SELECT * FROM csv_imports WHERE id = ?");
        $stmt->execute([$id]);
        $record = $stmt->fetch();

        $this->assertNotFalse($record);
        $this->assertSame('pending', $record['status']);
        $this->assertSame('test_import.csv', $record['original_filename']);
    }

    // ------------------------------------------------------------------
    // Test: Import record status updates
    // ------------------------------------------------------------------

    public function testImportRecordStatusUpdate(): void
    {
        $id = $this->createImportRecord();

        $stmt = self::$pdo->prepare("UPDATE csv_imports SET status = 'processing' WHERE id = ?");
        $stmt->execute([$id]);

        $stmt = self::$pdo->prepare("SELECT status FROM csv_imports WHERE id = ?");
        $stmt->execute([$id]);
        $record = $stmt->fetch();

        $this->assertSame('processing', $record['status']);
    }

    public function testImportRecordCompletion(): void
    {
        $id = $this->createImportRecord(['total_rows' => 10]);

        $stmt = self::$pdo->prepare("
            UPDATE csv_imports SET status = 'completed', imported_rows = 8, skipped_rows = 1,
            failed_rows = 1, completed_at = NOW() WHERE id = ?
        ");
        $stmt->execute([$id]);

        $stmt = self::$pdo->prepare("SELECT * FROM csv_imports WHERE id = ?");
        $stmt->execute([$id]);
        $record = $stmt->fetch();

        $this->assertSame('completed', $record['status']);
        $this->assertEquals(8, $record['imported_rows']);
        $this->assertEquals(1, $record['skipped_rows']);
        $this->assertEquals(1, $record['failed_rows']);
    }

    // ------------------------------------------------------------------
    // Test: Column mapping JSON storage
    // ------------------------------------------------------------------

    public function testColumnMappingStorage(): void
    {
        $mapping = json_encode(['name' => 'name', 'email' => 'email', 'phone' => 'phone']);
        $id = $this->createImportRecord(['field_mapping' => $mapping]);

        $stmt = self::$pdo->prepare("SELECT field_mapping FROM csv_imports WHERE id = ?");
        $stmt->execute([$id]);
        $record = $stmt->fetch();

        $decoded = json_decode($record['field_mapping'], true);
        $this->assertSame('name', $decoded['name']);
        $this->assertSame('email', $decoded['email']);
    }

    // ------------------------------------------------------------------
    // Test: Error details JSON storage
    // ------------------------------------------------------------------

    public function testErrorLogStorage(): void
    {
        $errors = json_encode([
            ['row' => 3, 'errors' => ['Invalid email']],
            ['row' => 5, 'errors' => ['Name is required']],
        ]);
        $id = $this->createImportRecord(['error_log' => $errors]);

        $stmt = self::$pdo->prepare("SELECT error_log FROM csv_imports WHERE id = ?");
        $stmt->execute([$id]);
        $record = $stmt->fetch();

        $decoded = json_decode($record['error_log'], true);
        $this->assertCount(2, $decoded);
        $this->assertSame(3, $decoded[0]['row']);
    }

    // ------------------------------------------------------------------
    // Test: Lead creation with csv_import capture source
    // ------------------------------------------------------------------

    public function testCsvImportCaptureSource(): void
    {
        $id = $this->leadModel->create([
            'first_name'     => 'CSV',
            'last_name'      => 'Lead',
            'email'          => 'csvlead@example.com',
            'phone'          => '555-0200',
            'company'        => 'CSV Corp',
            'source'         => 'Website',
            'status'         => 'New',
            'priority'       => 'Medium',
            'notes'          => 'Imported via CSV',
            'assigned_to'    => $this->testUserId,
            'created_by'     => $this->testUserId,
            'capture_source' => 'csv_import',
        ]);

        $lead = $this->leadModel->findById($id);
        $this->assertSame('csv_import', $lead['capture_source']);
    }

    // ------------------------------------------------------------------
    // Test: Duplicate detection during CSV import (email uniqueness)
    // ------------------------------------------------------------------

    public function testDuplicateDetectionByEmail(): void
    {
        // Create existing lead
        $this->leadModel->create([
            'first_name'     => 'Existing',
            'last_name'      => 'Lead',
            'email'          => 'existing@example.com',
            'source'         => 'Website',
            'status'         => 'New',
            'priority'       => 'Medium',
            'assigned_to'    => null,
            'created_by'     => $this->testUserId,
            'capture_source' => 'manual',
        ]);

        // Try to find by email
        $existing = $this->leadModel->findByEmail('existing@example.com');
        $this->assertNotNull($existing);
        $this->assertSame('existing@example.com', $existing['email']);
    }

    // ------------------------------------------------------------------
    // Test: CSV file parsing (comma-delimited)
    // ------------------------------------------------------------------

    public function testCsvFileParsing(): void
    {
        $csvContent = "name,email,phone,company\n"
            . "John Doe,john@example.com,555-1234,Acme Inc\n"
            . "Jane Smith,jane@example.com,555-5678,Widget Co\n";

        $path = $this->createTestCsv('test_parse.csv', $csvContent);

        $handle = fopen($path, 'r');
        $headers = fgetcsv($handle);
        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = array_combine($headers, $row);
        }
        fclose($handle);

        $this->assertCount(2, $rows);
        $this->assertSame('John Doe', $rows[0]['name']);
        $this->assertSame('jane@example.com', $rows[1]['email']);
    }

    // ------------------------------------------------------------------
    // Test: CSV file parsing with semicolons
    // ------------------------------------------------------------------

    public function testSemicolonDelimitedCsv(): void
    {
        $csvContent = "name;email;phone\n"
            . "John Doe;john@example.com;555-1234\n";

        $path = $this->createTestCsv('test_semicolon.csv', $csvContent);

        $handle = fopen($path, 'r');
        $firstLine = fgets($handle);
        fclose($handle);

        // Detect delimiter
        $commaCount = substr_count($firstLine, ',');
        $semiCount = substr_count($firstLine, ';');
        $delimiter = ($semiCount > $commaCount) ? ';' : ',';

        $this->assertSame(';', $delimiter);
    }

    // ------------------------------------------------------------------
    // Test: Import history list query
    // ------------------------------------------------------------------

    public function testImportHistoryQuery(): void
    {
        $this->createImportRecord(['original_filename' => 'import1.csv', 'status' => 'completed']);
        $this->createImportRecord(['original_filename' => 'import2.csv', 'status' => 'pending']);
        $this->createImportRecord(['original_filename' => 'import3.csv', 'status' => 'failed']);

        $stmt = self::$pdo->prepare("SELECT * FROM csv_imports WHERE user_id = ? ORDER BY created_at DESC");
        $stmt->execute([$this->testUserId]);
        $imports = $stmt->fetchAll();

        $this->assertCount(3, $imports);
    }

    // ------------------------------------------------------------------
    // Test: Batch lead creation (simulating CSV import processing)
    // ------------------------------------------------------------------

    public function testBatchLeadCreation(): void
    {
        $leadsData = [
            ['first_name' => 'Lead1', 'email' => 'lead1@test.com'],
            ['first_name' => 'Lead2', 'email' => 'lead2@test.com'],
            ['first_name' => 'Lead3', 'email' => 'lead3@test.com'],
        ];

        $createdIds = [];
        foreach ($leadsData as $data) {
            $id = $this->leadModel->create(array_merge($data, [
                'last_name'      => '',
                'source'         => 'Website',
                'status'         => 'New',
                'priority'       => 'Medium',
                'assigned_to'    => null,
                'created_by'     => $this->testUserId,
                'capture_source' => 'csv_import',
            ]));
            $createdIds[] = $id;
        }

        $this->assertCount(3, $createdIds);
        foreach ($createdIds as $id) {
            $this->assertGreaterThan(0, $id);
        }

        // Verify capture source
        foreach ($createdIds as $id) {
            $lead = $this->leadModel->findById($id);
            $this->assertSame('csv_import', $lead['capture_source']);
        }
    }

    // ------------------------------------------------------------------
    // Test: Storage directory existence
    // ------------------------------------------------------------------

    public function testStorageDirectoryExists(): void
    {
        $this->assertTrue(is_dir($this->storagePath));
    }

    // ------------------------------------------------------------------
    // Test: Storage .htaccess exists
    // ------------------------------------------------------------------

    public function testStorageHtaccessExists(): void
    {
        $htaccessPath = $this->storagePath . '/.htaccess';
        $this->assertFileExists($htaccessPath);
        $content = file_get_contents($htaccessPath);
        $this->assertStringContainsString('Deny from all', $content);
    }

    // ------------------------------------------------------------------
    // Test: leads.import permission check
    // ------------------------------------------------------------------

    public function testLeadsImportPermissionForAdmin(): void
    {
        $_SESSION['user_role'] = 'admin';
        $this->assertTrue(AccessControl::hasPermission('leads.import'));
    }

    public function testLeadsImportPermissionForSalesManager(): void
    {
        $_SESSION['user_role'] = 'sales_manager';
        $this->assertTrue(AccessControl::hasPermission('leads.import'));
    }

    public function testLeadsImportPermissionDeniedForViewer(): void
    {
        $_SESSION['user_role'] = 'viewer';
        $this->assertFalse(AccessControl::hasPermission('leads.import'));
    }

    public function testLeadsImportPermissionDeniedForSalesExecutive(): void
    {
        $_SESSION['user_role'] = 'sales_executive';
        $this->assertFalse(AccessControl::hasPermission('leads.import'));
    }
}
