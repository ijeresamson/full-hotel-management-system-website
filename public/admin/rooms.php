<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('rooms.view');
$pdo = db();
$statuses = ['available', 'occupied', 'maintenance', 'out_of_service'];
$hk = ['clean', 'dirty', 'inspected', 'cleaning'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? 'status';

    // ---- Assign a room number to a type (never more than the type's room count) ----
    if ($action === 'create') {
        if (!user_can('rooms.manage')) deny_access('rooms.manage');
        $number = strtoupper(trim($_POST['room_number'] ?? ''));
        $typeId = (int)($_POST['room_type_id'] ?? 0);
        $floor = (int)($_POST['floor'] ?? 1);

        $tu = $pdo->prepare('SELECT name, units FROM room_types WHERE id = ? AND deleted_at IS NULL');
        $tu->execute([$typeId]);
        $type = $tu->fetch();

        $cu = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE room_type_id = ? AND deleted_at IS NULL');
        $cu->execute([$typeId]);
        $assigned = (int)$cu->fetchColumn();

        $dup = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE room_number = ? AND deleted_at IS NULL');
        $dup->execute([$number]);

        if ($number === '' || !$type) {
            flash_set('Enter a room number and choose a room type.', 'error');
        } elseif ((int)$dup->fetchColumn() > 0) {
            flash_set('Room ' . $number . ' already exists. Use a different number.', 'error');
        } elseif ((int)$type['units'] < 1) {
            flash_set($type['name'] . ' has no rooms set yet. Set its number of rooms on the Room types page first.', 'error');
        } elseif ($assigned >= (int)$type['units']) {
            flash_set($type['name'] . ' has only ' . (int)$type['units'] . ' room(s) in the hotel, and all ' . (int)$type['units']
                . ' already have numbers. To add another, increase the number of rooms on the Room types page first.', 'error');
        } else {
            $pdo->prepare('INSERT INTO rooms (room_type_id, room_number, floor) VALUES (?, ?, ?)')
                ->execute([$typeId, $number, $floor]);
            audit('room.created', 'room', (int)$pdo->lastInsertId(), null, ['room_number' => $number]);
            flash_set('Room ' . $number . ' assigned to ' . $type['name'] . ' (' . ($assigned + 1) . ' of ' . (int)$type['units'] . ').');
        }
        redirect(url('admin/rooms.php'));
    }

    // ---- Permanently delete a room (blocked if it has booking history) ----
    if ($action === 'delete') {
        if (!user_can('rooms.manage')) deny_access('rooms.manage');
        $roomId = (int)($_POST['room_id'] ?? 0);
        $rs = $pdo->prepare('SELECT room_number FROM rooms WHERE id = ?');
        $rs->execute([$roomId]);
        $roomNo = (string)$rs->fetchColumn();
        $history = $pdo->prepare('SELECT COUNT(*) FROM reservation_rooms WHERE room_id = ?');
        $history->execute([$roomId]);
        if ($roomNo === '') {
            flash_set('That room no longer exists.', 'error');
        } elseif ((int)$history->fetchColumn() > 0) {
            flash_set('Room ' . $roomNo . ' has booking history, so it cannot be erased. Set it to Out of service instead.', 'error');
        } else {
            $pdo->prepare('DELETE FROM rooms WHERE id = ?')->execute([$roomId]);
            audit('room.deleted', 'room', $roomId, ['room_number' => $roomNo], null);
            flash_set('Room ' . $roomNo . ' deleted. Its number is now free to assign again.');
        }
        redirect(url('admin/rooms.php'));
    }

    // ---- Status / housekeeping change ----
    if (!user_can('rooms.manage') && !user_can('housekeeping.manage')) {
        deny_access('housekeeping.manage');
    }
    $roomId = (int)($_POST['room_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $house = $_POST['housekeeping'] ?? '';
    $old = $pdo->prepare('SELECT status, housekeeping_status FROM rooms WHERE id = ?');
    $old->execute([$roomId]);
    $before = $old->fetch();
    if ($before && in_array($status, $statuses, true) && in_array($house, $hk, true)) {
        $pdo->prepare('UPDATE rooms SET status = ?, housekeeping_status = ? WHERE id = ?')->execute([$status, $house, $roomId]);
        if ($before['status'] !== $status) {
            $pdo->prepare('INSERT INTO room_status_history (room_id, old_status, new_status, changed_by, note) VALUES (?, ?, ?, ?, ?)')
                ->execute([$roomId, $before['status'], $status, current_user()['id'], 'Set by staff']);
        }
        audit('room.updated', 'room', $roomId, $before, ['status' => $status, 'housekeeping' => $house]);
        flash_set('Room updated.');
    } else {
        flash_set('That room update was not valid.', 'error');
    }
    redirect(url('admin/rooms.php'));
}

$rooms = $pdo->query(
    'SELECT rm.id, rm.room_number, rm.floor, rm.status, rm.housekeeping_status, rm.room_type_id,
            rt.name AS type_name, rt.base_price
     FROM rooms rm JOIN room_types rt ON rt.id = rm.room_type_id
     WHERE rm.deleted_at IS NULL AND rt.deleted_at IS NULL
     ORDER BY rt.sort_order, rt.name, CAST(rm.room_number AS UNSIGNED), rm.room_number'
)->fetchAll();

// Per type: how many rooms the hotel has, and how many already have numbers
$summary = $pdo->query(
    'SELECT rt.id, rt.name, rt.units, COUNT(rm.id) AS assigned
     FROM room_types rt
     LEFT JOIN rooms rm ON rm.room_type_id = rt.id AND rm.deleted_at IS NULL
     WHERE rt.deleted_at IS NULL
     GROUP BY rt.id, rt.name, rt.units, rt.sort_order
     ORDER BY rt.sort_order, rt.name'
)->fetchAll();
$types = array_values(array_filter($summary, fn($t) => (int)$t['units'] > 0));
$canManage = user_can('rooms.manage');
$canHk = user_can('housekeeping.manage');

admin_header('Rooms', 'rooms');
?>

<div class="room-summary">
  <?php if (!$summary): ?><p class="muted">Add room types first.</p><?php endif; ?>
  <?php foreach ($summary as $t):
      $left = max(0, (int)$t['units'] - (int)$t['assigned']); ?>
    <div class="room-summary-card">
      <strong><?= e($t['name']) ?></strong>
      <span><?= (int)$t['assigned'] ?> of <?= (int)$t['units'] ?> numbered</span>
      <small class="muted-small"><?= (int)$t['units'] === 0 ? 'Set the room count on Room types' : ($left === 0 ? 'All rooms numbered' : $left . ' left to number') ?></small>
    </div>
  <?php endforeach; ?>
</div>

<?php if ($canManage): ?>
<form method="post" class="inline-form panel-inline">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="create">
  <div><label>Room number</label><input name="room_number" required maxlength="10" placeholder="e.g. 106"></div>
  <div><label>Room type</label>
    <select name="room_type_id" required>
      <?php foreach ($types as $t): $full = (int)$t['assigned'] >= (int)$t['units']; ?>
        <option value="<?= (int)$t['id'] ?>" <?= $full ? 'disabled' : '' ?>>
          <?= e($t['name']) ?> (<?= (int)$t['assigned'] ?>/<?= (int)$t['units'] ?><?= $full ? ' full' : '' ?>)
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div><label>Floor</label><input type="number" name="floor" value="1" min="0" max="60" style="width:100px"></div>
  <div><button class="btn btn-gold btn-sm" type="submit">+ Assign room number</button></div>
</form>
<?php endif; ?>

<table>
  <thead><tr><th>Room</th><th>Type</th><th>Price / night</th><th>Floor</th><th>Status</th><th>Housekeeping</th><th>Update</th><th></th></tr></thead>
  <tbody>
  <?php if (!$rooms): ?><tr><td colspan="8" class="muted">No room numbers yet. Set the number of rooms on Room types, then assign numbers above.</td></tr><?php endif; ?>
  <?php foreach ($rooms as $r): ?>
    <tr>
      <td><strong><?= e($r['room_number']) ?></strong></td>
      <td><?= e($r['type_name']) ?></td>
      <td><?= money($r['base_price']) ?></td>
      <td><?= (int)$r['floor'] ?></td>
      <td><?= badge($r['status']) ?></td>
      <td><?= badge($r['housekeeping_status']) ?></td>
      <td>
        <?php if ($canManage || $canHk): ?>
        <form method="post" class="inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="room_id" value="<?= (int)$r['id'] ?>">
          <select name="status" style="width:auto">
            <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= $r['status'] === $s ? 'selected' : '' ?>><?= e(status_label($s)) ?></option><?php endforeach; ?>
          </select>
          <select name="housekeeping" style="width:auto">
            <?php foreach ($hk as $h): ?><option value="<?= e($h) ?>" <?= $r['housekeeping_status'] === $h ? 'selected' : '' ?>><?= e(status_label($h)) ?></option><?php endforeach; ?>
          </select>
          <button class="btn btn-dark btn-sm">Save</button>
        </form>
        <?php else: ?><span class="muted-small">View only</span><?php endif; ?>
      </td>
      <td class="row-actions">
        <?php if ($canManage): ?>
          <a class="link-gold" href="<?= url('admin/room-edit.php?id=' . (int)$r['id']) ?>">Edit</a>
          <form method="post" data-confirm="Delete room <?= e($r['room_number']) ?>? This cannot be undone.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="room_id" value="<?= (int)$r['id'] ?>">
            <button class="btn btn-danger btn-sm">Delete</button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
