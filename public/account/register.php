<?php
require __DIR__ . '/../../includes/bootstrap.php';
if (guest_logged_in()) redirect(url('account/index.php'));

$error = '';
$v = ['first_name' => '', 'last_name' => '', 'email' => '', 'phone' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (array_keys($v) as $k) $v[$k] = trim((string)($_POST[$k] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['password_confirm'] ?? '');
    $email = strtolower($v['email']);
    $pdo = db();
    if ($v['first_name'] === '' || $v['last_name'] === '') {
        $error = 'Please enter your first and last name.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($pass) < 8) {
        $error = 'Your password must be at least 8 characters.';
    } elseif ($pass !== $confirm) {
        $error = 'The two passwords do not match.';
    } else {
        $check = $pdo->prepare('SELECT id FROM guest_accounts WHERE email = ?');
        $check->execute([$email]);
        if ($check->fetch()) {
            $error = 'An account already exists with this email. Please log in instead.';
        } else {
            $pdo->prepare('INSERT INTO guest_accounts (email, password_hash, first_name, last_name, phone) VALUES (?, ?, ?, ?, ?)')
                ->execute([$email, password_hash($pass, PASSWORD_DEFAULT), $v['first_name'], $v['last_name'], $v['phone']]);
            guest_login_session((int)$pdo->lastInsertId());
            redirect(url('account/index.php?welcome=1'));
        }
    }
}

public_header('Create account', 'account');
?>
<section class="auth">
  <div class="auth-visual">
    <div>
      <span class="auth-kicker">Join us</span>
      <h1>Create your account</h1>
      <p>Your bookings, invoices and preferences in one place. Booking again takes seconds.</p>
      <ul class="auth-points">
        <li>Every booking you make is saved to your account</li>
        <li>Download invoices at any time</li>
        <li>Your details are filled in for future stays</li>
      </ul>
    </div>
  </div>
  <div class="auth-panel">
    <div class="auth-card">
      <h2>Sign up</h2>
      <p class="sub">It only takes a minute.</p>
      <?php if ($error): ?><div class="auth-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <div class="auth-row">
          <div><label for="fn">First name</label><input id="fn" name="first_name" required value="<?= e($v['first_name']) ?>"></div>
          <div><label for="ln">Last name</label><input id="ln" name="last_name" required value="<?= e($v['last_name']) ?>"></div>
        </div>
        <label for="em">Email address</label>
        <input id="em" type="email" name="email" required autocomplete="email" value="<?= e($v['email']) ?>">
        <label for="ph">Phone (optional)</label>
        <input id="ph" name="phone" autocomplete="tel" value="<?= e($v['phone']) ?>">
        <label for="pw">Password (at least 8 characters)</label>
        <input id="pw" type="password" name="password" required minlength="8" autocomplete="new-password">
        <label for="pc">Confirm password</label>
        <input id="pc" type="password" name="password_confirm" required minlength="8" autocomplete="new-password">
        <button class="btn btn-gold btn-block" type="submit">Create my account</button>
      </form>
      <p class="auth-note">Already registered? <a href="<?= e(url('account/login.php')) ?>">Log in</a></p>
    </div>
  </div>
</section>
<?php public_footer(); ?>
