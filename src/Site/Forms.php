<?php
declare(strict_types=1);

namespace Site;

use Core\UploadException;

/** J1: a form at its own address, and where every form (also those in page sections) posts to. */
final class Forms
{
    private static function find(string $slug): array
    {
        $form = feature_on('forms') ? form_find_slug($slug) : null;
        if ($form === null) {
            abort(404);
        }
        return $form;
    }

    public static function show(array $p): void
    {
        $form = self::find((string) $p['slug']);
        render('site/form_show', ['title' => (string) $form['title'], 'meta_description' => excerpt((string) $form['intro'], 300), 'form' => $form, 'canonical' => form_url($form), 'noindex' => true]);
    }

    public static function send(array $p): void
    {
        csrf_check();
        $form = self::find((string) $p['slug']);
        $id = (int) $form['id'];
        $viewer = current_user();
        $return = safe_redirect_target(input('return'), form_url($form)) . '#form-' . $id;
        $back = static function (array $errors, array $old = []) use ($id, $return): never {
            $_SESSION['form_state'] = ['id' => $id, 'errors' => $errors, 'old' => $old];
            redirect($return);
        };
        if (form_closed_to($form, $viewer) !== null) {
            redirect($return); // the form itself says why
        }
        // Every try counts, also a wrong one: each can leave long texts in the session.
        if (rate_take('form-tries:' . client_ip(), FORM_TRIES_PER_HOUR, 3600) === null) {
            $back(['form' => 'Too many tries from your connection. Please try again in an hour.']);
        }
        $checked = form_check_answers(form_questions($form), $_POST, $_FILES);
        $again = $checked['uploads'] !== [] ? ' Files have to be chosen again.' : '';
        $problem = form_guard_problem('form-' . $id, $_POST);
        if ($problem !== null) {
            error_log('Form ' . $id . ' rejected: ' . $problem . ' from ' . client_ip());
            $back(['form' => $problem === 'too-fast' ? 'That was quick! Please check your answers and send them again.' . $again : 'Your answers could not be sent. Please check them and try again.' . $again], $checked['old']);
        }
        if ($checked['errors']) {
            $back($checked['errors'] + ['form' => 'Please check the highlighted answers.' . $again], $checked['old']);
        }
        $files = form_files_take(count($checked['uploads']), client_ip());
        if ($files === null) {
            $back(['form' => 'We cannot take files right now. Please try again tomorrow, or contact us.'], $checked['old']);
        }
        $hits = rate_take('form:builder-' . $id . ':' . client_ip(), FORM_ANSWERS_PER_HOUR, 3600);
        if ($hits === null) {
            rate_release($files);
            $back(['form' => 'This form has been sent many times from your connection. Please try again in an hour.' . $again], $checked['old']);
        }
        try {
            $entry = form_entry_store($form, $checked, $viewer !== null ? (int) $viewer['id'] : null);
        } catch (UploadException $e) {
            rate_release([...$files, ...$hits]);
            $back(['form' => $e->getMessage() . $again], $checked['old']);
        }
        form_notify($form, $entry);
        $_SESSION['form_state'] = ['id' => $id, 'sent' => time()];
        redirect($return);
    }
}
