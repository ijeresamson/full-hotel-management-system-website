<?php
require __DIR__ . '/../includes/bootstrap.php';

// Callback from Paystack after the guest pays: verify the reference on the server.
if (isset($_GET['reference'])) {
    $attemptRef = (string)$_GET['reference'];
    $st = db()->prepare('SELECT r.reference FROM payment_attempts pa JOIN reservations r ON r.id = pa.reservation_id WHERE pa.reference = ?');
    $st->execute([$attemptRef]);
    $resRef = (string)$st->fetchColumn();
    if (confirm_online_payment($attemptRef)) {
        flash_set('Payment received. Your booking is confirmed.');
        redirect(url('confirm.php?ref=' . urlencode($resRef)));
    }
    flash_set('We could not confirm that payment yet. If you were charged, contact us with your reference.', 'error');
    redirect(url('pay.php?ref=' . urlencode($resRef)));
}

$ref = $_GET['ref'] ?? $_POST['ref'] ?? '';
$st = db()->prepare(
    'SELECT r.*, g.email AS guest_email, g.first_name, rt.name AS room_name
     FROM reservations r
     JOIN guests g ON g.id = r.guest_id
     JOIN reservation_rooms rr ON rr.reservation_id = r.id AND rr.is_active = 1
     JOIN room_types rt ON rt.id = rr.room_type_id
     WHERE r.reference = ? LIMIT 1'
);
$st->execute([$ref]);
$res = $st->fetch();
if (!$res || !booking_access_ok($ref)) {
    redirect(url('lookup.php'));
}
if ($res['payment_method'] !== 'online' || $res['status'] !== 'pending') {
    redirect(url('confirm.php?ref=' . urlencode($ref)));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'pay') {
        try {
            redirect(start_online_payment($res));
        } catch (RuntimeException $ex) {
            flash_set($ex->getMessage(), 'error');
            redirect(url('pay.php?ref=' . urlencode($ref)));
        }
    }
    // Test mode only: simulated success for local development. Never runs in production.
    if ($action === 'simulate' && APP_ENV === 'development' && PAYSTACK_SECRET_KEY === '') {
        if (confirm_online_payment((string)$_POST['attempt'], true)) {
            flash_set('Simulated payment recorded. Your booking is confirmed.');
            redirect(url('confirm.php?ref=' . urlencode($ref)));
        }
        flash_set('Simulated payment could not be recorded.', 'error');
        redirect(url('pay.php?ref=' . urlencode($ref)));
    }
}

$simAttempt = $_GET['sim'] ?? '';
public_header('Secure Payment', 'rooms');
?>
<section class="page-hero">
  <div class="container">
    <span class="eyebrow">Secure checkout</span>
    <h1>Complete your <span class="gold-text">payment</span></h1>
  </div>
</section>
<section>
  <div class="container" style="max-width:660px">
    <div class="panel">
      <span class="eyebrow">Booking <?= e($res['reference']) ?></span>
      <h3><?= e($res['room_name']) ?></h3>
      <p class="muted" style="margin:10px 0 22px"><?= e($res['check_in']) ?> &rarr; <?= e($res['check_out']) ?> &middot; <?= (int)$res['nights'] ?> night(s)</p>
      <div class="summary-row total"><span>Amount due</span><span><?= money($res['total_amount']) ?></span></div>
      <p class="form-note">Your room is held until <?= e($res['hold_expires_at']) ?> UTC.</p>

      <?php if ($simAttempt !== '' && PAYSTACK_SECRET_KEY === '' && APP_ENV === 'development'): ?>
        <div class="alert" style="background:#fff8df;color:var(--ink)">Test mode: no Paystack key is set, so payment is simulated.</div>
        <form method="post" style="margin-top:20px">
          <?= csrf_field() ?>
          <input type="hidden" name="ref" value="<?= e($ref) ?>">
          <input type="hidden" name="attempt" value="<?= e($simAttempt) ?>">
          <button class="btn btn-gold btn-block" name="action" value="simulate" type="submit">Simulate successful payment</button>
        </form>
      <?php else: ?>
        <form method="post" style="margin-top:28px">
          <?= csrf_field() ?>
          <input type="hidden" name="ref" value="<?= e($ref) ?>">
          <button class="btn btn-gold btn-block" name="action" value="pay" type="submit">Pay <?= money($res['total_amount']) ?> Securely</button>
        </form>
        <p class="form-note" style="text-align:center">Payments are processed by Paystack.</p>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php public_footer(); ?>
