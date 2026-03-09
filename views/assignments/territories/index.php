<?php
/**
 * Territories List View
 *
 * Displays all territories with type badges, match info, agent counts,
 * and CRUD actions.
 *
 * @package LeadManagement\Views\Assignments\Territories
 */

$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

require_once __DIR__ . '/../../../helpers/AccessControl.php';
require_once __DIR__ . '/../../../helpers/Flash.php';

$flash = Flash::get();
$canManage = AccessControl::hasPermission('assignments.manage_territories');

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
        <h3>Territories</h3>
        <div>
            <?php if ($canManage): ?>
                <a href="<?php echo url('/assignments/territories/create'); ?>" class="btn btn-sm btn-primary">+ New Territory</a>
            <?php endif; ?>
            <a href="<?php echo url('/assignments'); ?>" class="btn btn-sm btn-outline">&larr; Back</a>
        </div>
    </div>
    <div class="section-body">
        <?php if (empty($territories)): ?>
            <p class="text-muted">No territories configured.
                <?php if ($canManage): ?>
                    <a href="<?php echo url('/assignments/territories/create'); ?>">Create one</a>.
                <?php endif; ?>
            </p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Type</th>
                        <th>Match Field</th>
                        <th>Patterns</th>
                        <th>Agents</th>
                        <th>Status</th>
                        <?php if ($canManage): ?><th>Actions</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($territories as $t):
                        $typeBadge = [
                            'region' => 'badge-region',
                            'state' => 'badge-state',
                            'city' => 'badge-city',
                            'zip_code' => 'badge-zip-code',
                            'country' => 'badge-country',
                            'custom' => 'badge-custom',
                        ];
                        $tc = $typeBadge[$t['type'] ?? 'custom'] ?? 'badge-custom';
                        $patterns = !empty($t['match_patterns']) ? json_decode($t['match_patterns'], true) : [];
                        $patternList = $patterns['patterns'] ?? [];
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo $e($t['name']); ?></strong>
                            <?php if (!empty($t['description'])): ?>
                                <br><small class="text-muted"><?php echo $e($t['description']); ?></small>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?php echo $tc; ?>"><?php echo $e(ucwords(str_replace('_', ' ', $t['type'] ?? 'custom'))); ?></span></td>
                        <td><?php echo $e(ucwords(str_replace('_', ' ', $t['match_field'] ?? ''))); ?></td>
                        <td>
                            <?php if (!empty($patternList)): ?>
                                <?php foreach (array_slice($patternList, 0, 3) as $p): ?>
                                    <span class="condition-tag"><?php echo $e($p); ?></span>
                                <?php endforeach; ?>
                                <?php if (count($patternList) > 3): ?>
                                    <span class="text-muted">+<?php echo count($patternList) - 3; ?> more</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo (int) ($t['agent_count'] ?? 0); ?></td>
                        <td>
                            <span class="badge <?php echo !empty($t['is_active']) ? 'badge-success' : 'badge-secondary'; ?>">
                                <?php echo !empty($t['is_active']) ? 'Active' : 'Inactive'; ?>
                            </span>
                        </td>
                        <?php if ($canManage): ?>
                        <td>
                            <a href="<?php echo url('/assignments/territories/edit/' . (int) $t['id']); ?>" class="btn btn-sm btn-outline">Edit</a>
                            <form method="POST" action="<?php echo url('/assignments/territories/delete/' . (int) $t['id']); ?>" style="display:inline;"
                                  onsubmit="return confirm('Delete this territory? Agents will be unlinked.');">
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
