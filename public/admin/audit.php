<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('settings.manage');
$rows = db()->query(
    "SELECT a.*, u.first_name, u.last_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
     ORDER BY a.created_at DESC LIMIT 300"
)->fetchAll();
admin_header('Audit log', 'audit');
?>
<table>
  <thead><tr><th>When (UTC)</th><th>Who</th><th>Action</th><th>Record</th><th>Change</th><th>IP</th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="6" class="muted">Nothing recorded yet.</td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= e($r['created_at']) ?></td><td><?= e(trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?: 'System') ?></td>
      <td><?= e($r['action']) ?></td><td><?= e($r['entity_type']) ?> #<?= (int)$r['entity_id'] ?></td>
      <td><small><?= e($r['new_values'] ?: $r['old_values']) ?></small></td><td><?= e($r['ip_address']) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
