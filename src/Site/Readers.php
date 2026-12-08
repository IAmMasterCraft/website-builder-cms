<?php
declare(strict_types=1);

namespace Site;

/**
 * E3: comment sign-in for readers on sites without memberships. A reader
 * gives a name and an email and gets a one-time link; opening it signs
 * them in with a "reader" account (comments and likes only). The link page
 * asks for a button press so mail scanners cannot spend it.
 */
final class Readers
{
    private static function guard(): void
    {
        if (!reader_signin_on()) {
            abort(404);
        }
    }

    private static function returnTo(string $raw): string
    {
        $to = safe_redirect_target($raw, '/');
        return str_starts_with($to, '/comments/sign-in') ? '/' : $to;
    }

    public static function form(array $p): void
    {
        self::guard();
        $return = self::returnTo(query_param('return'));
        $user = current_user();
        if ($user !== null && viewer_can_engage($user)) {
            redirect($return);
        }
        $sent = (bool) ($_SESSION['reader_sent'] ?? false);
        $errors = $_SESSION['reader_errors'] ?? [];
        $old = $_SESSION['reader_old'] ?? [];
        unset($_SESSION['reader_sent'], $_SESSION['reader_errors'], $_SESSION['reader_old']);
        render('site/reader_sign_in', ['title' => 'Sign in to comment', 'return' => $return, 'sent' => $sent, 'errors' => is_array($errors) ? $errors : [], 'old' => is_array($old) ? $old : [], 'noindex' => true]);
    }

    public static function request(array $p): void
    {
        csrf_check();
        self::guard();
        $return = self::returnTo(input('return'));
        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', input('name')) ?? ''), 0, 200);
        $email = strtolower(input('email'));
        $back = static function (array $errors) use ($name, $email, $return): never {
            $_SESSION['reader_errors'] = $errors;
            $_SESSION['reader_old'] = ['name' => $name, 'email' => $email];
            redirect('/comments/sign-in?return=' . rawurlencode($return));
        };
        $problem = form_guard_problem('reader', $_POST);
        if ($problem !== null) {
            error_log('Reader sign-in rejected: ' . $problem . ' from ' . client_ip());
            $back(['form' => $problem === 'too-fast' ? 'That was quick! Please check your details and send again.' : 'That did not work. Please reload the page and try again.']);
        }
        $errors = [];
        if ($name === '' || mb_strlen($name) > 80) {
            $errors['name'] = 'Enter the name to show with your comments (up to 80 characters).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($errors) {
            $back($errors);
        }
        if (form_rate_limited('reader', 6, 3600)) {
            $back(['form' => 'Several requests came from here in a short time. Please try again later.']);
        }
        reader_request_link($name, $email, $return);
        $_SESSION['reader_sent'] = true;
        redirect('/comments/sign-in?return=' . rawurlencode($return));
    }

    public static function linkForm(array $p): void
    {
        self::guard();
        $user = reader_token_user((string) $p['token']);
        response_header('Cache-Control: no-store');
        render('site/reader_link', ['title' => 'Sign in to comment', 'reader' => $user, 'token' => $p['token'], 'return' => self::returnTo(query_param('return')), 'noindex' => true], 'site', $user === null ? 404 : 200);
    }

    public static function link(array $p): void
    {
        csrf_check();
        self::guard();
        $id = reader_consume((string) $p['token']);
        if ($id === null) {
            flash('That sign-in link has expired or was already used. Ask for a new one below.', 'error');
            redirect('/comments/sign-in');
        }
        if (is_impersonating()) {
            impersonation_end('reader sign-in', false);
            if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
                session_start();
            }
        }
        login_user($id);
        flash('You are signed in and can comment.');
        $return = self::returnTo(input('return'));
        redirect($return . ($return !== '/' && !str_contains($return, '#') ? '#comments' : ''));
    }

    public static function account(array $p): void
    {
        $user = require_login();
        if ($user['role'] !== 'reader') {
            redirect(home_for($user));
        }
        $count = (int) q_val('SELECT COUNT(*) FROM comments WHERE user_id = ? AND deleted_at IS NULL', [$user['id']]);
        render('site/reader_account', ['title' => 'Your reader account', 'user' => $user, 'comments' => $count, 'noindex' => true]);
    }

    public static function rename(array $p): void
    {
        csrf_check();
        $user = require_login();
        if ($user['role'] !== 'reader') {
            abort(403);
        }
        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', input('name')) ?? ''), 0, 80);
        if ($name === '') {
            flash('Enter a name to show with your comments.', 'error');
        } else {
            q('UPDATE users SET display_name = ? WHERE id = ?', [$name, $user['id']]);
            flash('Name saved.');
        }
        redirect('/comments/account');
    }

    public static function delete(array $p): void
    {
        csrf_check();
        $user = require_login();
        if ($user['role'] !== 'reader') {
            abort(403);
        }
        reader_delete_account((int) $user['id']);
        logout_user();
        if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            session_start();
        }
        flash('Your reader account and comments have been deleted.');
        redirect('/');
    }
}
