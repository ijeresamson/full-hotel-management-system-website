<?php
// Sends check-in reminders to guests arriving tomorrow.
// Run once a day, e.g. at 09:00 (see the setup notes).
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run from the command line.'); }
require __DIR__ . '/../includes/bootstrap.php';

$pdo = db();
$rows = $pdo->query(
    "SELECT r.id, r.reference, r.check_in, g.first_name, g.email
     FROM reservations r JOIN guests g ON g.id = r.guest_id
     WHERE r.status = 'confirmed' AND r.check_in = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
       AND r.reminder_sent_at IS NULL AND g.email IS NOT NULL AND g.email <> ''"
)->fetchAll();

$sent = 0;
$failed = 0;
foreach ($rows as $r) {
    $checkInTime = setting('check_in_time', '14:00');
    $address = setting('hotel_address', '');
    $directions = setting('directions', '');
    $phone = setting('hotel_phone', '');
    $link = site_base() . '/lookup.php';

    $html = '<div style="font-family:Arial,sans-serif;max-width:560px">'
        . '<h2 style="color:#b8860b">' . e(SITE_NAME) . '</h2>'
        . '<p>Dear ' . e($r['first_name']) . ',</p>'
        . '<p>We look forward to welcoming you <strong>tomorrow, ' . e($r['check_in']) . '</strong>.</p>'
        . '<p><strong>Booking code:</strong> ' . e($r['reference']) . '<br>'
        . '<strong>Check-in time:</strong> from ' . e($checkInTime) . '</p>'
        . ($address ? '<p><strong>Address:</strong><br>' . nl2br(e($address)) . '</p>' : '')
        . ($directions ? '<p><strong>How to get here:</strong><br>' . nl2br(e($directions)) . '</p>' : '')
        . ($phone ? '<p><strong>Phone:</strong> ' . e($phone) . '</p>' : '')
        . '<p>To view or manage your booking, visit <a href="' . e($link) . '">' . e($link) . '</a> and enter your booking code and email.</p>'
        . '<p>See you soon,<br>' . e(SITE_NAME) . '</p></div>';

    if (send_email($r['email'], 'Your stay starts tomorrow: ' . SITE_NAME, $html)) {
        $pdo->prepare('UPDATE reservations SET reminder_sent_at = NOW() WHERE id = ?')->execute([$r['id']]);
        $sent++;
    } else {
        $failed++;
        echo 'Could not send to ' . $r['email'] . ' (' . $r['reference'] . "): " . mail_last_error() . "\n";
    }
}
echo date('Y-m-d H:i') . " Reminders sent: $sent, failed: $failed\n";
