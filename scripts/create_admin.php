<?php
// Usage: php scripts/create_admin.php "First Last" you@example.com "StrongPassword"
if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
require __DIR__ . '/../includes/bootstrap.php';
[, $name, $email, $password] = array_pad($argv, 4, null);
if (!$name || !$email || !$password || strlen($password) < 10) {
    exit("Usage: php scripts/create_admin.php \"First Last\" email \"password (10+ chars)\"\n");
}
$parts = explode(' ', trim($name), 2);
$hash = password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
db()->prepare(
    'INSERT INTO users (role_id, first_name, last_name, email, password_hash, email_verified_at)
     VALUES ((SELECT id FROM roles WHERE slug = "admin"), ?, ?, ?, ?, NOW())'
)->execute([$parts[0], $parts[1] ?? '', strtolower($email), $hash]);
echo "Admin created: $email\n";
