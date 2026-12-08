<?php
require __DIR__ . '/../includes/bootstrap.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ref = strtoupper(trim($_POST['ref'] ?? ''));
    $email = strtolower(trim($_POST['email'] ?? ''));
    $st = db()->prepare(
        'SELECT r.reference FROM reservations r JOIN guests g ON g.id = r.guest_id
         WHERE r.reference = ? AND LOWER(g.email) = ?'
    );
    $st->execute([$ref, $email]);
    if ($found = $st->fetchColumn()) {
        $_SESSION['my_refs'][] = $found;
        redirect(url('confirm.php?ref=' . urlencode($found)));
    }
    $error = 'No booking matches that code and email. Check both and try again.';
}
public_header('Find My Booking', '');
?>
<section class="page-hero">
  <div class="container">
    <span class="eyebrow">Reservations</span>
    <h1>Find your <span class="gold-text">booking</span></h1>
    <p>Enter the booking code from your email and the email you booked with.</p>
  </div>
</section>
<section>
  <div class="container" style="max-width:560px">
    <form class="panel" method="post" data-validate>
      <?= csrf_field() ?>
      <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
      <label>Booking code</label>
      <input name="ref" required placeholder="GH-2611-XXXXXXXX" style="margin-bottom:18px" autocapitalize="characters">
      <label>Email</label>
      <input type="email" name="email" required style="margin-bottom:22px">
      <button class="btn btn-gold btn-block" type="submit">Show my booking</button>
    </form>
  </div>
</section>
<?php public_footer(); ?>
