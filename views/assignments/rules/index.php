<?php
/**
 * Assignment Rules List View
 *
 * Displays all assignment rules in a table with strategy badges,
 * conditions summary, and CRUD actions.
 *
 * @package LeadManagement\Views\Assignments\Rules
 */

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

require_once __DIR__ . '/../../../helpers/AccessControl.php';
require_once __DIR__ . '/../../../helpers/Flash.php';

$flash = Flash::get();
$canManageRules = AccessControl::hasPermission('assignments.manage_rules');

ob_start();
?>

<!-- Flash Message -->
<?php if ($flash): ?>
    <div class="alert alert-<?php echo ($flash['type'] ?? 'success') === 'error' ? 'error' : 'success'; ?>">
        <?php echo $e($flash['message'] ?? ''); ?>
    </div>
<?php endif; ?>

<div class="section-card">
    <div class="section-header">
        <h3>Assignment Rules</h3>
        <div>
            <?php if ($canManageRules): ?>
                <a href="<?php echo url('/assignments/rules/create'); ?>" class="btn btn-sm btn-primary">+ New Rule</a>
            <?php endif; ?>
            <a href="<?php echo url('/assignments'); ?>" class="btn btn-sm btn-outline">&larr; Back</a>
        </div>
    </div>
    <div class="section-body">
        <?php if (empty($rules)): ?>
            <p class="text-muted">No assignment rules configured.
                <?php if ($canManageRules): ?>
                    <a href="<?php echo url('/assignments/rules/create'); ?>">Create your first rule</a>.
                <?php endif; ?>
            </p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Strategy</th>
                        <th>Conditions</th>
                        <th>Priority</th>
                        <th>Default</th>
                        <th>Status</th>
                        <?php if ($canManageRules): ?><th>Actions</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rules as $rule):
                        $conditions = !empty($rule['conditions']) ? json_decode($rule['conditions'], true) : [];
                        $strategyBadge = [
                            'round_robin' => 'badge-round-robin',
                            'load_based' => 'badge-load-based',
                            'territory_based' => 'badge-territory',
                            'manual' => 'badge-manual-assign',
                        ];
                        $cls = $strategyBadge[$rule['strategy']] ?? 'badge-manual-assign';
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo $e($rule['name']); ?></strong>
                            <?php if (!empty($rule['description'])): ?>
                                <br><small class="text-muted"><?php echo $e($rule['description']); ?></small>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?php echo $cls; ?>"><?php echo $e(ucwords(str_replace('_', ' ', $rule['strategy']))); ?></span></td>
                        <td>
                            <?php if (empty($conditions)): ?>
                                <span class="text-muted">No conditions (matches all)</span>
                            <?php else: ?>
                                <?php if (!empty($conditions['source_ids'])): ?>
                                    <span class="condition-tag">Sources: <?php echo count($conditions['source_ids']); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($conditions['priorities'])): ?>
                                    <span class="condition-tag">Priority: <?php echo $e(implode(', ', $conditions['priorities'])); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($conditions['capture_sources'])): ?>
                                    <span class="condition-tag">Capture: <?php echo $e(implode(', ', $conditions['capture_sources'])); ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td><?php echo (int) $rule['priority']; ?></td>
                        <td><?php echo !empty($rule['is_default']) ? '<span title="Default rule">&#9733;</span>' : ''; ?></td>
                        <td>
                            <span class="badge <?php echo !empty($rule['is_active']) ? 'badge-success' : 'badge-secondary'; ?>">
                                <?php echo !empty($rule['is_active']) ? 'Active' : 'Inactive'; ?>
                            </span>
                        </td>
                        <?php if ($canManageRules): ?>
                        <td>
                            <a href="<?php echo url('/assignments/rules/edit/' . (int) $rule['id']); ?>" class="btn btn-sm btn-outline">Edit</a>
                            <form method="POST" action="<?php echo url('/assignments/rules/delete/' . (int) $rule['id']); ?>" style="display:inline;"
                                  onsubmit="return confirm('Delete this rule?');">
                                <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                            </form>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/../../layouts/main.php';
?>
