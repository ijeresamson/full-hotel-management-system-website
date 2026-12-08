<?php
function public_header(string $title, string $active = ''): void
{
    $nav = [
        ['index.php', 'home', 'Home'],
        ['about.php', 'about', 'About'],
        ['rooms.php', 'rooms', 'Rooms & Suites'],
        ['pool.php', 'pool', 'Pool'],
        ['services.php', 'services', 'Services'],
        ['gallery.php', 'gallery', 'Gallery'],
        ['contact.php', 'contact', 'Contact'],
    ];
    $flash = flash_get();
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | <?= e(SITE_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Montserrat:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
<link rel="stylesheet" href="<?= url('assets/css/account.css') ?>">
</head>
<body>
<header class="site-header">
  <div class="container nav-wrap">
    <a class="brand" href="<?= url('index.php') ?>"><?= e(SITE_NAME) ?></a>
    <nav class="nav">
      <?php foreach ($nav as [$file, $key, $label]): ?>
        <a href="<?= url($file) ?>" class="<?= $active === $key ? 'active' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
      <?php if (guest_logged_in()): ?>
        <a href="<?= url('account/index.php') ?>" class="<?= $active === 'account' ? 'active' : '' ?>">My bookings</a>
        <a class="btn btn-outline btn-sm" href="<?= url('account/logout.php') ?>">Log out</a>
      <?php else: ?>
        <a class="btn btn-outline btn-sm" href="<?= url('account/login.php') ?>">Guest login</a>
      <?php endif; ?>
      <a class="btn btn-gold btn-sm" href="<?= url('book.php') ?>">Book Now</a>
    </nav>
    <button class="menu-toggle" aria-label="Open menu" aria-expanded="false">&#9776;</button>
  </div>
</header>
<main>
<?php if ($flash): ?>
  <div class="container"><div class="flash flash-<?= e($flash['t']) ?>"><?= e($flash['m']) ?></div></div>
<?php endif; ?>
<?php
}

function public_footer(): void
{
    ?>
</main>
<footer class="site-footer">
  <div class="container footer-grid">
    <div>
      <a class="brand" href="<?= url('index.php') ?>"><?= e(SITE_NAME) ?></a>
      <p class="muted" style="color:#a9a398;max-width:320px;margin-top:12px">Where every stay is a golden memory.</p>
    </div>
    <div>
      <h4>Explore</h4>
      <ul><li><a href="<?= url('rooms.php') ?>">Rooms &amp; Suites</a></li><li><a href="<?= url('about.php') ?>">Our Story</a></li><li><a href="<?= url('pool.php') ?>">Swimming pool</a></li><li><a href="<?= url('services.php') ?>">Our services</a></li><li><a href="<?= url('gallery.php') ?>">Gallery</a></li></ul>
    </div>
    <div>
      <h4>Guests</h4>
      <ul><li><a href="<?= url('book.php') ?>">Book a Stay</a></li><li><a href="<?= url('index.php#check-booking') ?>">Check my booking</a></li><li>Check-in 2:00 PM</li><li>Check-out 12:00 PM</li></ul>
    </div>
    <div>
      <h4>Contact</h4>
      <ul><li><a href="<?= url('contact.php') ?>">Send a message</a></li><li>reservations@example.com</li><li>+234 000 000 0000</li></ul>
    </div>
  </div>
  <div class="container copy"><span>&copy; <?= date('Y') ?> <?= e(SITE_NAME) ?>. All rights reserved.</span></div>
</footer>
<script src="<?= url('assets/js/main.js') ?>"></script>
</body>
</html>
<?php
}

function admin_header(string $title, string $active): void
{
    $links = [
        ['index.php', 'dashboard', 'Dashboard', 'dashboard.view'],
        ['reservations.php', 'reservations', 'Reservations', 'reservations.view'],
        ['guests.php', 'guests', 'Guests', 'guests.view'],
        ['rooms.php', 'rooms', 'Rooms', 'rooms.view'],
        ['room-types.php', 'room-types', 'Room types', 'rooms.manage'],
        ['room-blocks.php', 'room-blocks', 'Room blocks', 'rooms.manage'],
        ['rates.php', 'rates', 'Seasonal rates', 'rooms.manage'],
        ['services.php', 'services', 'Services', 'rooms.manage'],
        ['housekeeping.php', 'housekeeping', 'Housekeeping', 'housekeeping.manage'],
        ['maintenance.php', 'maintenance', 'Maintenance', 'maintenance.manage'],
        ['payments.php', 'payments', 'Payments', 'payments.view'],
        ['messages.php', 'messages', 'Guest messages', 'content.manage'],
        ['reports.php', 'reports', 'Reports', 'reports.view'],
        ['staff.php', 'staff', 'Staff', 'staff.view'],
        ['taxes.php', 'taxes', 'Taxes & VAT', 'settings.manage'],
        ['settings.php', 'settings', 'Settings', 'settings.manage'],
        ['audit.php', 'audit', 'Audit log', 'settings.manage'],
        ['profile.php', 'profile', 'My account', 'dashboard.view'],
    ];
    $flash = flash_get();
    $user = current_user();
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | Staff</title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;600;700&family=Montserrat:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body>
<div class="admin-wrap">
  <aside class="admin-side">
    <span class="brand"><?= e(SITE_NAME) ?></span>
    <?php foreach ($links as [$file, $key, $label, $perm]): if (!user_can($perm)) continue; ?>
      <a href="<?= url('admin/' . $file) ?>" class="<?= $active === $key ? 'active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    <a href="<?= url('admin/logout.php') ?>" style="margin-top:28px;opacity:.7">Sign out</a>
    <p class="muted-small" style="color:#8d8880;margin-top:20px"><?= e($user['first_name'] ?? '') ?> &middot; <?= e($user['role'] ?? '') ?></p>
  </aside>
  <div class="admin-main">
    <?php if ($flash): ?><div class="flash flash-<?= e($flash['t']) ?>"><?= e($flash['m']) ?></div><?php endif; ?>
    <h1><?= e($title) ?></h1>
<?php
}

function admin_footer(): void
{
    echo "  </div>\n</div>\n<script src=\"" . url('assets/js/main.js') . "\"></script>\n</body>\n</html>\n";
}
