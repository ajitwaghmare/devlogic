<?php
/**
 * CSV Import Preview / Column Mapping View
 *
 * Shows the first 10 rows of the uploaded CSV with column mapping dropdowns.
 * After import is complete, displays the results summary.
 *
 * Variables: $import, $headers, $previewRows, $fieldMapping, $leadFields,
 *            $csrfToken, $message, $messageType, $pageTitle, $currentPage.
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

<!-- Import Summary (for completed imports) -->
<?php if ($import['status'] === 'completed'): ?>
<div class="section-card">
    <div class="section-header">
        <h3>Import Results: <?php echo $e($import['original_filename']); ?></h3>
        <a href="<?php echo url('/leads/import'); ?>" class="btn btn-sm btn-outline">&larr; Back to Imports</a>
    </div>

    <div class="dashboard-cards" style="margin-bottom: 20px;">
        <div class="card card-primary">
            <div class="card-body">
                <h3><?php echo (int) $import['total_rows']; ?></h3>
                <p>Total Rows</p>
            </div>
        </div>
        <div class="card card-success">
            <div class="card-body">
                <h3><?php echo (int) $import['imported_rows']; ?></h3>
                <p>Imported</p>
            </div>
        </div>
        <div class="card card-danger">
            <div class="card-body">
                <h3><?php echo (int) $import['failed_rows']; ?></h3>
                <p>Failed</p>
            </div>
        </div>
        <div class="card card-info">
            <div class="card-body">
                <h3><?php echo (int) $import['skipped_rows']; ?></h3>
                <p>Skipped (Duplicates)</p>
            </div>
        </div>
    </div>

    <?php if (((int) $import['failed_rows'] > 0) || ((int) $import['skipped_rows'] > 0)): ?>
        <div style="margin-bottom: 16px;">
            <a href="<?php echo url('/leads/import/errors/' . (int) $import['id']); ?>" class="btn btn-danger">Download Error Report</a>
            <a href="<?php echo url('/leads'); ?>" class="btn btn-outline" style="margin-left: 8px;">View All Leads</a>
        </div>
    <?php else: ?>
        <div style="margin-bottom: 16px;">
            <a href="<?php echo url('/leads'); ?>" class="btn btn-primary">View All Leads</a>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Column Mapping (for pending imports) -->
<?php if ($import['status'] === 'pending'): ?>
<div class="section-card">
    <div class="section-header">
        <h3>Map Columns: <?php echo $e($import['original_filename']); ?></h3>
        <a href="<?php echo url('/leads/import'); ?>" class="btn btn-sm btn-outline">&larr; Back</a>
    </div>

    <p style="margin-bottom: 8px;">
        <strong><?php echo (int) $import['total_rows']; ?></strong> data rows found.
        Map each CSV column to the corresponding lead field, then click "Start Import".
    </p>

    <form method="POST" action="<?php echo url('/leads/import/process/' . (int) $import['id']); ?>" id="import-form">
        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">

        <!-- Column Mapping Dropdowns -->
        <div class="table-responsive">
            <table class="leads-table">
                <thead>
                    <tr>
                        <?php foreach ($headers as $idx => $header): ?>
                            <th style="min-width: 150px;">
                                <div style="margin-bottom: 4px; font-size: 0.8rem; color: #6b7280;"><?php echo $e($header); ?></div>
                                <select name="mapping[<?php echo (int) $idx; ?>]" class="mapping-select" style="width: 100%; padding: 6px; font-size: 0.85rem;">
                                    <?php foreach ($leadFields as $fieldKey => $fieldLabel): ?>
                                        <option value="<?php echo $e($fieldKey); ?>" <?php echo (isset($fieldMapping[$idx]) && $fieldMapping[$idx] === $fieldKey) ? 'selected' : ''; ?>>
                                            <?php echo $e($fieldLabel); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($previewRows as $row): ?>
                    <tr>
                        <?php foreach ($headers as $idx => $header): ?>
                            <td><?php echo $e($row[$idx] ?? ''); ?></td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                    <?php if ((int) $import['total_rows'] > 10): ?>
                    <tr>
                        <td colspan="<?php echo count($headers); ?>" class="text-center text-muted">
                            ... and <?php echo (int) $import['total_rows'] - 10; ?> more rows
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="form-actions" style="margin-top: 16px;">
            <button type="submit" class="btn btn-primary" onclick="return confirm('Start importing <?php echo (int) $import['total_rows']; ?> rows?');">
                Start Import
            </button>
            <a href="<?php echo url('/leads/import'); ?>" class="btn btn-outline">Cancel</a>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- Data Preview (for completed imports, show sample of what was processed) -->
<?php if ($import['status'] === 'completed' && !empty($previewRows)): ?>
<div class="section-card">
    <h3>Data Preview (First 10 Rows)</h3>
    <div class="table-responsive">
        <table class="leads-table">
            <thead>
                <tr>
                    <?php foreach ($headers as $header): ?>
                        <th><?php echo $e($header); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($previewRows as $row): ?>
                <tr>
                    <?php foreach ($headers as $idx => $header): ?>
                        <td><?php echo $e($row[$idx] ?? ''); ?></td>
                    <?php endforeach; ?>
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
