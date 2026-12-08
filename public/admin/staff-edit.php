<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('staff.view');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$errors = [];
$roles = db()->query('SELECT id, slug, name FROM roles WHERE slug <> "guest" ORDER BY name')->fetchAll();

$member = [
    'first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '',
    'role_id' => $roles[0]['id'] ?? 0, 'is_active' => 1,
];
if ($id) {
    $st = db()->prepare('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL');
    $st->execute([$id]);
    $found = $st->fetch();
    if (!$found) {
        http_response_code(404);
        exit('Staff member not found.');
    }
    $member = $found;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require_perm('staff.manage');
    $in = [
        'first_name' => trim($_POST['first_name'] ?? ''),
        'last_name'  => trim($_POST['last_name'] ?? ''),
        'email'      => strtolower(trim($_POST['email'] ?? '')),
        'phone'      => trim($_POST['phone'] ?? ''),
        'role_id'    => (int)($_POST['role_id'] ?? 0),
        'is_active'  => isset($_POST['is_active']) ? 1 : 0,
    ];
    $password = $_POST['password'] ?? '';
    $roleSlug = null;
    foreach ($roles as $r) { if ((int)$r['id'] === $in['role_id']) $roleSlug = $r['slug']; }

    if ($in['first_name'] === '' || $in['last_name'] === '') $errors[] = 'Enter first and last name.';
    if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    if ($roleSlug === null) $errors[] = 'Choose a role.';
    if (!$id && strlen($password) < 10) $errors[] = 'New accounts need a password of at least 10 characters.';
    if ($id && $password !== '' && strlen($password) < 10) $errors[] = 'A new password must be at least 10 characters.';

    $dup = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
    $dup->execute([$in['email'], $id]);
    if ((int)$dup->fetchColumn() > 0) $errors[] = 'Another account already uses that email.';

    // Protect against locking everyone out.
    $editingSelf = $id && $id === (int)current_user()['id'];
    if ($editingSelf && ($roleSlug !== 'admin' || !$in['is_active'])) {
        $errors[] = 'You cannot remove your own admin access or deactivate yourself.';
    }
    $wasAdmin = $id && db()->query("SELECT r.slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=" . (int)$id)->fetchColumn() === 'admin';
    if ($id && $wasAdmin && ($roleSlug !== 'admin' || !$in['is_active']) && count_active_admins() <= 1) {
        $errors[] = 'At least one active administrator must remain.';
    }

    if (!$errors) {
        if ($id) {
            db()->prepare('UPDATE users SET first_name=?, last_name=?, email=?, phone=?, role_id=?, is_active=? WHERE id=?')
                ->execute([$in['first_name'], $in['last_name'], $in['email'], $in['phone'] ?: null, $in['role_id'], $in['is_active'], $id]);
            if ($password !== '') {
                db()->prepare('UPDATE users SET password_hash=?, failed_logins=0, locked_until=NULL WHERE id=?')
                    ->execute([new_password_hash($password), $id]);
            }
            audit('staff.updated', 'user', $id, null, ['role' => $roleSlug, 'active' => $in['is_active']]);
            flash_set('Staff member updated.');
        } else {
            db()->prepare('INSERT INTO users (role_id, first_name, last_name, email, phone, password_hash, is_active) VALUES (?,?,?,?,?,?,?)')
                ->execute([$in['role_id'], $in['first_name'], $in['last_name'], $in['email'], $in['phone'] ?: null, new_password_hash($password), $in['is_active']]);
            $newId = (int)db()->lastInsertId();
            audit('staff.created', 'user', $newId, null, ['role' => $roleSlug]);
            flash_set('Staff member added. Share their password with them securely.');
        }
        redirect(url('admin/staff.php'));
    }
    $member = array_merge($member, $in);
}

admin_header($id ? 'Edit staff member' : 'Add staff member', 'staff');
?>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" class="panel" style="max-width:720px">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)$id ?>">
  <div class="form-grid">
    <div><label>First name</label><input name="first_name" required value="<?= e($member['first_name']) ?>"></div>
    <div><label>Last name</label><input name="last_name" required value="<?= e($member['last_name']) ?>"></div>
    <div><label>Email (used to sign in)</label><input type="email" name="email" required value="<?= e($member['email']) ?>"></div>
    <div><label>Phone</label><input name="phone" value="<?= e($member['phone']) ?>"></div>
    <div><label>Role</label>
      <select name="role_id" required>
        <?php foreach ($roles as $r): ?><option value="<?= (int)$r['id'] ?>" <?= (int)$member['role_id'] === (int)$r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div><label>Password <?= $id ? '(leave blank to keep)' : '' ?></label><input type="password" name="password" <?= $id ? '' : 'required' ?> minlength="10"></div>
    <div class="full"><label><input type="checkbox" name="is_active" value="1" style="width:auto" <?= $member['is_active'] ? 'checked' : '' ?>> Active (can sign in)</label></div>
    <div class="full"><button class="btn btn-gold" type="submit">Save</button> <a class="link-gold" href="<?= url('admin/staff.php') ?>" style="margin-left:14px">Cancel</a></div>
  </div>
</form>
<div class="role-help">
  <h4>What each role can do</h4>
  <ul>
    <li><strong>Administrator:</strong> everything, including staff accounts, settings, taxes and the audit log.</li>
    <li><strong>Manager:</strong> runs daily operations: bookings, rooms, rates, services, refunds, reports and guest messages. Cannot manage staff or settings.</li>
    <li><strong>Receptionist:</strong> front desk: bookings (create, edit, confirm, check in and out, cancel), guests, room status, recording payments, and guest messages.</li>
    <li><strong>Housekeeping:</strong> room cleaning tasks, room status and cleanliness, and maintenance requests.</li>
    <li><strong>Accountant:</strong> payments, refunds, invoices, bookings (view only) and reports.</li>
  </ul>
</div>
<?php admin_footer(); ?>
