<?php
declare(strict_types=1);

namespace Site;

/**
 * E3 (DE2): newsletter sign-up for people without an account. Email only,
 * double opt-in: the form sends a confirmation link and nothing is sent to
 * the address until it is opened. The preference centre is reached through a
 * signed link (in every confirmation and "manage" email) and lets the
 * subscriber change topics, unsubscribe, download or delete their data.
 */
final class Newsletter
{
    public static function form(array $p): void
    {
        $sent = (bool) ($_SESSION['newsletter_sent'] ?? false);
        $errors = $_SESSION['newsletter_errors'] ?? [];
        $old = $_SESSION['newsletter_old'] ?? [];
        unset($_SESSION['newsletter_sent'], $_SESSION['newsletter_errors'], $_SESSION['newsletter_old']);
        render('site/newsletter', [
            'title' => 'Newsletter', 'meta_description' => 'Get new posts and news from ' . setting('site.name') . ' by email.',
            'sent' => $sent, 'errors' => is_array($errors) ? $errors : [], 'old' => is_array($old) ? $old : [], 'topics' => newsletter_topics(),
            'canonical' => '/newsletter',
        ]);
    }

    public static function subscribe(array $p): void
    {
        csrf_check();
        $back = static function (array $errors, array $old): never {
            $_SESSION['newsletter_errors'] = $errors;
            $_SESSION['newsletter_old'] = $old;
            redirect('/newsletter#nl-email');
        };
        [$v, $errors] = newsletter_validate($_POST);
        $old = ['email' => $v['email'], 'first_name' => $v['first_name'], 'topics' => $v['topics']];
        $problem = form_guard_problem('newsletter', $_POST);
        if ($problem !== null) {
            error_log('Newsletter form rejected: ' . $problem . ' from ' . client_ip());
            $back(['form' => $problem === 'too-fast' ? 'That was quick! Please check your details and press Subscribe again.' : 'Your sign-up could not be sent. Please reload the page and try again.'], $old);
        }
        if ($errors) {
            $back($errors, $old);
        }
        if (form_rate_limited('newsletter', 6, 3600)) {
            $back(['form' => 'Several sign-ups came from here in a short time. Please try again later.'], $old);
        }
        $source = mb_substr(preg_replace('/[^\x20-\x7e]/', '', input('source')) ?? '', 0, 120);
        newsletter_subscribe($v, $source !== '' ? $source : 'newsletter page');
        // The same answer whether the address was new, pending or already subscribed.
        $_SESSION['newsletter_sent'] = true;
        redirect('/newsletter');
    }

    public static function confirmForm(array $p): void
    {
        $sub = newsletter_confirm_find((string) $p['token']);
        response_header('Cache-Control: no-store');
        render('site/newsletter_confirm', ['title' => 'Confirm your subscription', 'sub' => $sub, 'token' => $p['token'], 'noindex' => true], 'site', $sub === null ? 404 : 200);
    }

    public static function confirm(array $p): void
    {
        csrf_check();
        $sub = newsletter_confirm((string) $p['token']);
        if ($sub === null) {
            abort(404);
        }
        flash('You are subscribed. Thank you! You can change your topics here at any time.');
        redirect('/newsletter/preferences/' . newsletter_prefs_token((string) $sub['email']));
    }

    /** @return array{0:string, 1:?array} the address and its subscriber row */
    private static function prefsSubject(array $p): array
    {
        $email = newsletter_prefs_verify((string) $p['token']);
        if ($email === null) {
            abort(404);
        }
        return [$email, subscriber_find_by_email($email)];
    }

    public static function preferences(array $p): void
    {
        [$email, $sub] = self::prefsSubject($p);
        response_header('Cache-Control: no-store');
        render('site/newsletter_preferences', [
            'title' => 'Newsletter preferences', 'email' => $email, 'sub' => $sub, 'token' => $p['token'], 'noindex' => true,
            'topics' => newsletter_topics(), 'chosen' => $sub !== null ? subscriber_topic_ids((int) $sub['id']) : [],
        ]);
    }

    public static function savePreferences(array $p): void
    {
        csrf_check();
        [$email, $sub] = self::prefsSubject($p);
        $back = '/newsletter/preferences/' . $p['token'];
        if ($sub === null) {
            redirect($back);
        }
        $topics = newsletter_topic_ids($_POST['topics'] ?? []);
        if ($topics === [] && newsletter_topics() !== []) {
            flash('Choose at least one topic, or unsubscribe below.', 'error');
            redirect($back);
        }
        $first = mb_substr(trim(preg_replace('/\s+/u', ' ', input('first_name')) ?? ''), 0, 80);
        db_update('subscribers', (int) $sub['id'], ['first_name' => $first]);
        subscriber_set_topics((int) $sub['id'], $topics);
        flash('Preferences saved.');
        redirect($back);
    }

    public static function unsubscribe(array $p): void
    {
        csrf_check();
        [$email, $sub] = self::prefsSubject($p);
        subscriber_unsubscribe($email);
        error_log('Newsletter unsubscribed ' . hash('sha256', $email));
        flash('You are unsubscribed. You will not get the newsletter again unless you sign up and confirm.');
        redirect('/newsletter/preferences/' . $p['token']);
    }

    public static function export(array $p): void
    {
        csrf_check();
        [$email, $sub] = self::prefsSubject($p);
        if ($sub === null) {
            abort(404);
        }
        response_header('Content-Type: application/json; charset=utf-8');
        response_header('Content-Disposition: attachment; filename="my-newsletter-data.json"');
        response_header('Cache-Control: no-store');
        echo json_encode(subscriber_export($sub), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function delete(array $p): void
    {
        csrf_check();
        [$email, $sub] = self::prefsSubject($p);
        if ($sub !== null) {
            subscriber_delete((int) $sub['id']);
            error_log('Newsletter subscriber erased ' . hash('sha256', $email));
        }
        flash('Your newsletter data has been deleted.');
        redirect('/newsletter');
    }
}
