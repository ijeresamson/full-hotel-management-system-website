<?php
require __DIR__ . '/../includes/bootstrap.php';

$ref = (string)($_GET['ref'] ?? $_POST['ref'] ?? '');
$token = (string)($_GET['t'] ?? '');
$b = ($ref !== '' && booking_access_ok($ref)) ? load_booking($ref) : null;
$query = 'ref=' . urlencode($ref) . ($token !== '' ? '&t=' . urlencode($token) : '');

if (!$b) {
    public_header('Cancel booking', '');
    echo '<section><div class="container" style="max-width:560px;padding:70px 0"><div class="panel center" style="padding:40px">'
       . '<h3>We could not find that booking</h3><p class="muted">Open the cancellation link from your booking email.</p></div></div></section>';
    public_footer();
    exit;
}

$paid = net_paid((int)$b['id']);
$freeHours = (int)setting('cancellation_free_hours', '48');
$hoursLeft = (strtotime($b['check_in'] . ' ' . setting('check_in_time', '14:00') . ':00 UTC') - time()) / 3600;
$cancellable = booking_is_cancellable($b);
$refundable = $paid > 0 && $hoursLeft >= $freeHours;
$refund = $refundable ? $paid : 0.0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$cancellable) {
        flash_set('This booking can no longer be cancelled online. Please contact reception.', 'error');
        redirect(url('confirm.php?' . $query));
    }
    if (($_POST['confirm'] ?? '') !== 'yes') {
        flash_set('Please confirm the cancellation.', 'error');
        redirect(url('cancel.php?' . $query));
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT status FROM reservations WHERE id = ? FOR UPDATE');
        $lock->execute([$b['id']]);
        $old = (string)$lock->fetchColumn();
        if (!in_array($old, ['pending', 'confirmed'], true)) {
            throw new RuntimeException('This booking can no longer be cancelled.');
        }
        $reason = 'Cancelled by guest' . ($paid > 0
            ? ($refundable ? ' (refund eligible)' : ' (inside cancellation window, not refundable)')
            : '');
        $pdo->prepare("UPDATE reservations SET status = 'cancelled', cancelled_at = NOW(), cancel_reason = ?, cancellation_refund_amount = ? WHERE id = ?")
            ->execute([$reason, $refund, $b['id']]);
        $pdo->prepare('UPDATE reservation_rooms SET is_active = 0 WHERE reservation_id = ?')->execute([$b['id']]);
        $pdo->prepare("INSERT INTO reservation_status_history (reservation_id, old_status, new_status, changed_by, note) VALUES (?, ?, 'cancelled', NULL, ?)")
            ->execute([$b['id'], $old, $reason]);
        audit('reservation.cancelled_by_guest', 'reservation', (int)$b['id'], ['status' => $old], ['status' => 'cancelled']);
        $pdo->commit();
    } catch (RuntimeException $ex) {
        $pdo->rollBack();
        flash_set($ex->getMessage(), 'error');
        redirect(url('confirm.php?' . $query));
    }

    send_guest_notice($ref, 'cancelled', ['refund' => $refund, 'paid' => $paid]);
    flash_set('Your booking has been cancelled. A confirmation email is on its way.', 'success');
    redirect(url('confirm.php?' . $query));
}

public_header('Cancel booking', '');
?>
<section class="page-hero">
  <div class="container">
    <span class="eyebrow">Cancel booking</span>
    <h1>Cancel <span class="gold-text"><?= e($b['reference']) ?></span></h1>
  </div>
</section>
<section>
  <div class="container cancel-wrap">
    <div class="panel">
      <div class="spec-row"><span>Room</span><span><?= e(($b['room_name'] ?: 'Room') . ' ' . ($b['rooms'] ? '(' . $b['rooms'] . ')' : '')) ?></span></div>
      <div class="spec-row"><span>Dates</span><span><?= e($b['check_in']) ?> to <?= e($b['check_out']) ?></span></div>
      <div class="spec-row"><span>Status</span><span><?= badge($b['status']) ?></span></div>
      <div class="spec-row"><span>Paid so far</span><span><?= money($paid) ?></span></div>

      <div class="policy">
        <strong>Cancellation policy</strong>
        <p class="muted">Cancel at least <?= (int)$freeHours ?> hours before check-in to get a full refund of anything you have paid.</p>
        <?php if (!$cancellable): ?>
          <div class="alert">This booking can no longer be cancelled online. Please contact reception.</div>
        <?php elseif ($paid <= 0): ?>
          <p class="muted">No payment has been taken, so nothing needs refunding.</p>
        <?php elseif ($refundable): ?>
          <div class="success">You are eligible for a full refund of <?= money($paid) ?>. Our team will process it and email you.</div>
        <?php else: ?>
          <div class="alert">You are inside the <?= (int)$freeHours ?>-hour window, so the <?= money($paid) ?> you paid is not refundable.</div>
        <?php endif; ?>
      </div>

      <?php if ($cancellable): ?>
      <form method="post" action="<?= url('cancel.php?' . $query) ?>" data-confirm="Cancel this booking? This cannot be undone.">
        <?= csrf_field() ?>
        <input type="hidden" name="ref" value="<?= e($ref) ?>">
        <input type="hidden" name="confirm" value="yes">
        <button class="btn btn-danger btn-block" type="submit">Yes, cancel my booking</button>
      </form>
      <?php endif; ?>
      <p class="muted-small" style="margin-top:16px"><a class="link-gold" href="<?= url('confirm.php?' . $query) ?>">Back to my booking</a></p>
    </div>
  </div>
</section>
<?php public_footer(); ?>
