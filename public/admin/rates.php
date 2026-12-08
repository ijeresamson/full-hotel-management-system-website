<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('rooms.manage');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM seasonal_rates WHERE id = ?')->execute([$id]);
        audit('rate.deleted', 'seasonal_rate', $id);
        flash_set('Rate removed.');
        redirect(url('admin/rates.php'));
    }

    $typeId = (int)($_POST['room_type_id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $start = $_POST['start_date'] ?? '';
    $end = $_POST['end_date'] ?? '';
    $price = round((float)($_POST['price'] ?? -1), 2);
    $priority = max(1, min(255, (int)($_POST['priority'] ?? 1)));
    if ($name === '' || !valid_date_pair($start, $end) || $end < $start || $price < 0 || $typeId < 1) {
        flash_set('Check the name, dates (end on or after start) and price.', 'error');
    } elseif ($action === 'update' && $id) {
        $pdo->prepare('UPDATE seasonal_rates SET room_type_id=?, name=?, start_date=?, end_date=?, price=?, priority=? WHERE id=?')
            ->execute([$typeId, $name, $start, $end, $price, $priority, $id]);
        audit('rate.updated', 'seasonal_rate', $id, null, ['price' => $price]);
        flash_set('Rate updated.');
    } else {
        $pdo->prepare('INSERT INTO seasonal_rates (room_type_id, name, start_date, end_date, price, priority, is_active) VALUES (?,?,?,?,?,?,1)')
            ->execute([$typeId, $name, $start, $end, $price, $priority]);
        audit('rate.created', 'seasonal_rate', (int)$pdo->lastInsertId(), null, ['price' => $price]);
        flash_set('Seasonal rate added. The higher priority wins where periods overlap.');
    }
    redirect(url('admin/rates.php'));
}

$rates = $pdo->query(
    'SELECT s.*, t.name AS type_name FROM seasonal_rates s JOIN room_types t ON t.id = s.room_type_id
     WHERE s.end_date >= CURDATE() ORDER BY s.start_date, t.name'
)->fetchAll();
$types = $pdo->query('SELECT id, name, base_price FROM room_types WHERE deleted_at IS NULL ORDER BY sort_order')->fetchAll();

admin_header('Seasonal rates', 'rates');
?>
<div class="panel-inline">
  <form method="post" class="inline-form">
    <?= csrf_field() ?>
    <div><label>Room type</label><select name="room_type_id" required><?php foreach ($types as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?> (base <?= money($t['base_price']) ?>)</option><?php endforeach; ?></select></div>
    <div><label>Name</label><input name="name" required placeholder="Festive peak"></div>
    <div><label>From</label><input type="date" name="start_date" required></div>
    <div><label>To</label><input type="date" name="end_date" required></div>
    <div><label>Nightly price</label><input type="number" step="0.01" min="0" name="price" required style="width:140px"></div>
    <div><label>Priority</label><input type="number" min="1" max="255" name="priority" value="1" style="width:90px"></div>
    <div><button class="btn btn-gold btn-sm" type="submit">+ Add rate</button></div>
  </form>
</div>

<?php foreach ($rates as $r): ?>
  <form method="post" id="rate-<?= (int)$r['id'] ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="update"></form>
<?php endforeach; ?>
<table>
  <thead><tr><th>Room type</th><th>Name</th><th>From</th><th>To</th><th>Nightly</th><th>Priority</th><th>Actions</th></tr></thead>
  <tbody>
  <?php if (!$rates): ?><tr><td colspan="7" class="muted">No upcoming rates yet.</td></tr><?php endif; ?>
  <?php foreach ($rates as $r): $f = 'form="rate-' . (int)$r['id'] . '"'; ?>
    <tr>
      <td><select <?= $f ?> name="room_type_id"><?php foreach ($types as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)$r['room_type_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></td>
      <td><input <?= $f ?> name="name" value="<?= e($r['name']) ?>" required></td>
      <td><input <?= $f ?> type="date" name="start_date" value="<?= e($r['start_date']) ?>" required></td>
      <td><input <?= $f ?> type="date" name="end_date" value="<?= e($r['end_date']) ?>" required></td>
      <td><input <?= $f ?> type="number" step="0.01" min="0" name="price" value="<?= e($r['price']) ?>" required style="width:130px"></td>
      <td><input <?= $f ?> type="number" min="1" max="255" name="priority" value="<?= (int)$r['priority'] ?>" style="width:80px"></td>
      <td class="row-actions">
        <button <?= $f ?> class="btn btn-dark btn-sm">Save</button>
        <form method="post" style="display:inline" data-confirm="Remove this rate?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <button class="btn btn-danger btn-sm">Delete</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
