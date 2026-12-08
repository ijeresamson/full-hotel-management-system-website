<?php
require __DIR__ . '/../includes/bootstrap.php';
$types = db()->query('SELECT * FROM room_types WHERE is_active = 1 AND deleted_at IS NULL ORDER BY sort_order LIMIT 3')->fetchAll();
$poolImg = setting('pool_image', 'img/gallery-2.jpg');
public_header('Luxury Hotel & Resort', 'home');
?>
<section class="hero" style="--hero-img:url('<?= url('assets/img/hero.jpg') ?>')">
  <div class="container">
    <span class="eyebrow">Five-star hospitality</span>
    <h1>Stay in <span class="gold-text">golden</span> comfort</h1>
    <p class="lead">Refined suites, a resort pool and timeless service. Book in minutes and show your code at reception.</p>
    <div class="hero-actions">
      <a class="btn btn-gold" href="<?= url('rooms.php') ?>">Explore Rooms</a>
      <a class="btn btn-outline" href="#check-booking">Check my booking</a>
    </div>
  </div>
</section>

<div class="container booking-bar">
  <form class="booking-card" action="<?= url('book.php') ?>" method="get">
    <div><label>Check-in</label><input type="date" name="check_in" min="<?= date('Y-m-d') ?>" required></div>
    <div><label>Check-out</label><input type="date" name="check_out" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required></div>
    <div><label>Adults</label><select name="adults"><?php for ($i = 1; $i <= 4; $i++): ?><option value="<?= $i ?>"><?= $i ?></option><?php endfor; ?></select></div>
    <div><label>Room</label>
      <select name="room_type"><option value="">Any room</option>
        <?php foreach ($types as $t): ?><option value="<?= e($t['slug']) ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <button class="btn btn-gold" type="submit">Check Availability</button>
  </form>
</div>

<section>
  <div class="container">
    <div class="section-head">
      <span class="eyebrow">Accommodation</span>
      <h2>Signature Rooms &amp; Suites</h2>
      <div class="divider"></div>
    </div>
    <div class="grid-3">
      <?php foreach ($types as $t): ?>
      <a class="card" href="<?= url('room.php?slug=' . urlencode($t['slug'])) ?>">
        <div class="img-slot" style="--img:url('<?= url('assets/' . $t['cover_image']) ?>')">
          <span class="price-tag"><?= money($t['base_price']) ?> / night</span>
        </div>
        <div class="card-body">
          <h3><?= e($t['name']) ?></h3>
          <p><?= e($t['short_desc']) ?></p>
          <span class="btn btn-outline btn-sm">View &amp; Book</span>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section-tint">
  <div class="container grid-2">
    <div class="feature-img img-slot" style="--img:url('<?= url('assets/' . $poolImg) ?>');min-height:420px">
      <span class="price-tag"><?= money(setting('pool_day_price', '15000')) ?> day pass</span>
    </div>
    <div>
      <span class="eyebrow">Our pool</span>
      <h2>The <span class="gold-text">infinity pool</span></h2>
      <div class="divider left"></div>
      <p class="muted">Swim above the city with sun loungers, a poolside bar and towel service. Open <?= e(setting('pool_open', '07:00')) ?> to <?= e(setting('pool_close', '20:00')) ?> daily.</p>
      <div class="stack-actions"><a class="btn btn-dark" href="<?= url('pool.php') ?>">Pool details</a></div>
    </div>
  </div>
</section>

<section id="check-booking">
  <div class="container">
    <div class="check-card">
      <div>
        <span class="eyebrow">Already booked?</span>
        <h2>Check your booking</h2>
        <p class="muted">Enter your booking code and the email you used. You can see your stay, your QR code and your room details, and show them at reception.</p>
      </div>
      <form class="check-form" method="post" action="<?= url('lookup.php') ?>" data-validate>
        <?= csrf_field() ?>
        <div><label>Booking code</label><input name="ref" required placeholder="GH-2611-XXXXXXXX" autocapitalize="characters"></div>
        <div><label>Email</label><input type="email" name="email" required placeholder="you@example.com"></div>
        <button class="btn btn-gold" type="submit">Show my booking</button>
      </form>
    </div>
  </div>
</section>

<section>
  <div class="container">
    <div class="section-head"><span class="eyebrow">Why stay with us</span><h2>Everything you need, already arranged</h2><div class="divider"></div></div>
    <div class="grid-3">
      <div class="value-card"><div class="ico">&#9993;</div><h3>Instant confirmation</h3><p class="muted">Your booking code and QR pass arrive by email the moment you book.</p></div>
      <div class="value-card"><div class="ico">&#128179;</div><h3>Pay your way</h3><p class="muted">Pay securely online, or settle at the front desk when you arrive.</p></div>
      <div class="value-card"><div class="ico">&#127946;</div><h3>Resort pool</h3><p class="muted">An infinity pool with day passes for guests and visitors.</p></div>
    </div>
  </div>
</section>
<?php public_footer(); ?>
