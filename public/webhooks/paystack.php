<?php
require __DIR__ . '/../../includes/bootstrap.php';

// Paystack signs the raw body with HMAC-SHA512 using the secret key.
$raw = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
if (PAYSTACK_SECRET_KEY === '' || !hash_equals(hash_hmac('sha512', $raw, PAYSTACK_SECRET_KEY), $signature)) {
    http_response_code(401);
    exit;
}

$event = json_decode($raw, true);
if (!is_array($event)) {
    http_response_code(400);
    exit;
}

// Idempotency: a repeated event id is accepted but not processed again.
$eventId = (string)($event['data']['id'] ?? '');
$insert = db()->prepare(
    'INSERT IGNORE INTO payment_webhook_events (gateway, event_id, event_type, payload) VALUES (?, ?, ?, ?)'
);
$insert->execute(['paystack', $eventId, (string)($event['event'] ?? ''), $raw]);
if ($insert->rowCount() === 0) {
    http_response_code(200);
    exit('duplicate');
}

if (($event['event'] ?? '') === 'charge.success' && !empty($event['data']['reference'])) {
    $ok = confirm_online_payment((string)$event['data']['reference']);
    db()->prepare('UPDATE payment_webhook_events SET processed = ? WHERE gateway = ? AND event_id = ?')
        ->execute([$ok ? 1 : 0, 'paystack', $eventId]);
}
http_response_code(200);
echo 'ok';
