<?php
require __DIR__ . '/../includes/bootstrap.php';
public_header('About Us', 'about');
?>
<section class="page-hero">
  <div class="container">
    <div class="crumbs"><a href="<?= url('index.php') ?>">Home</a> / About</div>
    <span class="eyebrow">Our Story</span>
    <h1>A legacy of <span class="gold-text">quiet luxury</span></h1>
    <p>Welcoming guests with warmth, precision and an eye for detail.</p>
  </div>
</section>
<section>
  <div class="container grid-2">
    <div class="about-img" style="background-image:url('<?= url('assets/img/about.jpg') ?>')"></div>
    <div>
      <span class="eyebrow">Who we are</span>
      <h2>Built on care, guided by craft</h2>
      <div class="divider left"></div>
      <p class="muted">Grand Hotel &amp; Resort began with one promise: every guest leaves feeling remembered. Our suites, restaurants and spa carry that care into every detail.</p>
      <p class="muted">Our team is trained in discreet, personal service, and our rooms use natural materials and warm gold accents.</p>
    </div>
  </div>
</section>
<section class="section-tint">
  <div class="container">
    <div class="section-head"><span class="eyebrow">What sets us apart</span><h2>Our Values</h2><div class="divider"></div></div>
    <div class="grid-3">
      <div class="value-card"><div class="ico">I</div><h3>Personal Service</h3><p class="muted">Every stay is tailored, from pillow preferences to private dining.</p></div>
      <div class="value-card"><div class="ico">II</div><h3>Uncompromising Quality</h3><p class="muted">Fine linens, artisan amenities and rooms kept to the highest standard.</p></div>
      <div class="value-card"><div class="ico">III</div><h3>Responsible Hosting</h3><p class="muted">We support local artisans and reduce waste wherever we can.</p></div>
    </div>
  </div>
</section>
<?php public_footer(); ?>
