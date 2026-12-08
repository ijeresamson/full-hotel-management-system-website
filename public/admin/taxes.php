<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('settings.manage');
$pdo = db();
$appliesTo = ['all' => 'Rooms and services', 'room' => 'Rooms only', 'service' => 'Services only'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $name = trim($_POST['name'] ?? '');
    $rate = round((float)($_POST['rate'] ?? -1), 2);
    $scope = $_POST['applies_to'] ?? '';
    $valid = $name !== '' && $rate >= 0 && $rate <= 100 && isset($appliesTo[$scope]);

    if ($action === 'create') {
        if (!$valid) {
            flash_set('Enter a name, a rate between 0 and 100, and who it applies to.', 'error');
        } else {
            $pdo->prepare('INSERT INTO tax_rates (name, rate, applies_to, is_active) VALUES (?, ?, ?, 1)')->execute([$name, $rate, $scope]);
            audit('tax.created', 'tax_rate', (int)$pdo->lastInsertId(), null, ['name' => $name, 'rate' => $rate]);
            flash_set('Tax added. It applies to new bookings from now on.');
        }
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        if (!$valid) {
            flash_set('Enter a name, a rate between 0 and 100, and who it applies to.', 'error');
        } else {
            $old = $pdo->prepare('SELECT name, rate, applies_to, is_active FROM tax_rates WHERE id = ?');
            $old->execute([$id]);
            $before = $old->fetch();
            $active = isset($_POST['is_active']) ? 1 : 0;
            $pdo->prepare('UPDATE tax_rates SET name = ?, rate = ?, applies_to = ?, is_active = ? WHERE id = ?')
                ->execute([$name, $rate, $scope, $active, $id]);
            audit('tax.updated', 'tax_rate', $id, $before, ['name' => $name, 'rate' => $rate, 'applies_to' => $scope, 'is_active' => $active]);
            flash_set('Tax saved. Bookings already made keep the tax they were charged.');
        }
    }
    redirect(url('admin/taxes.php'));
}

$taxes = $pdo->query('SELECT * FROM tax_rates ORDER BY is_active DESC, name')->fetchAll();
$total = (float)$pdo->query("SELECT COALESCE(SUM(rate),0) FROM tax_rates WHERE is_active = 1 AND applies_to IN ('all','room')")->fetchColumn();

admin_header('Taxes and VAT', 'taxes');
?>
<div class="kpis" style="display:grid;grid-template-columns:1fr 2fr;gap:18px;margin-bottom:26px">
  <div class="kpi"><div class="muted">Room tax applied to new bookings</div><div class="num"><?= number_format($total, 2) ?>%</div></div>
  <div class="kpi"><div class="muted">How it works</div>
    <p class="muted-small" style="margin-top:8px">Active taxes are added to the total when a guest books. Changing a rate never changes past bookings, so your records stay correct.</p></div>
</div>

<form method="post" class="panel" style="margin-bottom:26px">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="create">
  <span class="eyebrow">Add a tax</span>
  <div class="inline-form" style="margin-top:14px">
    <div><label>Name</label><input name="name" required placeholder="VAT"></div>
    <div><label>Rate (%)</label><input type="number" step="0.01" min="0" max="100" name="rate" required style="width:120px"></div>
    <div><label>Applies to</label><select name="applies_to"><?php foreach ($appliesTo as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div><button class="btn btn-gold btn-sm" type="submit">Add tax</button></div>
  </div>
</form>

<?php foreach ($taxes as $t): ?>
  <form method="post" id="tax-<?= (int)$t['id'] ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
  </form>
<?php endforeach; ?>
<table>
  <thead><tr><th>Name</th><th>Rate</th><th>Applies to</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php if (!$taxes): ?><tr><td colspan="5" class="muted">No taxes set up yet.</td></tr><?php endif; ?>
  <?php foreach ($taxes as $t): $f = 'form="tax-' . (int)$t['id'] . '"'; ?>
    <tr>
      <td><input <?= $f ?> name="name" value="<?= e($t['name']) ?>" required></td>
      <td><input <?= $f ?> type="number" step="0.01" min="0" max="100" name="rate" value="<?= e($t['rate']) ?>" required style="width:110px"> %</td>
      <td><select <?= $f ?> name="applies_to"><?php foreach ($appliesTo as $k => $v): ?><option value="<?= e($k) ?>" <?= $t['applies_to'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></td>
      <td><label style="text-transform:none;letter-spacing:0;margin:0"><input <?= $f ?> type="checkbox" name="is_active" value="1" style="width:auto" <?= $t['is_active'] ? 'checked' : '' ?>> Active</label></td>
      <td><button <?= $f ?> class="btn btn-dark btn-sm">Save</button></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="muted-small" style="margin-top:12px">To stop charging a tax, untick Active. Taxes are never deleted, so your history stays complete.</p>
<?php admin_footer(); ?>
