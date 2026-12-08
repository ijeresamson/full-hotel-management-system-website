<?php
// Booking codes, voucher links, QR codes and booking emails.

/** Short signature that proves a voucher or payment link was issued for this booking. */
function booking_token(string $reference): string
{
    return substr(hash_hmac('sha256', $reference, APP_KEY), 0, 20);
}

function site_base(): string
{
    return rtrim(SITE_URL !== '' ? SITE_URL : absolute_url(''), '/');
}

function voucher_url(string $reference): string
{
    return site_base() . '/confirm.php?ref=' . urlencode($reference) . '&t=' . booking_token($reference);
}

function pay_url(string $reference): string
{
    return site_base() . '/pay.php?ref=' . urlencode($reference) . '&t=' . booking_token($reference);
}

function qr_url(string $data): string
{
    return 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=8&data=' . urlencode($data);
}

/**
 * A guest may view a booking if this browser made it, or they opened a signed link.
 * A valid signed link is remembered for this browser, so later pages keep working.
 */
function booking_access_ok(string $reference): bool
{
    if (in_array($reference, $_SESSION['my_refs'] ?? [], true)) {
        return true;
    }
    $token = (string)($_GET['t'] ?? '');
    if ($token !== '' && hash_equals(booking_token($reference), $token)) {
        $_SESSION['my_refs'][] = $reference;
        return true;
    }
    return false;
}

function load_booking(string $reference): ?array
{
    $st = db()->prepare(
        'SELECT r.*, g.first_name, g.last_name, g.email AS guest_email, g.phone AS guest_phone,
                GROUP_CONCAT(DISTINCT rm.room_number ORDER BY rm.room_number) AS rooms,
                GROUP_CONCAT(DISTINCT t.name) AS room_name
         FROM reservations r
         JOIN guests g ON g.id = r.guest_id
         LEFT JOIN reservation_rooms rr ON rr.reservation_id = r.id
         LEFT JOIN rooms rm ON rm.id = rr.room_id
         LEFT JOIN room_types t ON t.id = rr.room_type_id
         WHERE r.reference = ? GROUP BY r.id'
    );
    $st->execute([$reference]);
    return $st->fetch() ?: null;
}

/** Headline and note shown in the email, depending on where the booking is. */
function booking_email_copy(array $b, string $label): array
{
    if ($label === 'updated') {
        return ['Your booking has been updated', 'Please check the new details below. Your code stays the same.', 'updated'];
    }
    if ($b['status'] === 'cancelled') {
        return ['Your booking has been cancelled', 'Your booking has been cancelled. If a refund applies, our team will process it and let you know.', 'cancelled'];
    }
    if ($b['status'] === 'pending' && $b['payment_method'] === 'online') {
        return ['Your room is reserved. One step left', 'Complete your payment to confirm the room. It is held for a limited time.', 'payment needed'];
    }
    if ($b['status'] === 'pending') {
        return ['Booking received', 'Your room is secured once your payment is approved at reception. Pay on arrival to confirm it.', 'awaiting payment'];
    }
    return ['Your booking is confirmed', 'Show the code below, or the QR code, at the front desk when you arrive.', 'confirmed'];
}

/** A guest can cancel while the booking is pending or confirmed and check-in is still ahead. */
function booking_is_cancellable(array $b): bool
{
    if (!in_array($b['status'], ['pending', 'confirmed'], true)) {
        return false;
    }
    $hours = (strtotime($b['check_in'] . ' ' . setting('check_in_time', '14:00') . ':00 UTC') - time()) / 3600;
    return $hours > 0;
}

function cancel_url(string $reference): string
{
    return site_base() . '/cancel.php?ref=' . urlencode($reference) . '&t=' . booking_token($reference);
}

function booking_email_html(array $b, string $label = ''): string
{
    [$headline, $intro] = booking_email_copy($b, $label);
    $voucher = voucher_url($b['reference']);
    $qr = qr_url($voucher);
    $payNow = $b['status'] === 'pending' && $b['payment_method'] === 'online';
    $payment = $b['payment_method'] === 'online'
        ? ($b['payment_status'] === 'paid' ? 'Paid online' : 'Online payment due')
        : 'Pay at reception on arrival';
    $row = fn($label, $value) => '<tr><td style="padding:11px 0;color:#7a7770;border-bottom:1px solid #efe9d8;font-size:14px">' . $label
        . '</td><td style="padding:11px 0;text-align:right;font-weight:600;border-bottom:1px solid #efe9d8;font-size:14px">' . $value . '</td></tr>';

    $cancelLine = booking_is_cancellable($b)
        ? '<p style="text-align:center;margin:16px 0 0;font-size:12px"><a href="' . e(cancel_url($b['reference'])) . '" style="color:#8c6d12">Need to cancel? Cancel my booking</a></p>'
        : '';
    $button = $payNow
        ? '<a href="' . e(pay_url($b['reference'])) . '" style="background:#c9a227;color:#0c0c0e;text-decoration:none;padding:14px 28px;border-radius:999px;font-weight:700;font-size:13px;letter-spacing:1px">PAY NOW TO CONFIRM</a>'
        : '<a href="' . e($voucher) . '" style="background:#c9a227;color:#0c0c0e;text-decoration:none;padding:14px 28px;border-radius:999px;font-weight:700;font-size:13px;letter-spacing:1px">VIEW MY BOOKING</a>';

    return '<!doctype html><html><body style="margin:0;background:#f4efe2;font-family:Arial,Helvetica,sans-serif;color:#2a2a2e">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px"><tr><td align="center">
<table role="presentation" width="100%" style="max-width:580px;background:#fff;border-radius:16px;overflow:hidden">
<tr><td style="background:#0c0c0e;padding:30px;text-align:center;border-bottom:3px solid #c9a227">
  <div style="color:#e8cf7a;font-size:22px;letter-spacing:3px">' . e(SITE_NAME) . '</div>
  <div style="color:#c9a227;font-size:11px;letter-spacing:4px;margin-top:6px">' . e(strtoupper($headline)) . '</div></td></tr>
<tr><td style="padding:30px">
  <p style="font-size:16px;margin:0 0 8px">Dear ' . e($b['first_name']) . ',</p>
  <p style="color:#6f6b63;margin:0 0 24px;line-height:1.6">' . e($intro) . '</p>
  <div style="background:#fffdf5;border:1px dashed #c9a227;border-radius:14px;padding:22px;text-align:center">
    <div style="font-size:11px;letter-spacing:3px;color:#8c6d12">BOOKING CODE</div>
    <div style="font-size:30px;font-weight:700;letter-spacing:2px;margin:8px 0">' . e($b['reference']) . '</div>
    <img src="' . e($qr) . '" width="180" height="180" alt="QR code for your booking" style="margin-top:6px">
  </div>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:26px">'
    . $row('Room', e(($b['room_name'] ?: 'Room') . ' ' . ($b['rooms'] ? '(' . $b['rooms'] . ')' : '')))
    . $row('Check-in', e($b['check_in']) . ' from ' . e(setting('check_in_time', '14:00')))
    . $row('Check-out', e($b['check_out']) . ' by ' . e(setting('check_out_time', '12:00')))
    . $row('Nights', (int)$b['nights'])
    . $row('Guests', (int)$b['adults'] . ' adult(s), ' . (int)$b['children'] . ' child(ren)')
    . $row('Total (incl. VAT)', money($b['total_amount']))
    . $row('Payment', e($payment))
  . '</table>
  <div style="text-align:center;margin-top:28px">' . $button . '</div>' . $cancelLine . '
  <p style="color:#7a7770;font-size:12px;margin-top:28px;line-height:1.6">Need to change something? Reply to this email or call ' . e(setting('hotel_phone', '+234 000 000 0000')) . '.</p>
</td></tr>
<tr><td style="background:#f6f3ea;padding:18px;text-align:center;font-size:11px;color:#8d8880">' . e(SITE_NAME) . ' &middot; Lagos, Nigeria</td></tr>
</table></td></tr></table></body></html>';
}

/**
 * Sends the booking email and logs it in the notifications table. Never throws.
 * $label: '' for a new booking or payment, 'updated' after staff change the booking.
 */
function send_booking_confirmation(string $reference, string $label = ''): bool
{
    try {
        $b = load_booking($reference);
        if (!$b || !filter_var($b['guest_email'], FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        [$headline] = booking_email_copy($b, $label);
        $subject = $headline . ' (' . $reference . ') - ' . SITE_NAME;
        $sent = send_email($b['guest_email'], $subject, booking_email_html($b, $label));
        db()->prepare(
            'INSERT INTO notifications (channel, template, recipient, payload, status, attempts, sent_at)
             VALUES ("email", ?, ?, ?, ?, 1, ?)'
        )->execute([
            $label === 'updated' ? 'booking_updated' : 'booking_email',
            $b['guest_email'],
            json_encode(['reference' => $reference, 'error' => $sent ? null : mail_last_error()]),
            $sent ? 'sent' : 'failed',
            $sent ? gmdate('Y-m-d H:i:s') : null,
        ]);
        return $sent;
    } catch (Throwable $ex) {
        error_log('Booking email failed: ' . $ex->getMessage());
        return false;
    }
}

/** Booking code for a reservation id. */
function reservation_reference(int $reservationId): string
{
    $st = db()->prepare('SELECT reference FROM reservations WHERE id = ?');
    $st->execute([$reservationId]);
    return (string)$st->fetchColumn();
}

/** Shared layout for the refund and check-in emails. $rows holds already-escaped [label, value] pairs. */
function guest_notice_html(array $b, string $headline, string $intro, array $rows, string $ctaLabel, string $ctaUrl): string
{
    $rowsHtml = '';
    foreach ($rows as [$label, $value]) {
        $rowsHtml .= '<tr><td style="padding:11px 0;color:#7a7770;border-bottom:1px solid #efe9d8;font-size:14px">' . $label
            . '</td><td style="padding:11px 0;text-align:right;font-weight:600;border-bottom:1px solid #efe9d8;font-size:14px">' . $value . '</td></tr>';
    }
    return '<!doctype html><html><body style="margin:0;background:#f4efe2;font-family:Arial,Helvetica,sans-serif;color:#2a2a2e">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px"><tr><td align="center">
<table role="presentation" width="100%" style="max-width:580px;background:#fff;border-radius:16px;overflow:hidden">
<tr><td style="background:#0c0c0e;padding:30px;text-align:center;border-bottom:3px solid #c9a227">
  <div style="color:#e8cf7a;font-size:22px;letter-spacing:3px">' . e(SITE_NAME) . '</div>
  <div style="color:#c9a227;font-size:11px;letter-spacing:4px;margin-top:6px">' . e(strtoupper($headline)) . '</div></td></tr>
<tr><td style="padding:30px">
  <p style="font-size:16px;margin:0 0 8px">Dear ' . e($b['first_name']) . ',</p>
  <p style="color:#6f6b63;margin:0 0 24px;line-height:1.6">' . e($intro) . '</p>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rowsHtml . '</table>
  <div style="text-align:center;margin-top:28px">
    <a href="' . e($ctaUrl) . '" style="background:#c9a227;color:#0c0c0e;text-decoration:none;padding:14px 28px;border-radius:999px;font-weight:700;font-size:13px;letter-spacing:1px">' . e(strtoupper($ctaLabel)) . '</a>
  </div>
  <p style="color:#7a7770;font-size:12px;margin-top:28px;line-height:1.6">Questions? Reply to this email or call ' . e(setting('hotel_phone', '+234 000 000 0000')) . '.</p>
</td></tr>
<tr><td style="background:#f6f3ea;padding:18px;text-align:center;font-size:11px;color:#8d8880">' . e(SITE_NAME) . ' &middot; Lagos, Nigeria</td></tr>
</table></td></tr></table></body></html>';
}

/**
 * Emails the guest about a refund ('refund') or their check-in ('checked_in').
 * Returns true when the email was sent. Never throws; the result is logged.
 */
function send_guest_notice(string $reference, string $kind, array $extra = []): bool
{
    try {
        $b = load_booking($reference);
        if (!$b || !filter_var($b['guest_email'], FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $voucher = voucher_url($reference);

        if ($kind === 'refund') {
            $headline = 'Your refund has been processed';
            $intro = 'We have refunded your payment for booking ' . $reference . '. Depending on your bank, the money may take a few working days to appear in your account.';
            $rows = [
                ['Booking code', e($reference)],
                ['Refunded amount', e(money($extra['amount'] ?? 0))],
                ['Refund method', e(status_label((string)($extra['method'] ?? 'other')))],
                ['Date (UTC)', e(gmdate('Y-m-d H:i'))],
                ['Room', e(trim(($b['room_name'] ?? '') . ' ' . ($b['rooms'] ? '(' . $b['rooms'] . ')' : '')))],
            ];
            $subject = 'Refund processed (' . $reference . ') - ' . SITE_NAME;
        } elseif ($kind === 'cancelled') {
            $refund = (float)($extra['refund'] ?? 0);
            $paidAmount = (float)($extra['paid'] ?? 0);
            $headline = 'Your booking has been cancelled';
            $intro = 'Your booking ' . $reference . ' has been cancelled as requested.';
            $refundLine = $paidAmount <= 0
                ? 'No payment was taken, so nothing needs to be refunded.'
                : ($refund > 0
                    ? 'Your payment of ' . money($paidAmount) . ' will be refunded in full. Our team will process it and confirm once it is sent.'
                    : 'Your payment of ' . money($paidAmount) . ' is not refundable because the cancellation was made within the cancellation window before check-in.');
            $rows = [
                ['Booking code', e($reference)],
                ['Room', e(trim(($b['room_name'] ?? '') . ' ' . ($b['rooms'] ? '(' . $b['rooms'] . ')' : '')))],
                ['Dates', e($b['check_in']) . ' to ' . e($b['check_out'])],
                ['Refund', e($refundLine)],
            ];
            $subject = 'Booking cancelled (' . $reference . ') - ' . SITE_NAME;
        } elseif ($kind === 'checked_in') {
            $balance = balance_due((int)$b['id'], (float)$b['total_amount']);
            $headline = 'Welcome to ' . SITE_NAME;
            $intro = 'Your room is ready. We hope you enjoy your stay with us.';
            $rows = [
                ['Room', e($b['rooms'] ?: '-')],
                ['Room type', e($b['room_name'] ?: '-')],
                ['Check-out', e($b['check_out']) . ' by ' . e(setting('check_out_time', '12:00'))],
                ['Pool hours', e(setting('pool_open', '07:00')) . ' to ' . e(setting('pool_close', '20:00'))],
                ['Balance due', $balance > 0 ? e(money($balance)) . ' (pay at reception)' : 'Settled, thank you'],
            ];
            $subject = 'Welcome! Your room is ready (' . $reference . ') - ' . SITE_NAME;
        } else {
            return false;
        }

        $sent = send_email($b['guest_email'], $subject,
            guest_notice_html($b, $headline, $intro, $rows, 'View my booking', $voucher));
        db()->prepare(
            'INSERT INTO notifications (channel, template, recipient, payload, status, attempts, sent_at)
             VALUES ("email", ?, ?, ?, ?, 1, ?)'
        )->execute([
            $kind, $b['guest_email'],
            json_encode(['reference' => $reference, 'error' => $sent ? null : mail_last_error()]),
            $sent ? 'sent' : 'failed',
            $sent ? gmdate('Y-m-d H:i:s') : null,
        ]);
        return $sent;
    } catch (Throwable $ex) {
        error_log('Guest notice failed: ' . $ex->getMessage());
        return false;
    }
}
