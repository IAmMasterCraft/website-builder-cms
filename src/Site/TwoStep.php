<?php
declare(strict_types=1);

namespace Site;

/**
 * The second step of an admin's login (I1). These screens serve a browser that
 * gave the right password but no code yet (two_step_pending()); everywhere else
 * it is logged out.
 */
final class TwoStep
{
    public static function codeForm(array $p): void
    {
        $u = self::pending();
        if (!two_step_enrolled((int) $u['id'])) {
            redirect(self::to('/login/two-step'));
        }
        $old = take_old_input();
        header('Cache-Control: no-store');
        render('site/two_step_code', ['title' => 'Enter your code', 'next' => self::next(true), 'errors' => $old['errors'], 'noindex' => true]);
    }

    public static function code(array $p): void
    {
        csrf_check();
        $u = self::pending();
        $id = (int) $u['id'];
        if (!two_step_check($id, input('code'))) {
            audit_as($id, null, 'two_step_failed', 'user', $id, 'wrong code at login');
            remember_input([], ['code' => two_step_locked($id) ? 'Too many wrong codes. Please wait ' . two_step_wait($id) . '.' : 'That code is not right, or was already used. Try the next one your app shows.']);
            redirect(self::to('/login/code', false));
        }
        $next = self::next(false);
        two_step_pass($id);
        $left = two_step_recovery_left($id);
        if ($left < 3) {
            flash($left === 0 ? 'You have no recovery codes left. Make new ones in My profile.' : 'You have ' . pluralise($left, 'recovery code') . ' left. Make new ones in My profile.', 'info');
        }
        redirect($next !== '' ? $next : '/admin');
    }

    /** First set-up, straight after the password. */
    public static function setupForm(array $p): void
    {
        $u = self::pending();
        if (two_step_enrolled((int) $u['id'])) {
            redirect(self::to('/login/code'));
        }
        $old = take_old_input();
        $secret = two_step_setup_secret((int) $u['id']);
        header('Cache-Control: no-store');
        render('site/two_step_setup', ['title' => 'Set up two-step login', 'next' => self::next(true), 'errors' => $old['errors'], 'noindex' => true,
            'uri' => two_step_uri($secret, (string) $u['email']), 'key' => trim(chunk_split(base32_encode_bytes($secret), 4, ' '))]);
    }

    public static function setup(array $p): void
    {
        csrf_check();
        $u = self::pending();
        $id = (int) $u['id'];
        // Someone with an authenticator can only replace it after showing a code (My profile).
        if (two_step_enrolled($id)) {
            redirect(self::to('/login/code', false));
        }
        $codes = two_step_setup_finish($u, input('code'));
        if ($codes === null) {
            remember_input([], ['code' => two_step_locked($id) ? 'Too many wrong codes. Please wait ' . two_step_wait($id) . '.' : 'That code is not right. Check that your phone’s clock is set automatically, then try the next code.']);
            redirect(self::to('/login/two-step', false));
        }
        $next = self::next(false);
        header('Cache-Control: no-store');
        render('site/two_step_codes', ['title' => 'Your recovery codes', 'codes' => $codes, 'next' => $next !== '' ? $next : '/admin', 'noindex' => true]);
    }

    private static function pending(): array
    {
        return two_step_pending() ?? redirect(current_user() !== null ? home_for(current_user()) : '/login');
    }

    private static function next(bool $fromGet): string
    {
        $n = safe_redirect_target($fromGet ? query_param('next') : input('next'), '');
        return str_starts_with($n, '/login') ? '' : $n;
    }

    private static function to(string $path, bool $fromGet = true): string
    {
        $n = self::next($fromGet);
        return $path . ($n !== '' ? '?next=' . rawurlencode($n) : '');
    }
}
