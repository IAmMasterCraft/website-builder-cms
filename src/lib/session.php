<?php
declare(strict_types=1);

/*
 * Sessions belong to one installation. Several sites in one hosting account
 * often share PHP's session folder, so a session id made by one site can be
 * opened by another. Every session therefore carries a mark of the site that
 * made it ($_SESSION['site']), and session_open() never lets a page see the
 * contents of a session with another mark, or none: not the login, nor the
 * CSRF token, an admin's view as a member, form contents or messages.
 */

/**
 * One cookie name per installation, so copies on the same host name (other
 * ports, or folders) do not overwrite each other's cookie. It comes from the
 * place of config.php, which the installer does not change half-way. This is
 * a convenience: the protection is the mark.
 */
function session_cookie_name(): string
{
    return 'gather_sid_' . substr(hash('sha256', config_path()), 0, 8);
}

/**
 * The mark of this installation: its app_key and its database, so a copy that
 * kept the same config.php key but has its own accounts is another site too.
 * Before the installer has written a key, the place of config.php stands in.
 */
function session_site_mark(): string
{
    if (app_key_problem() !== null) {
        return hash('sha256', 'gather-not-installed|' . config_path());
    }
    $db = implode('|', array_map(static fn (string $k): string => (string) config("db.$k", ''), ['host', 'port', 'name']));
    return hash_hmac('sha256', $db, app_subkey('session'));
}

/** Was the current session made by this installation? */
function session_is_ours(): bool
{
    return is_string($_SESSION['site'] ?? null) && hash_equals(session_site_mark(), $_SESSION['site']);
}

/**
 * Mark the current session as this installation's. Only for a session that is
 * new, or that this request has just logged in or checked.
 */
function session_mark(): void
{
    $_SESSION['site'] = session_site_mark();
}

/** Start (or go on with) the visitor's session; use this instead of session_start(). */
function session_open(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name(session_cookie_name());
        session_start([
            'cookie_httponly' => true,
            'cookie_secure'   => request_is_https(),
            'cookie_path'     => '/',
            'cookie_samesite' => 'Lax',
            'use_strict_mode' => true,
            'use_only_cookies' => true,
            'gc_maxlifetime'  => 60 * 60 * 8,
        ]);
    }
    if (session_is_ours()) {
        return;
    }
    if ($_SESSION !== []) {
        // Another site's session (or one from before the mark): a new id here,
        // and the stored session stays as it was for the site it belongs to.
        session_regenerate_id(false);
        $_SESSION = [];
    }
    session_mark();
}
