<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('housekeeping.manage');
$pdo = db();
$nextStatus = ['pending' => 'in_progress', 'in_progress' => 'done', 'done' => 'verified'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $roomId = (int)($_POST['room_id'] ?? 0);
        $types = ['checkout_clean','daily_clean','deep_clean','turndown','inspection'];
        $prio = in_array($_POST['priority'] ?? '', ['low','normal','high'], true) ? $_POST['priority'] : 'normal';
        $type = in_array($_POST['task_type'] ?? '', $types, true) ? $_POST['task_type'] : 'daily_clean';
        $assignee = (int)($_POST['assigned_to'] ?? 0) ?: null;
        $pdo->prepare('INSERT INTO housekeeping_tasks (room_id, assigned_to, task_type, priority, notes, due_at) VALUES (?,?,?,?,?,?)')
            ->execute([$roomId, $assignee, $type, $prio, trim($_POST['notes'] ?? '') ?: null, trim($_POST['due_at'] ?? '') ?: null]);
        audit('housekeeping.created', 'room', $roomId, null, ['type' => $type]);
        flash_set('Task created.');
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM housekeeping_tasks WHERE id = ?')->execute([(int)$_POST['id']]);
        audit('housekeeping.deleted', 'housekeeping_task', (int)$_POST['id']);
        flash_set('Task deleted.');
    } elseif ($action === 'advance') {
        $id = (int)$_POST['id'];
        $st = $pdo->prepare('SELECT t.*, r.id AS rid FROM housekeeping_tasks t JOIN rooms r ON r.id = t.room_id WHERE t.id = ?');
        $st->execute([$id]);
        $task = $st->fetch();
        if ($task && isset($nextStatus[$task['status']])) {
            $new = $nextStatus[$task['status']];
            $pdo->prepare('UPDATE housekeeping_tasks SET status = ?, started_at = IF(? = "in_progress", NOW(), started_at), completed_at = IF(? IN ("done","verified"), NOW(), completed_at) WHERE id = ?')
                ->execute([$new, $new, $new, $id]);
            if ($new === 'done') {
                $pdo->prepare("UPDATE rooms SET housekeeping_status = 'clean' WHERE id = ?")->execute([$task['rid']]);
            }
            audit('housekeeping.' . $new, 'housekeeping_task', $id);
            flash_set('Task moved to ' . status_label($new) . '.');
        }
    }
    redirect(url('admin/housekeeping.php'));
}

$tasks = $pdo->query(
    "SELECT t.*, rm.room_number, u.first_name AS staff_name
     FROM housekeeping_tasks t JOIN rooms rm ON rm.id = t.room_id
     LEFT JOIN users u ON u.id = t.assigned_to
     WHERE t.status <> 'verified' OR t.created_at >= NOW() - INTERVAL 1 DAY
     ORDER BY FIELD(t.priority,'high','normal','low'), t.created_at LIMIT 200"
)->fetchAll();
$dirty = $pdo->query("SELECT room_number FROM rooms WHERE housekeeping_status = 'dirty' AND deleted_at IS NULL ORDER BY room_number")->fetchAll();
$rooms = $pdo->query('SELECT id, room_number FROM rooms WHERE deleted_at IS NULL ORDER BY room_number')->fetchAll();
$staff = $pdo->query('SELECT id, first_name, last_name FROM users WHERE is_active = 1 AND deleted_at IS NULL ORDER BY first_name')->fetchAll();

admin_header('Housekeeping', 'housekeeping');
?>
<div class="panel section-block" style="padding:20px 24px">
  <strong>Rooms needing cleaning:</strong>
  <?= $dirty ? e(implode(', ', array_column($dirty, 'room_number'))) : 'None. All rooms are clean.' ?>
</div>
<form method="post" class="inline-form" style="margin-bottom:24px">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="create">
  <div><label>Room</label><select name="room_id" required><?php foreach ($rooms as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['room_number']) ?></option><?php endforeach; ?></select></div>
  <div><label>Task</label><select name="task_type"><option value="checkout_clean">Checkout clean</option><option value="daily_clean">Daily clean</option><option value="deep_clean">Deep clean</option><option value="turndown">Turndown</option><option value="inspection">Inspection</option></select></div>
  <div><label>Priority</label><select name="priority"><option value="normal">Normal</option><option value="high">High</option><option value="low">Low</option></select></div>
  <div><label>Assign to</label><select name="assigned_to"><option value="">Unassigned</option><?php foreach ($staff as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['first_name'] . ' ' . $s['last_name']) ?></option><?php endforeach; ?></select></div>
  <div><label>Notes</label><input name="notes"></div>
  <div><button class="btn btn-gold btn-sm" type="submit">Create task</button></div>
</form>
<table>
  <thead><tr><th>Room</th><th>Task</th><th>Priority</th><th>Assigned</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php if (!$tasks): ?><tr><td colspan="6" class="muted">No open tasks.</td></tr><?php endif; ?>
  <?php foreach ($tasks as $t): ?>
    <tr><td><strong><?= e($t['room_number']) ?></strong></td><td><?= e(status_label($t['task_type'])) ?><br><small class="muted"><?= e($t['notes']) ?></small></td>
      <td><?= e(status_label($t['priority'])) ?></td><td><?= e($t['staff_name'] ?: 'Unassigned') ?></td><td><?= badge($t['status']) ?></td>
      <td><?php if (isset($nextStatus[$t['status']])): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="advance"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
          <button class="btn btn-dark btn-sm">Mark <?= e(status_label($nextStatus[$t['status']])) ?></button></form>
      <?php endif; ?>
      <form method="post" style="display:inline" data-confirm="Delete this task?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn btn-danger btn-sm">Delete</button></form></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
