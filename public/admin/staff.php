<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('staff.view');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require_perm('staff.manage');
    $id = (int)($_POST['id'] ?? 0);
    $me = current_user()['id'];
    if ($id === (int)$me) {
        flash_set('You cannot deactivate your own account.', 'error');
    } else {
        $active = (int)($_POST['active'] ?? 0) ? 1 : 0;
        db()->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$active, $id]);
        audit('staff.' . ($active ? 'activated' : 'deactivated'), 'user', $id);
        flash_set('Staff account ' . ($active ? 'activated.' : 'deactivated.'));
    }
    redirect(url('admin/staff.php'));
}

$staff = db()->query(
    "SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.is_active, u.last_login_at,
            r.name AS role_name
     FROM users u JOIN roles r ON r.id = u.role_id
     WHERE u.deleted_at IS NULL ORDER BY u.is_active DESC, u.first_name"
)->fetchAll();

admin_header('Staff', 'staff');
?>
<?php if (user_can('staff.manage')): ?>
  <p style="margin-bottom:18px"><a class="btn btn-gold btn-sm" href="<?= url('admin/staff-edit.php') ?>">Add staff member</a></p>
<?php endif; ?>
<table>
  <thead><tr><th>Name</th><th>Role</th><th>Email</th><th>Phone</th><th>Last sign-in (UTC)</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($staff as $s): ?>
    <tr>
      <td><strong><?= e($s['first_name'] . ' ' . $s['last_name']) ?></strong></td>
      <td><?= e($s['role_name']) ?></td>
      <td><?= e($s['email']) ?></td>
      <td><?= e($s['phone']) ?></td>
      <td><?= e($s['last_login_at'] ?: 'Never') ?></td>
      <td><?= $s['is_active'] ? '<span class="badge confirmed">Active</span>' : '<span class="badge cancelled">Inactive</span>' ?></td>
      <td class="row-actions">
        <?php if (user_can('staff.manage')): ?>
          <a class="link-gold" href="<?= url('admin/staff-edit.php?id=' . (int)$s['id']) ?>">Edit</a>
          <form method="post" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
            <input type="hidden" name="active" value="<?= $s['is_active'] ? 0 : 1 ?>">
            <button class="btn btn-outline btn-sm" style="color:var(--gold-deep)"><?= $s['is_active'] ? 'Deactivate' : 'Activate' ?></button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
