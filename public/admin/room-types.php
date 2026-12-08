<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('rooms.view');
$pdo = db();
$canManage = user_can('rooms.manage');

// Quick price change from the list
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'price') {
    csrf_check();
    if (!$canManage) deny_access('rooms.manage');
    $price = round((float)($_POST['base_price'] ?? -1), 2);
    if ($price < 0) {
        flash_set('Enter a price of 0 or more.', 'error');
    } else {
        $old = $pdo->prepare('SELECT base_price FROM room_types WHERE id = ?');
        $old->execute([(int)$_POST['id']]);
        $before = $old->fetchColumn();
        $pdo->prepare('UPDATE room_types SET base_price = ? WHERE id = ?')->execute([$price, (int)$_POST['id']]);
        audit('room_type.price_changed', 'room_type', (int)$_POST['id'], ['price' => $before], ['price' => $price]);
        flash_set('Price updated. Existing bookings keep the price they were made at.');
    }
    redirect(url('admin/room-types.php'));
}

$types = $pdo->query(
    "SELECT t.*,
        (SELECT COUNT(*) FROM rooms r
          WHERE r.room_type_id = t.id AND r.deleted_at IS NULL) AS assigned_count,
        (SELECT COUNT(*) FROM rooms fr
          WHERE fr.room_type_id = t.id AND fr.deleted_at IS NULL
            AND fr.id NOT IN (
                SELECT rr.room_id FROM reservation_rooms rr
                JOIN reservations rs ON rs.id = rr.reservation_id
                WHERE rr.room_id IS NOT NULL AND rr.is_active = 1
                  AND rs.status IN ('confirmed', 'checked_in')
                  AND rr.check_in <= UTC_DATE() AND rr.check_out > UTC_DATE()
            )) AS free_tonight,
        (SELECT COUNT(*) FROM room_type_images i WHERE i.room_type_id = t.id) AS photo_count
     FROM room_types t
     WHERE t.deleted_at IS NULL
     ORDER BY t.sort_order, t.name"
)->fetchAll();

admin_header('Room types', 'room-types');
?>
<?php if ($canManage): ?>
<p style="margin-bottom:18px"><a class="btn btn-gold btn-sm" href="<?= url('admin/room-type.php') ?>">+ New room type</a></p>
<?php endif; ?>
<table>
  <thead><tr><th>Room type</th><th>Price per night</th><th>Guests</th><th>Rooms (free tonight)</th><th>Photos</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php if (!$types): ?><tr><td colspan="7" class="muted">No room types yet.</td></tr><?php endif; ?>
  <?php foreach ($types as $t): ?>
    <tr>
      <td>
        <div class="type-cell">
          <?php if ($t['cover_image']): ?><img class="thumb" src="<?= url('assets/' . e($t['cover_image'])) ?>" alt=""><?php else: ?><span class="thumb thumb-empty">No photo</span><?php endif; ?>
          <div><strong><?= e($t['name']) ?></strong><br><small class="muted"><?= e($t['slug']) ?></small></div>
        </div>
      </td>
      <td>
        <?php if ($canManage): ?>
        <form method="post" class="price-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="price">
          <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
          <span><?= e(CURRENCY) ?></span>
          <input type="number" step="0.01" min="0" name="base_price" value="<?= e($t['base_price']) ?>" aria-label="Price for <?= e($t['name']) ?>">
          <button class="btn btn-dark btn-sm">Save price</button>
        </form>
        <?php else: ?>
          <strong><?= money($t['base_price']) ?></strong>
        <?php endif; ?>
      </td>
      <td><?= (int)$t['max_adults'] ?> adults / <?= (int)$t['max_children'] ?> children</td>
     <td>
  <div><strong><?= (int)($t['units'] ?? 0) ?></strong> rooms in hotel</div>
  <small class="muted"><?= (int)($t['assigned_count'] ?? 0) ?> numbered · <?= (int)($t['free_tonight'] ?? 0) ?> free tonight</small>
</td>
      <td><?= (int)$t['photo_count'] ?></td>
      <td><?= $t['is_active'] ? '<span class="badge confirmed">Live</span>' : '<span class="badge cancelled">Hidden</span>' ?></td>
      <td><a class="link-gold" href="<?= url('admin/room-type.php?id=' . (int)$t['id']) ?>"><?= $canManage ? 'Edit' : 'View' ?></a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
