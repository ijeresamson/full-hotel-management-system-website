<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_perm('reservations.view');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$pdo = db();
$methods = ['cash', 'pos', 'bank_transfer', 'card', 'ussd', 'other'];

// Allowed status changes: action => [permission, allowed current statuses, new status]
$transitions = [
    'confirm'   => ['reservations.update', ['pending'], 'confirmed'],
    'check_in'  => ['reservations.check_in', ['confirmed'], 'checked_in'],
    'check_out' => ['reservations.check_out', ['checked_in'], 'checked_out'],
    'cancel'    => ['reservations.cancel', ['pending', 'confirmed'], 'cancelled'],
    'no_show'   => ['reservations.update', ['confirmed'], 'no_show'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    // Resend the booking email
    if ($action === 'resend_email') {
        $ref = $pdo->prepare('SELECT reference FROM reservations WHERE id = ?');
        $ref->execute([$id]);
        $code = (string)$ref->fetchColumn();
        if (send_booking_confirmation($code)) {
            flash_set('Confirmation email sent again.', 'success');
        } else {
            flash_set('The email could not be sent: ' . (mail_last_error() ?: 'unknown error') . '. Check config/config.php.', 'error');
        }
        audit('reservation.email_resent', 'reservation', $id);
        redirect(url('admin/reservation.php?id=' . $id));
    }

    // Delete a booking that has no payments and no stay record
    if ($action === 'delete') {
        require_perm('reservations.cancel');
        $chk = $pdo->prepare(
            "SELECT r.status, r.reference,
               (SELECT COUNT(*) FROM payments p WHERE p.reservation_id = r.id) AS pays,
               (SELECT COUNT(*) FROM invoices i WHERE i.reservation_id = r.id) AS invs
             FROM reservations r WHERE r.id = ?"
        );
        $chk->execute([$id]);
        $row = $chk->fetch();
        if (!$row) {
            flash_set('Booking not found.', 'error');
        } elseif (in_array($row['status'], ['checked_in', 'checked_out'], true) || (int)$row['pays'] > 0 || (int)$row['invs'] > 0) {
            flash_set('This booking has payments or a stay record and cannot be deleted. Cancel it instead.', 'error');
        } else {
            $pdo->beginTransaction();
            audit('reservation.deleted', 'reservation', $id, ['reference' => $row['reference'], 'status' => $row['status']], null);
            $pdo->prepare('DELETE FROM reservations WHERE id = ?')->execute([$id]);
            $pdo->commit();
            flash_set('Booking ' . $row['reference'] . ' deleted.', 'success');
            redirect(url('admin/reservations.php'));
        }
        redirect(url('admin/reservation.php?id=' . $id));
    }

    // Refund money to a guest who did not arrive or cancelled
    if ($action === 'refund') {
        require_perm('payments.refund');
        $statusNow = (string)$pdo->query('SELECT status FROM reservations WHERE id = ' . (int)$id)->fetchColumn();
        $amount = round((float)($_POST['amount'] ?? 0), 2);
        $method = $_POST['method'] ?? '';
        $note = trim($_POST['note'] ?? '');
        $paid = net_paid($id);

        if (!in_array($statusNow, ['cancelled', 'no_show'], true)) {
            flash_set('Refunds are for cancelled or no-show bookings only.', 'error');
        } elseif ($amount <= 0 || $amount > $paid + 0.001) {
            flash_set('The refund must be above zero and no more than the amount paid (' . money($paid) . ').', 'error');
        } elseif (!in_array($method, $methods, true) || $note === '') {
            flash_set('Choose how the money was returned and add a note, such as the bank reference.', 'error');
        } else {
            $pdo->prepare(
                "INSERT INTO payments (reservation_id, type, method, channel, amount, currency, status, received_by, paid_at, note)
                 VALUES (?, 'refund', ?, 'front_desk', ?, ?, 'success', ?, NOW(), ?)"
            )->execute([$id, $method, $amount, CURRENCY_CODE, $_SESSION['user_id'], 'Refund: ' . $note]);
            $total = (float)$pdo->query('SELECT total_amount FROM reservations WHERE id = ' . (int)$id)->fetchColumn();
            recompute_payment_status($id, $total);
            audit('payment.refunded', 'reservation', $id, null, ['amount' => $amount, 'method' => $method]);
            $mailed = send_guest_notice(reservation_reference($id), 'refund', ['amount' => $amount, 'method' => $method]);
            flash_set('Refund of ' . money($amount) . ' recorded. '
                . ($mailed ? 'The guest has been emailed.' : 'The guest email could not be sent: ' . (mail_last_error() ?: 'unknown error') . '.')
                . ' For card or online payments, also refund it in the payment provider.', 'success');
        }
        redirect(url('admin/reservation.php?id=' . $id));
    }

    // Status changes
    if (isset($transitions[$action])) {
        [$perm, $from, $to] = $transitions[$action];
        require_perm($perm);
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT status FROM reservations WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $current = $lock->fetchColumn();
            if ($current === false || !in_array($current, $from, true)) {
                throw new RuntimeException('That change is not allowed for this booking right now.');
            }
            $note = trim($_POST['note'] ?? '') ?: null;

            switch ($action) {
                case 'confirm':
                    activate_reservation($id);
                    break;
                case 'check_in':
                    $pdo->prepare("UPDATE reservations SET status = 'checked_in', actual_check_in = NOW() WHERE id = ?")->execute([$id]);
                    $pdo->prepare("UPDATE rooms rm JOIN reservation_rooms rr ON rr.room_id = rm.id SET rm.status = 'occupied' WHERE rr.reservation_id = ?")->execute([$id]);
                    break;
                case 'check_out':
                    $pdo->prepare("UPDATE reservations SET status = 'checked_out', actual_check_out = NOW() WHERE id = ?")->execute([$id]);
                    $pdo->prepare("UPDATE rooms rm JOIN reservation_rooms rr ON rr.room_id = rm.id SET rm.status = 'available', rm.housekeeping_status = 'dirty' WHERE rr.reservation_id = ?")->execute([$id]);
                    $pdo->prepare('UPDATE reservation_rooms SET is_active = 0 WHERE reservation_id = ?')->execute([$id]);
                    break;
                case 'cancel':
                    $pdo->prepare("UPDATE reservations SET status = 'cancelled', cancelled_at = NOW(), cancel_reason = ? WHERE id = ?")
                        ->execute([$note ?: 'Cancelled by staff', $id]);
                    $pdo->prepare('UPDATE reservation_rooms SET is_active = 0 WHERE reservation_id = ?')->execute([$id]);
                    break;
                case 'no_show':
                    $pdo->prepare("UPDATE reservations SET status = 'no_show' WHERE id = ?")->execute([$id]);
                    $pdo->prepare('UPDATE reservation_rooms SET is_active = 0 WHERE reservation_id = ?')->execute([$id]);
                    break;
            }

            $pdo->prepare('INSERT INTO reservation_status_history (reservation_id, old_status, new_status, changed_by, note) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, $current, $to, $_SESSION['user_id'], $note]);
            audit('reservation.' . $action, 'reservation', $id, ['status' => $current], ['status' => $to]);
            $pdo->commit();
            $message = 'Reservation updated: ' . status_label($to) . '.';
            if ($action === 'confirm') {
                send_booking_confirmation(reservation_reference($id));
            }
            if ($action === 'check_in') {
                $mailed = send_guest_notice(reservation_reference($id), 'checked_in');
                $message .= $mailed ? ' Welcome email sent to the guest.' : ' (The welcome email could not be sent.)';
            }
            flash_set($message, 'success');
        } catch (RuntimeException $ex) {
            $pdo->rollBack();
            flash_set($ex->getMessage(), 'error');
        }
        redirect(url('admin/reservation.php?id=' . $id));
    }

    // Record money received at the front desk. A payment on a pending or no-show booking
    // approves it and secures the room again. It fails cleanly if the room has been sold.
    if ($action === 'record_payment') {
        require_perm('payments.record');
        $amount = round((float)($_POST['amount'] ?? 0), 2);
        $method = $_POST['method'] ?? '';
        if ($amount <= 0 || !in_array($method, $methods, true)) {
            flash_set('Enter an amount above zero and choose a method.', 'error');
        } else {
            $pdo->beginTransaction();
            try {
                $cur = $pdo->prepare('SELECT status FROM reservations WHERE id = ? FOR UPDATE');
                $cur->execute([$id]);
                $before = (string)$cur->fetchColumn();
                if (!in_array($before, ['pending', 'confirmed', 'checked_in', 'no_show'], true)) {
                    throw new RuntimeException('Payments cannot be recorded on a ' . status_label($before) . ' booking.');
                }
                $reactivated = in_array($before, ['pending', 'no_show'], true);
                if ($reactivated) {
                    activate_reservation($id);
                    $pdo->prepare("INSERT INTO reservation_status_history (reservation_id, old_status, new_status, changed_by, note) VALUES (?, ?, 'confirmed', ?, ?)")
                        ->execute([$id, $before, $_SESSION['user_id'], 'Payment approved at reception; room secured']);
                }
                $pdo->prepare(
                    "INSERT INTO payments (reservation_id, type, method, channel, amount, currency, status, received_by, paid_at, note)
                     VALUES (?, 'payment', ?, 'front_desk', ?, ?, 'success', ?, NOW(), ?)"
                )->execute([$id, $method, $amount, CURRENCY_CODE, $_SESSION['user_id'], trim($_POST['note'] ?? '') ?: null]);
                $total = (float)$pdo->query('SELECT total_amount FROM reservations WHERE id = ' . (int)$id)->fetchColumn();
                recompute_payment_status($id, $total);
                audit('payment.recorded', 'reservation', $id, null, ['amount' => $amount, 'method' => $method]);
                $pdo->commit();

                $msg = 'Payment of ' . money($amount) . ' recorded.';
                if ($reactivated) {
                    $mailed = send_booking_confirmation(reservation_reference($id));
                    $msg .= ' Booking confirmed and room secured.' . ($mailed ? ' Confirmation emailed to the guest.' : '');
                }
                flash_set($msg, 'success');
            } catch (RuntimeException $ex) {
                $pdo->rollBack();
                flash_set($ex->getMessage(), 'error');
            }
        }
        redirect(url('admin/reservation.php?id=' . $id));
    }
}

$st = $pdo->prepare('SELECT r.*, g.first_name, g.last_name, g.email, g.phone FROM reservations r JOIN guests g ON g.id = r.guest_id WHERE r.id = ?');
$st->execute([$id]);
$res = $st->fetch();
if (!$res) {
    http_response_code(404);
    exit('Reservation not found.');
}

$rooms = $pdo->prepare(
    'SELECT rr.*, rm.room_number, rt.name AS type_name
     FROM reservation_rooms rr JOIN rooms rm ON rm.id = rr.room_id
     JOIN room_types rt ON rt.id = rr.room_type_id WHERE rr.reservation_id = ?'
);
$rooms->execute([$id]);
$rooms = $rooms->fetchAll();

$payments = $pdo->prepare('SELECT * FROM payments WHERE reservation_id = ? ORDER BY created_at DESC');
$payments->execute([$id]);
$payments = $payments->fetchAll();

$history = $pdo->prepare(
    'SELECT h.*, u.first_name FROM reservation_status_history h
     LEFT JOIN users u ON u.id = h.changed_by WHERE h.reservation_id = ? ORDER BY h.changed_at DESC'
);
$history->execute([$id]);
$history = $history->fetchAll();

$paid = net_paid($id);
$balance = round((float)$res['total_amount'] - $paid, 2);
$actions = [];
foreach ($transitions as $key => [$perm, $from, $to]) {
    if (in_array($res['status'], $from, true) && user_can($perm)) {
        $actions[$key] = status_label($key);
    }
}
$canRefund = user_can('payments.refund') && in_array($res['status'], ['cancelled', 'no_show'], true) && $paid > 0;
$canRecord = user_can('payments.record') && $balance > 0 && !in_array($res['status'], ['cancelled', 'expired', 'checked_out'], true);

admin_header('Reservation ' . $res['reference'], 'reservations');
?>
<div class="res-grid">
  <div>
    <div class="panel section-block" style="padding:30px">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
        <span class="eyebrow"><?= e($res['reference']) ?></span>
        <span><?= badge($res['status']) ?> <?= badge($res['payment_status']) ?></span>
      </div>
      <div class="summary-row"><span>Guest</span><span><?= e($res['first_name'] . ' ' . $res['last_name']) ?></span></div>
      <div class="summary-row"><span>Contact</span><span><?= e($res['email']) ?> &middot; <?= e($res['phone']) ?></span></div>
      <div class="summary-row"><span>Dates</span><span><?= e($res['check_in']) ?> &rarr; <?= e($res['check_out']) ?> (<?= (int)$res['nights'] ?> nights)</span></div>
      <div class="summary-row"><span>Guests</span><span><?= (int)$res['adults'] ?> adult(s), <?= (int)$res['children'] ?> child(ren)</span></div>
      <div class="summary-row"><span>Payment method</span><span><?= $res['payment_method'] === 'online' ? 'Online' : 'Pay on arrival' ?></span></div>
      <?php if ($res['special_requests']): ?><div class="summary-row"><span>Special requests</span><span><?= e($res['special_requests']) ?></span></div><?php endif; ?>
    </div>

    <h3 class="section-title">Rooms</h3>
    <table>
      <thead><tr><th>Room</th><th>Type</th><th>Nightly rate</th><th>Line total</th><th>Active</th></tr></thead>
      <tbody>
      <?php foreach ($rooms as $r): ?>
        <tr><td><strong><?= e($r['room_number']) ?></strong></td><td><?= e($r['type_name']) ?></td><td><?= money($r['nightly_rate']) ?></td><td><?= money($r['line_total']) ?></td><td><?= $r['is_active'] ? '<span class="badge success">Yes</span>' : '<span class="badge cancelled">No</span>' ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <h3 class="section-title">Payments</h3>
    <table>
      <thead><tr><th>Date (UTC)</th><th>Type</th><th>Method</th><th>Channel</th><th>Amount</th><th>Status</th></tr></thead>
      <tbody>
      <?php if (!$payments): ?><tr><td colspan="6" class="muted">No payments yet.</td></tr><?php endif; ?>
      <?php foreach ($payments as $p): ?>
        <tr>
          <td><?= e($p['created_at']) ?></td>
          <td><?= $p['type'] === 'refund' ? '<span class="badge refunded">Refund</span>' : '<span class="badge success">Payment</span>' ?></td>
          <td><?= e(status_label($p['method'])) ?></td>
          <td><?= e(status_label($p['channel'])) ?></td>
          <td><strong><?= money($p['amount']) ?></strong></td>
          <td><?= badge($p['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <h3 class="section-title">History</h3>
    <table>
      <thead><tr><th>When (UTC)</th><th>Change</th><th>By</th><th>Note</th></tr></thead>
      <tbody>
      <?php foreach ($history as $h): ?>
        <tr><td><?= e($h['changed_at']) ?></td><td><?= e(status_label((string)$h['old_status'])) ?> &rarr; <?= e(status_label($h['new_status'])) ?></td><td><?= e($h['first_name'] ?? 'System') ?></td><td><?= e($h['note']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div>
    <div class="panel section-block" style="padding:26px">
      <span class="eyebrow">Billing</span>
      <div class="summary-row"><span>Room charges + VAT</span><span><?= money($res['total_amount']) ?></span></div>
      <div class="summary-row"><span>Paid (after refunds)</span><span class="text-success"><?= money($paid) ?></span></div>
      <div class="summary-row total"><span>Balance due</span><span><?= money(max(0, $balance)) ?></span></div>
    </div>

    <?php if (in_array($res['status'], ['pending', 'no_show'], true)): ?>
    <div class="alert alert-info">
      <?= $res['status'] === 'no_show'
          ? 'Marked as no-show. Approving a payment now confirms the booking again and secures the room.'
          : 'Room not secured yet. Approve the payment to confirm the booking and hold the room.' ?>
    </div>
    <?php endif; ?>
    <?php if ($canRecord): ?>
    <form method="post" class="panel section-block" style="padding:26px">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <input type="hidden" name="action" value="record_payment">
      <span class="eyebrow">Record payment</span>
      <label>Amount</label><input type="number" step="0.01" min="0.01" name="amount" value="<?= e(number_format($balance, 2, '.', '')) ?>" required style="margin-bottom:12px">
      <label>Method</label>
      <select name="method" style="margin-bottom:12px">
        <option value="cash">Cash</option><option value="pos">POS</option><option value="bank_transfer">Bank transfer</option><option value="card">Card</option><option value="ussd">USSD</option><option value="other">Other</option>
      </select>
      <label>Note</label><input name="note" style="margin-bottom:16px">
      <button class="btn btn-gold btn-block" type="submit">Record payment</button>
    </form>
    <?php endif; ?>

    <?php if ($canRefund): ?>
    <form method="post" class="panel section-block refund-box" style="padding:26px" data-confirm="Record this refund? Make sure the money has been sent to the guest.">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <input type="hidden" name="action" value="refund">
      <span class="eyebrow" style="color:#1f4f8a">Refund guest</span>
      <p class="muted-small" style="margin:6px 0 14px">The guest did not arrive or cancelled. Refund up to <strong><?= money($paid) ?></strong>.</p>
      <label>Amount to refund</label><input type="number" step="0.01" min="0.01" max="<?= e(number_format($paid, 2, '.', '')) ?>" name="amount" value="<?= e(number_format($paid, 2, '.', '')) ?>" required style="margin-bottom:12px">
      <label>How it was returned</label>
      <select name="method" style="margin-bottom:12px">
        <option value="bank_transfer">Bank transfer</option><option value="cash">Cash</option><option value="pos">POS reversal</option><option value="card">Card (refunded in Paystack)</option><option value="ussd">USSD</option><option value="other">Other</option>
      </select>
      <label>Note (reference or reason)</label><input name="note" required placeholder="e.g. transfer ref 0012345" style="margin-bottom:16px">
      <button class="btn btn-block btn-refund" type="submit">Refund <?= money($paid) ?></button>
    </form>
    <?php endif; ?>

    <div class="panel section-block" style="padding:26px">
      <span class="eyebrow">Guest copy</span>
      <a class="btn btn-outline btn-block" style="color:var(--gold-deep);margin-bottom:10px" href="<?= e(url('admin/invoice.php?id=' . (int)$id)) ?>">View invoice</a>
    <form method="post" class="stack">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$id ?>">
        <input type="hidden" name="action" value="resend_email">
        <button class="btn btn-outline btn-block" style="color:var(--gold-deep)">Resend confirmation email</button>
      </form>
    </div>

    <?php
    $canEdit = user_can('reservations.update') && in_array($res['status'], ['pending', 'confirmed'], true);
    $canDelete = user_can('reservations.cancel') && !in_array($res['status'], ['checked_in', 'checked_out'], true) && count($payments) === 0;
    ?>
    <?php if ($canEdit || $canDelete): ?>
    <div class="panel section-block" style="padding:26px">
      <span class="eyebrow">Manage booking</span>
      <div class="stack">
        <?php if ($canEdit): ?>
          <a class="btn btn-gold btn-block" href="<?= url('admin/reservation-edit.php?id=' . (int)$id) ?>">Edit booking</a>
        <?php endif; ?>
        <?php if ($canDelete): ?>
          <form method="post" data-confirm="Permanently delete booking <?= e($res['reference']) ?>? This cannot be undone.">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <input type="hidden" name="action" value="delete">
            <button class="btn btn-block btn-danger">Delete booking</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($actions): ?>
    <div class="panel section-block" style="padding:26px">
      <span class="eyebrow">Actions</span>
      <div class="stack">
        <?php foreach ($actions as $key => $label): ?>
          <form method="post" <?= $key === 'cancel' ? 'data-confirm="Cancel this reservation?"' : '' ?>>
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <input type="hidden" name="action" value="<?= e($key) ?>">
            <?php if ($key === 'cancel'): ?><input name="note" placeholder="Reason for cancelling" style="margin-bottom:10px"><?php endif; ?>
            <button class="btn <?= $key === 'cancel' ? 'btn-dark' : 'btn-gold' ?> btn-block" type="submit"><?= e($label) ?></button>
          </form>
        <?php endforeach; ?>
      </div>
      <p class="muted-small" style="margin-top:12px">Card and online refunds must also be made in the payment provider. Record them here so the balance stays correct.</p>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php admin_footer(); ?>
