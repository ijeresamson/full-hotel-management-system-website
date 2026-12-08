<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('rooms.manage');
$pdo = db();
$units = ['per_item' => 'Per item', 'per_person' => 'Per person', 'per_night' => 'Per night', 'per_stay' => 'Per stay'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'toggle') {
        $pdo->prepare('UPDATE services SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        audit('service.toggled', 'service', $id);
        redirect(url('admin/services.php'));
    }

    if ($action === 'delete') {
        $used = $pdo->prepare('SELECT COUNT(*) FROM reservation_services WHERE service_id = ?');
        $used->execute([$id]);
        if ((int)$used->fetchColumn() > 0) {
            flash_set('This service is already on guest bookings, so it cannot be erased. Take it off sale instead.', 'error');
        } else {
            $img = $pdo->prepare('SELECT image, name FROM services WHERE id = ?');
            $img->execute([$id]);
            $old = $img->fetch();
            $pdo->prepare('DELETE FROM services WHERE id = ?')->execute([$id]);
            delete_upload($old['image'] ?? null);
            audit('service.deleted', 'service', $id, ['name' => $old['name'] ?? ''], null);
            flash_set('Service permanently deleted.', 'success');
        }
        redirect(url('admin/services.php'));
    }

    $name = trim($_POST['name'] ?? '');
    $price = round((float)($_POST['price'] ?? -1), 2);
    $unit = $_POST['pricing_unit'] ?? '';
    $cat = (int)($_POST['category_id'] ?? 0);
    $desc = trim($_POST['description'] ?? '') ?: null;
    $taxable = isset($_POST['is_taxable']) ? 1 : 0;
    if ($name === '' || $price < 0 || !isset($units[$unit]) || $cat < 1) {
        flash_set('Enter a name, a price (0 or more), a unit and a category.', 'error');
        redirect(url('admin/services.php'));
    }

    try {
        $newImage = save_upload('image', 'services');
    } catch (RuntimeException $ex) {
        flash_set($ex->getMessage(), 'error');
        redirect(url('admin/services.php'));
    }
    $removeImage = isset($_POST['remove_image']);

    if ($action === 'update' && $id) {
        $cur = $pdo->prepare('SELECT image FROM services WHERE id = ?');
        $cur->execute([$id]);
        $oldImage = $cur->fetchColumn() ?: null;
        $image = $newImage ?: ($removeImage ? null : $oldImage);
        if ($newImage || $removeImage) {
            delete_upload($oldImage);
        }
        $pdo->prepare('UPDATE services SET category_id=?, name=?, description=?, price=?, pricing_unit=?, is_taxable=?, image=? WHERE id=?')
            ->execute([$cat, $name, $desc, $price, $unit, $taxable, $image, $id]);
        audit('service.updated', 'service', $id, null, ['price' => $price]);
        flash_set('Service updated. The website shows the new details straight away.', 'success');
    } elseif ($action === 'create') {
        $pdo->prepare('INSERT INTO services (category_id, name, description, price, pricing_unit, is_taxable, image, is_active) VALUES (?,?,?,?,?,?,?,1)')
            ->execute([$cat, $name, $desc, $price, $unit, $taxable, $newImage]);
        audit('service.created', 'service', (int)$pdo->lastInsertId(), null, ['name' => $name, 'price' => $price]);
        flash_set('Service added. It now shows on the Services page of the website.', 'success');
    }
    redirect(url('admin/services.php'));
}

$services = $pdo->query(
    'SELECT s.*, c.name AS category FROM services s JOIN service_categories c ON c.id = s.category_id ORDER BY c.name, s.name'
)->fetchAll();
$cats = $pdo->query('SELECT id, name FROM service_categories ORDER BY name')->fetchAll();

admin_header('Services and extras', 'services');
?>
<div class="panel-inline">
  <span class="eyebrow">Add a service</span>
  <form method="post" enctype="multipart/form-data" class="form-grid" style="margin-top:14px">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <div><label>Name</label><input name="name" required placeholder="e.g. Airport transfer"></div>
    <div><label>Category</label><select name="category_id"><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div><label>Price (<?= e(CURRENCY) ?>)</label><input type="number" step="0.01" min="0" name="price" required></div>
    <div><label>Charged</label><select name="pricing_unit"><?php foreach ($units as $k => $v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="full"><label>Description (shown to guests)</label><input name="description" placeholder="A short, inviting line about the service"></div>
    <div class="full"><label>Photo</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="file-input">
      <small class="muted-small">JPG, PNG or WEBP, up to 5 MB. Shown on the Services page.</small></div>
    <div><label><input type="checkbox" name="is_taxable" value="1" checked style="width:auto"> Taxable (VAT applies)</label></div>
    <div class="full form-actions"><button class="btn btn-gold" type="submit">Add service</button></div>
  </form>
</div>

<?php foreach ($services as $s): ?>
  <form method="post" id="svc-<?= (int)$s['id'] ?>" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"></form>
<?php endforeach; ?>
<table>
  <thead><tr><th>Photo</th><th>Service</th><th>Category</th><th>Price</th><th>Charged</th><th>VAT</th><th>Website</th><th>Actions</th></tr></thead>
  <tbody>
  <?php if (!$services): ?><tr><td colspan="8" class="muted">No services yet. Add one above.</td></tr><?php endif; ?>
  <?php foreach ($services as $s): $f = 'form="svc-' . (int)$s['id'] . '"'; ?>
    <tr>
      <td>
        <?php if ($s['image']): ?><img class="thumb-service" src="<?= url('assets/' . e($s['image'])) ?>" alt=""><?php else: ?><span class="thumb thumb-empty">No photo</span><?php endif; ?>
        <input <?= $f ?> type="file" name="image" accept="image/jpeg,image/png,image/webp" class="file-inline" style="margin-top:6px">
        <?php if ($s['image']): ?><label style="text-transform:none;letter-spacing:0;font-size:.75rem"><input <?= $f ?> type="checkbox" name="remove_image" value="1" style="width:auto"> Remove photo</label><?php endif; ?>
      </td>
      <td>
        <input <?= $f ?> type="hidden" name="action" value="update">
        <input <?= $f ?> name="name" value="<?= e($s['name']) ?>" required style="min-width:150px">
        <input <?= $f ?> name="description" value="<?= e($s['description']) ?>" placeholder="Short description" style="margin-top:6px;font-size:.8rem">
      </td>
      <td><select <?= $f ?> name="category_id"><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$s['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></td>
      <td><input <?= $f ?> type="number" step="0.01" min="0" name="price" value="<?= e($s['price']) ?>" style="width:120px"></td>
      <td><select <?= $f ?> name="pricing_unit"><?php foreach ($units as $k => $v): ?><option value="<?= $k ?>" <?= $s['pricing_unit'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></td>
      <td><input <?= $f ?> type="checkbox" name="is_taxable" value="1" style="width:auto" <?= $s['is_taxable'] ? 'checked' : '' ?>></td>
      <td>
        <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <button class="btn btn-outline btn-sm" style="color:var(--gold-deep)"><?= $s['is_active'] ? 'Live' : 'Hidden' ?></button></form>
      </td>
      <td class="row-actions">
        <button <?= $f ?> class="btn btn-dark btn-sm">Save</button>
        <form method="post" style="display:inline" data-confirm="Permanently delete <?= e($s['name']) ?> from the database?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <button class="btn btn-danger btn-sm">Delete</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php admin_footer(); ?>
