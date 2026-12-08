<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('dashboard.view');
$pdo = db();
$thisMonth = gmdate('Y-m');

// Money: everything received and refunded, all time and this month
$money = $pdo->query(
    "SELECT
       COALESCE(SUM(CASE WHEN type = 'payment' THEN amount END), 0) AS paid_total,
       COALESCE(SUM(CASE WHEN type = 'refund'  THEN amount END), 0) AS refund_total,
       COALESCE(SUM(CASE WHEN type = 'payment' AND DATE_FORMAT(paid_at, '%Y-%m') = DATE_FORMAT(UTC_DATE(), '%Y-%m') THEN amount END), 0) AS paid_month,
       COALESCE(SUM(CASE WHEN type = 'refund'  AND DATE_FORMAT(paid_at, '%Y-%m') = DATE_FORMAT(UTC_DATE(), '%Y-%m') THEN amount END), 0) AS refund_month
     FROM payments WHERE status = 'success'"
)->fetch();
$netTotal = (float)$money['paid_total'] - (float)$money['refund_total'];
$netMonth = (float)$money['paid_month'] - (float)$money['refund_month'];

// Guests today
$today = $pdo->query(
    "SELECT
       (SELECT COUNT(*) FROM reservations WHERE status = 'confirmed' AND check_in = UTC_DATE()) AS arrivals,
       (SELECT COUNT(*) FROM reservations WHERE status = 'checked_in') AS in_house,
       (SELECT COUNT(*) FROM reservations WHERE status = 'checked_in' AND check_out = UTC_DATE()) AS departures,
       (SELECT COUNT(*) FROM reservations WHERE status = 'pending') AS pending_holds,
       (SELECT COUNT(*) FROM rooms WHERE deleted_at IS NULL) AS total_rooms,
       (SELECT COUNT(*) FROM rooms WHERE deleted_at IS NULL AND status = 'occupied') AS occupied_rooms"
)->fetch();
$occupancy = (int)$today['total_rooms'] ? round((int)$today['occupied_rooms'] / (int)$today['total_rooms'] * 100) : 0;

// Latest money movements
$movements = $pdo->query(
    "SELECT p.type, p.method, p.amount, p.status, p.paid_at, r.reference
     FROM payments p JOIN reservations r ON r.id = p.reservation_id
     ORDER BY p.created_at DESC LIMIT 10"
)->fetchAll();

// Latest bookings
$recent = $pdo->query(
    "SELECT r.id, r.reference, r.check_in, r.check_out, r.status, r.payment_status, r.total_amount,
            g.first_name, g.last_name
     FROM reservations r JOIN guests g ON g.id = r.guest_id
     ORDER BY r.created_at DESC LIMIT 8"
)->fetchAll();

admin_header('Dashboard', 'dashboard');
?>
<h3 class="section-title">Money</h3>
<div class="kpi-grid">
  <div class="kpi kpi-gold">
    <div class="muted">Total paid by customers</div>
    <div class="num"><?= money($money['paid_total']) ?></div>
    <small class="muted">This month: <?= money($money['paid_month']) ?></small>
  </div>
  <div class="kpi kpi-blue">
    <div class="muted">Total refunded</div>
    <div class="num"><?= money($money['refund_total']) ?></div>
    <small class="muted">This month: <?= money($money['refund_month']) ?></small>
  </div>
  <div class="kpi kpi-green">
    <div class="muted">Net kept by the hotel</div>
    <div class="num"><?= money($netTotal) ?></div>
    <small class="muted">This month: <?= money($netMonth) ?></small>
  </div>
</div>

<h3 class="section-title">Guests today</h3>
<div class="kpi-grid kpi-grid-4">
  <div class="kpi"><div class="muted">Arrivals</div><div class="num"><?= (int)$today['arrivals'] ?></div></div>
  <div class="kpi"><div class="muted">In the hotel</div><div class="num"><?= (int)$today['in_house'] ?></div></div>
  <div class="kpi"><div class="muted">Departures</div><div class="num"><?= (int)$today['departures'] ?></div></div>
  <div class="kpi"><div class="muted">Occupancy</div><div class="num"><?= (int)$occupancy ?>%</div></div>
</div>
<?php if ((int)$today['pending_holds'] > 0): ?>
  <div class="flash flash-error" style="margin:0 0 20px"><?= (int)$today['pending_holds'] ?> booking(s) waiting for payment.
    <a class="link-gold" href="<?= url('admin/reservations.php?status=pending') ?>">Review</a></div>
<?php endif; ?>

<div class="dash-grid">
  <div>
    <h3 class="section-title">Latest payments and refunds</h3>
    <table>
      <thead><tr><th>Date (UTC)</th><th>Booking</th><th>Type</th><th>Method</th><th>Amount</th><th>Status</th></tr></thead>
      <tbody>
      <?php if (!$movements): ?><tr><td colspan="6" class="muted">No payments yet.</td></tr><?php endif; ?>
      <?php foreach ($movements as $m): ?>
        <tr>
          <td><?= e($m['paid_at']) ?></td>
          <td><?= e($m['reference']) ?></td>
          <td><?= $m['type'] === 'refund' ? '<span class="badge refunded">Refund</span>' : '<span class="badge success">Payment</span>' ?></td>
          <td><?= e(status_label($m['method'])) ?></td>
          <td><strong><?= money($m['amount']) ?></strong></td>
          <td><?= badge($m['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div>
    <h3 class="section-title">Latest bookings</h3>
    <table>
      <thead><tr><th>Reference</th><th>Guest</th><th>Dates</th><th>Status</th><th>Payment</th><th></th></tr></thead>
      <tbody>
      <?php if (!$recent): ?><tr><td colspan="6" class="muted">No bookings yet.</td></tr><?php endif; ?>
      <?php foreach ($recent as $r): ?>
        <tr>
          <td><strong><?= e($r['reference']) ?></strong></td>
          <td><?= e($r['first_name'] . ' ' . $r['last_name']) ?></td>
          <td><?= e($r['check_in']) ?> &rarr; <?= e($r['check_out']) ?></td>
          <td><?= badge($r['status']) ?></td>
          <td><?= badge($r['payment_status']) ?></td>
          <td><a class="link-gold" href="<?= url('admin/reservation.php?id=' . (int)$r['id']) ?>">Open</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php admin_footer(); ?>
