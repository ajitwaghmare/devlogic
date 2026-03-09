<?php
/**
 * Territory Create/Edit Form View
 *
 * Form for creating or editing a territory with name, type, match field,
 * patterns, and agent management (on edit).
 *
 * @package LeadManagement\Views\Assignments\Territories
 */

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

require_once __DIR__ . '/../../../helpers/AccessControl.php';
require_once __DIR__ . '/../../../helpers/Flash.php';

$flash = Flash::get();
$isEdit = !empty($territory['id']);
$formAction = $isEdit
    ? url('/assignments/territories/update/' . (int) $territory['id'])
    : url('/assignments/territories/store');

// Parse match_patterns for display
$patterns = [];
$matchType = 'contains';
if (!empty($territory['match_patterns'])) {
    $mp = is_array($territory['match_patterns']) ? $territory['match_patterns'] : json_decode($territory['match_patterns'], true);
    $patterns = $mp['patterns'] ?? [];
    $matchType = $mp['match_type'] ?? 'contains';
}
$patternsText = implode("\n", $patterns);

ob_start();
?>

<!-- Flash Message -->
<?php if ($flash): ?>
    <div class="alert alert-<?php echo ($flash['type'] ?? 'success') === 'error' ? 'error' : 'success'; ?>">
        <?php echo $e($flash['message'] ?? ''); ?>
    </div>
<?php endif; ?>

<!-- Errors -->
<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul style="margin:0; padding-left:16px;">
            <?php foreach ($errors as $err): ?>
                <li><?php echo $e($err); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="section-card">
    <div class="section-header">
        <h3><?php echo $e($pageTitle); ?></h3>
        <a href="<?php echo url('/assignments/territories'); ?>" class="btn btn-sm btn-outline">&larr; Back to Territories</a>
    </div>
    <div class="section-body">
        <form method="POST" action="<?php echo $formAction; ?>" class="form-layout">
            <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">

            <div class="form-group">
                <label for="terr-name">Territory Name <span class="required">*</span></label>
                <input type="text" id="terr-name" name="name" value="<?php echo $e($territory['name'] ?? ''); ?>" required maxlength="100">
            </div>

            <div class="form-group">
                <label for="terr-desc">Description</label>
                <textarea id="terr-desc" name="description" rows="2"><?php echo $e($territory['description'] ?? ''); ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="terr-type">Type</label>
                    <select id="terr-type" name="type">
                        <?php foreach (['region', 'state', 'city', 'zip_code', 'country', 'custom'] as $type): ?>
                            <option value="<?php echo $type; ?>" <?php echo ($territory['type'] ?? 'region') === $type ? 'selected' : ''; ?>>
                                <?php echo ucwords(str_replace('_', ' ', $type)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="terr-match-field">Match Field</label>
                    <select id="terr-match-field" name="match_field">
                        <?php foreach (['company', 'phone', 'email', 'custom'] as $field): ?>
                            <option value="<?php echo $field; ?>" <?php echo ($territory['match_field'] ?? 'company') === $field ? 'selected' : ''; ?>>
                                <?php echo ucwords($field); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="terr-match-type">Match Type</label>
                <select id="terr-match-type" name="match_type">
                    <?php foreach (['contains', 'prefix', 'suffix', 'regex'] as $mt): ?>
                        <option value="<?php echo $mt; ?>" <?php echo $matchType === $mt ? 'selected' : ''; ?>>
                            <?php echo ucfirst($mt); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="terr-patterns">Match Patterns <span class="required">*</span></label>
                <textarea id="terr-patterns" name="patterns" rows="4" placeholder="One pattern per line, e.g.&#10;North&#10;Northeast&#10;Northwest"><?php echo $e($patternsText); ?></textarea>
                <small class="text-muted">Enter one pattern per line. These will be matched against the selected field using the match type above.</small>
            </div>

            <div class="form-group">
                <label>
                    <input type="checkbox" name="is_active" value="1" <?php echo (!$isEdit || !empty($territory['is_active'])) ? 'checked' : ''; ?>>
                    Active
                </label>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Update Territory' : 'Create Territory'; ?></button>
                <a href="<?php echo url('/assignments/territories'); ?>" class="btn btn-outline">Cancel</a>
            </div>
        </form>
    </div>
</div>

<!-- Agent Management (Edit mode only) -->
<?php if ($isEdit && !empty($territory['agents'])): ?>
<div class="section-card" style="margin-top:20px;">
    <div class="section-header">
        <h3>Territory Agents</h3>
    </div>
    <div class="section-body">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Agent</th>
                    <th>Primary</th>
                    <th>Max Leads</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($territory['agents'] as $agent): ?>
                <tr>
                    <td><?php echo $e(trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? ''))); ?></td>
                    <td><?php echo !empty($agent['is_primary']) ? '<span class="badge badge-success">Primary</span>' : '—'; ?></td>
                    <td><?php echo $agent['max_leads'] !== null ? (int) $agent['max_leads'] : 'Unlimited'; ?></td>
                    <td>
                        <form method="POST" action="<?php echo url('/assignments/territories/agents'); ?>" style="display:inline;"
                              onsubmit="return confirm('Remove this agent from the territory?');">
                            <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="territory_id" value="<?php echo (int) $territory['id']; ?>">
                            <input type="hidden" name="user_id" value="<?php echo (int) $agent['user_id']; ?>">
                            <button type="submit" class="btn btn-sm btn-danger">Remove</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Add Agent Form (Edit mode) -->
<?php if ($isEdit): ?>
<div class="section-card" style="margin-top:20px;">
    <div class="section-header">
        <h3>Add Agent to Territory</h3>
    </div>
    <div class="section-body">
        <form method="POST" action="<?php echo url('/assignments/territories/agents'); ?>" class="filters-form">
            <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="territory_id" value="<?php echo (int) $territory['id']; ?>">
            <div class="filters-row">
                <div class="filter-group">
                    <label>Agent</label>
                    <select name="user_id" required>
                        <option value="">-- Select Agent --</option>
                        <?php
                        // Get available agents (use controller-provided data or model)
                        $availableAgents = $territory['available_agents'] ?? [];
                        foreach ($availableAgents as $agent): ?>
                            <option value="<?php echo (int) $agent['id']; ?>">
                                <?php echo $e(trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? ''))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>
                        <input type="checkbox" name="is_primary" value="1"> Primary Agent
                    </label>
                </div>
                <div class="filter-group">
                    <label>Max Leads (optional)</label>
                    <input type="number" name="max_leads" min="1" max="500" placeholder="Unlimited">
                </div>
                <div class="filter-group" style="align-self: flex-end;">
                    <button type="submit" class="btn btn-primary">Add Agent</button>
                </div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../../layouts/main.php';
?>
