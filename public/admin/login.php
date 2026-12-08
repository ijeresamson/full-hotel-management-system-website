<?php
require __DIR__ . '/../../includes/bootstrap.php';
if (current_user()) {
    redirect(url('admin/index.php'));
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL');
    $st->execute([$email]);
    $user = $st->fetch();
    $locked = $user && $user['locked_until'] && strtotime($user['locked_until'] . ' UTC') > time();

    if ($user && !$locked && password_verify($_POST['password'] ?? '', $user['password_hash']) && $user['is_active']) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $pdo->prepare('UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?')
            ->execute([$user['id']]);
        redirect(url('admin/index.php'));
    }
    if ($user) {
        // Lock the account for 15 minutes after 5 failed attempts.
        $fails = (int)$user['failed_logins'] + 1;
        $lock = $fails >= 5 ? gmdate('Y-m-d H:i:s', time() + 900) : null;
        $pdo->prepare('UPDATE users SET failed_logins = ?, locked_until = ? WHERE id = ?')
            ->execute([$fails >= 5 ? 0 : $fails, $lock, $user['id']]);
    }
    $error = $locked ? 'Too many attempts. Try again in 15 minutes.' : 'Invalid email or password.';
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Staff Login | <?= e(SITE_NAME) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600&family=Montserrat:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body>
<div class="login-wrap">
  <form class="login-card" method="post" data-validate>
    <?= csrf_field() ?>
    <div class="brand" style="color:var(--gold-deep);text-align:center;font-size:2rem"><?= e(SITE_NAME) ?></div>
    <p class="muted center" style="margin:6px 0 28px">Staff portal</p>
    <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
    <label>Email</label><input type="email" name="email" required style="margin-bottom:18px">
    <label>Password</label><input type="password" name="password" required style="margin-bottom:26px">
    <button class="btn btn-gold btn-block" type="submit">Sign In</button>
  </form>
</div>
<script src="<?= url('assets/js/main.js') ?>"></script>
</body>
</html>
