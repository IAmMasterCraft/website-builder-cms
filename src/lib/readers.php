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
 *
 * Security review of Addendum E: the account is created only when the link
 * is opened (reader_requests holds the name and address until then), links
 * are spent by one conditional update, and a reader's comments wait for a
 * moderator until one of them has been published.
 */

const READER_LINK_HOURS = 24;
const READER_UNVERIFIED_DAYS = 2;

/** Reader sign-in is offered while comments are on and memberships are off. */
function reader_signin_on(): bool
{
    return feature_on('comments') && !feature_on('membership');
}

/**
 * Handle a sign-in request and email a one-time link. No account is made
 * here (security review L5): the name and address wait in reader_requests
 * until the link is opened, so typing someone's address creates nothing.
 * The visitor always sees the same answer, and every branch does the same
 * work (L4): no password is hashed, one row is written and one email sent
 * (an address with a member or staff account gets a "log in with your
 * password" email instead, so the link can never open those accounts).
 * Returns 'link', 'existing' or 'limited'.
 */
function reader_request_link(string $name, string $email, string $return): string
{
    $email = strtolower(trim($email));
    $name = mb_substr(trim($name), 0, 120);
    if (!unsolicited_mail_allowed('reader_sign_in', $email)) {
        return 'limited';
    }
    $user = q_one('SELECT id, role, status, display_name FROM users WHERE email = ?', [$email]);
    $token = bin2hex(random_bytes(32));
    $url = base_url('/comments/sign-in/' . $token . ($return !== '' ? '?return=' . rawurlencode($return) : ''));
    $first = $user !== null ? (string) $user['display_name'] : $name;
    if ($user !== null && $user['role'] !== 'reader') {
        q('DELETE FROM reader_requests WHERE email = ?', [$email]);
        send_template_mail($email, $first, 'reader_existing_account', ['first_name' => $first, 'login_url' => base_url('/login')]);
        return 'existing';
    }
    q('DELETE FROM reader_requests WHERE email = ?', [$email]);
    if ($user !== null && $user['status'] === 'suspended') {
        // A suspended reader gets nothing; the same template work is done so the answer takes as long.
        email_template_render('reader_sign_in', ['first_name' => $first, 'sign_in_url' => $url, 'hours' => READER_LINK_HOURS]);
        return 'limited';
    }
    q('INSERT INTO reader_requests (email, display_name, token_hash, expires_at) VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL ' . READER_LINK_HOURS . ' HOUR)', [$email, $name, hash('sha256', $token)]);
    send_template_mail($email, $first, 'reader_sign_in', ['first_name' => $first, 'sign_in_url' => $url, 'hours' => READER_LINK_HOURS]);
    return 'link';
}

/** Member-only account pages send a reader account to its own page. */
function reader_away(array $user): void
{
    if ($user['role'] === 'reader') {
        redirect('/comments/account');
    }
}

/** The open (unused, unexpired) request a sign-in link belongs to, or null. */
function reader_request_find(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    return q_one('SELECT * FROM reader_requests WHERE token_hash = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()', [hash('sha256', $token)]);
}

/**
 * Who a sign-in link would sign in (for the "Sign in as" page), or null.
 * Links sent before reader_requests existed (user_tokens, purpose reader) still work.
 */
function reader_token_user(string $token): ?array
{
    $req = reader_request_find($token);
    if ($req !== null) {
        $u = q_one('SELECT * FROM users WHERE email = ?', [$req['email']]);
        if ($u === null) {
            return ['id' => null, 'display_name' => $req['display_name'] !== '' ? $req['display_name'] : $req['email'], 'status' => 'new'];
        }
        return $u['role'] === 'reader' && $u['status'] !== 'suspended' ? $u : null;
    }
    $id = user_token_find($token, 'reader');
    if ($id === null) {
        return null;
    }
    return q_one("SELECT * FROM users WHERE id = ? AND role = 'reader' AND status <> 'suspended'", [$id]);
}

/**
 * Use a sign-in link: the link is spent by one conditional update (L3: two
 * clicks at once sign in once), then the reader account is created, or an
 * existing one activated. Returns the user id, or null.
 */
function reader_consume(string $token): ?int
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $hash = hash('sha256', $token);
    $req = q_one('SELECT * FROM reader_requests WHERE token_hash = ?', [$hash]);
    if ($req === null) {
        return reader_consume_legacy($hash);
    }
    $spent = q('UPDATE reader_requests SET used_at = UTC_TIMESTAMP() WHERE id = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()', [$req['id']])->rowCount();
    if ($spent !== 1) {
        return null;
    }
    // Only the request that spent the link gets here (one open request per address).
    $u = q_one('SELECT id, role, status FROM users WHERE email = ?', [$req['email']]);
    if ($u === null) {
        $name = (string) $req['display_name'] !== '' ? (string) $req['display_name'] : (string) strstr((string) $req['email'], '@', true);
        return create_user((string) $req['email'], bin2hex(random_bytes(24)), 'reader', $name, 'active');
    }
    if ($u['role'] !== 'reader' || $u['status'] === 'suspended') {
        return null; // the address became a member or staff account, or was suspended, after the link was sent
    }
    if ($u['status'] !== 'active') {
        q("UPDATE users SET status = 'active' WHERE id = ?", [$u['id']]);
    }
    return (int) $u['id'];
}

/** A link from before reader_requests (a user_tokens row): spent conditionally too. */
function reader_consume_legacy(string $hash): ?int
{
    $id = q_val("SELECT t.user_id FROM user_tokens t JOIN users u ON u.id = t.user_id WHERE t.token_hash = ? AND t.purpose = 'reader' AND u.role = 'reader' AND u.status <> 'suspended'", [$hash]);
    if ($id === null || !user_token_spend_hash($hash, 'reader')) {
        return null;
    }
    q("UPDATE users SET status = 'active' WHERE id = ? AND status <> 'active'", [$id]);
    return (int) $id;
}

/** Has this reader had a comment published yet? Until then their comments wait for a moderator (L5). */
function reader_is_new(array $user): bool
{
    return $user['role'] === 'reader'
        && q_val("SELECT id FROM comments WHERE user_id = ? AND (status = 'approved' OR (hidden_reason IS NOT NULL AND hidden_reason <> 'first')) LIMIT 1", [$user['id']]) === null;
}

/**
 * Cron: sign-in links that were never opened are removed (with their name
 * and address), and so are reader accounts from before reader_requests
 * whose link was never opened. Runs even while comments are off (L7).
 */
function readers_cleanup(?int $now = null): int
{
    $now ??= time();
    $requests = q('DELETE FROM reader_requests WHERE expires_at < ? OR (used_at IS NOT NULL AND used_at < ?)', [gmdate('Y-m-d H:i:s', $now), gmdate('Y-m-d H:i:s', $now - 86400)])->rowCount();
    $before = gmdate('Y-m-d H:i:s', $now - READER_UNVERIFIED_DAYS * 86400);
    return $requests + q("DELETE FROM users WHERE role = 'reader' AND status = 'unverified' AND created_at < ?", [$before])->rowCount();
}

/** A reader closes their account: their comments stay as "[deleted]" placeholders only where replies need them. */
function reader_delete_account(int $userId): void
{
    $media = db_tx(static function () use ($userId): array {
        $reader = q_val("SELECT id FROM users WHERE id = ? AND role = 'reader' FOR UPDATE", [$userId]) !== null;
        $media = $reader ? form_account_purge($userId) : []; // J1: the answers they sent, files included
        q("UPDATE comments SET deleted_at = COALESCE(deleted_at, UTC_TIMESTAMP()), body = '' WHERE user_id = ?", [$userId]);
        q("DELETE FROM users WHERE id = ? AND role = 'reader'", [$userId]);
        return $media;
    });
    attachments_purge_media($media);
}
