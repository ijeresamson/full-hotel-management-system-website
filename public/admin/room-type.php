<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('rooms.manage');
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$pdo = db();
$errors = [];

$type = ['name'=>'','slug'=>'','short_desc'=>'','description'=>'','base_price'=>'','max_adults'=>2,'max_children'=>0,
         'bed_config'=>'','size_sqm'=>'','view_type'=>'','cover_image'=>'','sort_order'=>0,'is_active'=>1];
$selected = [];
$gallery = [];
if ($id) {
    $st = $pdo->prepare('SELECT * FROM room_types WHERE id = ? AND deleted_at IS NULL');
    $st->execute([$id]);
    $found = $st->fetch();
    if (!$found) { http_response_code(404); exit('Room type not found.'); }
    $type = $found;
    $am = $pdo->prepare('SELECT amenity_id FROM room_type_amenities WHERE room_type_id = ?');
    $am->execute([$id]);
    $selected = array_map('intval', array_column($am->fetchAll(), 'amenity_id'));
}

// ---- Remove one gallery photo ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_image') {
    csrf_check();
    $img = $pdo->prepare('SELECT * FROM room_type_images WHERE id = ? AND room_type_id = ?');
    $img->execute([(int)$_POST['image_id'], $id]);
    if ($row = $img->fetch()) {
        $pdo->prepare('DELETE FROM room_type_images WHERE id = ?')->execute([$row['id']]);
        delete_upload($row['path']);
        audit('room_type.image_removed', 'room_type', $id);
        flash_set('Photo removed.');
    }
    redirect(url('admin/room-type.php?id=' . $id));
}

// ---- Permanently delete the room type from the database ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $rooms = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE room_type_id = ?');
    $rooms->execute([$id]);
    $history = $pdo->prepare('SELECT COUNT(*) FROM reservation_rooms WHERE room_type_id = ?');
    $history->execute([$id]);
    if ((int)$rooms->fetchColumn() > 0) {
        flash_set('This room type still has rooms. Delete or move those rooms first.', 'error');
        redirect(url('admin/room-type.php?id=' . $id));
    }
    if ((int)$history->fetchColumn() > 0) {
        flash_set('This room type has booking history, so it cannot be erased. Hide it instead by unticking "Show on the website".', 'error');
        redirect(url('admin/room-type.php?id=' . $id));
    }
    $files = [$type['cover_image'] ?? null];
    $imgs = $pdo->prepare('SELECT path FROM room_type_images WHERE room_type_id = ?');
    $imgs->execute([$id]);
    foreach ($imgs->fetchAll() as $row) { $files[] = $row['path']; }
    $name = (string)($type['name'] ?? '');
    $pdo->prepare('DELETE FROM room_types WHERE id = ?')->execute([$id]);   // amenities, photos and rates cascade
    foreach ($files as $f) { delete_upload($f); }
    audit('room_type.deleted', 'room_type', $id, ['name' => $name], null);
    flash_set('Room type "' . $name . '" permanently deleted.', 'success');
    redirect(url('admin/room-types.php'));
}

$unitsValue = $id ? (int)($type['units'] ?? 0) : 3;

// ---- Save create / edit ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    csrf_check();
    $unitsValue = max(0, (int)($_POST['units'] ?? $unitsValue));
    $name = trim($_POST['name'] ?? '');
    $in = [
        'name' => $name,
        'slug' => strtolower(trim($_POST['slug'] ?? '')) ?: strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-')),
        'short_desc' => trim($_POST['short_desc'] ?? '') ?: null,
        'description' => trim($_POST['description'] ?? '') ?: null,
        'base_price' => round((float)($_POST['base_price'] ?? -1), 2),
        'max_adults' => (int)($_POST['max_adults'] ?? 0),
        'max_children' => (int)($_POST['max_children'] ?? 0),
        'bed_config' => trim($_POST['bed_config'] ?? '') ?: null,
        'size_sqm' => (int)($_POST['size_sqm'] ?? 0) ?: null,
        'view_type' => trim($_POST['view_type'] ?? '') ?: null,
        'cover_image' => trim($_POST['cover_image'] ?? '') ?: null,
        'sort_order' => (int)($_POST['sort_order'] ?? 0),
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
        'units' => $unitsValue,
    ];
    $picked = array_map('intval', $_POST['amenities'] ?? []);

    if ($name === '') $errors[] = 'Enter a name for the room type.';
    if ($id) {
        $assignedStmt = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE room_type_id = ? AND deleted_at IS NULL');
        $assignedStmt->execute([$id]);
        $assignedNow = (int)$assignedStmt->fetchColumn();
        if ($unitsValue < $assignedNow) {
            $errors[] = 'This type already has ' . $assignedNow . ' room number(s) assigned on the Rooms page, so the count cannot be lower than ' . $assignedNow . '. Remove room numbers first, or enter ' . $assignedNow . ' or more.';
        }
    }
    if ($in['base_price'] < 0) $errors[] = 'Enter a valid nightly price (0 or more).';
    if ($in['max_adults'] < 1) $errors[] = 'At least one adult must be allowed.';
    $dup = $pdo->prepare('SELECT COUNT(*) FROM room_types WHERE slug = ? AND id <> ? AND deleted_at IS NULL');
    $dup->execute([$in['slug'], $id]);
    if ((int)$dup->fetchColumn() > 0) $errors[] = 'Another room type already uses that link name. Change the slug.';

    // Photo uploads (cover photo replaces the link if one is chosen)
    $newCover = null;
    $newGallery = [];
    if (!$errors) {
        try {
            $newCover = save_upload('cover_file', 'rooms');
            $newGallery = save_uploads('gallery', 'rooms');
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
    }

    if (!$errors) {
        if ($newCover) {
            $in['cover_image'] = $newCover;
        }
        if ($id) {
            $pdo->prepare('UPDATE room_types SET name=?, slug=?, short_desc=?, description=?, base_price=?, max_adults=?, max_children=?,
                           bed_config=?, size_sqm=?, view_type=?, cover_image=?, sort_order=?, is_active=?, units=? WHERE id=?')
                ->execute([...array_values($in), $id]);
            audit('room_type.updated', 'room_type', $id, null, ['price' => $in['base_price']]);
        } else {
            $pdo->prepare('INSERT INTO room_types (name, slug, short_desc, description, base_price, max_adults, max_children,
                           bed_config, size_sqm, view_type, cover_image, sort_order, is_active, units) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute(array_values($in));
            $id = (int)$pdo->lastInsertId();
            audit('room_type.created', 'room_type', $id, null, ['name' => $name]);
        }
        $pdo->prepare('DELETE FROM room_type_amenities WHERE room_type_id = ?')->execute([$id]);
        $link = $pdo->prepare('INSERT INTO room_type_amenities (room_type_id, amenity_id) VALUES (?, ?)');
        foreach (array_unique($picked) as $aid) { $link->execute([$id, $aid]); }

        $syncError = null; // Rooms are numbered on the Rooms page, never created here

        $count = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),0) FROM room_type_images WHERE room_type_id = $id")->fetchColumn();
        $imgIns = $pdo->prepare('INSERT INTO room_type_images (room_type_id, path, alt_text, sort_order) VALUES (?,?,?,?)');
        foreach ($newGallery as $path) { $imgIns->execute([$id, $path, $name, ++$count]); }

        if ($syncError !== null) {
            flash_set('Room type saved, but ' . $syncError, 'error');
        } else {
            flash_set('Room type saved' . ($newGallery ? ' with ' . count($newGallery) . ' new photo(s).' : '.') . ' Up to ' . $unitsValue . ' room(s) of this type can now be numbered on the Rooms page.', 'success');
        }
        redirect(url('admin/room-types.php'));
    }
    $type = array_merge($type, $in);
    $selected = $picked;
}

if ($id) {
    $g = $pdo->prepare('SELECT * FROM room_type_images WHERE room_type_id = ? ORDER BY sort_order, id');
    $g->execute([$id]);
    $gallery = $g->fetchAll();
}
$amenities = $pdo->query('SELECT id, name FROM amenities ORDER BY name')->fetchAll();

admin_header($id ? 'Edit room type' : 'New room type', 'room-types');
?>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" class="panel" style="max-width:860px">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)$id ?>">
  <div class="form-grid">
    <div><label>Name</label><input name="name" required value="<?= e($type['name']) ?>"></div>
    <div><label>Link name (slug, optional)</label><input name="slug" value="<?= e($type['slug']) ?>" placeholder="made from the name if blank"></div>
    <div class="full"><label>Short description</label><input name="short_desc" value="<?= e($type['short_desc']) ?>"></div>
    <div class="full"><label>Description</label><textarea name="description"><?= e($type['description']) ?></textarea></div>
    <div><label>Base nightly price (<?= e(CURRENCY) ?>)</label><input type="number" step="0.01" min="0" name="base_price" required value="<?= e($type['base_price']) ?>"></div>
    <div><label>Number of rooms of this type</label><input type="number" min="0" max="500" name="units" required value="<?= (int)$unitsValue ?>">
      <small class="muted-small">Example: 3 Basic rooms. The system creates them for you (101, 102, 103). Once all are booked for some dates, guests can't book this type for those dates.</small></div>
    <div><label>Bed configuration</label><input name="bed_config" value="<?= e($type['bed_config']) ?>" placeholder="1 King"></div>
    <div><label>Max adults</label><input type="number" min="1" max="10" name="max_adults" value="<?= (int)$type['max_adults'] ?>"></div>
    <div><label>Max children</label><input type="number" min="0" max="10" name="max_children" value="<?= (int)$type['max_children'] ?>"></div>
    <div><label>Size (sqm)</label><input type="number" min="0" name="size_sqm" value="<?= e($type['size_sqm']) ?>"></div>
    <div><label>View</label><input name="view_type" value="<?= e($type['view_type']) ?>" placeholder="Garden, City, Ocean"></div>
    <div class="full">
      <label>Cover photo</label>
      <?php if (!empty($type['cover_image'])): ?>
        <div class="photo-preview"><img src="<?= url('assets/' . e($type['cover_image'])) ?>" alt="Current cover"><span>Current cover</span></div>
      <?php endif; ?>
      <input type="file" name="cover_file" accept="image/jpeg,image/png,image/webp" class="file-input">
      <small class="muted-small">JPG, PNG or WEBP, up to 5 MB. Leave empty to keep the current photo.</small>
    </div>
    <div class="full"><label>Or cover photo path (advanced)</label><input name="cover_image" value="<?= e($type['cover_image']) ?>" placeholder="uploads/rooms/example.jpg"></div>
    <div class="full"><label>Add more photos</label>
      <input type="file" name="gallery[]" multiple accept="image/jpeg,image/png,image/webp" class="file-input">
      <small class="muted-small">Hold Ctrl to select several photos. Shown on the room page.</small>
    </div>
    <div><label>Display order on the website</label><input type="number" name="sort_order" value="<?= (int)$type['sort_order'] ?>">
      <small class="muted-small">Only changes the order types are listed (1 shows first). It does not affect the number of rooms.</small></div>
    <div class="full"><label>Amenities</label>
      <div class="amenity-grid">
        <?php foreach ($amenities as $a): ?>
          <label class="amenity-chip"><input type="checkbox" name="amenities[]" value="<?= (int)$a['id'] ?>" <?= in_array((int)$a['id'], $selected, true) ? 'checked' : '' ?>><span><?= e($a['name']) ?></span></label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="full"><label><input type="checkbox" name="is_active" value="1" style="width:auto" <?= $type['is_active'] ? 'checked' : '' ?>> Show on the website and take bookings</label></div>
    <div class="full form-actions">
      <button class="btn btn-gold" type="submit">Save room type</button>
      <a class="link-gold" href="<?= url('admin/room-types.php') ?>">Cancel</a>
    </div>
  </div>
</form>

<?php if ($id): ?>
<div class="panel" style="max-width:860px;margin-top:26px">
  <span class="eyebrow">Photo gallery</span>
  <?php if (!$gallery): ?>
    <p class="muted">No extra photos yet. Upload some above.</p>
  <?php else: ?>
    <div class="photo-grid">
      <?php foreach ($gallery as $img): ?>
        <div class="photo-tile">
          <img src="<?= url('assets/' . e($img['path'])) ?>" alt="<?= e($img['alt_text']) ?>">
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <input type="hidden" name="action" value="delete_image">
            <input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
            <button class="btn btn-outline btn-sm photo-remove" style="color:var(--gold-deep)">Remove</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<div class="panel danger-zone" style="max-width:860px;margin-top:26px">
  <span class="eyebrow" style="color:#a32d2d">Danger zone</span>
  <p class="muted">Permanently removes this room type and its photos from the database. Allowed only when it has no rooms and no booking history.</p>
  <form method="post" data-confirm="Permanently delete this room type from the database? This cannot be undone.">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <input type="hidden" name="action" value="delete">
    <button class="btn btn-danger btn-sm">Delete room type permanently</button>
  </form>
</div>
<?php endif; ?>
<?php admin_footer(); ?>
