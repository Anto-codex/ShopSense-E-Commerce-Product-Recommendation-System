<?php
/** Login state helpers. */

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['uid'])) {
        $st = db()->prepare('SELECT id, name, email FROM users WHERE id = ?');
        $st->execute([(int) $_SESSION['uid']]);
        $row = $st->fetch();
        $user = $row ? $row : null;
    }
    return $user;
}

function login_user(int $userId): void
{
    // Keep what the visitor browsed as a guest.
    $st = db()->prepare('UPDATE product_views SET user_id = ? WHERE user_id IS NULL AND session_key = ?');
    $st->execute([$userId, session_id()]);
    session_regenerate_id(true);
    $_SESSION['uid'] = $userId;
}

function logout_user(): void
{
    unset($_SESSION['uid']);
    session_regenerate_id(true);
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('info', 'Please log in to continue.');
        redirect('login.php');
    }
    return $user;
}
