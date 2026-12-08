<?php
require __DIR__ . '/../includes/bootstrap.php';
$types = db()->query('SELECT * FROM room_types WHERE is_active = 1 AND deleted_at IS NULL ORDER BY sort_order')->fetchAll();
public_header('Rooms & Suites', 'rooms');
?>
<section class="page-hero">
  <div class="container">
    <div class="crumbs"><a href="<?= url('index.php') ?>">Home</a> / Rooms</div>
    <span class="eyebrow">Accommodation</span>
    <h1>Rooms &amp; <span class="gold-text">Suites</span></h1>
    <p>Choose the space that suits your stay.</p>
  </div>
</section>
<section>
  <div class="container grid-2" style="gap:34px">
    <?php foreach ($types as $t):
      $amen = db()->prepare('SELECT a.name FROM room_type_amenities rta JOIN amenities a ON a.id = rta.amenity_id WHERE rta.room_type_id = ? LIMIT 4');
      $amen->execute([$t['id']]);
    ?>
    <a class="card" href="<?= url('room.php?slug=' . urlencode($t['slug'])) ?>">
      <div class="img-slot" style="height:300px;--img:url('<?= url('assets/' . $t['cover_image']) ?>')">
        <span class="price-tag"><?= money($t['base_price']) ?> / night</span>
      </div>
      <div class="card-body">
        <h3><?= e($t['name']) ?></h3>
        <p><?= e($t['description']) ?></p>
        <div class="tags"><?php foreach ($amen->fetchAll() as $a): ?><span class="tag"><?= e($a['name']) ?></span><?php endforeach; ?></div>
        <span class="btn btn-gold btn-sm">View &amp; Book</span>
      </div>
    </a>
    <?php endforeach; ?>
  </div>
</section>
<?php public_footer(); ?>
