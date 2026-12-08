<?php
// Sets (or resets) the password of an existing staff account and clears any lock.
// Usage: php scripts/set_password.php you@gmail.com "NewPassword123"
if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
require __DIR__ . '/../includes/bootstrap.php';

[, $email, $password] = array_pad($argv, 3, null);
if (!$email || !$password || strlen($password) < 10) {
    exit("Usage: php scripts/set_password.php you@gmail.com \"password (10+ characters)\"\n");
}

$email = strtolower(trim($email));
$st = db()->prepare('SELECT id, first_name, role_id FROM users WHERE email = ? AND deleted_at IS NULL');
$st->execute([$email]);
$user = $st->fetch();

if (!$user) {
    exit("No account found for $email.\nCreate one with: php scripts/create_admin.php \"Your Name\" $email \"password\"\n");
}

db()->prepare(
    'UPDATE users SET password_hash = ?, failed_logins = 0, locked_until = NULL, is_active = 1 WHERE id = ?'
)->execute([new_password_hash($password), $user['id']]);

echo "Password updated for $email. The account is active and unlocked.\n";
