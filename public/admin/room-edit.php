<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('rooms.manage');
$pdo = db();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare('SELECT * FROM rooms WHERE id = ? AND deleted_at IS NULL');
$st->execute([$id]);
$room = $st->fetch();
if (!$room) { http_response_code(404); exit('Room not found.'); }
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $number = strtoupper(trim($_POST['room_number'] ?? ''));
    $typeId = (int)($_POST['room_type_id'] ?? 0);
    $floor = (int)($_POST['floor'] ?? 1);
    $notes = trim($_POST['notes'] ?? '') ?: null;
    $dup = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE room_number = ? AND id <> ?');
    $dup->execute([$number, $id]);
    if ($number === '') $errors[] = 'Enter a room number.';
    if ((int)$dup->fetchColumn() > 0) $errors[] = 'Room ' . $number . ' already exists.';
    if ($typeId < 1) $errors[] = 'Choose a room type.';
    if ($typeId >= 1 && $typeId !== (int)$room['room_type_id']) {
        $tu = $pdo->prepare('SELECT name, units FROM room_types WHERE id = ? AND deleted_at IS NULL');
        $tu->execute([$typeId]);
        $tt = $tu->fetch();
        $cu = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE room_type_id = ? AND deleted_at IS NULL');
        $cu->execute([$typeId]);
        if ($tt && (int)$cu->fetchColumn() >= (int)$tt['units']) {
            $errors[] = $tt['name'] . ' already has all ' . (int)$tt['units'] . ' of its rooms numbered. Increase its room count on the Room types page first.';
        }
    }

    if (!$errors) {
        $pdo->prepare('UPDATE rooms SET room_number = ?, room_type_id = ?, floor = ?, notes = ? WHERE id = ?')
            ->execute([$number, $typeId, $floor, $notes, $id]);
        audit('room.edited', 'room', $id, ['room_number' => $room['room_number']], ['room_number' => $number, 'type' => $typeId]);
        flash_set('Room ' . $number . ' saved.');
        redirect(url('admin/rooms.php'));
    }
    $room = array_merge($room, ['room_number' => $number, 'room_type_id' => $typeId, 'floor' => $floor, 'notes' => $notes]);
}

$types = $pdo->query('SELECT id, name, base_price FROM room_types WHERE deleted_at IS NULL ORDER BY sort_order')->fetchAll();
admin_header('Edit room ' . $room['room_number'], 'rooms');
?>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" class="panel" style="max-width:620px">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)$id ?>">
  <div class="form-grid">
    <div><label>Room number</label><input name="room_number" required maxlength="10" value="<?= e($room['room_number']) ?>"></div>
    <div><label>Floor</label><input type="number" name="floor" min="0" max="60" value="<?= (int)$room['floor'] ?>"></div>
    <div class="full"><label>Room type (sets the price)</label>
      <select name="room_type_id" required><?php foreach ($types as $t): ?>
        <option value="<?= (int)$t['id'] ?>" <?= (int)$room['room_type_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?> — <?= money($t['base_price']) ?>/night</option>
      <?php endforeach; ?></select>
    </div>
    <div class="full"><label>Internal notes</label><textarea name="notes"><?= e($room['notes']) ?></textarea></div>
    <div class="full form-actions"><button class="btn btn-gold" type="submit">Save room</button>
      <a class="link-gold" href="<?= url('admin/rooms.php') ?>">Cancel</a></div>
  </div>
</form>
<?php admin_footer(); ?>
