<?php
require __DIR__ . '/../includes/bootstrap.php';
$img = setting('pool_image', 'img/gallery-2.jpg');
$open = setting('pool_open', '07:00');
$close = setting('pool_close', '20:00');
$price = (float)setting('pool_day_price', '15000');
$about = setting('pool_description', 'An infinity-edge pool overlooking the gardens and skyline, with shaded loungers, cold towels and a poolside bar.');
public_header('Swimming Pool', 'pool');
?>
<section class="page-hero" style="--page-img:url('<?= url('assets/' . e($img)) ?>')">
  <div class="container">
    <div class="crumbs"><a href="<?= url('index.php') ?>">Home</a> / Pool</div>
    <span class="eyebrow">Resort</span>
    <h1>The <span class="gold-text">infinity pool</span></h1>
    <p>Cool water, warm service, and a view that stays with you.</p>
  </div>
</section>

<section>
  <div class="container grid-2">
    <div>
      <span class="eyebrow">About the pool</span>
      <h2>Slow days, deep blue water</h2>
      <div class="divider left"></div>
      <p class="muted"><?= e($about) ?></p>
      <ul class="check-list">
        <li>Sun loungers and shaded cabanas</li>
        <li>Towel service and cold water on arrival</li>
        <li>Poolside bar and light meals</li>
        <li>Lifeguard on duty during opening hours</li>
      </ul>
    </div>
    <aside class="panel">
      <span class="eyebrow">Visit</span>
      <div class="spec-row"><span>Opening hours</span><span><?= e($open) ?> &ndash; <?= e($close) ?></span></div>
      <div class="spec-row"><span>Day pass</span><span><?= money($price) ?></span></div>
      <div class="spec-row"><span>In-house guests</span><span>Included in your stay</span></div>
      <p class="form-note" style="margin-top:18px">Day passes are bought at the front desk. Children must be supervised at all times.</p>
      <div style="margin-top:26px"><a class="btn btn-gold btn-block" href="<?= url('book.php') ?>">Book a stay with pool access</a></div>
    </aside>
  </div>
</section>

<section class="section-tint">
  <div class="container">
    <div class="section-head"><span class="eyebrow">Pool rules</span><h2>Please keep it safe and relaxing</h2><div class="divider"></div></div>
    <div class="grid-3">
      <div class="value-card"><div class="ico">1</div><h3>Shower first</h3><p class="muted">Please rinse before entering the water.</p></div>
      <div class="value-card"><div class="ico">2</div><h3>No glass</h3><p class="muted">Drinks in plastic cups only, please.</p></div>
      <div class="value-card"><div class="ico">3</div><h3>Stay safe</h3><p class="muted">No running or diving. Children under 12 need an adult.</p></div>
    </div>
  </div>
</section>
<?php public_footer(); ?>
