<?php if (!empty($leads)): ?>
<table>
    <thead>
        <tr>
            <th>ID</th>
            <th>Name</th>
            <th>Email</th>
            <th>Phone</th>
            <th>Status</th>
            <th>Created Date</th>
            <th>Action</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($leads as $lead): ?>
        <tr>
            <td><?php echo htmlspecialchars($lead['id']); ?></td>
            <td><?php echo htmlspecialchars(trim(($lead['first_name'] ?? '') . ' ' . ($lead['last_name'] ?? ''))); ?></td>
            <td><?php echo htmlspecialchars($lead['email']); ?></td>
            <td><?php echo htmlspecialchars($lead['phone']); ?></td>
            <td>
                <form method="POST" action="" style="display: inline-flex; gap: 5px; align-items: center;">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="id" value="<?php echo $lead['id']; ?>">
                    <select name="status" onchange="this.form.submit()">
                        <option value="New" <?php echo (($lead['status_name'] ?? '') === 'New') ? 'selected' : ''; ?>>New</option>
                        <option value="Contacted" <?php echo (($lead['status_name'] ?? '') === 'Contacted') ? 'selected' : ''; ?>>Contacted</option>
                        <option value="Qualified" <?php echo (($lead['status_name'] ?? '') === 'Qualified') ? 'selected' : ''; ?>>Qualified</option>
                        <option value="Lost" <?php echo (($lead['status_name'] ?? '') === 'Lost') ? 'selected' : ''; ?>>Lost</option>
                        <option value="Converted" <?php echo (($lead['status_name'] ?? '') === 'Converted') ? 'selected' : ''; ?>>Converted</option>
                    </select>
                    <noscript><button type="submit" class="btn btn-primary btn-sm">Update</button></noscript>
                </form>
            </td>
            <td><?php echo htmlspecialchars($lead['created_at']); ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php else: ?>
<p class="no-leads">No leads found. Add your first lead using the form above.</p>
<?php endif; ?>
