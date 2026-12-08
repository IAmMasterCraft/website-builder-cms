<?php
declare(strict_types=1);

/*
 * Addendum E3: reader accounts for comments. On a site without memberships
 * (comments on, membership off) a reader signs in with a link sent to their
 * email: no password and no membership. The account has the role "reader":
 * it can comment, reply, like, report and delete its own comments, and
 * never sees members-only content. An address that already has a member or
 * staff account gets a "log in with your password" email instead, so the
 * link can never be used to enter those accounts.
 */

const READER_LINK_HOURS = 24;
const READER_UNVERIFIED_DAYS = 2;

/** Reader sign-in is offered while comments are on and memberships are off. */
function reader_signin_on(): bool
{
    return feature_on('comments') && !feature_on('membership');
}

/**
 * Handle a sign-in request: create (or reuse) the reader account and email a
 * one-time link. The visitor always sees the same answer.
 * Returns 'link', 'existing' or 'limited'.
 */
function reader_request_link(string $name, string $email, string $return): string
{
    $email = strtolower(trim($email));
    if (!unsolicited_mail_allowed('reader_sign_in', $email)) {
        return 'limited';
    }
    $user = q_one('SELECT id, role, status, display_name FROM users WHERE email = ?', [$email]);
    if ($user !== null && $user['role'] !== 'reader') {
        send_template_mail($email, (string) $user['display_name'], 'reader_existing_account', ['first_name' => (string) $user['display_name'], 'login_url' => base_url('/login')]);
        return 'existing';
    }
    if ($user === null) {
        $id = create_user($email, bin2hex(random_bytes(24)), 'reader', $name, 'unverified');
    } else {
        $id = (int) $user['id'];
        if ($user['status'] === 'suspended') {
            return 'limited'; // a suspended reader gets nothing
        }
    }
    $token = bin2hex(random_bytes(32));
    q('DELETE FROM user_tokens WHERE user_id = ? AND purpose = ?', [$id, 'reader']);
    q('INSERT INTO user_tokens (user_id, purpose, token_hash, expires_at) VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL ' . READER_LINK_HOURS . ' HOUR)', [$id, 'reader', hash('sha256', $token)]);
    $url = base_url('/comments/sign-in/' . $token . ($return !== '' ? '?return=' . rawurlencode($return) : ''));
    send_template_mail($email, $name, 'reader_sign_in', ['first_name' => $user['display_name'] ?? $name, 'sign_in_url' => $url, 'hours' => READER_LINK_HOURS]);
    return 'link';
}

/** Member-only account pages send a reader account to its own page. */
function reader_away(array $user): void
{
    if ($user['role'] === 'reader') {
        redirect('/comments/account');
    }
}

/** The reader a sign-in link belongs to (unused, unexpired), or null. */
function reader_token_user(string $token): ?array
{
    $id = user_token_find($token, 'reader');
    if ($id === null) {
        return null;
    }
    $u = q_one("SELECT * FROM users WHERE id = ? AND role = 'reader' AND status <> 'suspended'", [$id]);
    return $u;
}

/** Use a sign-in link: activates the reader and spends the token. Returns the user id. */
function reader_consume(string $token): ?int
{
    $u = reader_token_user($token);
    if ($u === null) {
        return null;
    }
    q('UPDATE user_tokens SET used_at = UTC_TIMESTAMP() WHERE token_hash = ?', [hash('sha256', $token)]);
    if ($u['status'] !== 'active') {
        q("UPDATE users SET status = 'active' WHERE id = ?", [$u['id']]);
    }
    return (int) $u['id'];
}

/** Cron: reader accounts whose link was never opened are removed. */
function readers_cleanup(?int $now = null): int
{
    $before = gmdate('Y-m-d H:i:s', ($now ?? time()) - READER_UNVERIFIED_DAYS * 86400);
    return q("DELETE FROM users WHERE role = 'reader' AND status = 'unverified' AND created_at < ?", [$before])->rowCount();
}

/** A reader closes their account: their comments stay as "[deleted]" placeholders only where replies need them. */
function reader_delete_account(int $userId): void
{
    db_tx(static function () use ($userId): void {
        q("UPDATE comments SET deleted_at = COALESCE(deleted_at, UTC_TIMESTAMP()), body = '' WHERE user_id = ?", [$userId]);
        q("DELETE FROM users WHERE id = ? AND role = 'reader'", [$userId]);
    });
}
