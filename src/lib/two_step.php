<?php
declare(strict_types=1);

/*
 * Addendum I1: two-step login for admins (authenticator app codes, RFC 6238).
 *
 * One site switch, off by default. While it is on, a staff session counts as
 * logged in only after a code: until then current_user() answers null (see
 * auth.php), so every page and action refuses it without a check of its own.
 * Only the screens under /login/code and /login/two-step use
 * two_step_pending(). $_SESSION['ts_ok'] holds the id of the account whose
 * code this browser gave.
 */

const TWO_STEP_SECONDS = 30;
const TWO_STEP_DIGITS = 6;
const TWO_STEP_TRIES = 10;
const TWO_STEP_DAY_TRIES = 50;
const TWO_STEP_WINDOW = 900;
const TWO_STEP_RECOVERY_CODES = 10;
/** A new secret waits in the session this long for its first code. */
const TWO_STEP_SETUP_SECONDS = 1800;

/** Is two-step login on? config.php 'two_step' => false is the way back in when everyone is locked out. */
function two_step_on(): bool
{
    return config('two_step', null) !== false && setting('security.two_step', false) === true;
}

function two_step_applies(?array $user): bool
{
    return $user !== null && in_array($user['role'], ['super_admin', 'admin'], true);
}

/** Has this browser given a code for this account? */
function two_step_passed(int $userId): bool
{
    return ($_SESSION['ts_ok'] ?? null) === $userId;
}

/** The staff account that gave its password but no code yet, or null. */
function two_step_pending(): ?array
{
    $id = $_SESSION['user_id'] ?? null;
    if (!is_int($id) || !session_is_ours() || isset($_SESSION['imp']) || !two_step_on() || two_step_passed($id)) {
        return null;
    }
    $u = q_one('SELECT id, email, role, status, session_version, display_name FROM users WHERE id = ?', [$id]);
    return two_step_applies($u) && $u['status'] === 'active' && ($_SESSION['sv'] ?? null) === (int) $u['session_version'] ? $u : null;
}

function two_step_enrolled(int $userId): bool
{
    return q_val('SELECT user_id FROM two_step WHERE user_id = ?', [$userId]) !== null;
}

// ---- Codes -----------------------------------------------------------------

function base32_encode_bytes(string $bytes): string
{
    $bits = '';
    foreach (str_split($bytes) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $five) {
        $out .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[bindec(str_pad($five, 5, '0'))];
    }
    return $out;
}

/** The code of one time step, for the raw secret. */
function totp_code(string $secret, int $step): string
{
    $h = hash_hmac('sha1', pack('J', $step), $secret, true);
    $o = ord($h[19]) & 0x0F;
    $n = (unpack('N', substr($h, $o, 4))[1] & 0x7FFFFFFF) % 10 ** TWO_STEP_DIGITS;
    return str_pad((string) $n, TWO_STEP_DIGITS, '0', STR_PAD_LEFT);
}

/** The time step a typed code belongs to (one step either side of now, never at or before $after), or null. */
function totp_match(string $secret, string $code, int $after = 0, ?int $now = null): ?int
{
    $code = (string) preg_replace('/[\s-]+/', '', $code);
    if (!preg_match('/^\d{' . TWO_STEP_DIGITS . '}$/', $code)) {
        return null;
    }
    $step = intdiv($now ?? time(), TWO_STEP_SECONDS);
    $found = null;
    foreach ([$step - 1, $step, $step + 1] as $s) {
        if (hash_equals(totp_code($secret, $s), $code) && $s > $after) {
            $found = $s;
        }
    }
    return $found;
}

/** The address an authenticator app reads from the QR code. */
function two_step_uri(string $secret, string $email): string
{
    $site = str_replace(':', ' ', (string) setting('site.name', 'Gather'));
    return 'otpauth://totp/' . rawurlencode($site . ':' . $email) . '?secret=' . base32_encode_bytes($secret) . '&issuer=' . rawurlencode($site);
}

function two_step_locked(int $userId): bool
{
    return rate_limited('two-step:' . $userId, TWO_STEP_TRIES, TWO_STEP_WINDOW) || rate_limited('two-step-day:' . $userId, TWO_STEP_DAY_TRIES, 86400);
}

/** How long a locked account has to wait, for messages. */
function two_step_wait(int $userId): string
{
    return rate_limited('two-step-day:' . $userId, TWO_STEP_DAY_TRIES, 86400) ? 'until tomorrow' : '15 minutes';
}

/**
 * Count a try before the code is looked at, so that many requests at once get
 * no extra guesses. Give the result to rate_release() when the code was right.
 * @return ?list<int> null while locked
 */
function two_step_take(int $userId): ?array
{
    $now = rate_take('two-step:' . $userId, TWO_STEP_TRIES, TWO_STEP_WINDOW);
    if ($now === null) {
        return null;
    }
    $day = rate_take('two-step-day:' . $userId, TWO_STEP_DAY_TRIES, 86400);
    if ($day === null) {
        rate_release($now);
        return null;
    }
    return [...$now, ...$day];
}

/** After a wrong code: when it was the last try, tell the owner, because whoever is typing knows the password. */
function two_step_wrong(int $userId): void
{
    if (!two_step_locked($userId) || rate_take('two-step-notice:' . $userId, 1, 86400) === null) {
        return;
    }
    $u = q_one('SELECT email, display_name FROM users WHERE id = ?', [$userId]);
    audit_as($userId, null, 'two_step_locked', 'user', $userId, 'too many wrong codes');
    if ($u !== null) {
        two_step_notify($u, 'Somebody typed your password correctly and then too many wrong codes. If it was not you, change your password now.');
    }
}

/**
 * Check a code from the app, or a recovery code, and use it up. Both are spent
 * by one conditional UPDATE, so the same code cannot pass twice at once.
 */
function two_step_check(int $userId, string $typed): bool
{
    $try = two_step_take($userId);
    if ($try === null) {
        return false;
    }
    $row = q_one('SELECT secret, last_step FROM two_step WHERE user_id = ?', [$userId]);
    if ($row !== null) {
        $secret = secret_open((string) $row['secret']);
        $step = $secret !== '' ? totp_match($secret, $typed, (int) $row['last_step']) : null;
        if ($step !== null && q('UPDATE two_step SET last_step = ? WHERE user_id = ? AND last_step < ?', [$step, $userId, $step])->rowCount() === 1) {
            rate_release($try);
            return true;
        }
        $plain = two_step_recovery_plain($typed);
        if ($plain !== '' && q('UPDATE two_step_recovery SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND code_hash = ? AND used_at IS NULL LIMIT 1', [$userId, two_step_recovery_hash($userId, $plain)])->rowCount() === 1) {
            audit_as($userId, null, 'two_step_recovery', 'user', $userId, 'logged in with a recovery code; ' . two_step_recovery_left($userId) . ' left');
            rate_release($try);
            return true;
        }
    }
    two_step_wrong($userId);
    return false;
}

/**
 * For changes that matter (the switch, updates): the password, and a code from
 * accounts that have one set up while two-step login is on. Returns a message, or null.
 */
function confirm_identity(array $user, string $password, string $code): ?string
{
    if (!confirm_current_password((int) $user['id'], $password)) {
        return 'That is not your current password (after 10 wrong tries, wait an hour).';
    }
    if (two_step_on() && !two_step_check((int) $user['id'], $code)) {
        return two_step_locked((int) $user['id']) ? 'Too many wrong codes. Please wait ' . two_step_wait((int) $user['id']) . '.' : 'That code is not right, or was already used. Wait for the next one.';
    }
    return null;
}

/** The fields confirm_identity() reads, for a form that changes something important. */
function confirm_fields_html(array $errors, string $prefix, string $hint = '', bool $required = true): string
{
    return field_html('confirm_password', 'Your own password', 'password', '', $errors['confirm_password'] ?? null, ['required' => $required, 'prefix' => $prefix, 'autocomplete' => 'current-password', 'hint' => $hint])
        . (two_step_on() ? field_html('confirm_code', 'Code from your app', 'text', '', $errors['confirm_code'] ?? null, ['required' => $required, 'max' => 20, 'prefix' => $prefix, 'autocomplete' => 'one-time-code']) : '');
}

/** Check them. @return array<string,string> errors for the form, [] when right */
function confirm_posted(array $user): array
{
    $problem = confirm_identity($user, is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '', input('confirm_code'));
    return $problem === null ? [] : [str_contains($problem, 'password') ? 'confirm_password' : 'confirm_code' => $problem];
}

// ---- Recovery codes ----------------------------------------------------------

/** "abcd-efgh-jkmn" as typed, without spaces and dashes; '' when it cannot be one. */
function two_step_recovery_plain(string $typed): string
{
    $s = strtolower((string) preg_replace('/[\s-]+/', '', $typed));
    return preg_match('/^[a-z2-9]{12}$/', $s) ? $s : '';
}

function two_step_recovery_hash(int $userId, string $plain): string
{
    return hash_hmac('sha256', $userId . '|' . $plain, app_subkey('two-step-recovery'));
}

function two_step_recovery_left(int $userId): int
{
    return (int) q_val('SELECT COUNT(*) FROM two_step_recovery WHERE user_id = ? AND used_at IS NULL', [$userId]);
}

/** Replace the recovery codes. Returns the new ones, which are shown once. @return list<string> */
function two_step_recovery_new(int $userId): array
{
    $codes = [];
    db_tx(static function () use ($userId, &$codes): void {
        q('DELETE FROM two_step_recovery WHERE user_id = ?', [$userId]);
        for ($i = 0; $i < TWO_STEP_RECOVERY_CODES; $i++) {
            $plain = '';
            for ($c = 0; $c < 12; $c++) {
                $plain .= 'abcdefghjkmnpqrstuvwxyz23456789'[random_int(0, 30)];
            }
            q('INSERT INTO two_step_recovery (user_id, code_hash) VALUES (?, ?)', [$userId, two_step_recovery_hash($userId, $plain)]);
            $codes[] = implode('-', str_split($plain, 4));
        }
    });
    return $codes;
}

// ---- Setting up --------------------------------------------------------------

/** The secret offered on the set-up screen; the same one until it is used or half an hour old. */
function two_step_setup_secret(int $userId): string
{
    $s = $_SESSION['ts_setup'] ?? null;
    if (!is_array($s) || ($s['user'] ?? null) !== $userId || (int) ($s['at'] ?? 0) < time() - TWO_STEP_SETUP_SECONDS) {
        $s = $_SESSION['ts_setup'] = ['user' => $userId, 'at' => time(), 'secret' => secret_seal(random_bytes(20))];
    }
    return secret_open((string) $s['secret']);
}

/** Save the offered secret when the code proves the app has it. Returns the recovery codes, or null for a wrong code. @return list<string>|null */
function two_step_setup_finish(array $user, string $code): ?array
{
    $id = (int) $user['id'];
    $try = two_step_take($id);
    if ($try === null) {
        return null;
    }
    $secret = two_step_setup_secret($id);
    $step = totp_match($secret, $code);
    if ($step === null) {
        return null;
    }
    rate_release($try);
    $replaced = two_step_enrolled($id);
    q('REPLACE INTO two_step (user_id, secret, last_step) VALUES (?, ?, ?)', [$id, secret_seal($secret), $step]);
    $codes = two_step_recovery_new($id);
    unset($_SESSION['ts_setup']);
    user_end_sessions($id); // other browsers log in again, with a code
    $_SESSION['sv'] = (int) q_val('SELECT session_version FROM users WHERE id = ?', [$id]);
    two_step_pass($id);
    audit_as($id, null, $replaced ? 'two_step_replace' : 'two_step_setup', 'user', $id, $replaced ? 'authenticator replaced' : 'two-step login set up');
    two_step_notify($user, $replaced ? 'The authenticator app for your account was replaced.' : 'Two-step login was set up for your account.');
    return $codes;
}

/** This browser has shown a code: it is logged in now, with a new session id. */
function two_step_pass(int $userId): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $_SESSION['ts_ok'] = $userId;
    unset($_SESSION['csrf']);
    current_user(true);
}

/** Forget an account's authenticator and recovery codes; it sets up again at the next login. */
function two_step_reset(array $target): bool
{
    $id = (int) $target['id'];
    $had = q('DELETE FROM two_step WHERE user_id = ?', [$id])->rowCount() > 0;
    q('DELETE FROM two_step_recovery WHERE user_id = ?', [$id]);
    user_end_sessions($id);
    if ($had) {
        two_step_notify($target, 'Two-step login was reset for your account. You will be asked to set it up again when you next log in.');
    }
    return $had;
}

/** Tell the account owner. A mail problem never stops the change. */
function two_step_notify(array $user, string $what): void
{
    try {
        send_template_mail((string) $user['email'], explode(' ', (string) $user['display_name'])[0], 'two_step_changed', ['what' => $what, 'date' => fmt_datetime(utc_now())]);
    } catch (Throwable $e) {
        error_log('Two-step notice not sent: ' . $e->getMessage());
    }
}
