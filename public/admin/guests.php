<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('guests.view');
$q = trim($_GET['q'] ?? '');
$like = '%' . $q . '%';
$st = db()->prepare(
    "SELECT g.id, g.first_name, g.last_name, g.email, g.phone, g.vip_level,
            COUNT(r.id) AS stays, MAX(r.check_out) AS last_stay
     FROM guests g LEFT JOIN reservations r ON r.guest_id = g.id
     WHERE g.deleted_at IS NULL AND (:q1 = '' OR g.last_name LIKE :l1 OR g.first_name LIKE :l2 OR g.email LIKE :l3 OR g.phone LIKE :l4)
     GROUP BY g.id ORDER BY g.last_name, g.first_name LIMIT 300"
);
$st->execute([':q1' => $q, ':l1' => $like, ':l2' => $like, ':l3' => $like, ':l4' => $like]);
$guests = $st->fetchAll();
admin_header('Guests', 'guests');
?>
<form method="get" class="inline-form" style="margin-bottom:22px">
  <div><label>Search</label><input name="q" value="<?= e($q) ?>" placeholder="Name, email or phone"></div>
  <div><button class="btn btn-dark btn-sm" type="submit">Search</button></div>
</form>
<table>
  <thead><tr><th>Name</th><th>Contact</th><th>VIP</th><th>Stays</th><th>Last stay</th><th></th></tr></thead>
  <tbody>
  <?php if (!$guests): ?><tr><td colspan="6" class="muted">No guests found.</td></tr><?php endif; ?>
  <?php foreach ($guests as $g): ?>
    <tr>
      <td><strong><?= e($g['first_name'] . ' ' . $g['last_name']) ?></strong></td>
      <td><?= e($g['email']) ?><br><small class="muted"><?= e($g['phone']) ?></small></td>
      <td><?= (int)$g['vip_level'] ?></td>
      <td><?= (int)$g['stays'] ?></td>
      <td><?= e($g['last_stay'] ?: '-') ?></td>
      <td><a class="link-gold" href="<?= url('admin/guest.php?id=' . (int)$g['id']) ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
