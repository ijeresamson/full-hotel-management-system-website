<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_guest();
$acc = guest_account();
$pdo = db();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? 'details';
    if ($action === 'details') {
        $first = trim((string)($_POST['first_name'] ?? ''));
        $last = trim((string)($_POST['last_name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        if ($first === '' || $last === '') {
            $err = 'Please enter your first and last name.';
        } else {
            $pdo->prepare('UPDATE guest_accounts SET first_name = ?, last_name = ?, phone = ? WHERE id = ?')
                ->execute([$first, $last, $phone, $acc['id']]);
            guest_login_session((int)$acc['id']);
            $acc = guest_account();
            $msg = 'Your details have been saved.';
        }
    } elseif ($action === 'password') {
        $st = $pdo->prepare('SELECT password_hash FROM guest_accounts WHERE id = ?');
        $st->execute([$acc['id']]);
        $hash = (string)$st->fetchColumn();
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (!password_verify($current, $hash)) {
            $err = 'Your current password is not correct.';
        } elseif (strlen($new) < 8) {
            $err = 'Your new password must be at least 8 characters.';
        } elseif ($new !== $confirm) {
            $err = 'The new passwords do not match.';
        } else {
            $pdo->prepare('UPDATE guest_accounts SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $acc['id']]);
            $msg = 'Your password has been changed.';
        }
    }
}

public_header('My details', 'account');
?>
<div class="acct-wrap">
  <div class="acct-hero">
    <div><h1>My details</h1><p>Keep your details up to date. They are filled in for every new booking.</p></div>
    <div class="acct-actions"><a class="acct-btn" href="<?= e(url('account/index.php')) ?>">Back to my bookings</a></div>
  </div>

  <?php if ($msg): ?><div class="acct-banner"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="auth-error" style="max-width:820px;margin-bottom:20px"><?= e($err) ?></div><?php endif; ?>

  <form method="post" class="acct-card">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="details">
    <h3 style="margin-top:0">Personal details</h3>
    <div class="acct-form-grid">
      <div><label>First name</label><input name="first_name" required value="<?= e($acc['first_name']) ?>"></div>
      <div><label>Last name</label><input name="last_name" required value="<?= e($acc['last_name']) ?>"></div>
      <div class="full"><label>Email (used to log in and to find your bookings)</label><input value="<?= e($acc['email']) ?>" disabled></div>
      <div class="full"><label>Phone</label><input name="phone" value="<?= e($acc['phone'] ?? '') ?>"></div>
    </div>
    <button class="btn btn-gold" style="margin-top:20px" type="submit">Save details</button>
  </form>

  <form method="post" class="acct-card">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="password">
    <h3 style="margin-top:0">Change password</h3>
    <div class="acct-form-grid">
      <div class="full"><label>Current password</label><input type="password" name="current_password" required autocomplete="current-password"></div>
      <div><label>New password</label><input type="password" name="new_password" required minlength="8" autocomplete="new-password"></div>
      <div><label>Confirm new password</label><input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></div>
    </div>
    <button class="btn btn-dark" style="margin-top:20px" type="submit">Change password</button>
  </form>
</div>
<?php public_footer(); ?>
