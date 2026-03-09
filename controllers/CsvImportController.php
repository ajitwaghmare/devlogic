<?php

/**
 * CSV Import Controller
 *
 * Handles CSV file upload, column mapping, import processing,
 * and error report downloads for bulk lead import.
 *
 * RBAC: Only admin and sales_manager can access.
 *
 * @package LeadManagement\Controllers
 */

require_once __DIR__ . '/../models/Lead.php';
require_once __DIR__ . '/../models/LeadAssignment.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../helpers/AccessControl.php';
require_once __DIR__ . '/../helpers/AuditLog.php';

class CsvImportController
{
    /** @var Lead Lead model instance */
    private $leadModel;

    /** @var PDO Database connection */
    private $db;

    /** @var string Path to CSV storage directory */
    private $storagePath;

    /** @var int Max file size in bytes (5 MB) */
    private const MAX_FILE_SIZE = 5242880;

    /** @var array Allowed MIME types */
    private const ALLOWED_MIMES = ['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/octet-stream'];

    /** @var array Column mapping: csv header => lead field */
    private const HEADER_MAP = [
        'name'           => 'name',
        'full_name'      => 'name',
        'full name'      => 'name',
        'first_name'     => 'first_name',
        'first name'     => 'first_name',
        'fname'          => 'first_name',
        'last_name'      => 'last_name',
        'last name'      => 'last_name',
        'lname'          => 'last_name',
        'email'          => 'email',
        'email_address'  => 'email',
        'e-mail'         => 'email',
        'phone'          => 'phone',
        'telephone'      => 'phone',
        'tel'            => 'phone',
        'mobile'         => 'phone',
        'company'        => 'company',
        'company_name'   => 'company',
        'organization'   => 'company',
        'source'         => 'source',
        'lead_source'    => 'source',
        'status'         => 'status',
        'lead_status'    => 'status',
        'priority'       => 'priority',
        'notes'          => 'notes',
        'comments'       => 'notes',
        'message'        => 'notes',
        'job_title'      => 'job_title',
        'title'          => 'job_title',
        'website'        => 'website',
        'url'            => 'website',
        'score'          => 'score',
        'estimated_value' => 'estimated_value',
        'value'          => 'estimated_value',
    ];

    /**
     * Constructor.
     *
     * @param PDO $db
     */
    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->leadModel = new Lead($db);
        $this->storagePath = __DIR__ . '/../storage/csv_imports';

        // Create storage directory if missing
        if (!is_dir($this->storagePath)) {
            mkdir($this->storagePath, 0755, true);
        }
    }

    /**
     * Display the import form and past import history.
     *
     * @return void
     */
    public function index(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.import');

        $userId = AuthController::getUserId();
        $imports = $this->getImportHistory($userId);

        $csrfToken = AuthController::generateCsrfToken();

        $message = $_SESSION['flash_message'] ?? '';
        $messageType = $_SESSION['flash_type'] ?? 'success';
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);

        $pageTitle = 'Import Leads';
        $currentPage = 'leads';

        require __DIR__ . '/../views/leads/import.php';
    }

    /**
     * Handle CSV file upload, validate, and store.
     *
     * @return void
     */
    public function upload(): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.import');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->flash('Invalid request.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        // Validate file
        if (empty($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            $this->flash('Please select a valid CSV file.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        $file = $_FILES['csv_file'];

        // Check extension
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            $this->flash('Only .csv files are allowed.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        // Check size
        if ($file['size'] > self::MAX_FILE_SIZE) {
            $this->flash('File too large. Maximum size is 5 MB.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        // Check MIME type
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!in_array($mime, self::ALLOWED_MIMES, true)) {
            $this->flash('Invalid file type. Only CSV files are accepted.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        // Count rows and validate structure
        $handle = fopen($file['tmp_name'], 'r');
        if (!$handle) {
            $this->flash('Could not read the uploaded file.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        // Detect delimiter
        $delimiter = $this->detectDelimiter($file['tmp_name']);

        $headers = fgetcsv($handle, 0, $delimiter);
        if (!$headers || count($headers) < 2) {
            fclose($handle);
            $this->flash('CSV file must have at least 2 columns with headers.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        // Validate minimum required headers
        $normalizedHeaders = array_map(function ($h) {
            return strtolower(trim($h));
        }, $headers);

        $hasNameField = !empty(array_intersect($normalizedHeaders, ['name', 'full_name', 'full name', 'first_name', 'first name', 'fname']));
        $hasEmailField = !empty(array_intersect($normalizedHeaders, ['email', 'email_address', 'e-mail']));

        if (!$hasNameField || !$hasEmailField) {
            fclose($handle);
            $this->flash('CSV must contain at least "name" (or "first_name") and "email" columns.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        // Count rows
        $totalRows = 0;
        while (fgetcsv($handle, 0, $delimiter) !== false) {
            $totalRows++;
        }
        fclose($handle);

        if ($totalRows === 0) {
            $this->flash('CSV file contains no data rows.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        // Store the file
        $userId = AuthController::getUserId();
        $storedFilename = 'import_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.csv';
        $destPath = $this->storagePath . '/' . $storedFilename;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            $this->flash('Failed to save uploaded file.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        // Auto-detect column mapping
        $autoMapping = [];
        foreach ($normalizedHeaders as $index => $header) {
            if (isset(self::HEADER_MAP[$header])) {
                $autoMapping[$index] = self::HEADER_MAP[$header];
            } else {
                $autoMapping[$index] = 'skip';
            }
        }

        // Create import record
        $stmt = $this->db->prepare(
            "INSERT INTO csv_imports (user_id, filename, original_filename, total_rows, status, field_mapping)
             VALUES (:user_id, :filename, :original_filename, :total_rows, 'pending', :field_mapping)"
        );
        $stmt->execute([
            ':user_id'           => $userId,
            ':filename'          => $storedFilename,
            ':original_filename' => $file['name'],
            ':total_rows'        => $totalRows,
            ':field_mapping'     => json_encode($autoMapping),
        ]);

        $importId = (int) $this->db->lastInsertId();

        header('Location: ' . url('/leads/import/preview/' . $importId));
        exit;
    }

    /**
     * Display the column mapping preview page.
     *
     * @param int $id Import ID
     * @return void
     */
    public function preview(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.import');

        $import = $this->getImportById($id);
        if (!$import) {
            $this->flash('Import not found.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        $filePath = $this->storagePath . '/' . $import['filename'];
        $delimiter = $this->detectDelimiter($filePath);

        // Read headers and first 10 rows
        $handle = fopen($filePath, 'r');
        $headers = fgetcsv($handle, 0, $delimiter);
        $previewRows = [];
        $count = 0;
        while (($row = fgetcsv($handle, 0, $delimiter)) !== false && $count < 10) {
            $previewRows[] = $row;
            $count++;
        }
        fclose($handle);

        $fieldMapping = json_decode($import['field_mapping'], true) ?: [];
        $csrfToken = AuthController::generateCsrfToken();

        // Available lead fields for mapping
        $leadFields = [
            'skip'            => '-- Skip this column --',
            'name'            => 'Name (Full)',
            'first_name'      => 'First Name',
            'last_name'       => 'Last Name',
            'email'           => 'Email',
            'phone'           => 'Phone',
            'company'         => 'Company',
            'source'          => 'Source',
            'status'          => 'Status',
            'priority'        => 'Priority',
            'notes'           => 'Notes',
            'job_title'       => 'Job Title',
            'website'         => 'Website',
            'score'           => 'Score',
            'estimated_value' => 'Estimated Value',
        ];

        $message = $_SESSION['flash_message'] ?? '';
        $messageType = $_SESSION['flash_type'] ?? 'success';
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);

        $pageTitle = 'Import Preview';
        $currentPage = 'leads';

        require __DIR__ . '/../views/leads/import-preview.php';
    }

    /**
     * Execute the CSV import with configured column mapping.
     *
     * @param int $id Import ID
     * @return void
     */
    public function process(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.import');

        if (!AuthController::validateCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->flash('Invalid request.', 'error');
            header('Location: ' . url('/leads/import/preview/' . $id));
            exit;
        }

        $import = $this->getImportById($id);
        if (!$import || $import['status'] !== 'pending') {
            $this->flash('Import not found or already processed.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        // Save updated mapping from POST
        $mapping = $_POST['mapping'] ?? [];
        $this->updateImportMapping($id, $mapping);

        // Mark as processing
        $this->updateImportStatus($id, 'processing');

        $filePath = $this->storagePath . '/' . $import['filename'];
        $delimiter = $this->detectDelimiter($filePath);
        $userId = AuthController::getUserId();

        $handle = fopen($filePath, 'r');
        $headers = fgetcsv($handle, 0, $delimiter); // Skip header row

        $imported = 0;
        $failed = 0;
        $skipped = 0;
        $errorLog = [];
        $rowNumber = 1; // 1-based (after header)

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rowNumber++;

            // Apply column mapping
            $leadData = $this->applyMapping($row, $mapping);

            // Validate required fields
            $rowErrors = $this->validateRow($leadData, $rowNumber);

            if (!empty($rowErrors)) {
                $failed++;
                $errorLog[] = [
                    'row'    => $rowNumber,
                    'data'   => implode(', ', $row),
                    'errors' => $rowErrors,
                ];
                continue;
            }

            // Duplicate check by email
            $existingLead = $this->leadModel->findByEmail($leadData['email']);
            if ($existingLead) {
                $skipped++;
                $errorLog[] = [
                    'row'    => $rowNumber,
                    'data'   => implode(', ', $row),
                    'errors' => ['Duplicate email: existing lead #' . $existingLead['id']],
                ];
                continue;
            }

            // Resolve source
            if (!empty($leadData['source'])) {
                $sourceId = $this->leadModel->getSourceIdByName($leadData['source']);
                if ($sourceId === null) {
                    // Try "Other" as fallback
                    $leadData['source'] = 'Other';
                }
            }

            // Resolve status (default to "New")
            if (empty($leadData['status'])) {
                $leadData['status'] = 'New';
            }

            // Set defaults
            $leadData['priority'] = $leadData['priority'] ?? 'Medium';
            $leadData['created_by'] = $userId;
            $leadData['capture_source'] = 'csv_import';

            // Create lead
            $leadId = $this->leadModel->create($leadData);

            if ($leadId) {
                $imported++;
                $this->leadModel->logActivity(
                    $leadId,
                    $userId,
                    'lead_imported',
                    'CSV Import',
                    "Imported from CSV file: {$import['original_filename']} (row {$rowNumber})",
                    ['import_id' => $id, 'row' => $rowNumber]
                );

                // Auto-assign imported lead if not assigned
                if (empty($leadData['assigned_to'])) {
                    $assignmentModel = new LeadAssignment($this->db);
                    $createdLead = $this->leadModel->findById($leadId);
                    if ($createdLead) {
                        $assignmentModel->autoAssign($leadId, $createdLead);
                    }
                }
            } else {
                $failed++;
                $errorLog[] = [
                    'row'    => $rowNumber,
                    'data'   => implode(', ', $row),
                    'errors' => ['Database error creating lead.'],
                ];
            }
        }

        fclose($handle);

        // Update import record
        $stmt = $this->db->prepare(
            "UPDATE csv_imports SET
                imported_rows = :imported,
                failed_rows = :failed,
                skipped_rows = :skipped,
                status = 'completed',
                error_log = :error_log,
                completed_at = CURRENT_TIMESTAMP
             WHERE id = :id"
        );
        $stmt->execute([
            ':imported'  => $imported,
            ':failed'    => $failed,
            ':skipped'   => $skipped,
            ':error_log' => !empty($errorLog) ? json_encode($errorLog) : null,
            ':id'        => $id,
        ]);

        // Audit log
        AuditLog::log('csv_import_completed', $userId, 'csv_imports', $id, null, [
            'total'    => $import['total_rows'],
            'imported' => $imported,
            'failed'   => $failed,
            'skipped'  => $skipped,
            'file'     => $import['original_filename'],
        ]);

        $this->flash("Import complete: $imported imported, $failed failed, $skipped skipped.");
        header('Location: ' . url('/leads/import/preview/' . $id));
        exit;
    }

    /**
     * Download the error report CSV for a completed import.
     *
     * @param int $id Import ID
     * @return void
     */
    public function downloadErrors(int $id): void
    {
        AuthController::requireAuth();
        AccessControl::requirePermission('leads.import');

        $import = $this->getImportById($id);
        if (!$import || empty($import['error_log'])) {
            $this->flash('No error report available.', 'error');
            header('Location: ' . url('/leads/import'));
            exit;
        }

        $errors = json_decode($import['error_log'], true);
        if (empty($errors)) {
            $this->flash('No errors in this import.', 'error');
            header('Location: ' . url('/leads/import/preview/' . $id));
            exit;
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="import_errors_' . $id . '.csv"');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['Row Number', 'Data', 'Error(s)']);

        foreach ($errors as $err) {
            fputcsv($output, [
                $err['row'],
                $err['data'],
                implode('; ', $err['errors']),
            ]);
        }

        fclose($output);
        exit;
    }

    // ------------------------------------------------------------------
    // Private Helpers
    // ------------------------------------------------------------------

    /**
     * Detect CSV delimiter by sampling first few lines.
     *
     * @param string $filePath
     * @return string Delimiter character
     */
    private function detectDelimiter(string $filePath): string
    {
        $handle = fopen($filePath, 'r');
        $sample = '';
        for ($i = 0; $i < 5; $i++) {
            $line = fgets($handle);
            if ($line === false) break;
            $sample .= $line;
        }
        fclose($handle);

        $delimiters = [',' => 0, ';' => 0, "\t" => 0];
        foreach ($delimiters as $d => &$count) {
            $count = substr_count($sample, $d);
        }
        arsort($delimiters);
        return key($delimiters);
    }

    /**
     * Apply column mapping to a CSV row.
     *
     * @param array $row    CSV row data
     * @param array $mapping Column index => field name
     * @return array Lead data
     */
    private function applyMapping(array $row, array $mapping): array
    {
        $data = [];
        foreach ($mapping as $colIndex => $field) {
            if ($field === 'skip' || !isset($row[$colIndex])) {
                continue;
            }
            $value = trim($row[$colIndex]);
            if ($value !== '') {
                $data[$field] = $value;
            }
        }

        // If 'name' is set but first_name/last_name are not, split it
        if (!empty($data['name']) && empty($data['first_name'])) {
            $parts = explode(' ', $data['name'], 2);
            $data['first_name'] = $parts[0];
            $data['last_name'] = $parts[1] ?? '';
        }

        return $data;
    }

    /**
     * Validate a mapped row for required fields.
     *
     * @param array $data      Mapped lead data
     * @param int   $rowNumber For error messages
     * @return array Array of error messages
     */
    private function validateRow(array $data, int $rowNumber): array
    {
        $errors = [];

        $name = $data['first_name'] ?? ($data['name'] ?? '');
        if (empty($name) || strlen($name) < 2) {
            $errors[] = "Row $rowNumber: Name is required (min 2 chars).";
        }

        if (empty($data['email']) || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Row $rowNumber: A valid email is required.";
        }

        if (!empty($data['priority']) && !in_array($data['priority'], Lead::PRIORITIES, true)) {
            $errors[] = "Row $rowNumber: Invalid priority '{$data['priority']}'.";
        }

        return $errors;
    }

    /**
     * Get import record by ID for the current user (admin sees all).
     *
     * @param int $id
     * @return array|false
     */
    private function getImportById(int $id)
    {
        $sql = "SELECT * FROM csv_imports WHERE id = :id";
        $params = [':id' => $id];

        // Non-admin users only see their own imports
        if (!AccessControl::hasRole('admin')) {
            $sql .= " AND user_id = :user_id";
            $params[':user_id'] = AuthController::getUserId();
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch();
    }

    /**
     * Get import history for a user (admin sees all).
     *
     * @param int $userId
     * @return array
     */
    private function getImportHistory(int $userId): array
    {
        if (AccessControl::hasRole('admin')) {
            $stmt = $this->db->query(
                "SELECT ci.*, u.username FROM csv_imports ci
                 LEFT JOIN users u ON ci.user_id = u.id
                 ORDER BY ci.created_at DESC LIMIT 50"
            );
        } else {
            $stmt = $this->db->prepare(
                "SELECT ci.*, u.username FROM csv_imports ci
                 LEFT JOIN users u ON ci.user_id = u.id
                 WHERE ci.user_id = :user_id
                 ORDER BY ci.created_at DESC LIMIT 50"
            );
            $stmt->execute([':user_id' => $userId]);
        }
        return $stmt->fetchAll();
    }

    /**
     * Update the field mapping for an import.
     *
     * @param int   $id
     * @param array $mapping
     * @return void
     */
    private function updateImportMapping(int $id, array $mapping): void
    {
        $stmt = $this->db->prepare("UPDATE csv_imports SET field_mapping = :mapping WHERE id = :id");
        $stmt->execute([':mapping' => json_encode($mapping), ':id' => $id]);
    }

    /**
     * Update import status.
     *
     * @param int    $id
     * @param string $status
     * @return void
     */
    private function updateImportStatus(int $id, string $status): void
    {
        $stmt = $this->db->prepare("UPDATE csv_imports SET status = :status WHERE id = :id");
        $stmt->execute([':status' => $status, ':id' => $id]);
    }

    /**
     * Set a flash message.
     *
     * @param string $message
     * @param string $type
     * @return void
     */
    private function flash(string $message, string $type = 'success'): void
    {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
    }
}
