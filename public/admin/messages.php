<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('content.manage');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'delete') {
        $pdo->prepare('DELETE FROM contact_messages WHERE id = ?')->execute([$id]);
        audit('message.deleted', 'contact_message', $id);
        flash_set('Message deleted.');
    } else {
        $pdo->prepare('UPDATE contact_messages SET is_read = ? WHERE id = ?')->execute([(int)($_POST['is_read'] ?? 0) ? 1 : 0, $id]);
    }
    redirect(url('admin/messages.php'));
}

$msgs = $pdo->query('SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT 200')->fetchAll();
admin_header('Guest messages', 'messages');
?>
<table>
  <thead><tr><th>Received (UTC)</th><th>From</th><th>Subject</th><th>Message</th><th>Actions</th></tr></thead>
  <tbody>
  <?php if (!$msgs): ?><tr><td colspan="5" class="muted">No messages yet.</td></tr><?php endif; ?>
  <?php foreach ($msgs as $m): ?>
    <tr class="<?= $m['is_read'] ? '' : 'unread' ?>">
      <td><?= e($m['created_at']) ?></td>
      <td><?= e($m['name']) ?><br><small class="muted"><?= e($m['email']) ?></small></td>
      <td><?= e($m['subject'] ?: '-') ?></td>
      <td><?= nl2br(e($m['message'])) ?></td>
      <td class="row-actions">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
          <input type="hidden" name="is_read" value="<?= $m['is_read'] ? 0 : 1 ?>">
          <button class="btn btn-outline btn-sm" style="color:var(--gold-deep)"><?= $m['is_read'] ? 'Mark unread' : 'Mark read' ?></button></form>
        <form method="post" data-confirm="Delete this message?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
          <button class="btn btn-danger btn-sm">Delete</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
