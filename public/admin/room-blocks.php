<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('rooms.manage');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete') {
        $pdo->prepare('DELETE FROM room_blocks WHERE id = ?')->execute([(int)$_POST['id']]);
        audit('room_block.deleted', 'room_block', (int)$_POST['id']);
        flash_set('Block removed. The room is sellable again for those dates.');
        redirect(url('admin/room-blocks.php'));
    }
    $roomId = (int)($_POST['room_id'] ?? 0);
    $start = $_POST['start_date'] ?? '';
    $end = $_POST['end_date'] ?? '';
    $reason = trim($_POST['reason'] ?? '') ?: null;
    if (!valid_date_pair($start, $end) || $end < $start) {
        flash_set('Choose a valid first and last night. The last night can be the same as the first night.', 'error');
    } else {
        // The form takes the LAST blocked night (included). Store the day after it,
        // because every availability query treats end_date as "not included".
        $endExcl = date('Y-m-d', strtotime($end . ' +1 day'));
        $clash = $pdo->prepare(
            "SELECT COUNT(*) FROM reservation_rooms rr JOIN reservations r ON r.id = rr.reservation_id
             WHERE rr.room_id = ? AND rr.is_active = 1 AND r.status IN ('pending','confirmed','checked_in')
               AND rr.check_in < ? AND rr.check_out > ?"
        );
        $clash->execute([$roomId, $endExcl, $start]);
        if ((int)$clash->fetchColumn() > 0) {
            flash_set('That room has guests booked in those dates. Move them first.', 'error');
        } else {
            $pdo->prepare('INSERT INTO room_blocks (room_id, start_date, end_date, reason, created_by) VALUES (?,?,?,?,?)')
                ->execute([$roomId, $start, $endExcl, $reason, current_user()['id']]);
            audit('room_block.created', 'room', $roomId, null, ['start' => $start, 'last_night' => $end]);
            flash_set('Room blocked from ' . $start . ' to ' . $end . ' (last night included). Guests cannot book it for those nights.');
        }
    }
    redirect(url('admin/room-blocks.php'));
}

$blocks = $pdo->query(
    'SELECT b.*, rm.room_number FROM room_blocks b JOIN rooms rm ON rm.id = b.room_id
     WHERE b.end_date >= CURDATE() ORDER BY b.start_date'
)->fetchAll();
$rooms = $pdo->query('SELECT id, room_number FROM rooms WHERE deleted_at IS NULL ORDER BY room_number')->fetchAll();

admin_header('Room blocks', 'room-blocks');
?>
<form method="post" class="inline-form" style="margin-bottom:24px">
  <?= csrf_field() ?>
  <div><label>Room</label><select name="room_id" required><?php foreach ($rooms as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['room_number']) ?></option><?php endforeach; ?></select></div>
  <div><label>From</label><input type="date" name="start_date" required></div>
  <div><label>Last blocked night</label><input type="date" name="end_date" required></div>
  <div><label>Reason</label><input name="reason" placeholder="Renovation, owner stay"></div>
  <div><button class="btn btn-gold btn-sm" type="submit">Block room</button></div>
</form>
<table>
  <thead><tr><th>Room</th><th>From</th><th>Last blocked night</th><th>Reason</th><th></th></tr></thead>
  <tbody>
  <?php if (!$blocks): ?><tr><td colspan="5" class="muted">No upcoming blocks.</td></tr><?php endif; ?>
  <?php foreach ($blocks as $b): ?>
    <tr><td><strong><?= e($b['room_number']) ?></strong></td><td><?= e($b['start_date']) ?></td><td><?= e(date('Y-m-d', strtotime($b['end_date'] . ' -1 day'))) ?></td><td><?= e($b['reason']) ?></td>
      <td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
        <button class="btn btn-outline btn-sm" style="color:var(--gold-deep)">Remove</button></form></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
