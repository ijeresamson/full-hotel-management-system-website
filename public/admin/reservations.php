<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('reservations.view');
$pdo = db();

$statuses = ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'checked_in' => 'Checked in', 'checked_out' => 'Checked out',
             'cancelled' => 'Cancelled', 'no_show' => 'No show', 'expired' => 'Expired'];
$payStatuses = ['unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid', 'refunded' => 'Refunded', 'partially_refunded' => 'Partly refunded'];

$status = $_GET['status'] ?? '';
$pay = $_GET['payment'] ?? '';
$from = valid_date($_GET['from'] ?? '') ? $_GET['from'] : '';
$to = valid_date($_GET['to'] ?? '') ? $_GET['to'] : '';
$q = trim($_GET['q'] ?? '');
if (!isset($statuses[$status])) $status = '';
if (!isset($payStatuses[$pay])) $pay = '';

$where = [];
$params = [];
if ($status !== '') { $where[] = 'r.status = ?'; $params[] = $status; }
if ($pay !== '') { $where[] = 'r.payment_status = ?'; $params[] = $pay; }
if ($from !== '') { $where[] = 'r.check_in >= ?'; $params[] = $from; }
if ($to !== '') { $where[] = 'r.check_in <= ?'; $params[] = $to; }
if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(r.reference LIKE ? OR g.last_name LIKE ? OR g.first_name LIKE ? OR g.email LIKE ? OR g.phone LIKE ? OR rm.room_number LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
$sql = "SELECT r.id, r.reference, r.check_in, r.check_out, r.nights, r.status, r.payment_status, r.payment_method, r.total_amount,
               g.first_name, g.last_name, g.phone,
               (SELECT GROUP_CONCAT(rm2.room_number ORDER BY rm2.room_number SEPARATOR ', ')
                  FROM reservation_rooms rr2 JOIN rooms rm2 ON rm2.id = rr2.room_id WHERE rr2.reservation_id = r.id) AS rooms,
               (SELECT GROUP_CONCAT(DISTINCT rt.name SEPARATOR ', ')
                  FROM reservation_rooms rr3 JOIN room_types rt ON rt.id = rr3.room_type_id WHERE rr3.reservation_id = r.id) AS room_types
        FROM reservations r
        JOIN guests g ON g.id = r.guest_id
        LEFT JOIN reservation_rooms rr ON rr.reservation_id = r.id
        LEFT JOIN rooms rm ON rm.id = rr.room_id"
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . ' GROUP BY r.id ORDER BY r.check_in DESC, r.id DESC LIMIT 500';
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

if (($_GET['export'] ?? '') === 'csv') {
    $data = array_map(fn($r) => [$r['reference'], $r['first_name'] . ' ' . $r['last_name'], $r['phone'], $r['rooms'], $r['room_types'],
        $r['check_in'], $r['check_out'], $r['nights'], $r['status'], $r['payment_method'], $r['payment_status'], $r['total_amount']], $rows);
    csv_out('reservations-' . gmdate('Y-m-d') . '.csv',
        ['Reference', 'Guest', 'Phone', 'Room numbers', 'Room type', 'Check-in', 'Check-out', 'Nights', 'Status', 'Payment method', 'Payment status', 'Total'], $data);
}

$counts = [];
foreach ($pdo->query('SELECT status, COUNT(*) AS n FROM reservations GROUP BY status') as $c) {
    $counts[$c['status']] = (int)$c['n'];
}
$today = gmdate('Y-m-d');

admin_header('Reservations', 'reservations');
?>
<div class="chip-row">
  <a class="chip <?= $status === '' ? 'active' : '' ?>" href="?">All <span><?= array_sum($counts) ?></span></a>
  <?php foreach ($statuses as $key => $label): ?>
    <a class="chip <?= $status === $key ? 'active' : '' ?>" href="?status=<?= $key ?>"><?= e($label) ?> <span><?= (int)($counts[$key] ?? 0) ?></span></a>
  <?php endforeach; ?>
</div>

<form method="get" class="filter-bar">
  <div><label>Payment</label>
    <select name="payment"><option value="">Any</option><?php foreach ($payStatuses as $k => $v): ?><option value="<?= $k ?>" <?= $pay === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
  <div><label>Arrival from</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label>Arrival to</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <div class="grow"><label>Search</label><input name="q" value="<?= e($q) ?>" placeholder="Reference, name, email, phone or room number"></div>
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <div class="filter-actions">
    <button class="btn btn-dark btn-sm" type="submit">Filter</button>
    <a class="btn btn-outline btn-sm" style="color:var(--gold-deep)" href="?<?= e(http_build_query(array_filter(['status' => $status, 'payment' => $pay, 'from' => $from, 'to' => $to, 'q' => $q, 'export' => 'csv']))) ?>">Export CSV</a>
  </div>
</form>

<table class="res-table">
  <thead>
    <tr><th>Reference</th><th>Guest</th><th>Room</th><th>Dates</th><th>Total</th><th>Status</th><th>Payment</th><th></th></tr>
  </thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="8" class="muted">No reservations match these filters.</td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <tr class="<?= $r['check_in'] === $today && $r['status'] === 'confirmed' ? 'arriving' : '' ?>">
      <td><strong><?= e($r['reference']) ?></strong>
        <?php if ($r['check_in'] === $today && $r['status'] === 'confirmed'): ?><br><span class="badge success">Arriving today</span><?php endif; ?></td>
      <td><?= e($r['first_name'] . ' ' . $r['last_name']) ?><br><small class="muted"><?= e($r['phone']) ?></small></td>
      <td>
        <div class="room-cell">
          <span class="room-number"><?= e($r['rooms'] ?: 'Not assigned') ?></span>
          <small class="muted"><?= e($r['room_types'] ?: '') ?></small>
        </div>
      </td>
      <td><?= e($r['check_in']) ?> &rarr; <?= e($r['check_out']) ?><br><small class="muted"><?= (int)$r['nights'] ?> night(s)</small></td>
      <td><strong><?= money($r['total_amount']) ?></strong><br><small class="muted"><?= $r['payment_method'] === 'online' ? 'Online' : 'Pay on arrival' ?></small></td>
      <td><?= badge($r['status']) ?></td>
      <td><?= badge($r['payment_status']) ?></td>
      <td><a class="link-gold" href="<?= url('admin/reservation.php?id=' . (int)$r['id']) ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
