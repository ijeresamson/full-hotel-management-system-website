<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('guests.view');
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require_perm('guests.manage');
    $pdo->prepare(
        'UPDATE guests SET phone=?, email=?, nationality=?, id_type=?, id_number=?, address=?, city=?, country=?,
                           preferences=?, vip_level=?, notes=? WHERE id=?'
    )->execute([
        trim($_POST['phone'] ?? '') ?: null, trim($_POST['email'] ?? '') ?: null,
        trim($_POST['nationality'] ?? '') ?: null, $_POST['id_type'] ?: null, trim($_POST['id_number'] ?? '') ?: null,
        trim($_POST['address'] ?? '') ?: null, trim($_POST['city'] ?? '') ?: null, trim($_POST['country'] ?? '') ?: null,
        trim($_POST['preferences'] ?? '') ?: null, max(0, min(9, (int)($_POST['vip_level'] ?? 0))),
        trim($_POST['notes'] ?? '') ?: null, $id,
    ]);
    audit('guest.updated', 'guest', $id);
    flash_set('Guest details saved.');
    redirect(url('admin/guest.php?id=' . $id));
}

$st = $pdo->prepare('SELECT * FROM guests WHERE id = ? AND deleted_at IS NULL');
$st->execute([$id]);
$g = $st->fetch();
if (!$g) { http_response_code(404); exit('Guest not found.'); }
$stays = $pdo->prepare('SELECT id, reference, check_in, check_out, status, total_amount FROM reservations WHERE guest_id = ? ORDER BY check_in DESC');
$stays->execute([$id]);
$stays = $stays->fetchAll();

admin_header($g['first_name'] . ' ' . $g['last_name'], 'guests');
?>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:26px;align-items:start">
  <form method="post" class="panel" style="padding:30px">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <div class="form-grid">
      <div><label>Email</label><input type="email" name="email" value="<?= e($g['email']) ?>"></div>
      <div><label>Phone</label><input name="phone" value="<?= e($g['phone']) ?>"></div>
      <div><label>Nationality</label><input name="nationality" value="<?= e($g['nationality']) ?>"></div>
      <div><label>ID type</label>
        <select name="id_type"><option value="">-</option>
          <?php foreach (['passport','national_id','drivers_license','other'] as $t): ?>
            <option value="<?= $t ?>" <?= $g['id_type'] === $t ? 'selected' : '' ?>><?= e(status_label($t)) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div><label>ID number</label><input name="id_number" value="<?= e($g['id_number']) ?>"></div>
      <div><label>VIP level (0-9)</label><input type="number" min="0" max="9" name="vip_level" value="<?= (int)$g['vip_level'] ?>"></div>
      <div class="full"><label>Address</label><input name="address" value="<?= e($g['address']) ?>"></div>
      <div><label>City</label><input name="city" value="<?= e($g['city']) ?>"></div>
      <div><label>Country</label><input name="country" value="<?= e($g['country']) ?>"></div>
      <div class="full"><label>Preferences</label><textarea name="preferences"><?= e($g['preferences']) ?></textarea></div>
      <div class="full"><label>Internal notes</label><textarea name="notes"><?= e($g['notes']) ?></textarea></div>
      <?php if (user_can('guests.manage')): ?>
      <div class="full"><button class="btn btn-gold" type="submit">Save guest</button></div>
      <?php endif; ?>
    </div>
  </form>
  <div>
    <h2 class="admin-h2" style="font-size:1.4rem"><?= e($g['first_name'] . ' ' . $g['last_name']) ?></h2>
    <p class="muted" style="margin-bottom:18px">Guest since <?= e(substr($g['created_at'], 0, 10)) ?></p>
    <table>
      <thead><tr><th>Reference</th><th>Dates</th><th>Total</th><th>Status</th></tr></thead>
      <tbody>
      <?php if (!$stays): ?><tr><td colspan="4" class="muted">No stays yet.</td></tr><?php endif; ?>
      <?php foreach ($stays as $s): ?>
        <tr><td><a class="link-gold" href="<?= url('admin/reservation.php?id=' . (int)$s['id']) ?>"><?= e($s['reference']) ?></a></td>
            <td><?= e($s['check_in']) ?> &rarr; <?= e($s['check_out']) ?></td><td><?= money($s['total_amount']) ?></td><td><?= badge($s['status']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php admin_footer(); ?>
