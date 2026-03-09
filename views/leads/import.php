<?php
/**
 * CSV Import View
 *
 * Upload form for CSV file and history of past imports.
 * Variables: $imports, $csrfToken, $message, $messageType, $pageTitle, $currentPage.
 *
 * @package LeadManagement\Views\Leads
 */

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

ob_start();
?>

<!-- Flash Message -->
<?php if (!empty($message)): ?>
    <div class="alert alert-<?php echo $messageType === 'error' ? 'error' : 'success'; ?>">
        <?php echo $e($message); ?>
    </div>
<?php endif; ?>

<!-- Upload Form -->
<div class="section-card">
    <div class="section-header">
        <h3>Import Leads from CSV</h3>
        <a href="<?php echo url('/leads'); ?>" class="btn btn-sm btn-outline">&larr; Back to Leads</a>
    </div>

    <div style="margin-bottom: 20px;">
        <p>Upload a CSV file to bulk import leads. The file must contain at least <strong>name</strong> (or <strong>first_name</strong>) and <strong>email</strong> columns.</p>
        <p style="color: #6b7280; font-size: 0.875rem; margin-top: 8px;">
            Accepted format: .csv &bull; Max size: 5 MB &bull; Delimiters: comma, semicolon, or tab
        </p>
    </div>

    <form method="POST" action="<?php echo url('/leads/import/upload'); ?>" enctype="multipart/form-data" class="lead-form">
        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">

        <div class="form-group">
            <label for="csv_file">Select CSV File <span class="required">*</span></label>
            <input type="file" id="csv_file" name="csv_file" accept=".csv" required style="padding: 10px;">
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Upload &amp; Preview</button>
        </div>
    </form>
</div>

<!-- Import History -->
<?php if (!empty($imports)): ?>
<div class="section-card">
    <h3>Import History</h3>
    <div class="table-responsive">
        <table class="leads-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>File</th>
                    <th>By</th>
                    <th>Total</th>
                    <th>Imported</th>
                    <th>Failed</th>
                    <th>Skipped</th>
                    <th>Status</th>
                    <th>Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($imports as $imp): ?>
                <tr>
                    <td>#<?php echo (int) $imp['id']; ?></td>
                    <td><?php echo $e($imp['original_filename']); ?></td>
                    <td><?php echo $e($imp['username'] ?? 'N/A'); ?></td>
                    <td><?php echo (int) $imp['total_rows']; ?></td>
                    <td><span style="color: #16a34a; font-weight: 600;"><?php echo (int) $imp['imported_rows']; ?></span></td>
                    <td>
                        <?php if ((int) $imp['failed_rows'] > 0): ?>
                            <span style="color: #dc2626; font-weight: 600;"><?php echo (int) $imp['failed_rows']; ?></span>
                        <?php else: ?>
                            0
                        <?php endif; ?>
                    </td>
                    <td><?php echo (int) $imp['skipped_rows']; ?></td>
                    <td>
                        <?php
                        $statusColors = ['pending' => '#f59e0b', 'processing' => '#3b82f6', 'completed' => '#16a34a', 'failed' => '#dc2626'];
                        $sc = $statusColors[$imp['status']] ?? '#6b7280';
                        ?>
                        <span style="color: <?php echo $sc; ?>; font-weight: 600;"><?php echo $e(ucfirst($imp['status'])); ?></span>
                    </td>
                    <td><?php echo $e(date('M d, Y H:i', strtotime($imp['created_at']))); ?></td>
                    <td>
                        <?php if ($imp['status'] === 'pending'): ?>
                            <a href="<?php echo url('/leads/import/preview/' . (int) $imp['id']); ?>" class="btn btn-xs btn-primary">Map &amp; Import</a>
                        <?php elseif ($imp['status'] === 'completed'): ?>
                            <a href="<?php echo url('/leads/import/preview/' . (int) $imp['id']); ?>" class="btn btn-xs btn-outline">View</a>
                            <?php if ((int) $imp['failed_rows'] > 0 || (int) $imp['skipped_rows'] > 0): ?>
                                <a href="<?php echo url('/leads/import/errors/' . (int) $imp['id']); ?>" class="btn btn-xs btn-danger">Errors</a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
