<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('reservations.view');
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$d = invoice_data($id);
if (!$d) {
    flash_set('That reservation was not found.', 'error');
    redirect(url('admin/reservations.php'));
}

// Send the invoice to the guest by email
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'email') {
    csrf_check();
    if (send_invoice_email($d)) {
        flash_set('Invoice emailed to ' . $d['res']['guest_email'] . '.', 'success');
    } else {
        flash_set('The invoice could not be emailed: ' . (mail_last_error() ?: 'unknown error') . '.', 'error');
    }
    redirect(url('admin/invoice.php?id=' . $id));
}

// Download as PDF
if (isset($_GET['pdf'])) {
    $pdf = invoice_pdf_bytes($d);
    if ($pdf === null) {
        flash_set('PDF download needs the PDF library. In the project folder run: composer require dompdf/dompdf', 'error');
        redirect(url('admin/invoice.php?id=' . $id));
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $d['invoice']['invoice_number'] . '.pdf"');
    echo $pdf;
    exit;
}

admin_header('Invoice ' . $d['invoice']['invoice_number'], 'reservations');
?>
<style>
  @media print { .no-print, .admin-sidebar, .admin-topbar, .sidebar, nav { display:none !important; } }
</style>
<div class="no-print" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px">
  <button class="btn btn-gold" onclick="window.print()">Print or save as PDF</button>
  <a class="btn btn-outline" style="color:var(--gold-deep)" href="<?= e(url('admin/invoice.php?id=' . $id . '&pdf=1')) ?>">Download PDF</a>
  <form method="post" class="inline-form" style="display:inline">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="email">
    <input type="hidden" name="id" value="<?= $id ?>">
    <button class="btn btn-dark" <?= empty($d['res']['guest_email']) ? 'disabled' : '' ?>>Email invoice to guest</button>
  </form>
  <a class="btn btn-outline" style="color:var(--gold-deep)" href="<?= e(url('admin/reservation.php?id=' . $id)) ?>">Back to booking</a>
</div>
<?= render_invoice($d) ?>
<?php admin_footer(); ?>
