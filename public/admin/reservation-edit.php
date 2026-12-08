<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('reservations.update');
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$pdo = db();
$errors = [];

$st = $pdo->prepare(
    'SELECT r.*, g.first_name, g.last_name, g.email, g.phone, rr.room_id, rr.room_type_id
     FROM reservations r JOIN guests g ON g.id = r.guest_id
     LEFT JOIN reservation_rooms rr ON rr.reservation_id = r.id AND rr.is_active = 1
     WHERE r.id = ? LIMIT 1'
);
$st->execute([$id]);
$res = $st->fetch();
if (!$res) { http_response_code(404); exit('Reservation not found.'); }
if (!in_array($res['status'], ['pending', 'confirmed'], true)) {
    flash_set('Only pending or confirmed bookings can be edited.', 'error');
    redirect(url('admin/reservation.php?id=' . $id));
}

$types = $pdo->query('SELECT id, name, base_price, max_adults, max_children FROM room_types WHERE deleted_at IS NULL AND is_active = 1 ORDER BY sort_order')->fetchAll();

$v = [
    'first_name' => $res['first_name'], 'last_name' => $res['last_name'], 'email' => $res['email'], 'phone' => $res['phone'],
    'room_type_id' => (int)$res['room_type_id'], 'check_in' => $res['check_in'], 'check_out' => $res['check_out'],
    'adults' => (int)$res['adults'], 'children' => (int)$res['children'], 'special_requests' => (string)$res['special_requests'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($v as $k => $_) {
        if (isset($_POST[$k])) $v[$k] = is_string($_POST[$k]) ? trim($_POST[$k]) : $_POST[$k];
    }
    $v['room_type_id'] = (int)$v['room_type_id'];
    $v['adults'] = (int)$v['adults'];
    $v['children'] = (int)$v['children'];

    $type = null;
    foreach ($types as $t) if ((int)$t['id'] === $v['room_type_id']) $type = $t;

    if ($v['first_name'] === '' || $v['last_name'] === '') $errors[] = 'Enter the guest\'s first and last name.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    if (!$type) $errors[] = 'Choose a room type.';
    if (!valid_date_pair($v['check_in'], $v['check_out']) || $v['check_out'] <= $v['check_in']) {
        $errors[] = 'Check-out must be after check-in.';
    }
    if ($type && ($v['adults'] < 1 || $v['adults'] > (int)$type['max_adults'])) $errors[] = 'This room allows up to ' . (int)$type['max_adults'] . ' adults.';
    if ($type && ($v['children'] < 0 || $v['children'] > (int)$type['max_children'])) $errors[] = 'This room allows up to ' . (int)$type['max_children'] . ' children.';

    $roomId = null;
    if (!$errors && $type) {
        $pdo->beginTransaction();
        try {
            $pdo->prepare('SELECT id FROM rooms WHERE room_type_id = ? FOR UPDATE')->execute([$type['id']]);
            // Free rooms for the new dates, ignoring this booking's own current room.
            $free = $pdo->prepare(
                "SELECT rm.id FROM rooms rm
                 WHERE rm.room_type_id = :t AND rm.deleted_at IS NULL AND rm.status NOT IN ('maintenance','out_of_service')
                   AND rm.id NOT IN (
                       SELECT rr.room_id FROM reservation_rooms rr JOIN reservations r2 ON r2.id = rr.reservation_id
                       WHERE rr.is_active = 1 AND r2.id <> :self AND rr.check_in < :out AND rr.check_out > :in
                         AND (r2.status IN ('confirmed','checked_in') OR (r2.status = 'pending' AND r2.hold_expires_at > NOW()))
                   )
                   AND rm.id NOT IN (SELECT room_id FROM room_blocks WHERE start_date < :out2 AND end_date > :in2)
                 ORDER BY (rm.id = :current) DESC, rm.room_number LIMIT 1"
            );
            $free->execute([':t' => $type['id'], ':self' => $id, ':out' => $v['check_out'], ':in' => $v['check_in'],
                            ':out2' => $v['check_out'], ':in2' => $v['check_in'], ':current' => (int)$res['room_id']]);
            $roomId = (int)$free->fetchColumn() ?: null;
            if (!$roomId) {
                $pdo->rollBack();
                $errors[] = 'No ' . $type['name'] . ' is free for those dates.';
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Could not check availability. Please try again.';
        }
    }

    if (!$errors && $roomId) {
        try {
            $quote = quote($type, $v['check_in'], $v['check_out']);
            $pdo->prepare('UPDATE guests SET first_name = ?, last_name = ?, email = ?, phone = ? WHERE id = (SELECT guest_id FROM reservations WHERE id = ?)')
                ->execute([$v['first_name'], $v['last_name'], $v['email'], $v['phone'], $id]);

            $pdo->prepare('DELETE FROM reservation_rooms WHERE reservation_id = ?')->execute([$id]);
            $pdo->prepare(
                'INSERT INTO reservation_rooms (reservation_id, room_id, room_type_id, check_in, check_out, is_active,
                                                nightly_rate, line_total, adults, children) VALUES (?,?,?,?,?,1,?,?,?,?)'
            )->execute([$id, $roomId, $type['id'], $v['check_in'], $v['check_out'],
                        round($quote['subtotal'] / $quote['count'], 2), $quote['subtotal'], $v['adults'], $v['children']]);
            $rrId = (int)$pdo->lastInsertId();
            $night = $pdo->prepare('INSERT INTO reservation_nights (reservation_room_id, stay_date, rate) VALUES (?,?,?)');
            foreach ($quote['nights'] as $n) $night->execute([$rrId, $n['date'], $n['rate']]);

            $pdo->prepare(
                'UPDATE reservations SET check_in = ?, check_out = ?, nights = ?, adults = ?, children = ?,
                        subtotal = ?, tax_total = ?, total_amount = ?, special_requests = ? WHERE id = ?'
            )->execute([$v['check_in'], $v['check_out'], $quote['count'], $v['adults'], $v['children'],
                        $quote['subtotal'], $quote['tax'], $quote['total'], $v['special_requests'] ?: null, $id]);

            recompute_payment_status($id, $quote['total']);
            $pdo->prepare('INSERT INTO reservation_status_history (reservation_id, old_status, new_status, changed_by, note) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, $res['status'], $res['status'], current_user()['id'], 'Booking edited by staff']);
            audit('reservation.edited', 'reservation', $id, ['check_in' => $res['check_in'], 'check_out' => $res['check_out'], 'total' => $res['total_amount']],
                  ['check_in' => $v['check_in'], 'check_out' => $v['check_out'], 'total' => $quote['total']]);
            $pdo->commit();

            send_booking_confirmation($res['reference'], 'updated');
            flash_set('Booking updated. The guest has been emailed the new details.');
            redirect(url('admin/reservation.php?id=' . $id));
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Reservation edit failed: ' . $ex->getMessage());
            $errors[] = 'The booking could not be saved. Please try again.';
        }
    }
}

admin_header('Edit booking ' . $res['reference'], 'reservations');
?>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" class="panel" style="max-width:860px">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)$id ?>">
  <span class="eyebrow">Guest</span>
  <div class="form-grid" style="margin:14px 0 26px">
    <div><label>First name</label><input name="first_name" required value="<?= e($v['first_name']) ?>"></div>
    <div><label>Last name</label><input name="last_name" required value="<?= e($v['last_name']) ?>"></div>
    <div><label>Email</label><input type="email" name="email" required value="<?= e($v['email']) ?>"></div>
    <div><label>Phone</label><input name="phone" required value="<?= e($v['phone']) ?>"></div>
  </div>
  <span class="eyebrow">Stay</span>
  <div class="form-grid" style="margin:14px 0 26px">
    <div class="full"><label>Room type</label>
      <select name="room_type_id" required>
        <?php foreach ($types as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $v['room_type_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?> — <?= money($t['base_price']) ?>/night</option><?php endforeach; ?>
      </select>
    </div>
    <div><label>Check-in</label><input type="date" name="check_in" required value="<?= e($v['check_in']) ?>"></div>
    <div><label>Check-out</label><input type="date" name="check_out" required value="<?= e($v['check_out']) ?>"></div>
    <div><label>Adults</label><input type="number" min="1" name="adults" required value="<?= (int)$v['adults'] ?>"></div>
    <div><label>Children</label><input type="number" min="0" name="children" value="<?= (int)$v['children'] ?>"></div>
    <div class="full"><label>Special requests</label><textarea name="special_requests"><?= e($v['special_requests']) ?></textarea></div>
  </div>
  <div class="form-actions">
    <button class="btn btn-gold" type="submit">Save changes and email guest</button>
    <a class="link-gold" href="<?= url('admin/reservation.php?id=' . (int)$id) ?>">Cancel</a>
  </div>
  <p class="muted-small" style="margin-top:14px">The room is re-assigned automatically if the dates or type change. The guest receives the updated details by email. The price is recalculated with current rates and VAT.</p>
</form>
<?php admin_footer(); ?>
