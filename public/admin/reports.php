<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('reports.view');
$pdo = db();

$monthly = $pdo->query(
    "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS ym,
            SUM(CASE WHEN type = 'refund' THEN 0 ELSE amount END) AS collected,
            SUM(CASE WHEN type = 'refund' THEN amount ELSE 0 END) AS refunded
     FROM payments WHERE status = 'success' AND paid_at >= DATE_SUB(UTC_DATE(), INTERVAL 12 MONTH)
     GROUP BY ym ORDER BY ym DESC"
)->fetchAll();

$byStatus = $pdo->query(
    "SELECT status, COUNT(*) AS n, COALESCE(SUM(total_amount),0) AS value FROM reservations
     WHERE check_in >= DATE_SUB(UTC_DATE(), INTERVAL 30 DAY) GROUP BY status ORDER BY n DESC"
)->fetchAll();

$active = (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE deleted_at IS NULL AND status <> 'out_of_service'")->fetchColumn();
$occupied = (int)$pdo->query("SELECT COUNT(*) FROM reservation_rooms rr JOIN reservations r ON r.id = rr.reservation_id
                              WHERE r.status = 'checked_in' AND rr.is_active = 1")->fetchColumn();
$occupancy = $active ? round($occupied / $active * 100) : 0;

$upcoming = $pdo->query(
    "SELECT check_in AS day, SUM(status = 'confirmed') AS arrivals FROM reservations
     WHERE check_in BETWEEN UTC_DATE() AND DATE_ADD(UTC_DATE(), INTERVAL 6 DAY) GROUP BY check_in ORDER BY check_in"
)->fetchAll();
$departures = $pdo->query(
    "SELECT check_out AS day, COUNT(*) AS departures FROM reservations
     WHERE status = 'checked_in' AND check_out BETWEEN UTC_DATE() AND DATE_ADD(UTC_DATE(), INTERVAL 6 DAY) GROUP BY check_out"
)->fetchAll();

admin_header('Reports', 'reports');
?>
<div class="kpis" style="display:grid;grid-template-columns:repeat(3,1fr);gap:18px;margin-bottom:30px">
  <div class="kpi"><div class="muted">Occupancy now</div><div class="num"><?= (int)$occupancy ?>%</div><small class="muted"><?= $occupied ?> of <?= $active ?> rooms</small></div>
  <div class="kpi"><div class="muted">Bookings (last 30 days, by status)</div>
    <div class="num" style="font-size:1.2rem"><?php foreach ($byStatus as $s) echo e(status_label($s['status'])) . ': ' . (int)$s['n'] . '<br>'; ?></div></div>
  <div class="kpi"><div class="muted">Next 7 days</div>
    <div class="num" style="font-size:1.1rem"><?php foreach ($upcoming as $u) echo e($u['day']) . ': ' . (int)$u['arrivals'] . ' arrivals<br>'; ?></div></div>
</div>
<h2 class="admin-h2" style="font-size:1.5rem">Revenue by month</h2>
<table>
  <thead><tr><th>Month</th><th>Collected</th><th>Refunded</th><th>Net</th></tr></thead>
  <tbody>
  <?php if (!$monthly): ?><tr><td colspan="4" class="muted">No payments in the last 12 months.</td></tr><?php endif; ?>
  <?php foreach ($monthly as $m): ?>
    <tr><td><?= e($m['ym']) ?></td><td><?= money($m['collected']) ?></td><td><?= money($m['refunded']) ?></td><td><?= money($m['collected'] - $m['refunded']) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
