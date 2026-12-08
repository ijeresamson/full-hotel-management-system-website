<?php
require __DIR__ . '/../includes/bootstrap.php';
$errors = [];
$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
    if ($name === '') $errors[] = 'Please enter your name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (strlen($message) < 10) $errors[] = 'Your message is too short.';
    if (!$errors) {
        db()->prepare('INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)')
            ->execute([$name, $email, $subject ?: null, $message]);
        $sent = true;
    }
}
public_header('Contact', 'contact');
?>
<section class="page-hero">
  <div class="container">
    <div class="crumbs"><a href="<?= url('index.php') ?>">Home</a> / Contact</div>
    <span class="eyebrow">Contact</span>
    <h1>We&rsquo;d love to <span class="gold-text">hear from you</span></h1>
  </div>
</section>
<section>
  <div class="container grid-2">
    <div>
      <span class="eyebrow">Get in touch</span>
      <h2>Concierge &amp; Enquiries</h2>
      <div class="divider left"></div>
      <p class="muted">Our team replies within 24 hours.</p>
      <ul class="contact-list">
        <li><strong>Phone</strong>+234 000 000 0000</li>
        <li><strong>Email</strong>reservations@example.com</li>
        <li><strong>Address</strong>Your street address, Lagos, Nigeria</li>
      </ul>
    </div>
    <div class="panel">
      <?php if ($sent): ?>
        <div class="success">Thank you. Our team will reply within 24 hours.</div>
      <?php else: ?>
        <?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>
        <form method="post" class="form-grid" data-validate>
          <?= csrf_field() ?>
          <div class="full"><label>Full name</label><input name="name" required value="<?= e($_POST['name'] ?? '') ?>"></div>
          <div class="full"><label>Email</label><input type="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>"></div>
          <div class="full"><label>Subject</label><input name="subject" value="<?= e($_POST['subject'] ?? '') ?>"></div>
          <div class="full"><label>Message</label><textarea name="message" required><?= e($_POST['message'] ?? '') ?></textarea></div>
          <div class="full"><button class="btn btn-gold btn-block" type="submit">Send Message</button></div>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php public_footer(); ?>
