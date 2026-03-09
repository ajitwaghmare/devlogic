<?php
/**
 * Assignment Rule Create/Edit Form View
 *
 * Dynamic form that adjusts strategy-specific config fields
 * based on the selected assignment strategy.
 *
 * @package LeadManagement\Views\Assignments\Rules
 */

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

$isEdit = !empty($rule['id']);
$formAction = $isEdit
    ? url('/assignments/rules/update/' . (int) $rule['id'])
    : url('/assignments/rules/store');

$conditions = [];
$config = [];
if ($isEdit) {
    $conditions = !empty($rule['conditions']) ? (is_array($rule['conditions']) ? $rule['conditions'] : json_decode($rule['conditions'], true)) : [];
    $config = !empty($rule['config']) ? (is_array($rule['config']) ? $rule['config'] : json_decode($rule['config'], true)) : [];
}

ob_start();
?>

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
        <a href="<?php echo url('/assignments/rules'); ?>" class="btn btn-sm btn-outline">&larr; Back to Rules</a>
    </div>
    <div class="section-body">
        <form method="POST" action="<?php echo $formAction; ?>" class="form-layout">
            <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">

            <div class="form-group">
                <label for="rule-name">Rule Name <span class="required">*</span></label>
                <input type="text" id="rule-name" name="name" value="<?php echo $e($rule['name'] ?? ''); ?>" required maxlength="100">
            </div>

            <div class="form-group">
                <label for="rule-desc">Description</label>
                <textarea id="rule-desc" name="description" rows="2" maxlength="500"><?php echo $e($rule['description'] ?? ''); ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="rule-strategy">Strategy <span class="required">*</span></label>
                    <select id="rule-strategy" name="strategy" required>
                        <option value="round_robin" <?php echo ($rule['strategy'] ?? '') === 'round_robin' ? 'selected' : ''; ?>>Round Robin</option>
                        <option value="load_based" <?php echo ($rule['strategy'] ?? '') === 'load_based' ? 'selected' : ''; ?>>Load Based</option>
                        <option value="territory_based" <?php echo ($rule['strategy'] ?? '') === 'territory_based' ? 'selected' : ''; ?>>Territory Based</option>
                        <option value="manual" <?php echo ($rule['strategy'] ?? '') === 'manual' ? 'selected' : ''; ?>>Manual</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="rule-priority">Priority (higher = checked first)</label>
                    <input type="number" id="rule-priority" name="priority" value="<?php echo (int) ($rule['priority'] ?? 0); ?>" min="0" max="100">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_active" value="1" <?php echo (!$isEdit || !empty($rule['is_active'])) ? 'checked' : ''; ?>>
                        Active
                    </label>
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_default" value="1" <?php echo !empty($rule['is_default']) ? 'checked' : ''; ?>>
                        Default Rule (fallback when no conditions match)
                    </label>
                </div>
            </div>

            <!-- Conditions Section -->
            <fieldset style="border:1px solid var(--gray-200); border-radius: var(--radius); padding:16px; margin:16px 0;">
                <legend style="font-weight:600;">Conditions (leave empty to match all leads)</legend>

                <?php if (!empty($sources)): ?>
                <div class="form-group">
                    <label>Source Filter</label>
                    <div style="display:flex; flex-wrap:wrap; gap:8px;">
                        <?php foreach ($sources as $src): ?>
                            <label style="font-weight:normal;">
                                <input type="checkbox" name="source_ids[]" value="<?php echo (int) $src['id']; ?>"
                                    <?php echo in_array((int) $src['id'], $conditions['source_ids'] ?? []) ? 'checked' : ''; ?>>
                                <?php echo $e($src['name']); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label>Priority Filter</label>
                    <div style="display:flex; gap:12px;">
                        <?php foreach (['Low', 'Medium', 'High', 'Urgent'] as $pri): ?>
                            <label style="font-weight:normal;">
                                <input type="checkbox" name="priorities[]" value="<?php echo $pri; ?>"
                                    <?php echo in_array($pri, $conditions['priorities'] ?? []) ? 'checked' : ''; ?>>
                                <?php echo $pri; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label>Capture Source Filter</label>
                    <div style="display:flex; gap:12px;">
                        <?php foreach (['manual', 'web_form', 'api', 'csv_import'] as $cs): ?>
                            <label style="font-weight:normal;">
                                <input type="checkbox" name="capture_sources[]" value="<?php echo $cs; ?>"
                                    <?php echo in_array($cs, $conditions['capture_sources'] ?? []) ? 'checked' : ''; ?>>
                                <?php echo $e(ucwords(str_replace('_', ' ', $cs))); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </fieldset>

            <!-- Strategy Config Section -->
            <fieldset style="border:1px solid var(--gray-200); border-radius: var(--radius); padding:16px; margin:16px 0;">
                <legend style="font-weight:600;">Strategy Configuration</legend>

                <!-- Agent Selection (for round_robin and load_based) -->
                <div class="strategy-config" id="config-agent-list" style="display:none;">
                    <div class="form-group">
                        <label>Agent Pool</label>
                        <div style="display:flex; flex-wrap:wrap; gap:8px;">
                            <?php foreach ($agents as $agent): ?>
                                <label style="font-weight:normal;">
                                    <input type="checkbox" name="agent_ids[]" value="<?php echo (int) $agent['id']; ?>"
                                        <?php echo in_array((int) $agent['id'], $config['agent_ids'] ?? []) ? 'checked' : ''; ?>>
                                    <?php echo $e(trim(($agent['first_name'] ?? '') . ' ' . ($agent['last_name'] ?? ''))); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <small class="text-muted">Leave empty to include all active sales agents.</small>
                    </div>
                </div>

                <!-- Round Robin Config -->
                <div class="strategy-config" id="config-round-robin" style="display:none;">
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="skip_inactive" value="1"
                                <?php echo !empty($config['skip_inactive']) ? 'checked' : ''; ?>>
                            Skip inactive agents
                        </label>
                    </div>
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="skip_at_capacity" value="1"
                                <?php echo !empty($config['skip_at_capacity']) ? 'checked' : ''; ?>>
                            Skip agents at capacity
                        </label>
                    </div>
                </div>

                <!-- Load Based Config -->
                <div class="strategy-config" id="config-load-based" style="display:none;">
                    <div class="form-group">
                        <label>Max Active Leads Threshold</label>
                        <input type="number" name="config_max_active_leads" value="<?php echo (int) ($config['max_active_leads'] ?? 50); ?>" min="1" max="500">
                    </div>
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="weight_by_priority" value="1"
                                <?php echo !empty($config['weight_by_priority']) ? 'checked' : ''; ?>>
                            Weight by lead priority (high priority leads count more)
                        </label>
                    </div>
                </div>

                <!-- Territory Based Config -->
                <div class="strategy-config" id="config-territory-based" style="display:none;">
                    <div class="form-group">
                        <label>Fallback Strategy (when no territory matches)</label>
                        <select name="fallback_strategy">
                            <option value="round_robin" <?php echo ($config['fallback_strategy'] ?? '') === 'round_robin' ? 'selected' : ''; ?>>Round Robin</option>
                            <option value="load_based" <?php echo ($config['fallback_strategy'] ?? '') === 'load_based' ? 'selected' : ''; ?>>Load Based</option>
                        </select>
                    </div>
                </div>

                <!-- Manual Config -->
                <div class="strategy-config" id="config-manual" style="display:none;">
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="notify_managers" value="1"
                                <?php echo !empty($config['notify_managers']) ? 'checked' : ''; ?>>
                            Notify managers when lead needs manual assignment
                        </label>
                    </div>
                </div>
            </fieldset>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?php echo $isEdit ? 'Update Rule' : 'Create Rule'; ?></button>
                <a href="<?php echo url('/assignments/rules'); ?>" class="btn btn-outline">Cancel</a>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var strategySelect = document.getElementById('rule-strategy');

    function toggleStrategyConfig() {
        // Hide all strategy configs
        document.querySelectorAll('.strategy-config').forEach(function(el) { el.style.display = 'none'; });

        var strategy = strategySelect.value;

        // Show agent list for round_robin and load_based
        if (strategy === 'round_robin' || strategy === 'load_based') {
            document.getElementById('config-agent-list').style.display = 'block';
        }

        // Show strategy-specific config
        var configMap = {
            'round_robin': 'config-round-robin',
            'load_based': 'config-load-based',
            'territory_based': 'config-territory-based',
            'manual': 'config-manual'
        };

        if (configMap[strategy]) {
            document.getElementById(configMap[strategy]).style.display = 'block';
        }
    }

    strategySelect.addEventListener('change', toggleStrategyConfig);
    toggleStrategyConfig(); // Initialize on load
});
</script>

<?php
$content = ob_get_clean();
require __DIR__ . '/../../layouts/main.php';
?>
