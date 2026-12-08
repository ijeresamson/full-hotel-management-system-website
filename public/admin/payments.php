<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('payments.view');
$pdo = db();
$from = valid_date($_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-01');
$to = valid_date($_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
$to = $to < $from ? $from : $to;

$st = $pdo->prepare(
    "SELECT p.id, r.id AS rid, p.paid_at, p.type, p.method, p.channel, p.amount, p.status, p.note,
            r.reference, g.first_name, g.last_name
     FROM payments p JOIN reservations r ON r.id = p.reservation_id JOIN guests g ON g.id = r.guest_id
     WHERE DATE(p.paid_at) BETWEEN ? AND ? ORDER BY p.paid_at DESC LIMIT 1000"
);
$st->execute([$from, $to]);
$rows = $st->fetchAll();

$collected = 0; $refunded = 0;
foreach ($rows as $r) {
    if ($r['status'] !== 'success') continue;
    if ($r['type'] === 'refund') $refunded += $r['amount']; else $collected += $r['amount'];
}

if (($_GET['export'] ?? '') === 'csv' && user_can('reports.view')) {
    $data = array_map(fn($r) => [$r['paid_at'], $r['reference'], $r['first_name'] . ' ' . $r['last_name'], $r['type'], $r['method'], $r['channel'], $r['amount'], $r['status']], $rows);
    csv_out('payments-' . $from . '-to-' . $to . '.csv', ['Date','Reference','Guest','Type','Method','Channel','Amount','Status'], $data);
}

admin_header('Payments', 'payments');
?>
<form method="get" class="inline-form" style="margin-bottom:22px">
  <div><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <div><button class="btn btn-dark btn-sm" type="submit">Show</button></div>
  <?php if (user_can('reports.view')): ?><div><a class="btn btn-outline btn-sm" style="color:var(--gold-deep)" href="?from=<?= e($from) ?>&to=<?= e($to) ?>&export=csv">Export CSV</a></div><?php endif; ?>
</form>
<div class="kpis" style="display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-bottom:24px">
  <div class="kpi"><div class="muted">Collected</div><div class="num"><?= money($collected) ?></div></div>
  <div class="kpi"><div class="muted">Refunded</div><div class="num"><?= money($refunded) ?></div></div>
</div>
<table>
  <thead><tr><th>Date (UTC)</th><th>Reference</th><th>Guest</th><th>Type</th><th>Method</th><th>Channel</th><th>Amount</th><th>Status</th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="8" class="muted">No payments in this period.</td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= e($r['paid_at']) ?></td><td><a class="link-gold" href="<?= url('admin/reservation.php?id=' . (int)$r['rid']) ?>"><?= e($r['reference']) ?></a></td>
      <td><?= e($r['first_name'] . ' ' . $r['last_name']) ?></td><td><?= e(status_label($r['type'])) ?></td><td><?= e(status_label($r['method'])) ?></td>
      <td><?= e(status_label($r['channel'])) ?></td><td><?= money($r['amount']) ?></td><td><?= badge($r['status']) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
