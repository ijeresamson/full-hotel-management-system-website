<?php
// Guest (website) accounts. Separate from staff logins.

function guest_account(): ?array
{
    return $_SESSION['guest_account'] ?? null;
}

function guest_logged_in(): bool
{
    return guest_account() !== null;
}

function require_guest(): void
{
    if (!guest_logged_in()) {
        flash_set('Please log in to see your bookings.', 'error');
        redirect(url('account/login.php'));
    }
}

function guest_login_session(int $accountId): void
{
    $st = db()->prepare('SELECT id, email, first_name, last_name, phone FROM guest_accounts WHERE id = ?');
    $st->execute([$accountId]);
    $row = $st->fetch();
    if (!$row) {
        return;
    }
    session_regenerate_id(true);
    $_SESSION['guest_account'] = $row;
}

function guest_logout_session(): void
{
    unset($_SESSION['guest_account'], $_SESSION['my_refs']);
}
