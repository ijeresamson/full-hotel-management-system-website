<?php
require __DIR__ . '/../includes/bootstrap.php';
$ref = (string)($_GET['ref'] ?? '');
$token = (string)($_GET['t'] ?? '');
$booking = ($ref !== '' && booking_access_ok($ref)) ? load_booking($ref) : null;
$query = 'ref=' . urlencode($ref) . ($token !== '' ? '&t=' . urlencode($token) : '');
$voucher = $booking ? voucher_url($ref) : '';
$cancellable = $booking ? booking_is_cancellable($booking) : false;
public_header($booking ? 'My Booking' : 'Booking not found', '');
?>
<section class="page-hero">
  <div class="container">
    <span class="eyebrow">Your booking</span>
    <h1><?= $booking ? 'Welcome, <span class="gold-text">' . e($booking['first_name']) . '</span>' : 'Booking <span class="gold-text">not found</span>' ?></h1>
  </div>
</section>
<section>
  <div class="container voucher-wrap">
    <?php if (!$booking): ?>
      <div class="panel center" style="padding:44px">
        <h3>We could not find that booking</h3>
        <p class="muted">Check the code and the email you booked with.</p>
        <a class="btn btn-gold" href="<?= url('index.php#check-booking') ?>">Try again</a>
      </div>
    <?php else: ?>
      <div class="voucher panel">
        <div class="voucher-head">
          <div>
            <span class="eyebrow">Booking code</span>
            <div class="voucher-code"><?= e($booking['reference']) ?></div>
            <div class="muted-small"><?= badge($booking['status']) ?> <?= badge($booking['payment_status']) ?></div>
          </div>
          <img class="voucher-qr" src="<?= e(qr_url($voucher)) ?>" alt="QR code for your booking" width="150" height="150">
        </div>

        <?php if ($booking['status'] === 'pending' && $booking['payment_method'] === 'online'): ?>
          <div class="alert" style="margin-top:18px">Your room is held until <?= e($booking['hold_expires_at']) ?> UTC. Complete payment to confirm it.</div>
        <?php elseif ($booking['status'] === 'pending'): ?>
          <div class="alert alert-info" style="margin-top:18px">Your room is secured once your payment is approved at reception.</div>
        <?php elseif ($booking['status'] === 'cancelled'): ?>
          <div class="alert" style="margin-top:18px">This booking has been cancelled. <?= e($booking['cancel_reason']) ?>.</div>
        <?php endif; ?>

        <p class="muted" style="margin:18px 0 6px">Show this code or the QR code at reception when you arrive.</p>
        <div class="voucher-grid">
          <div><span>Room</span><strong><?= e($booking['room_name']) ?> <?= e($booking['rooms'] ? '(' . $booking['rooms'] . ')' : '') ?></strong></div>
          <div><span>Guest</span><strong><?= e($booking['first_name'] . ' ' . $booking['last_name']) ?></strong></div>
          <div><span>Check-in</span><strong><?= e($booking['check_in']) ?> from <?= e(setting('check_in_time', '14:00')) ?></strong></div>
          <div><span>Check-out</span><strong><?= e($booking['check_out']) ?> by <?= e(setting('check_out_time', '12:00')) ?></strong></div>
          <div><span>Guests</span><strong><?= (int)$booking['adults'] ?> adult(s), <?= (int)$booking['children'] ?> child(ren)</strong></div>
          <div><span>Payment</span><strong><?= $booking['payment_method'] === 'online' ? ($booking['payment_status'] === 'paid' ? 'Paid online' : 'Pay online') : 'Pay at reception' ?></strong></div>
          <div class="full"><span>Total</span><strong class="total-amount"><?= money($booking['total_amount']) ?></strong></div>
        </div>

        <?php if ($booking['status'] === 'pending' && $booking['payment_method'] === 'online'): ?>
          <a class="btn btn-gold btn-block" href="<?= url('pay.php?' . $query) ?>" style="margin-top:20px">Complete payment</a>
        <?php endif; ?>

        <div class="voucher-actions no-print">
          <button class="btn btn-dark btn-sm" onclick="window.print()">Print voucher</button>
          <?php if ($cancellable): ?>
            <a class="btn btn-danger btn-sm" href="<?= url('cancel.php?' . $query) ?>">Cancel booking</a>
          <?php endif; ?>
          <a class="btn btn-outline btn-sm" style="color:var(--gold-deep)" href="<?= url('index.php') ?>">Back to home</a>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php public_footer(); ?>
