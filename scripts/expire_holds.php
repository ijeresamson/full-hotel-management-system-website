<?php
// Run every few minutes from cron: php scripts/expire_holds.php
// Releases rooms held by unpaid online bookings past their hold time.
if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
require __DIR__ . '/../includes/bootstrap.php';
$pdo = db();
$ids = $pdo->query("SELECT id FROM reservations WHERE status = 'pending' AND payment_method = 'online' AND hold_expires_at < NOW()")->fetchAll(PDO::FETCH_COLUMN);
foreach ($ids as $id) {
    $pdo->beginTransaction();
    $lock = $pdo->prepare("SELECT status FROM reservations WHERE id = ? AND status = 'pending' FOR UPDATE");
    $lock->execute([$id]);
    if ($lock->fetchColumn() !== false) {
        $pdo->prepare("UPDATE reservations SET status = 'expired', expired_at = NOW() WHERE id = ?")->execute([$id]);
        $pdo->prepare('UPDATE reservation_rooms SET is_active = 0 WHERE reservation_id = ?')->execute([$id]);
        $pdo->prepare("INSERT INTO reservation_status_history (reservation_id, old_status, new_status, note) VALUES (?, 'pending', 'expired', 'Payment hold expired')")
            ->execute([$id]);
        echo "Expired reservation $id\n";
    }
    $pdo->commit();
}
echo 'Done. Checked ' . count($ids) . " hold(s).\n";
