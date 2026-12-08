<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_guest();
$acc = guest_account();
$ref = (string)($_GET['ref'] ?? '');

// Only show a booking that belongs to this account's email
$st = db()->prepare(
    'SELECT r.id FROM reservations r JOIN guests g ON g.id = r.guest_id
     WHERE r.reference = ? AND LOWER(g.email) = ?'
);
$st->execute([$ref, strtolower($acc['email'])]);
$id = (int)$st->fetchColumn();
$d = $id ? invoice_data($id) : null;
if (!$d) {
    flash_set('That invoice could not be found.', 'error');
    redirect(url('account/index.php'));
}

// Download PDF if the PDF library is installed
if (isset($_GET['pdf'])) {
    $pdf = invoice_pdf_bytes($d);
    if ($pdf !== null) {
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $d['invoice']['invoice_number'] . '.pdf"');
        echo $pdf;
        exit;
    }
}

public_header('Invoice', 'account');
?>
<div class="acct-wrap">
  <div class="acct-hero no-print">
    <div><h1>Invoice <?= e($d['invoice']['invoice_number']) ?></h1><p>Booking <?= e($d['res']['reference']) ?></p></div>
    <div class="acct-actions">
      <button class="acct-btn gold" onclick="window.print()">Print or save as PDF</button>
      <a class="acct-btn" href="<?= e(url('account/index.php')) ?>">Back to my bookings</a>
    </div>
  </div>
  <?= render_invoice($d) ?>
</div>
<?php public_footer(); ?>
