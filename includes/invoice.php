<?php
// Invoice data, rendering, PDF and email. Used by the admin invoice page and the emails.

function invoice_data(int $reservationId): ?array
{
    $pdo = db();
    $st = $pdo->prepare(
        'SELECT r.*, g.first_name, g.last_name, g.email AS guest_email, g.phone AS guest_phone,
                g.address, g.city, g.country
         FROM reservations r JOIN guests g ON g.id = r.guest_id WHERE r.id = ?'
    );
    $st->execute([$reservationId]);
    $res = $st->fetch();
    if (!$res) {
        return null;
    }

    // One invoice per reservation: created the first time, then its payment figures are kept current
    $paid = net_paid($reservationId);
    $balance = balance_due($reservationId, (float)$res['total_amount']);
    $invStatus = $balance <= 0 ? 'paid' : 'issued';

    $inv = $pdo->prepare('SELECT * FROM invoices WHERE reservation_id = ?');
    $inv->execute([$reservationId]);
    $invoice = $inv->fetch();
    if (!$invoice) {
        $number = 'INV-' . date('Y') . '-' . str_pad((string)$reservationId, 6, '0', STR_PAD_LEFT);
        $pdo->prepare(
            "INSERT INTO invoices (invoice_number, reservation_id, guest_id, status, subtotal, tax_total, total, amount_paid, currency, issued_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())"
        )->execute([$number, $reservationId, $res['guest_id'], $invStatus, $res['subtotal'], $res['tax_total'],
                    $res['total_amount'], $paid, CURRENCY_CODE]);
        $inv->execute([$reservationId]);
        $invoice = $inv->fetch();
    } elseif ($invoice['status'] !== 'void') {
        $pdo->prepare('UPDATE invoices SET amount_paid = ?, status = ? WHERE id = ?')
            ->execute([$paid, $invStatus, $invoice['id']]);
        $invoice['amount_paid'] = $paid;
        $invoice['status'] = $invStatus;
    }

    $rooms = $pdo->prepare(
        'SELECT rr.check_in, rr.check_out, rr.nightly_rate, rr.line_total, rt.name, rm.room_number
         FROM reservation_rooms rr
         JOIN room_types rt ON rt.id = rr.room_type_id
         LEFT JOIN rooms rm ON rm.id = rr.room_id
         WHERE rr.reservation_id = ? AND rr.is_active = 1'
    );
    $rooms->execute([$reservationId]);
    $roomLines = $rooms->fetchAll();

    $svc = $pdo->prepare(
        'SELECT s.name, rs.quantity, rs.unit_price, rs.total
         FROM reservation_services rs JOIN services s ON s.id = rs.service_id WHERE rs.reservation_id = ?'
    );
    $svc->execute([$reservationId]);
    $serviceLines = $svc->fetchAll();

    return compact('res', 'invoice', 'paid', 'balance', 'roomLines', 'serviceLines');
}

// The invoice as HTML (no page layout), built from invoice_view.php
function render_invoice(array $d): string
{
    extract($d);
    ob_start();
    require __DIR__ . '/invoice_view.php';
    return (string)ob_get_clean();
}

// PDF bytes via dompdf, if it is installed with Composer. Returns null otherwise.
function invoice_pdf_bytes(array $d): ?string
{
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (!is_file($autoload)) {
        return null;
    }
    require_once $autoload;
    if (!class_exists('Dompdf\\Dompdf')) {
        return null;
    }
    $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false]);
    $dompdf->loadHtml('<html><head><meta charset="utf-8"></head><body>' . render_invoice($d) . '</body></html>');
    $dompdf->setPaper('A4');
    $dompdf->render();
    return $dompdf->output();
}

// Emails the invoice to the guest. Attaches a PDF when dompdf is installed; the invoice is always in the body.
function send_invoice_email(array $d): bool
{
    $g = $d['res'];
    $num = $d['invoice']['invoice_number'];
    if (empty($g['guest_email'])) {
        $GLOBALS['mail_error'] = 'This guest has no email address.';
        return false;
    }
    $attachments = [];
    $pdf = invoice_pdf_bytes($d);
    if ($pdf !== null) {
        $attachments[] = ['name' => $num . '.pdf', 'data' => $pdf];
    }
    $html = '<div style="font-family:Arial,sans-serif;max-width:640px">'
        . '<p>Dear ' . e($g['first_name']) . ',</p>'
        . '<p>Please find your invoice <strong>' . e($num) . '</strong> for booking ' . e($g['reference']) . '.'
        . ($pdf !== null ? ' A PDF copy is attached.' : '') . '</p><hr>'
        . render_invoice($d) . '</div>';
    return send_email($g['guest_email'], 'Your invoice ' . $num . ' - ' . SITE_NAME, $html, $attachments);
}
