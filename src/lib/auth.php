<?php
declare(strict_types=1);

use Core\HttpException;

const ROLES = ['super_admin', 'admin', 'member', 'group', 'reader'];
const LOGIN_MAX_FAILURES = 10;
/** Failures from one IP across all emails (password spraying) before it is locked out. */
const LOGIN_MAX_FAILURES_IP = 50;
/** Failures for one email across all IPs (distributed guessing) before it is locked. */
const LOGIN_MAX_FAILURES_EMAIL = 30;
const LOGIN_LOCK_SECONDS = 900;

/** Admin permission keys (§2, plus essential_notices from the second security review, impersonate (B2), messages (C3) and payments (D2)) => label. */
function admin_permissions(): array
{
    return [
        'content'        => 'Content (posts, downloads, leaders, awards, FAQ, branches, services, opening hours, testimonials)',
        'pages_menus'    => 'Pages and menus',
        'members'        => 'Members and groups',
        'communications' => 'Communications',
        // Addendum K1: the inbox. Apart from Communications, so that whoever writes newsletters need not see enquiries.
        'enquiries' => 'Enquiries (read, answer and work on messages from the contact form)',
        'enquiries_export' => 'Export enquiries (with Enquiries: download them as a spreadsheet)',
        'radio'          => 'Radio',
        'events'         => 'Events',
        'jobs'           => 'Jobs',
        'gallery_media'  => 'Gallery and media',
        // Review 2: a flag on top of Communications, no area of its own.
        'essential_notices' => 'Essential membership notices (with Communications: mark campaigns as essential and send them)',
        // Addendum B2: view the site as a member or group account (support).
        'impersonate' => 'Log in as a member (view the site as a member or group account for support)',
        // Addendum C3: answer the Team inbox and review reported messages.
        'messages' => 'Messages (answer the Team inbox and review reported messages)',
        // Addendum D2: review payment reports, record payments, items, reports.
        'payments' => 'Payments (review payment reports, record payments, dues items and reports)',
        // Addendum E2: answer booking and enquiry requests, confirm, decline, export.
        'bookings' => 'Bookings and enquiries (answer requests, confirm or decline them, export)',
        // Addendum H1: volunteer applications and the volunteering areas.
        'volunteers' => 'Volunteers (review volunteer applications, keep the list of volunteering areas)',
        // Addendum H2: review project proposals and turn approved ones into draft projects.
        'proposals' => 'Project proposals (review proposals from members and groups, open their files, make draft projects)',
        // Addendum H3: read, acknowledge or return reports, keep the list of report types (any admin may write reports).
        'reports' => 'Reports (read, acknowledge or return reports and open their files, keep the report types)',
        // Addendum H6: handle expense claims (any admin may claim without it).
        'expenses' => 'Expense claims (check, question, approve, pay or decline claims; see their receipts and bank details; export)',
    ];
}

/** E1: the permission keys offered on the Users screen (those of switched-off features are hidden, rows kept). */
function admin_permissions_visible(): array
{
    return array_filter(admin_permissions(), static fn (string $k): bool => permission_available($k), ARRAY_FILTER_USE_KEY);
}

function hash_password(string $password): string
{
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    return password_hash($password, $algo);
}

function password_problem(string $password): ?string
{
    if (mb_strlen($password) < 10) {
        return 'Use at least 10 characters.';
    }
    if (mb_strlen($password) > 200) {
        return 'Use at most 200 characters.';
    }
    return null;
}

/** The logged-in user row (with permissions), or null. Pass false to clear the cache. */
function current_user(bool $refresh = false): ?array
{
    static $cache = [];
    $id = isset($_SESSION['user_id']) && is_int($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
    if ($id === null) {
        return null;
    }
    // session_open() already refuses other sites' sessions; a login is checked here as well.
    if (!session_is_ours()) {
        unset($_SESSION['user_id'], $_SESSION['sv'], $_SESSION['imp']);
        return null;
    }
    if ($refresh || !array_key_exists($id, $cache)) {
        $user = q_one('SELECT id, email, role, scoped, status, session_version, display_name, last_login_at FROM users WHERE id = ?', [$id]);
        if ($user !== null) {
            $user['permissions'] = array_column(q_all('SELECT permission FROM admin_permissions WHERE user_id = ?', [$id]), 'permission');
            // G5: the chapters a (non-super) admin is limited to; [] = not scoped.
            $user['chapters'] = $user['role'] === 'admin' ? admin_chapter_ids($id) : [];
        }
        $cache = [$id => $user];
    }
    $user = $cache[$id];
    // A session whose version is older than the account's was ended by a
    // password reset/change, suspension, verification or email change.
    $version = isset($_SESSION['sv']) && is_int($_SESSION['sv']) ? $_SESSION['sv'] : null;
    // B2: an admin may view a suspended member's account (after confirming);
    // impersonation_guard() keeps that session tied to the admin's own.
    $imp = $_SESSION['imp'] ?? null;
    $viewedByAdmin = is_array($imp) && ($imp['member_id'] ?? null) === $id;
    if ($user === null || ($user['status'] === 'suspended' && !$viewedByAdmin) || $version !== (int) $user['session_version']) {
        unset($_SESSION['user_id'], $_SESSION['sv']);
        return null;
    }
    // I1: an admin who has not given a code yet counts as logged out everywhere.
    if (two_step_applies($user) && two_step_on() && !two_step_passed($id)) {
        return null;
    }
    return $user;
}

/** End every session of an account (the next request of each is logged out). */
function user_end_sessions(int $userId): void
{
    q('UPDATE users SET session_version = session_version + 1 WHERE id = ?', [$userId]);
}

/** After changing their own account, keep the current browser logged in (other sessions stay ended). */
function session_keep_current(int $userId): void
{
    if (($_SESSION['user_id'] ?? null) === $userId && session_is_ours()) {
        $_SESSION['sv'] = (int) q_val('SELECT session_version FROM users WHERE id = ?', [$userId]);
        current_user(true);
    }
}

function is_staff(?array $user): bool
{
    return $user !== null && in_array($user['role'], ['super_admin', 'admin'], true) && $user['status'] === 'active';
}

/** Super admins have every permission; admins only what was granted. */
function user_can(?array $user, string $permission): bool
{
    if ($user === null || $user['status'] !== 'active') {
        return false;
    }
    if ($user['role'] === 'super_admin') {
        return true;
    }
    if ($permission === 'super_admin') {
        return false;
    }
    if ($user['role'] !== 'admin' || !in_array($permission, $user['permissions'] ?? [], true)) {
        return false;
    }
    // G5: a chapter admin keeps only the keys that work inside a chapter.
    return in_array($permission, SCOPED_PERMISSIONS, true) || !user_is_scoped($user);
}

/** Active account of any role except reader: may see members-only content. */
function viewer_is_member(?array $user = null): bool
{
    $user ??= current_user();
    return $user !== null && $user['status'] === 'active' && $user['role'] !== 'reader';
}

/**
 * May this account like and comment? Members, groups and staff as before; E3
 * reader accounts (email-link sign-in, no membership) while reader sign-in is on.
 */
function viewer_can_engage(?array $user = null): bool
{
    $user ??= current_user();
    if ($user === null || $user['status'] !== 'active') {
        return false;
    }
    return $user['role'] !== 'reader' || reader_signin_on();
}

/** Logged-out visitors are sent to /login and come back afterwards. */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        $next = request_path();
        redirect('/login' . ($next !== '/' ? '?next=' . rawurlencode($next) : ''));
    }
    return $user;
}

/** Any /admin page: staff only (403 for members and groups). */
function require_staff(): array
{
    $user = require_login();
    if (!is_staff($user)) {
        throw new HttpException(403);
    }
    // G5: a chapter admin reaches only the admin screens that work inside a chapter.
    scope_route_guard(request_path(), $user);
    return $user;
}

/** An admin page guarded by one permission key (or 'super_admin'). */
function require_permission(string $permission): array
{
    $user = require_staff();
    if (!user_can($user, $permission)) {
        throw new HttpException(403);
    }
    return $user;
}

/**
 * Locked when, in the last 15 minutes, there were 10 failures for this
 * IP + email, 50 from this IP for any emails, or 30 for this email from any IPs.
 */
function login_locked(string $email): bool
{
    $since = gmdate('Y-m-d H:i:s', time() - LOGIN_LOCK_SECONDS);
    $email = strtolower($email);
    $pair = (int) q_val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND email = ? AND attempted_at > ?', [client_ip(), $email, $since]);
    if ($pair >= LOGIN_MAX_FAILURES) {
        return true;
    }
    if ((int) q_val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > ?', [client_ip(), $since]) >= LOGIN_MAX_FAILURES_IP) {
        return true;
    }
    return (int) q_val('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > ?', [$email, $since]) >= LOGIN_MAX_FAILURES_EMAIL;
}

/**
 * Check credentials. Returns the user id, or throws 429 when locked out.
 * Unknown email and wrong password fail the same way (and take the same time).
 */
function attempt_login(string $email, string $password): ?int
{
    $email = strtolower(trim($email));
    if (login_locked($email)) {
        throw new HttpException(429);
    }
    $user = q_one('SELECT id, password_hash, status FROM users WHERE email = ?', [$email]);
    static $dummy = null;
    // Same algorithm and cost as real hashes, so unknown emails take as long as wrong passwords.
    $hash = $user['password_hash'] ?? ($dummy ??= hash_password(bin2hex(random_bytes(8))));
    $ok = password_verify($password, $hash) && $user !== null && $user['status'] !== 'suspended';
    if (!$ok) {
        q('INSERT INTO login_attempts (ip, email, attempted_at) VALUES (?, ?, UTC_TIMESTAMP())', [client_ip(), mb_substr($email, 0, 190)]);
        return null;
    }
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    if (password_needs_rehash($hash, $algo)) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [hash_password($password), $user['id']]);
    }
    q('DELETE FROM login_attempts WHERE ip = ? AND email = ?', [client_ip(), $email]);
    return (int) $user['id'];
}

function login_user(int $userId): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    if (!session_is_ours()) {
        $_SESSION = []; // nothing from elsewhere goes along into the login
        session_mark();
    }
    if (($_SESSION['user_id'] ?? null) !== $userId) {
        unset($_SESSION['ts_ok'], $_SESSION['ts_setup'], $_SESSION['ts_replace']);
    }
    $_SESSION['user_id'] = $userId;
    $_SESSION['sv'] = (int) q_val('SELECT session_version FROM users WHERE id = ?', [$userId]);
    unset($_SESSION['csrf']);
    q('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?', [$userId]);
    current_user(true);
}

function logout_user(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
        setcookie(session_name(), '', ['expires' => 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    }
}

/** Where a user lands after login, by role. */
function home_for(array $user): string
{
    return is_staff($user) ? '/admin' : (($user['role'] ?? '') === 'reader' ? '/comments/account' : '/account');
}

/** @param list<string> $permissions */
function create_user(string $email, string $password, string $role, string $displayName, string $status = 'active', array $permissions = []): int
{
    if (!in_array($role, ROLES, true)) {
        throw new InvalidArgumentException('Unknown role');
    }
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Invalid email address');
    }
    if (($p = password_problem($password)) !== null) {
        throw new InvalidArgumentException($p);
    }
    return db_tx(static function () use ($email, $password, $role, $displayName, $status, $permissions): int {
        $id = db_insert('users', [
            'email' => $email,
            'password_hash' => hash_password($password),
            'role' => $role,
            'status' => $status,
            'display_name' => $displayName,
        ]);
        set_user_permissions($id, $permissions);
        return $id;
    });
}

/** @param list<string> $permissions */
function set_user_permissions(int $userId, array $permissions): void
{
    q('DELETE FROM admin_permissions WHERE user_id = ?', [$userId]);
    foreach (array_unique($permissions) as $p) {
        if (!array_key_exists($p, admin_permissions())) {
            throw new InvalidArgumentException('Unknown permission ' . $p);
        }
        q('INSERT INTO admin_permissions (user_id, permission) VALUES (?, ?)', [$userId, $p]);
    }
}

/** Create a reset token (returns the raw token for the email link). */
function create_password_reset(int $userId, int $hours = 1): string
{
    $token = bin2hex(random_bytes(32));
    q('DELETE FROM password_resets WHERE user_id = ? OR expires_at < UTC_TIMESTAMP()', [$userId]);
    q(
        'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL ' . max(1, min(168, $hours)) . ' HOUR)',
        [$userId, hash('sha256', $token)]
    );
    return $token;
}

/** User id for a valid, unused, unexpired token. */
function find_password_reset(string $token): ?int
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $id = q_val(
        'SELECT user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()',
        [hash('sha256', $token)]
    );
    return $id === null ? null : (int) $id;
}

function complete_password_reset(string $token, string $password): bool
{
    $userId = find_password_reset($token);
    if ($userId === null || password_problem($password) !== null) {
        return false;
    }
    $hash = hash_password($password);
    return db_tx(static function () use ($userId, $hash, $token): bool {
        // L3: the link is spent by one conditional update first; a second request at the same moment changes nothing.
        $spent = q('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE token_hash = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()', [hash('sha256', $token)])->rowCount();
        if ($spent !== 1) {
            return false;
        }
        q('UPDATE users SET password_hash = ? WHERE id = ?', [$hash, $userId]);
        user_end_sessions($userId);
        q('DELETE FROM login_attempts WHERE email = (SELECT email FROM users WHERE id = ?)', [$userId]);
        return true;
    });
}

/**
 * Write an audit entry for the current user. While an admin views the site
 * as a member (B2), the admin is recorded as the actor and the member in
 * on_behalf_of, so every change made "as" the member is traceable.
 */
function audit(string $action, string $itemType = '', ?int $itemId = null, string $summary = ''): void
{
    $imp = impersonation();
    if ($imp !== null) {
        audit_as($imp['admin_id'], $imp['member_id'], $action, $itemType, $itemId, $summary, scope_audit_label(['id' => $imp['admin_id'], 'role' => (string) q_val('SELECT role FROM users WHERE id = ?', [$imp['admin_id']])]));
        return;
    }
    $user = current_user();
    audit_as($user['id'] ?? null, null, $action, $itemType, $itemId, $summary, scope_audit_label($user));
}

/** Audit entry with an explicit actor (and optionally the account acted for). */
function audit_as(?int $userId, ?int $onBehalfOf, string $action, string $itemType = '', ?int $itemId = null, string $summary = '', ?string $chapter = null): void
{
    // G5: entries of a chapter admin record the chapter (see scope_audit_label()).
    q(
        'INSERT INTO audit_log (user_id, on_behalf_of, action, item_type, item_id, summary, chapter, ip) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$userId, $onBehalfOf, $action, $itemType, $itemId, mb_substr($summary, 0, 250), $chapter !== null ? mb_substr($chapter, 0, 255) : null, client_ip()]
    );
}

/**
 * Re-check the password of a logged-in user (password change, email change,
 * deletion request). Wrong guesses are limited to 10 an hour per account,
 * so a stolen session cannot be used to brute-force the password.
 */
function confirm_current_password(int $userId, string $password): bool
{
    $bucket = 'pwconfirm:' . $userId;
    if (rate_limited($bucket, 10, 3600)) {
        return false;
    }
    $hash = (string) q_val('SELECT password_hash FROM users WHERE id = ?', [$userId]);
    if ($hash !== '' && password_verify($password, $hash)) {
        return true;
    }
    rate_hit($bucket);
    return false;
}
