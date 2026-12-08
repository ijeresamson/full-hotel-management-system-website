<?php
require __DIR__ . '/../includes/bootstrap.php';
$st = db()->prepare('SELECT * FROM room_types WHERE slug = ? AND is_active = 1 AND deleted_at IS NULL');
$st->execute([$_GET['slug'] ?? '']);
$type = $st->fetch();
if (!$type) {
    http_response_code(404);
    public_header('Not found');
    echo '<section class="container" style="padding:120px 0"><h2>Room not found.</h2><p><a href="' . e(url('rooms.php')) . '">Back to rooms</a></p></section>';
    public_footer();
    exit;
}
$am = db()->prepare('SELECT a.name FROM room_type_amenities rta JOIN amenities a ON a.id = rta.amenity_id WHERE rta.room_type_id = ? ORDER BY a.name');
$am->execute([$type['id']]);
$amenities = $am->fetchAll();
$photos = db()->prepare('SELECT path, alt_text FROM room_type_images WHERE room_type_id = ? ORDER BY sort_order, id');
$photos->execute([$type['id']]);
$photos = $photos->fetchAll();
public_header($type['name'], 'rooms');
?>
<div class="room-hero" style="--img:url('<?= url('assets/' . $type['cover_image']) ?>')"></div>
<div class="container room-layout">
  <div class="panel">
    <div class="crumbs" style="color:var(--muted)"><a href="<?= url('rooms.php') ?>" style="color:var(--gold-deep)">Rooms</a> / <?= e($type['name']) ?></div>
    <span class="eyebrow">Room</span>
    <h1 style="font-size:3.2rem"><?= e($type['name']) ?></h1>
    <div class="divider left" style="margin:22px 0"></div>
    <p class="muted"><?= e($type['description']) ?></p>
    <h3 style="margin:38px 0 6px">Amenities</h3>
    <ul class="check-list"><?php foreach ($amenities as $a): ?><li><?= e($a['name']) ?></li><?php endforeach; ?></ul>
    <h3 style="margin:38px 0 6px">Room details</h3>
    <div class="spec-row"><span>Bed</span><span><?= e($type['bed_config']) ?></span></div>
    <div class="spec-row"><span>Size</span><span><?= (int)$type['size_sqm'] ?> sqm</span></div>
    <div class="spec-row"><span>View</span><span><?= e($type['view_type']) ?></span></div>
    <div class="spec-row"><span>Maximum guests</span><span><?= (int)$type['max_adults'] ?> adults<?= (int)$type['max_children'] ? ', ' . (int)$type['max_children'] . ' children' : '' ?></span></div>
    <?php if ($photos): ?>
    <h3 style="margin:38px 0 14px">Photos</h3>
    <div class="room-photos">
      <?php foreach ($photos as $ph): ?><img src="<?= url('assets/' . e($ph['path'])) ?>" alt="<?= e($ph['alt_text']) ?>"><?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <aside class="panel sticky">
    <span class="eyebrow">From</span>
    <div class="rate"><?= money($type['base_price']) ?> <small>/ night</small></div>
    <p class="muted" style="margin:20px 0 28px">Final price depends on your dates. Select them on the booking page.</p>
    <a class="btn btn-gold btn-block" href="<?= url('book.php?room_type=' . urlencode($type['slug'])) ?>">Book This Room</a>
    <p class="form-note" style="text-align:center">Pay online now or on arrival.</p>
  </aside>
</div>
<?php public_footer(); ?>
