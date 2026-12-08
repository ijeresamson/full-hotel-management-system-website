<?php
// Environment settings. Set real values with environment variables in production.
date_default_timezone_set('UTC');

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'hotel_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

define('APP_ENV', getenv('APP_ENV') ?: 'production');   // set to 'production' when live
define('SITE_NAME', 'Grand Hotel & Resort');
define('CURRENCY', '₦');
define('CURRENCY_CODE', 'NGN');
define('BASE_URL', 'http://localhost/My_project/grand-hotel/public');                    // e.g. '/grand/public' if not at docroot

// Paystack (Nigeria). Leave empty to use the built-in test mode.
define('PAYSTACK_SECRET_KEY', getenv('PAYSTACK_SECRET_KEY') ?: '');
define('PAYSTACK_PUBLIC_KEY', getenv('PAYSTACK_PUBLIC_KEY') ?: '');

// Secret used to sign booking links. Replace with a long random string.
define('APP_KEY', getenv('APP_KEY') ?: 'change-this-to-a-long-random-secret-string');

// Public address of the website, used in emails (e.g. https://www.yourhotel.com/public).
// Leave empty on a local XAMPP install to detect it automatically.
define('SITE_URL', getenv('SITE_URL') ?: 'http://localhost/My_project/grand-hotel/public');

// Email sending (Mailtrap sandbox for testing; change these to your live SMTP details later).
// MAIL_DRIVER 'smtp' is used when PHPMailer is not installed; PHPMailer is used automatically when vendor/ exists.
define('MAIL_DRIVER', getenv('MAIL_DRIVER') ?: 'smtp');
define('MAIL_HOST', getenv('MAIL_HOST') ?: 'sandbox.smtp.mailtrap.io');
define('MAIL_PORT', (int)(getenv('MAIL_PORT') ?: 587));          // 587 uses STARTTLS
define('MAIL_USER', getenv('MAIL_USER') ?: '6024dfc404183e');
define('MAIL_PASS', getenv('MAIL_PASS') ?: 'eb1aedf9749db5');
define('MAIL_FROM', getenv('MAIL_FROM') ?: 'support@Grandhotel.com'); // must be an email address
define('MAIL_FROM_NAME', SITE_NAME);
