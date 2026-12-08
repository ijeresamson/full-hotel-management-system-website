<?php
require __DIR__ . '/../includes/bootstrap.php';
$rows = db()->query(
    'SELECT s.*, c.name AS category FROM services s JOIN service_categories c ON c.id = s.category_id
     WHERE s.is_active = 1 ORDER BY c.name, s.name'
)->fetchAll();
$grouped = [];
foreach ($rows as $r) { $grouped[$r['category']][] = $r; }
$units = ['per_item' => 'per item', 'per_person' => 'per person', 'per_night' => 'per night', 'per_stay' => 'per stay'];

public_header('Our Services', 'services');
?>
<section class="page-hero">
  <div class="container">
    <div class="crumbs"><a href="<?= url('index.php') ?>">Home</a> / Services</div>
    <span class="eyebrow">Beyond the room</span>
    <h1>Services &amp; <span class="gold-text">experiences</span></h1>
    <p>Dining, wellness, travel and care, arranged for you during your stay.</p>
  </div>
</section>

<section>
  <div class="container">
    <?php if (!$grouped): ?>
      <div class="panel center" style="padding:50px"><h3>Our services are being prepared</h3><p class="muted">Please check back soon, or contact reception.</p></div>
    <?php endif; ?>

    <?php foreach ($grouped as $category => $items): ?>
      <div class="service-section">
        <span class="eyebrow"><?= e($category) ?></span>
        <div class="grid-3">
          <?php foreach ($items as $s): ?>
            <article class="card service-card">
              <div class="img-slot" style="<?= $s['image'] ? "--img:url('" . e(url('assets/' . $s['image'])) . "')" : '' ?>">
                <span class="price-tag"><?= money($s['price']) ?></span>
              </div>
              <div class="card-body">
                <h3><?= e($s['name']) ?></h3>
                <span class="unit"><?= e($units[$s['pricing_unit']] ?? '') ?><?= $s['is_taxable'] ? ' · VAT applies' : '' ?></span>
                <p><?= e($s['description'] ?: 'Ask our team for details.') ?></p>
                <a class="btn btn-outline btn-sm" style="color:var(--gold-deep);border-color:var(--gold)" href="<?= url('contact.php') ?>">Ask about this</a>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php public_footer(); ?>
