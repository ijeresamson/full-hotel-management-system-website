<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_guest();
$acc = guest_account();
$pdo = db();

// Every booking under this email, whether made before or after signing up
$st = $pdo->prepare(
    "SELECT r.id, r.reference, r.check_in, r.check_out, r.nights, r.status, r.payment_status, r.total_amount,
            r.cancelled_at, r.cancellation_refund_amount,
            (SELECT rt.slug FROM reservation_rooms rr JOIN room_types rt ON rt.id = rr.room_type_id
              WHERE rr.reservation_id = r.id AND rr.is_active = 1 LIMIT 1) AS type_slug,
            (SELECT rt.name FROM reservation_rooms rr JOIN room_types rt ON rt.id = rr.room_type_id
              WHERE rr.reservation_id = r.id AND rr.is_active = 1 LIMIT 1) AS type_name,
            (SELECT COUNT(*) FROM reservation_rooms rr WHERE rr.reservation_id = r.id AND rr.is_active = 1) AS room_count
     FROM reservations r JOIN guests g ON g.id = r.guest_id
     WHERE LOWER(g.email) = ?
     ORDER BY r.check_in DESC"
);
$st->execute([strtolower($acc['email'])]);
$stays = $st->fetchAll();

$today = date('Y-m-d');
$open = ['pending', 'confirmed', 'checked_in'];
foreach ($stays as &$s) {
    $s['paid'] = net_paid((int)$s['id']);
    $s['balance'] = balance_due((int)$s['id'], (float)$s['total_amount']);
    $s['is_open'] = in_array($s['status'], $open, true) && $s['check_out'] >= $today;
    $s['can_cancel'] = in_array($s['status'], ['pending', 'confirmed'], true) && $s['check_in'] > $today;
    $s['can_pay'] = $s['balance'] > 0 && in_array($s['status'], ['pending', 'confirmed'], true);
}
unset($s);

// Lets the confirmation, pay and cancel pages open these bookings without the email link
$_SESSION['my_refs'] = array_column($stays, 'reference');

$upcoming = array_values(array_filter($stays, fn($s) => $s['is_open']));
usort($upcoming, fn($a, $b) => strcmp($a['check_in'], $b['check_in']));
$next = $upcoming[0] ?? null;

$labels = [
    'pending' => 'Awaiting confirmation', 'confirmed' => 'Confirmed', 'checked_in' => 'Checked in',
    'checked_out' => 'Stayed', 'cancelled' => 'Cancelled', 'no_show' => 'No-show', 'expired' => 'Expired',
];
$payLabels = [
    'unpaid' => 'Unpaid', 'partial' => 'Part paid', 'paid' => 'Paid',
    'refunded' => 'Refunded', 'partially_refunded' => 'Partly refunded',
];
$chip = fn(string $cls, string $text) => '<span class="acct-chip ' . $cls . '">' . e($text) . '</span>';

public_header('My bookings', 'account');
?>
<div class="acct-wrap">

  <?php if (isset($_GET['welcome'])): ?>
    <div class="acct-banner">Welcome, <?= e($acc['first_name']) ?>. Your account is ready.</div>
  <?php endif; ?>

  <div class="acct-hero">
    <div>
      <h1>Hello, <?= e($acc['first_name']) ?></h1>
      <p>Your stays, payments and bookings in one place.</p>
    </div>
    <div class="acct-actions">
      <a class="acct-btn" href="<?= e(url('account/profile.php')) ?>">My details</a>
      <a class="acct-btn gold" href="<?= e(url('book.php')) ?>">Book a new stay</a>
    </div>
  </div>

  <?php
    $totalStays = count($stays);
    $openCount = count($upcoming);
    $balanceTotal = array_sum(array_map(fn($x) => max(0, (float)$x['balance']), $stays));
    $since = $pdo->prepare('SELECT created_at FROM guest_accounts WHERE id = ?');
    $since->execute([$acc['id']]);
    $memberSince = ($c = $since->fetchColumn()) ? date('M Y', strtotime($c)) : '-';
  ?>
  <div class="acct-stats">
    <div class="acct-stat"><span>Upcoming stays</span><strong><?= $openCount ?></strong></div>
    <div class="acct-stat"><span>Total bookings</span><strong><?= $totalStays ?></strong></div>
    <div class="acct-stat due"><span>Balance due</span><strong><?= money($balanceTotal) ?></strong></div>
    <div class="acct-stat"><span>Member since</span><strong><?= e($memberSince) ?></strong></div>
  </div>

  <?php if ($next): ?>
  <div class="acct-next">
    <div class="left">
      <span class="eyebrow">Your next stay</span>
      <h2><?= e($next['type_name'] ?? 'Your room') ?></h2>
      <div class="meta"><?= e(date('D j M Y', strtotime($next['check_in']))) ?> to <?= e(date('D j M Y', strtotime($next['check_out']))) ?>
        · <?= (int)$next['nights'] ?> night<?= (int)$next['nights'] === 1 ? '' : 's' ?></div>
      <div class="meta" style="margin-top:8px">Booking <strong style="color:#d4af37"><?= e($next['reference']) ?></strong>
        · <?= e($labels[$next['status']] ?? $next['status']) ?></div>
    </div>
    <div class="right">
      <a class="acct-btn" href="<?= e(url('confirm.php?ref=' . urlencode($next['reference']))) ?>">View booking</a>
      <a class="acct-btn" href="<?= e(url('account/invoice.php?ref=' . urlencode($next['reference']))) ?>">View invoice</a>
      <?php if ($next['can_pay']): ?>
        <a class="acct-btn gold" href="<?= e(url('pay.php?ref=' . urlencode($next['reference']))) ?>">Pay balance <?= money($next['balance']) ?></a>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="acct-quick">
    <a href="<?= e(url('book.php')) ?>"><strong>Book a room</strong><span>Choose dates and see the price before you pay.</span></a>
    <a href="<?= e(url('account/profile.php')) ?>"><strong>Update my details</strong><span>Change your name, phone or password.</span></a>
    <a href="<?= e(url('contact.php')) ?>"><strong>Contact the hotel</strong><span>Questions about a stay? We are happy to help.</span></a>
  </div>

  <h2 class="acct-section-title">All my bookings</h2>

  <?php if (!$stays): ?>
    <div class="acct-empty">
      <p style="font-size:1.05rem;margin:0 0 14px">You have no bookings yet.</p>
      <a class="acct-btn gold" href="<?= e(url('book.php')) ?>">Find a room</a>
    </div>
  <?php else: ?>
  <div class="acct-stays">
    <?php foreach ($stays as $s):
        $payKey = $s['payment_status'];
    ?>
    <div class="acct-stay">
      <div>
        <div class="ref"><?= e($s['reference']) ?></div>
        <h3><?= e($s['type_name'] ?? 'Room') ?><?= (int)$s['room_count'] > 1 ? ' (' . (int)$s['room_count'] . ' rooms)' : '' ?></h3>
        <div class="dates"><?= e(date('j M Y', strtotime($s['check_in']))) ?> to <?= e(date('j M Y', strtotime($s['check_out']))) ?>
          · <?= (int)$s['nights'] ?> night<?= (int)$s['nights'] === 1 ? '' : 's' ?></div>
        <div class="acct-chips">
          <?= $chip('chip-' . $s['status'], $labels[$s['status']] ?? $s['status']) ?>
          <?= $chip('chip-' . $payKey, $payLabels[$payKey] ?? $payKey) ?>
        </div>
        <?php if ($s['status'] === 'cancelled' && $s['cancelled_at']): ?>
          <div class="muted" style="margin-top:8px">Cancelled on <?= e(date('j M Y', strtotime($s['cancelled_at']))) ?>
            <?php if ((float)$s['cancellation_refund_amount'] > 0): ?>
              · Refund of <?= money($s['cancellation_refund_amount']) ?>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="acct-money">
        <strong><?= money($s['total_amount']) ?></strong>
        <div class="muted">Paid <?= money($s['paid']) ?></div>
        <?php if ($s['balance'] > 0 && in_array($s['status'], ['pending', 'confirmed', 'checked_in'], true)): ?>
          <div class="due">Balance due <?= money($s['balance']) ?></div>
        <?php endif; ?>
      </div>
      <div class="acct-links">
        <a class="acct-btn" href="<?= e(url('confirm.php?ref=' . urlencode($s['reference']))) ?>">View booking</a>
        <a class="acct-btn" href="<?= e(url('account/invoice.php?ref=' . urlencode($s['reference']))) ?>">Invoice</a>
        <?php if ($s['can_pay']): ?>
          <a class="acct-btn gold" href="<?= e(url('pay.php?ref=' . urlencode($s['reference']))) ?>">Pay balance</a>
        <?php endif; ?>
        <?php if ($s['can_cancel']): ?>
          <a class="acct-btn danger" href="<?= e(url('cancel.php?ref=' . urlencode($s['reference']))) ?>">Cancel booking</a>
        <?php endif; ?>
        <?php if ($s['type_slug']): ?>
          <a class="acct-btn" href="<?= e(url('book.php?room_type=' . urlencode($s['type_slug']))) ?>">Book again</a>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <p style="margin-top:34px;text-align:center"><a class="acct-btn" href="<?= e(url('account/logout.php')) ?>">Log out</a></p>
</div>
<?php public_footer(); ?>
