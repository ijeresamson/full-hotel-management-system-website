<?php
// Availability, pricing and reservation creation.

function tax_percent(): float
{
    return (float)db()->query(
        "SELECT COALESCE(SUM(rate), 0) FROM tax_rates WHERE is_active = 1 AND applies_to IN ('all','room')"
    )->fetchColumn();
}

/** Seasonal rate for a date if one applies, otherwise the base rate. Higher priority wins. */
function nightly_rate(int $typeId, string $date, float $base): float
{
    $st = db()->prepare(
        'SELECT price, days_of_week FROM seasonal_rates
         WHERE room_type_id = ? AND is_active = 1 AND ? BETWEEN start_date AND end_date
         ORDER BY priority DESC, price DESC'
    );
    $st->execute([$typeId, $date]);
    $dow = strtolower(date('D', strtotime($date)));
    foreach ($st->fetchAll() as $row) {
        if (empty($row['days_of_week']) || str_contains($row['days_of_week'], $dow)) {
            return (float)$row['price'];
        }
    }
    return $base;
}

/** Per-night breakdown plus totals for a stay. */
function quote(array $type, string $checkIn, string $checkOut): array
{
    $nights = [];
    $day = new DateTimeImmutable($checkIn);
    $end = new DateTimeImmutable($checkOut);
    while ($day < $end) {
        $date = $day->format('Y-m-d');
        $nights[] = ['date' => $date, 'rate' => nightly_rate((int)$type['id'], $date, (float)$type['base_price'])];
        $day = $day->modify('+1 day');
    }
    $subtotal = round(array_sum(array_column($nights, 'rate')), 2);
    $tax = round($subtotal * tax_percent() / 100, 2);
    return [
        'nights'   => $nights,
        'count'    => count($nights),
        'subtotal' => $subtotal,
        'tax'      => $tax,
        'total'    => round($subtotal + $tax, 2),
    ];
}

/**
 * Rooms of a type that are free for the dates.
 * A pending online booking only blocks the room while its hold is still valid.
 */
function available_room_ids(int $typeId, string $checkIn, string $checkOut): array
{
    $st = db()->prepare(
        "SELECT r.id FROM rooms r
         WHERE r.room_type_id = ? AND r.deleted_at IS NULL
           AND r.status NOT IN ('maintenance','out_of_service')
           AND r.id NOT IN (
               SELECT rr.room_id FROM reservation_rooms rr
               JOIN reservations res ON res.id = rr.reservation_id
               WHERE rr.is_active = 1 AND rr.check_in < ? AND rr.check_out > ?
                 AND (res.status IN ('confirmed','checked_in')
                      OR (res.status = 'pending' AND res.hold_expires_at > NOW()))
           )
           AND r.id NOT IN (
               SELECT rb.room_id FROM room_blocks rb
               WHERE rb.start_date < ? AND rb.end_date > ?
           )
         ORDER BY r.room_number"
    );
    $st->execute([$typeId, $checkOut, $checkIn, $checkOut, $checkIn]);
    return array_map('intval', array_column($st->fetchAll(), 'id'));
}

function unique_reference(PDO $pdo): string
{
    do {
        $ref = 'GH-' . gmdate('ym') . '-' . strtoupper(substr(bin2hex(random_bytes(6)), 0, 8));
        $st = $pdo->prepare('SELECT COUNT(*) FROM reservations WHERE reference = ?');
        $st->execute([$ref]);
    } while ((int)$st->fetchColumn() > 0);
    return $ref;
}

function upsert_guest(PDO $pdo, array $in): int
{
    $st = $pdo->prepare('SELECT id FROM guests WHERE email = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1 FOR UPDATE');
    $st->execute([$in['email']]);
    $id = $st->fetchColumn();
    if ($id) {
        $pdo->prepare('UPDATE guests SET first_name = ?, last_name = ?, phone = ? WHERE id = ?')
            ->execute([$in['first_name'], $in['last_name'], $in['phone'], $id]);
        return (int)$id;
    }
    $pdo->prepare('INSERT INTO guests (first_name, last_name, email, phone) VALUES (?, ?, ?, ?)')
        ->execute([$in['first_name'], $in['last_name'], $in['email'], $in['phone']]);
    return (int)$pdo->lastInsertId();
}

/**
 * Creates a reservation for one room type. Throws RuntimeException with a guest-safe message.
 * Locks every room of the type so two bookings cannot take the same room.
 */
function create_booking(array $in): array
{
    $pdo = db();
    $type = $in['type'];
    $quote = quote($type, $in['check_in'], $in['check_out']);
    $online = $in['payment_method'] === 'online';

    $pdo->beginTransaction();
    try {
        $pdo->prepare('SELECT id FROM rooms WHERE room_type_id = ? FOR UPDATE')->execute([$type['id']]);
        $free = available_room_ids((int)$type['id'], $in['check_in'], $in['check_out']);
        if (!$free) {
            $totalRooms = (int)$pdo->query('SELECT COUNT(*) FROM rooms WHERE room_type_id = ' . (int)$type['id'])->fetchColumn();
            throw new RuntimeException($totalRooms === 0
                ? 'No ' . $type['name'] . ' rooms have been set up yet. Please choose another room type.'
                : 'All ' . $totalRooms . ' ' . $type['name'] . ' room(s) are booked for those dates. Please choose other dates or another room type.');
        }
        $roomId = $free[0];

        $guestId = upsert_guest($pdo, $in);
        // Online bookings hold the room for a short time. Pay-on-arrival bookings do not
        // hold anything until staff approve the payment.
        $status = 'pending';
        $hold = $online ? gmdate('Y-m-d H:i:s', time() + 60 * (int)setting('hold_minutes_unpaid_online', '30')) : null;
        $confirmedAt = null;
        $ref = unique_reference($pdo);

        $pdo->prepare(
            'INSERT INTO reservations
             (reference, guest_id, source, check_in, check_out, nights, adults, children, status,
              payment_method, payment_status, subtotal, discount_total, tax_total, total_amount,
              currency, hold_expires_at, special_requests, confirmed_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0,?,?,?,?,?,?)'
        )->execute([
            $ref, $guestId, 'website', $in['check_in'], $in['check_out'], $quote['count'],
            $in['adults'], $in['children'], $status, $in['payment_method'], 'unpaid',
            $quote['subtotal'], $quote['tax'], $quote['total'], CURRENCY_CODE,
            $hold, $in['special_requests'] ?: null, $confirmedAt,
        ]);
        $resId = (int)$pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO reservation_rooms
             (reservation_id, room_id, room_type_id, check_in, check_out, is_active,
              nightly_rate, line_total, adults, children)
             VALUES (?,?,?,?,?,1,?,?,?,?)'
        )->execute([
            $resId, $roomId, $type['id'], $in['check_in'], $in['check_out'],
            round($quote['subtotal'] / $quote['count'], 2), $quote['subtotal'],
            $in['adults'], $in['children'],
        ]);
        $rrId = (int)$pdo->lastInsertId();

        $night = $pdo->prepare('INSERT INTO reservation_nights (reservation_room_id, stay_date, rate) VALUES (?,?,?)');
        foreach ($quote['nights'] as $n) {
            $night->execute([$rrId, $n['date'], $n['rate']]);
        }

        $pdo->prepare(
            'INSERT INTO reservation_status_history (reservation_id, old_status, new_status, changed_by, note)
             VALUES (?, NULL, ?, NULL, ?)'
        )->execute([$resId, $status, 'Booked via website']);

        $pdo->commit();
        return ['id' => $resId, 'reference' => $ref, 'method' => $in['payment_method']];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/** Recalculates payment_status from successful payments and refunds. */
function recompute_payment_status(int $reservationId, float $total): void
{
    $st = db()->prepare(
        "SELECT COALESCE(SUM(CASE WHEN type = 'refund' THEN 0 ELSE amount END), 0) AS received,
                COALESCE(SUM(CASE WHEN type = 'refund' THEN amount ELSE 0 END), 0) AS refunded
         FROM payments WHERE reservation_id = ? AND status = 'success'"
    );
    $st->execute([$reservationId]);
    $row = $st->fetch();
    $net = round((float)$row['received'] - (float)$row['refunded'], 2);
    $refunded = (float)$row['refunded'];

    if ($refunded > 0 && $net <= 0) {
        $status = 'refunded';
    } elseif ($refunded > 0 && $net > 0 && $net < $total) {
        $status = 'partially_refunded';
    } elseif ($total > 0 && $net >= $total) {
        $status = 'paid';
    } elseif ($net > 0) {
        $status = 'partial';
    } else {
        $status = 'unpaid';
    }
    db()->prepare('UPDATE reservations SET payment_status = ? WHERE id = ?')->execute([$status, $reservationId]);
}

/** Money received and not yet refunded for a reservation. */
function net_paid(int $reservationId): float
{
    $st = db()->prepare(
        "SELECT COALESCE(SUM(CASE WHEN type = 'refund' THEN -amount ELSE amount END), 0)
         FROM payments WHERE reservation_id = ? AND status = 'success'"
    );
    $st->execute([$reservationId]);
    return round((float)$st->fetchColumn(), 2);
}

/** Amount still owed on a reservation. */
function balance_due(int $reservationId, float $total): float
{
    $st = db()->prepare(
        "SELECT COALESCE(SUM(CASE WHEN type = 'refund' THEN -amount ELSE amount END), 0)
         FROM payments WHERE reservation_id = ? AND status = 'success'"
    );
    $st->execute([$reservationId]);
    return round($total - (float)$st->fetchColumn(), 2);
}

function valid_date_pair(string $in, string $out): bool
{
    return valid_date($in) && valid_date($out);
}

/**
 * Secures a pending or no-show booking again: finds a room of the same type that is still free
 * for the dates (keeping the current room when possible) and marks the booking confirmed.
 * Must run inside a transaction. Throws RuntimeException if no room is free any more.
 */
function activate_reservation(int $reservationId): void
{
    $pdo = db();
    $st = $pdo->prepare(
        'SELECT rr.id AS rr_id, rr.room_id, rr.room_type_id, rr.check_in, rr.check_out, rt.name AS type_name
         FROM reservation_rooms rr JOIN room_types rt ON rt.id = rr.room_type_id
         WHERE rr.reservation_id = ? LIMIT 1 FOR UPDATE'
    );
    $st->execute([$reservationId]);
    $rr = $st->fetch();
    if (!$rr) {
        throw new RuntimeException('This booking has no room attached.');
    }
    $pdo->prepare('SELECT id FROM rooms WHERE room_type_id = ? FOR UPDATE')->execute([$rr['room_type_id']]);
    $free = $pdo->prepare(
        "SELECT rm.id FROM rooms rm
         WHERE rm.room_type_id = :t AND rm.deleted_at IS NULL AND rm.status NOT IN ('maintenance','out_of_service')
           AND rm.id NOT IN (
               SELECT rx.room_id FROM reservation_rooms rx JOIN reservations r2 ON r2.id = rx.reservation_id
               WHERE rx.is_active = 1 AND r2.id <> :self AND rx.check_in < :out AND rx.check_out > :in
                 AND (r2.status IN ('confirmed','checked_in') OR (r2.status = 'pending' AND r2.hold_expires_at > NOW())))
           AND rm.id NOT IN (SELECT room_id FROM room_blocks WHERE start_date < :out2 AND end_date > :in2)
         ORDER BY (rm.id = :current) DESC, rm.room_number LIMIT 1"
    );
    $free->execute([
        ':t' => $rr['room_type_id'], ':self' => $reservationId,
        ':out' => $rr['check_out'], ':in' => $rr['check_in'],
        ':out2' => $rr['check_out'], ':in2' => $rr['check_in'],
        ':current' => (int)$rr['room_id'],
    ]);
    $roomId = (int)$free->fetchColumn();
    if (!$roomId) {
        throw new RuntimeException('No ' . $rr['type_name'] . ' is free for these dates any more, so this booking cannot be confirmed. Offer another room or dates.');
    }
    $pdo->prepare('UPDATE reservation_rooms SET room_id = ?, is_active = 1 WHERE id = ?')->execute([$roomId, $rr['rr_id']]);
    $pdo->prepare("UPDATE reservations SET status = 'confirmed', hold_expires_at = NULL, confirmed_at = NOW() WHERE id = ?")
        ->execute([$reservationId]);
}

/** Next free numeric room number, e.g. 101, 102, ... (skips numbers already in use). */
function next_room_number(PDO $pdo): string
{
    $max = (int)$pdo->query("SELECT COALESCE(MAX(CAST(room_number AS UNSIGNED)), 100) FROM rooms WHERE room_number REGEXP '^[0-9]+$'")->fetchColumn();
    $n = $max + 1;
    $exists = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE room_number = ?');
    do {
        $exists->execute([(string)$n]);
        $taken = (int)$exists->fetchColumn() > 0;
        if ($taken) { $n++; }
    } while ($taken);
    return (string)$n;
}

/**
 * Makes the number of physical rooms of a type match what the admin asked for.
 * Adds rooms automatically when increasing. When reducing, only rooms with no booking history are removed.
 * Returns null on success, or a message explaining why it could not be done.
 */
function sync_room_units(PDO $pdo, int $typeId, int $wanted): ?string
{
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE room_type_id = ?');
    $countStmt->execute([$typeId]);
    $current = (int)$countStmt->fetchColumn();

    if ($wanted > $current) {
        $add = $wanted - $current;
        $ins = $pdo->prepare('INSERT INTO rooms (room_type_id, room_number, floor) VALUES (?, ?, 1)');
        for ($i = 0; $i < $add; $i++) {
            $ins->execute([$typeId, next_room_number($pdo)]);
        }
        return null;
    }

    if ($wanted < $current) {
        $remove = $current - $wanted;
        $free = $pdo->prepare(
            'SELECT rm.id FROM rooms rm
             WHERE rm.room_type_id = ? AND rm.id NOT IN (SELECT room_id FROM reservation_rooms WHERE room_id IS NOT NULL)
             ORDER BY CAST(rm.room_number AS UNSIGNED) DESC LIMIT ?'
        );
        $free->bindValue(1, $typeId, PDO::PARAM_INT);
        $free->bindValue(2, $remove, PDO::PARAM_INT);
        $free->execute();
        $ids = $free->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) < $remove) {
            $keep = $current - count($ids);
            return 'you cannot go below ' . $keep . ' room(s) for this type, because those rooms have booking history. Your other changes were saved.';
        }
        $del = $pdo->prepare('DELETE FROM rooms WHERE id = ?');
        foreach ($ids as $rid) { $del->execute([$rid]); }
    }
    return null;
}
