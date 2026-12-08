<?php
// Paystack integration. Test mode runs when PAYSTACK_SECRET_KEY is empty.
// A browser redirect is never trusted: payment is confirmed by a server-side verify call or a signed webhook.

function paystack(string $method, string $path, ?array $body = null): ?array
{
    if (PAYSTACK_SECRET_KEY === '') {
        return null;
    }
    $ch = curl_init('https://api.paystack.co' . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . PAYSTACK_SECRET_KEY,
            'Content-Type: application/json',
        ],
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode((string)$raw, true);
    if ($code >= 400 || !is_array($json) || empty($json['status'])) {
        return null;
    }
    return $json;
}

function paystack_initialize(string $reference, string $email, float $amount): ?string
{
    $res = paystack('POST', '/transaction/initialize', [
        'email'        => $email,
        'amount'       => (int)round($amount * 100),   // kobo
        'currency'     => CURRENCY_CODE,
        'reference'    => $reference,
        'callback_url' => absolute_url('pay.php'),
    ]);
    return $res['data']['authorization_url'] ?? null;
}

function paystack_verify(string $reference): ?array
{
    $res = paystack('GET', '/transaction/verify/' . rawurlencode($reference));
    if (!$res || ($res['data']['status'] ?? '') !== 'success') {
        return null;
    }
    return $res['data'];
}

/** Creates a payment attempt for a pending reservation and returns where to send the guest. */
function start_online_payment(array $reservation): string
{
    $ref = 'PSK-' . strtoupper(bin2hex(random_bytes(8)));
    db()->prepare(
        'INSERT INTO payment_attempts (reservation_id, gateway, reference, amount, currency, status)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$reservation['id'], 'paystack', $ref, $reservation['total_amount'], CURRENCY_CODE, 'initiated']);

    if (PAYSTACK_SECRET_KEY !== '') {
        $url = paystack_initialize($ref, $reservation['guest_email'], (float)$reservation['total_amount']);
        if (!$url) {
            throw new RuntimeException('We could not start the payment. Please try again.');
        }
        return $url;
    }
    return url('pay.php?ref=' . urlencode($reservation['reference']) . '&sim=' . urlencode($ref));
}

/**
 * Marks an attempt as paid and records the payment exactly once.
 * $simulated is true only in development test mode.
 */
function confirm_online_payment(string $attemptRef, bool $simulated = false): bool
{
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM payment_attempts WHERE reference = ?');
    $st->execute([$attemptRef]);
    $att = $st->fetch();
    if (!$att) {
        return false;
    }

    $gateway = null;
    if (!$simulated) {
        $gateway = paystack_verify($attemptRef);
        if (!$gateway || (int)$gateway['amount'] !== (int)round((float)$att['amount'] * 100)) {
            return false;
        }
    }

    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT status FROM payment_attempts WHERE id = ? FOR UPDATE');
        $lock->execute([$att['id']]);
        if ($lock->fetchColumn() === 'success') {
            $pdo->commit();
            return true;
        }
        $newlyPaid = false;

        $res = $pdo->prepare('SELECT * FROM reservations WHERE id = ? FOR UPDATE');
        $res->execute([$att['reservation_id']]);
        $reservation = $res->fetch();
        if (!$reservation) {
            $pdo->rollBack();
            return false;
        }

        $pdo->prepare("UPDATE payment_attempts SET status = 'success', verified_at = NOW(), gateway_response = ? WHERE id = ?")
            ->execute([$gateway ? json_encode($gateway) : null, $att['id']]);

        $pdo->prepare(
            'INSERT INTO payments (reservation_id, type, method, channel, gateway, gateway_reference,
                                   gateway_txn_id, amount, currency, status, paid_at, note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)'
        )->execute([
            $reservation['id'], 'payment', 'card', 'online', 'paystack', $attemptRef,
            $gateway['id'] ?? null, $att['amount'], CURRENCY_CODE, 'success',
            $simulated ? 'Simulated payment (development mode)' : null,
        ]);

        if ($reservation['status'] === 'pending') {
            $pdo->prepare(
                "UPDATE reservations SET status = 'confirmed', hold_expires_at = NULL, confirmed_at = NOW() WHERE id = ?"
            )->execute([$reservation['id']]);
            $pdo->prepare(
                "INSERT INTO reservation_status_history (reservation_id, old_status, new_status, note)
                 VALUES (?, 'pending', 'confirmed', 'Online payment verified')"
            )->execute([$reservation['id']]);
        }

        recompute_payment_status((int)$reservation['id'], (float)$reservation['total_amount']);
        $pdo->commit();
        $newlyPaid = true;
        send_booking_confirmation($reservation['reference']);
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Payment confirm failed: ' . $ex->getMessage());
        return false;
    }
}
