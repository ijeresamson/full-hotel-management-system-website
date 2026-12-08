<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('dashboard.view');
$me = current_user();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$me['id']]);
    $hash = $st->fetchColumn();
    $current = $_POST['current'] ?? '';
    $new = $_POST['new'] ?? '';
    if (!password_verify($current, $hash)) $errors[] = 'Your current password is incorrect.';
    if (strlen($new) < 10) $errors[] = 'The new password must be at least 10 characters.';
    if ($new !== ($_POST['confirm'] ?? '')) $errors[] = 'The new passwords do not match.';
    if (!$errors) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([new_password_hash($new), $me['id']]);
        audit('account.password_changed', 'user', (int)$me['id']);
        flash_set('Password changed.');
        redirect(url('admin/profile.php'));
    }
}

admin_header('My account', 'profile');
?>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>
<div class="panel" style="max-width:520px">
  <p class="muted">Signed in as <strong><?= e($me['first_name'] . ' ' . $me['last_name']) ?></strong> (<?= e($me['email']) ?>), role: <?= e($me['role']) ?></p>
  <form method="post" style="margin-top:18px">
    <?= csrf_field() ?>
    <label>Current password</label><input type="password" name="current" required style="margin-bottom:14px">
    <label>New password (10+ characters)</label><input type="password" name="new" minlength="10" required style="margin-bottom:14px">
    <label>Confirm new password</label><input type="password" name="confirm" minlength="10" required style="margin-bottom:20px">
    <button class="btn btn-gold" type="submit">Change password</button>
  </form>
</div>
<?php admin_footer(); ?>
