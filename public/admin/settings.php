<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('settings.manage');
$pdo = db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $values = $_POST['s'] ?? [];
    $numeric = ['hold_minutes_unpaid_online', 'cancellation_free_hours', 'vat_percent'];
    foreach ($values as $key => $value) {
        $value = trim((string)$value);
        if (in_array($key, $numeric, true) && $value !== '' && !is_numeric($value)) {
            $errors[] = 'Setting "' . $key . '" must be a number.';
        }
        if (in_array($key, ['check_in_time', 'check_out_time'], true) && $value !== '' && !preg_match('/^\d{2}:\d{2}$/', $value)) {
            $errors[] = 'Times must look like 14:00.';
        }
    }
    if (!$errors) {
        $up = $pdo->prepare('UPDATE settings SET `value` = ? WHERE `key` = ?');
        foreach ($values as $key => $value) {
            $up->execute([trim((string)$value), $key]);
        }
        audit('settings.updated', 'settings', null, null, $values);
        flash_set('Settings saved.');
        redirect(url('admin/settings.php'));
    }
}

$rows = $pdo->query('SELECT `key`, `value` FROM settings ORDER BY `key`')->fetchAll();
admin_header('Settings', 'settings');
?>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" class="panel" style="max-width:720px">
  <?= csrf_field() ?>
  <div class="form-grid">
    <?php foreach ($rows as $r): ?>
      <div class="<?= strlen((string)$r['value']) > 60 ? 'full' : '' ?>">
        <label><?= e(str_replace('_', ' ', $r['key'])) ?></label>
        <input name="s[<?= e($r['key']) ?>]" value="<?= e($r['value']) ?>">
      </div>
    <?php endforeach; ?>
    <div class="full"><button class="btn btn-gold" type="submit">Save settings</button></div>
  </div>
</form>
<p class="muted-small" style="margin-top:14px;max-width:720px">Use 1 to allow pay on arrival, 0 to turn it off. Times use 24-hour format, e.g. 14:00.</p>
<?php admin_footer(); ?>
