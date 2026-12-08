<?php
require __DIR__ . '/../includes/bootstrap.php';
$photos = db()->query('SELECT * FROM gallery_images ORDER BY sort_order, id')->fetchAll();
$cats = array_values(array_unique(array_column($photos, 'category')));
public_header('Gallery', 'gallery');
?>
<section class="page-hero">
  <div class="container">
    <div class="crumbs"><a href="<?= url('index.php') ?>">Home</a> / Gallery</div>
    <span class="eyebrow">Gallery</span>
    <h1>Moments of <span class="gold-text">elegance</span></h1>
  </div>
</section>
<section>
  <div class="container">
    <div class="filters">
      <button class="active" data-filter="all">All</button>
      <?php foreach ($cats as $c): ?><button data-filter="<?= e($c) ?>"><?= e(ucfirst($c)) ?></button><?php endforeach; ?>
    </div>
    <div class="gallery">
      <?php foreach ($photos as $p): ?>
        <figure data-cat="<?= e($p['category']) ?>" style="background-image:url('<?= url('assets/' . $p['path']) ?>')">
          <figcaption><?= e($p['caption']) ?></figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php public_footer(); ?>
