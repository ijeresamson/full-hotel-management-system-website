<?php
// Sends a test email using the settings in config/config.php.
// Usage (from the project folder):  php scripts/test_mail.php you@example.com
if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}
require __DIR__ . '/../includes/bootstrap.php';

$to = $argv[1] ?? '';
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    exit("Usage: php scripts/test_mail.php you@example.com\n");
}

$driver = is_file(__DIR__ . '/../vendor/autoload.php') ? 'PHPMailer' : 'built-in SMTP';
echo "Using: $driver (" . MAIL_HOST . ':' . MAIL_PORT . ", sender " . MAIL_FROM . ")\n";

$sent = send_email(
    $to,
    'Test email from ' . SITE_NAME,
    '<div style="font-family:Arial,sans-serif"><h2 style="color:#8c6d12">It works!</h2>'
    . '<p>Your email settings for ' . e(SITE_NAME) . ' are correct.</p></div>'
);

if ($sent) {
    echo "Sent. Check the inbox and the spam folder.\n";
} else {
    echo "Failed.\nReason: " . mail_last_error() . "\n";
    echo "Common fixes:\n";
    echo "  - Use a Gmail App Password in MAIL_PASS (not your normal password).\n";
    echo "  - MAIL_FROM should be the same Gmail address as MAIL_USER.\n";
    echo "  - Enable extension=openssl in C:\\xampp\\php\\php.ini and restart Apache.\n";
}
