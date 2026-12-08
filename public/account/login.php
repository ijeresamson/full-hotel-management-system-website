<?php
require __DIR__ . '/../../includes/bootstrap.php';
if (guest_logged_in()) redirect(url('account/index.php'));

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pass = (string)($_POST['password'] ?? '');
    $st = db()->prepare('SELECT id, password_hash FROM guest_accounts WHERE email = ?');
    $st->execute([$email]);
    $row = $st->fetch();
    if ($row && password_verify($pass, $row['password_hash'])) {
        guest_login_session((int)$row['id']);
        redirect(url('account/index.php'));
    }
    // Same message for a wrong email or a wrong password
    $error = 'That email and password do not match our records.';
}

public_header('Guest login', 'account');
?>
<section class="auth">
  <div class="auth-visual">
    <div>
      <span class="auth-kicker">Guest account</span>
      <h1>Welcome back</h1>
      <p>Sign in to see every stay, manage your bookings, download invoices and book again in a few clicks.</p>
      <ul class="auth-points">
        <li>See upcoming and past stays</li>
        <li>Pay your balance or manage a booking</li>
        <li>Book again with your details filled in</li>
      </ul>
    </div>
  </div>
  <div class="auth-panel">
    <div class="auth-card">
      <h2>Log in</h2>
      <p class="sub">Use the email and password you registered with.</p>
      <?php if ($error): ?><div class="auth-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <label for="email">Email address</label>
        <input id="email" type="email" name="email" required autocomplete="email" value="<?= e($email) ?>">
        <label for="password">Password</label>
        <input id="password" type="password" name="password" required autocomplete="current-password">
        <button class="btn btn-gold btn-block" type="submit">Log in</button>
      </form>
      <p class="auth-note">New here? <a href="<?= e(url('account/register.php')) ?>">Create an account</a></p>
    </div>
  </div>
</section>
<?php public_footer(); ?>
