<?php
declare(strict_types=1);

namespace Admin;

/**
 * Two-step login (I1). Super admins switch it on or off for every admin, which
 * the Overview links to; each admin manages their own authenticator here.
 * It can only be switched on by someone whose own app has just shown a right
 * code, so switching it on never locks out the person who did it.
 */
final class TwoStep
{
    private const REPLACE_SECONDS = 900;

    public static function index(array $p): void
    {
        $me = require_staff();
        update_finished_or_abort('050_site_protection.sql');
        $old = take_old_input();
        $id = (int) $me['id'];
        $on = two_step_on();
        $enrolled = two_step_enrolled($id);
        $super = user_can($me, 'super_admin');
        if (!$on) {
            require_permission('super_admin');
        }
        $replacing = $on && $enrolled && self::replacing($id);
        $secret = $replacing || (!$on && !$enrolled) ? two_step_setup_secret($id) : null;
        header('Cache-Control: no-store');
        render('admin/two_step', [
            'title' => 'Two-step login', 'errors' => $old['errors'], 'on' => $on, 'super' => $super, 'enrolled' => $enrolled, 'replacing' => $replacing,
            'forced_off' => config('two_step', null) === false, 'left' => $enrolled ? two_step_recovery_left($id) : 0,
            'uri' => $secret !== null ? two_step_uri($secret, (string) $me['email']) : '', 'key' => $secret !== null ? trim(chunk_split(base32_encode_bytes($secret), 4, ' ')) : '',
            'missing' => $super && $on ? q_all("SELECT id, display_name FROM users u WHERE role IN ('super_admin','admin') AND status = 'active' AND NOT EXISTS (SELECT 1 FROM two_step t WHERE t.user_id = u.id) ORDER BY display_name") : [],
        ], 'admin');
    }

    /** POST /admin/two-step/switch */
    public static function switch(array $p): void
    {
        csrf_check();
        $me = require_permission('super_admin');
        $id = (int) $me['id'];
        if (config('two_step', null) === false) {
            flash('Two-step login is switched off in config.php. Remove that line first.', 'error');
            redirect('/admin/two-step');
        }
        if (input('on') !== '1') {
            self::confirm($me, 'switch_');
            setting_set('security.two_step', false);
            audit('two_step_off', 'settings', null, 'two-step login switched off for all admins');
            flash('Two-step login is off. Admins log in with their password only.');
            redirect('/admin/two-step');
        }
        if (two_step_on()) {
            redirect('/admin/two-step');
        }
        if (!confirm_current_password($id, self::password('switch_password'))) {
            self::back(['switch_password' => 'That is not your current password (after 10 wrong tries, wait an hour).']);
        }
        $codes = null;
        if (two_step_enrolled($id)) {
            if (!two_step_check($id, input('switch_code'))) {
                self::back(['switch_code' => 'That code is not right, or was already used.']);
            }
            two_step_pass($id);
        } elseif (($codes = two_step_setup_finish($me, input('switch_code'))) === null) {
            self::back(['switch_code' => 'That code is not right. Check that your phone’s clock is set automatically, then try the next code.']);
        }
        setting_set('security.two_step', true);
        current_user(true);
        audit('two_step_on', 'settings', null, 'two-step login switched on for all admins');
        if ($codes !== null) {
            self::showCodes($codes, 'Two-step login is on for every admin. The others set theirs up when they next open the site.');
            return;
        }
        flash('Two-step login is on for every admin.');
        redirect('/admin/two-step');
    }

    /** POST /admin/two-step/replace: a new phone. Needs a code from the old one (or a recovery code). */
    public static function replace(array $p): void
    {
        csrf_check();
        $me = self::enrolled();
        self::confirm($me, 'replace_');
        $_SESSION['ts_replace'] = ['user' => (int) $me['id'], 'at' => time()];
        unset($_SESSION['ts_setup']);
        redirect('/admin/two-step#yours');
    }

    /** POST /admin/two-step/setup: the first code of the new phone. */
    public static function setup(array $p): void
    {
        csrf_check();
        $me = self::enrolled();
        if (!self::replacing((int) $me['id'])) {
            redirect('/admin/two-step');
        }
        $codes = two_step_setup_finish($me, input('new_code'));
        if ($codes === null) {
            self::back(['new_code' => 'That code is not right. Try the next one the new app shows.'], '#yours');
        }
        unset($_SESSION['ts_replace']);
        self::showCodes($codes, 'Your new authenticator is saved. The old one no longer works.');
    }

    /** POST /admin/two-step/recovery: ten new recovery codes. */
    public static function recovery(array $p): void
    {
        csrf_check();
        $me = self::enrolled();
        self::confirm($me, 'recovery_');
        $codes = two_step_recovery_new((int) $me['id']);
        audit('two_step_codes', 'user', (int) $me['id'], 'new recovery codes made');
        two_step_notify($me, 'New recovery codes were made for your account. The old ones no longer work.');
        self::showCodes($codes, 'These replace your old recovery codes.');
    }

    private static function enrolled(): array
    {
        $me = two_step_on() ? require_staff() : require_permission('super_admin');
        return two_step_on() && two_step_enrolled((int) $me['id']) ? $me : redirect('/admin/two-step');
    }

    private static function replacing(int $id): bool
    {
        $r = $_SESSION['ts_replace'] ?? null;
        return is_array($r) && ($r['user'] ?? null) === $id && (int) ($r['at'] ?? 0) > time() - self::REPLACE_SECONDS;
    }

    private static function confirm(array $me, string $prefix): void
    {
        $problem = confirm_identity($me, self::password($prefix . 'password'), input($prefix . 'code'));
        if ($problem !== null) {
            self::back([$prefix . (str_contains($problem, 'password') ? 'password' : 'code') => $problem], $prefix === 'switch_' ? '' : '#yours');
        }
    }

    private static function password(string $key): string
    {
        return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    }

    /** @param array<string,string> $errors */
    private static function back(array $errors, string $anchor = ''): never
    {
        remember_input([], $errors);
        redirect('/admin/two-step' . $anchor);
    }

    /** @param list<string> $codes */
    private static function showCodes(array $codes, string $message): void
    {
        header('Cache-Control: no-store');
        render('admin/two_step_codes', ['title' => 'Your recovery codes', 'codes' => $codes, 'message' => $message], 'admin');
    }
}
