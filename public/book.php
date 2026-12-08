<?php
require __DIR__ . '/../includes/bootstrap.php';

$types = db()->query('SELECT * FROM room_types WHERE is_active = 1 AND deleted_at IS NULL ORDER BY sort_order')->fetchAll();
$bySlug = [];
foreach ($types as $t) { $bySlug[$t['slug']] = $t; }

$errors = [];
$v = [
    'room_type' => $_POST['room_type'] ?? $_GET['room_type'] ?? '',
    'check_in' => $_POST['check_in'] ?? $_GET['check_in'] ?? '',
    'check_out' => $_POST['check_out'] ?? $_GET['check_out'] ?? '',
    'adults' => (int)($_POST['adults'] ?? $_GET['adults'] ?? 2),
    'children' => (int)($_POST['children'] ?? 0),
    'first_name' => trim($_POST['first_name'] ?? ''),
    'last_name' => trim($_POST['last_name'] ?? ''),
    'email' => trim($_POST['email'] ?? ''),
    'phone' => trim($_POST['phone'] ?? ''),
    'special_requests' => trim($_POST['special_requests'] ?? ''),
    'payment_method' => $_POST['payment_method'] ?? 'online',
];

// Prefill the guest's details when logged in to an account (saves re-typing)
if (guest_logged_in()) {
    $acc = guest_account();
    foreach (['first_name', 'last_name', 'email', 'phone'] as $k) {
        if (empty($v[$k])) {
            $v[$k] = (string)($acc[$k] ?? '');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $type = $bySlug[$v['room_type']] ?? null;
    if (!$type) $errors[] = 'Please choose a room type.';

    if (!valid_date_pair($v['check_in'], $v['check_out'])) {
        $errors[] = 'Please choose valid check-in and check-out dates.';
    } else {
        $in = new DateTime($v['check_in']);
        $out = new DateTime($v['check_out']);
        if ($in < new DateTime('today')) $errors[] = 'Check-in cannot be in the past.';
        if ($out <= $in) $errors[] = 'Check-out must be after check-in.';
        if ($in->diff($out)->days > 30) $errors[] = 'The maximum stay online is 30 nights.';
    }
    if ($type && ($v['adults'] < 1 || $v['adults'] > (int)$type['max_adults'])) {
        $errors[] = 'This room allows up to ' . (int)$type['max_adults'] . ' adults.';
    }
    if ($type && ($v['children'] < 0 || $v['children'] > (int)$type['max_children'])) {
        $errors[] = 'This room allows up to ' . (int)$type['max_children'] . ' children.';
    }
    if ($v['first_name'] === '' || $v['last_name'] === '') $errors[] = 'Please enter your full name.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (strlen($v['phone']) < 7) $errors[] = 'Please enter a phone number.';
    if (!in_array($v['payment_method'], ['online', 'pay_on_arrival'], true)) $errors[] = 'Choose a payment option.';
    if ($v['payment_method'] === 'pay_on_arrival' && setting('allow_pay_on_arrival', '1') !== '1') {
        $errors[] = 'Pay on arrival is not available right now. Please pay online.';
    }

    if (!$errors) {
        try {
            $booking = create_booking([
                'type' => $type, 'check_in' => $v['check_in'], 'check_out' => $v['check_out'],
                'adults' => $v['adults'], 'children' => $v['children'],
                'first_name' => $v['first_name'], 'last_name' => $v['last_name'],
                'email' => $v['email'], 'phone' => $v['phone'],
                'special_requests' => $v['special_requests'], 'payment_method' => $v['payment_method'],
            ]);
            $_SESSION['my_refs'][] = $booking['reference'];
            send_booking_confirmation($booking['reference']);
            if ($booking['method'] === 'online') {
                redirect(url('pay.php?ref=' . urlencode($booking['reference'])));
            }
            flash_set('Booking received. Your room is secured once your payment is approved at reception.');
            redirect(url('confirm.php?ref=' . urlencode($booking['reference'])));
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        } catch (Throwable $ex) {
            error_log($ex->getMessage());
            $errors[] = 'Something went wrong. Please try again.';
        }
    }
}

// Live quote and availability for the chosen dates
$quote = null;
$freeCount = null;
$chosen = $bySlug[$v['room_type']] ?? null;
if ($chosen && valid_date_pair($v['check_in'], $v['check_out']) && $v['check_out'] > $v['check_in']) {
    $quote = quote($chosen, $v['check_in'], $v['check_out']);
    $freeCount = count(available_room_ids((int)$chosen['id'], $v['check_in'], $v['check_out']));
}

public_header('Book Your Stay', 'rooms');
?>
<section class="page-hero">
  <div class="container">
    <div class="crumbs"><a href="<?= url('index.php') ?>">Home</a> / Book</div>
    <span class="eyebrow">Reservations</span>
    <h1>Reserve your <span class="gold-text">suite</span></h1>
  </div>
</section>
<section>
  <div class="container grid-2" style="align-items:start;gap:50px">
    <form class="panel" method="post" action="<?= url('book.php') ?>" data-validate>
      <?= csrf_field() ?>
      <?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>
      <div class="form-grid">
        <div><label>Check-in</label><input type="date" name="check_in" required min="<?= date('Y-m-d') ?>" value="<?= e($v['check_in']) ?>"></div>
        <div><label>Check-out</label><input type="date" name="check_out" required value="<?= e($v['check_out']) ?>"></div>
        <div class="full"><label>Room type</label>
          <select name="room_type" required>
            <option value="">Select a room</option>
            <?php foreach ($types as $t): ?>
              <option value="<?= e($t['slug']) ?>" <?= $v['room_type'] === $t['slug'] ? 'selected' : '' ?>><?= e($t['name']) ?> — <?= money($t['base_price']) ?>/night</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label>Adults</label><input type="number" name="adults" min="1" max="4" required value="<?= (int)$v['adults'] ?>"></div>
        <div><label>Children</label><input type="number" name="children" min="0" max="3" value="<?= (int)$v['children'] ?>"></div>
        <div class="full" style="border-top:1px solid var(--line);padding-top:6px"></div>
        <div><label>First name</label><input name="first_name" required value="<?= e($v['first_name']) ?>"></div>
        <div><label>Last name</label><input name="last_name" required value="<?= e($v['last_name']) ?>"></div>
        <div><label>Email</label><input type="email" name="email" required value="<?= e($v['email']) ?>"></div>
        <div><label>Phone</label><input name="phone" required value="<?= e($v['phone']) ?>"></div>
        <div class="full"><label>Special requests</label><textarea name="special_requests" style="min-height:90px"><?= e($v['special_requests']) ?></textarea></div>
        <div class="full">
          <label>Payment option</label>
          <div class="radio-cards">
            <label class="radio-card"><input type="radio" name="payment_method" value="online" <?= $v['payment_method'] !== 'pay_on_arrival' ? 'checked' : '' ?>><span>Pay online now</span><small>Secure card or bank transfer</small></label>
            <label class="radio-card"><input type="radio" name="payment_method" value="pay_on_arrival" <?= $v['payment_method'] === 'pay_on_arrival' ? 'checked' : '' ?>><span>Pay on arrival</span><small>Settle at the front desk</small></label>
          </div>
        </div>
        <div class="full"><button class="btn btn-gold btn-block" type="submit">Confirm Reservation</button></div>
      </div>
    </form>
    <aside class="panel sticky">
      <span class="eyebrow">Your stay</span>
      <h3><?= $chosen ? e($chosen['name']) : 'Select a room' ?></h3>
      <?php if ($quote): ?>
        <p class="muted" style="margin:12px 0 18px"><?= $freeCount > 0 ? e($freeCount) . ' room(s) available for these dates' : 'Fully booked for these dates' ?></p>
        <div class="summary-row"><span>Nights</span><span><?= (int)$quote['count'] ?></span></div>
        <div class="summary-row"><span>Room charges</span><span><?= money($quote['subtotal']) ?></span></div>
        <div class="summary-row"><span>VAT</span><span><?= money($quote['tax']) ?></span></div>
        <div class="summary-row total"><span>Total</span><span><?= money($quote['total']) ?></span></div>
      <?php else: ?>
        <p class="muted" style="margin-top:12px">Choose your dates and room to see your total.</p>
      <?php endif; ?>
      <p class="form-note">Check-in <?= e(setting('check_in_time', '14:00')) ?> &middot; Check-out <?= e(setting('check_out_time', '12:00')) ?></p>
    </aside>
  </div>
</section>
<?php public_footer(); ?>
