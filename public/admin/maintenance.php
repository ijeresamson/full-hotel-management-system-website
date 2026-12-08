<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('maintenance.manage');
$pdo = db();
$statuses = ['open','in_progress','resolved','closed'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create') {
        $title = trim($_POST['title'] ?? '');
        if ($title === '') {
            flash_set('Enter a title for the request.', 'error');
        } else {
            $room = (int)($_POST['room_id'] ?? 0) ?: null;
            $prio = in_array($_POST['priority'] ?? '', ['low','normal','high','urgent'], true) ? $_POST['priority'] : 'normal';
            $pdo->prepare('INSERT INTO maintenance_requests (room_id, reported_by, title, description, priority) VALUES (?,?,?,?,?)')
                ->execute([$room, current_user()['id'], $title, trim($_POST['description'] ?? '') ?: null, $prio]);
            audit('maintenance.created', 'maintenance_request', (int)$pdo->lastInsertId(), null, ['title' => $title]);
            flash_set('Maintenance request logged.');
        }
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $pdo->prepare('DELETE FROM maintenance_requests WHERE id = ?')->execute([(int)$_POST['id']]);
        audit('maintenance.deleted', 'maintenance_request', (int)$_POST['id']);
        flash_set('Request deleted.');
    } elseif (($_POST['action'] ?? '') === 'status') {
        $id = (int)$_POST['id'];
        $new = $_POST['status'] ?? '';
        if (in_array($new, $statuses, true)) {
            $pdo->prepare("UPDATE maintenance_requests SET status = ?, assigned_to = COALESCE(assigned_to, ?), resolved_at = IF(? IN ('resolved','closed'), NOW(), NULL) WHERE id = ?")
                ->execute([$new, current_user()['id'], $new, $id]);
            audit('maintenance.' . $new, 'maintenance_request', $id);
            flash_set('Request updated.');
        }
    }
    redirect(url('admin/maintenance.php'));
}

$requests = $pdo->query(
    "SELECT m.*, rm.room_number FROM maintenance_requests m LEFT JOIN rooms rm ON rm.id = m.room_id
     ORDER BY (m.status IN ('resolved','closed')), FIELD(m.priority,'urgent','high','normal','low'), m.created_at DESC LIMIT 200"
)->fetchAll();
$rooms = $pdo->query('SELECT id, room_number FROM rooms WHERE deleted_at IS NULL ORDER BY room_number')->fetchAll();

admin_header('Maintenance', 'maintenance');
?>
<form method="post" class="inline-form" style="margin-bottom:24px">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="create">
  <div><label>Room (optional)</label><select name="room_id"><option value="">None</option><?php foreach ($rooms as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['room_number']) ?></option><?php endforeach; ?></select></div>
  <div><label>Title</label><input name="title" required style="min-width:260px"></div>
  <div><label>Priority</label><select name="priority"><option value="normal">Normal</option><option value="low">Low</option><option value="high">High</option><option value="urgent">Urgent</option></select></div>
  <div><label>Details</label><input name="description"></div>
  <div><button class="btn btn-gold btn-sm" type="submit">Log request</button></div>
</form>
<table>
  <thead><tr><th>Room</th><th>Issue</th><th>Priority</th><th>Logged (UTC)</th><th>Status</th><th>Update</th></tr></thead>
  <tbody>
  <?php if (!$requests): ?><tr><td colspan="6" class="muted">No requests.</td></tr><?php endif; ?>
  <?php foreach ($requests as $m): ?>
    <tr><td><?= e($m['room_number'] ?: '-') ?></td><td><strong><?= e($m['title']) ?></strong><br><small class="muted"><?= e($m['description']) ?></small></td>
      <td><?= e(status_label($m['priority'])) ?></td><td><?= e($m['created_at']) ?></td><td><?= badge($m['status']) ?></td>
      <td><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
        <select name="status" style="width:auto"><?php foreach ($statuses as $s): ?><option value="<?= $s ?>" <?= $m['status'] === $s ? 'selected' : '' ?>><?= e(status_label($s)) ?></option><?php endforeach; ?></select>
        <button class="btn btn-dark btn-sm">Save</button></form>
        <form method="post" style="display:inline" data-confirm="Delete this request?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn btn-danger btn-sm">Delete</button></form></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
