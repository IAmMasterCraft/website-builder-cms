<?php
declare(strict_types=1);

namespace Site;

/**
 * The contact-form section posts here (§5, F14): the message is stored for
 * the admin inbox and emailed to the organisation; the sender gets a short
 * confirmation (without their message) only when they ask for one. Honeypot, time check and a per-IP rate limit guard it.
 */
final class Contact
{
    public static function send(array $p): void
    {
        csrf_check();
        $return = safe_redirect_target(input('return'), '/');
        // A form set to "concerns" (safeguarding, whistleblowing) may be anonymous and goes to the safeguarding address.
        $concern = input('purpose') === 'concern';
        $values = ['name' => input('name'), 'email' => strtolower(input('email')), 'phone' => input('phone'), 'subject' => input('subject'), 'message' => input('message'), 'send_copy' => input('send_copy') === '1' ? '1' : '',
            'organisation' => input('organisation'), 'role' => input('role'), 'about' => mb_substr(input('about'), 0, 190)];
        // The form's own setup (extra fields and dropdowns) is read from the live page, never from the post.
        $form = $concern ? null : \Sections\Contact::liveSettings(input_int('page_id'), input('section'));
        $questions = $form !== null ? \Sections\Contact::questions($form) : [];
        foreach (array_keys($questions) as $qi) {
            $values['q' . $qi] = input('q' . $qi);
        }
        $back = static function (array $errors) use ($values, $return): never {
            $_SESSION['contact_errors'] = $errors;
            $_SESSION['contact_old'] = $values;
            redirect($return . '#cf-name');
        };
        // K5: the owner may word these texts; empty settings keep Gather's own.
        $say = static fn (string $setting, string $own): string => trim((string) ($form[$setting] ?? '')) !== '' ? trim((string) $form[$setting]) : $own;
        $problem = form_guard_problem('contact', $_POST);
        if ($problem !== null) {
            error_log('Contact form rejected: ' . $problem . ' from ' . client_ip());
            $back(['form' => $problem === 'too-fast' ? 'That was quick! Please check your message and send it again.' : $say('failed_text', 'Your message could not be sent. Please reload the page and try again.')]);
        }
        $errors = [];
        if (($values['name'] === '' && !$concern) || mb_strlen($values['name']) > 120) {
            $errors['name'] = $values['name'] === '' ? $say('required_text', 'Enter your name.') : 'Keep your name under 120 characters.';
        }
        if (($values['email'] !== '' || !$concern) && (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($values['email']) > 190)) {
            $errors['email'] = $concern ? 'Check the email address, or leave it empty.' : ($values['email'] === '' ? $say('required_text', 'Enter a valid email address so we can reply.') : $say('email_error_text', 'Enter a valid email address so we can reply.'));
        }
        if (mb_strlen($values['phone']) > 40) {
            $errors['phone'] = 'Keep the phone number under 40 characters.';
        }
        if (mb_strlen($values['subject']) > 200) {
            $errors['subject'] = 'Keep the subject under 200 characters.';
        }
        if ($values['message'] === '' || mb_strlen($values['message']) > 5000) {
            $errors['message'] = $values['message'] === '' ? $say('required_text', 'Write your message (up to 5,000 characters).') : 'Write your message (up to 5,000 characters).';
        }
        foreach (['organisation', 'role'] as $k) {
            if (mb_strlen($values[$k]) > 190) {
                $errors[$k] = 'Keep this under 190 characters.';
            }
        }
        $answers = [];
        foreach ($questions as $qi => $q) {
            $v = $values['q' . $qi];
            if ($v !== '' && !in_array($v, array_column($q['options'], 'label'), true)) {
                $errors['q' . $qi] = 'Choose one of the answers in the list.';
            } elseif ($v === '' && $q['required']) {
                $errors['q' . $qi] = $say('required_text', 'Choose an answer.');
            } elseif ($v !== '') {
                $answers[$q['label']] = $v;
            }
        }
        if ($errors) {
            $back($errors);
        }
        // G2: a chapter page's form goes to that chapter's own address, looked up here (never taken from the form).
        $chapter = null;
        if (input('chapter') !== '' && !$concern) {
            $chapter = feature_on('branches') ? chapter_find(input_int('chapter')) : null;
            if ($chapter === null || !chapter_is_published($chapter) || (string) $chapter['email'] === '') {
                $back(['form' => $say('failed_text', 'This message could not be sent. Please reload the page and try again.')]);
            }
        }
        if (form_rate_limited('contact', 5, 3600)) {
            $back(['form' => 'You have sent several messages in a short time. Please try again later or email us directly.']);
        }
        $pageId = input_int('page_id');
        // K2: the business or product it is about, looked up here. An unknown or unpublished one is left out without a word.
        $listing = $concern ? null : listing_public($values['about']);
        $subject = $values['subject'] !== '' ? $values['subject'] : 'Message from the website';
        $body = $values['message'];
        $lines = $listing !== null ? ['About: ' . $listing['name']] : [];
        if ($form !== null) {
            $prefix = trim((string) ($form['subject_prefix'] ?? ''));
            if ($prefix !== '') {
                $first = $answers !== [] ? reset($answers) : '';
                $subject = mb_substr($prefix . ($first !== '' ? ': ' . $first : '') . ($values['subject'] !== '' ? ' (' . $values['subject'] . ')' : ''), 0, 200);
            }
            if (!empty($form['show_organisation']) && $values['organisation'] !== '') {
                $lines[] = (trim((string) $form['organisation_label']) ?: 'Organisation') . ': ' . $values['organisation'];
            }
            if (!empty($form['show_role']) && $values['role'] !== '') {
                $lines[] = (trim((string) $form['role_label']) ?: 'Role') . ': ' . $values['role'];
            }
            foreach ($answers as $label => $v) {
                $lines[] = $label . ': ' . $v;
            }
        }
        // Extra answers go above the message, so the inbox and the email both show them.
        if ($lines !== []) {
            $body = implode("\n", $lines) . "\n\n" . $body;
        }
        if ($concern) {
            $subject = mb_substr('Confidential concern' . ($values['subject'] !== '' ? ': ' . $values['subject'] : ''), 0, 200);
        } elseif ($chapter !== null) {
            $subject = mb_substr('[' . $chapter['name'] . '] ' . $subject, 0, 200);
        }
        $pageTitle = $pageId > 0 ? q_val('SELECT title FROM pages WHERE id = ?', [$pageId]) : null;
        $row = [
            'kind' => $concern ? 'concern' : 'message',
            'name' => $values['name'], 'email' => $values['email'], 'phone' => $values['phone'],
            'subject' => $subject,
            'body' => $body, 'page_id' => $pageTitle !== null ? $pageId : null, 'page_title' => mb_substr((string) $pageTitle, 0, 200), 'ip' => client_ip(),
            'chapter_id' => $chapter !== null ? (int) $chapter['id'] : null,
        ];
        if (!$concern) {
            $row += [
                'organisation' => $form !== null && !empty($form['show_organisation']) ? $values['organisation'] : '',
                'topic' => isset($questions[0]) ? $values['q0'] : '',
                'listing_id' => $listing !== null ? (int) $listing['id'] : null, 'listing_name' => $listing !== null ? (string) $listing['name'] : '',
            ];
        }
        try {
            [$messageId, $isNew] = enquiry_store($row);
        } catch (\PDOException $e) {
            error_log('Contact form not stored: ' . $e->getMessage());
            $back(['form' => $say('failed_text', 'Your message could not be sent. Please try again in a few minutes.')]);
        }
        if (!$isNew) { // K1: sent twice; the sender sees the usual thank-you
            $_SESSION['contact_sent'] = time();
            redirect($return . '#cf-name');
        }
        if ($concern) {
            // The email only says a concern arrived: what it says stays in the admin, where only super admins can read it.
            $to = (string) setting('safeguarding.email', '') ?: (string) setting('contact.email', '');
            if ($to !== '') {
                send_template_mail($to, (string) setting('site.name'), 'concern_received', ['inbox_url' => base_url('/admin/inbox/' . $messageId)]);
            }
            $_SESSION['contact_sent'] = time();
            redirect($return . '#cf-name');
        }
        $to = $chapter !== null ? (string) $chapter['email'] : (string) setting('contact.email', '');
        if ($to !== '') {
            send_template_mail($to, $chapter !== null ? (string) $chapter['name'] : (string) setting('site.name'), 'contact_message', ['subject' => $subject, 'phone' => $values['phone'] !== '' ? $values['phone'] : 'not given', 'inbox_url' => base_url('/admin/inbox/' . $messageId), 'message' => $body] + $values);
        }
        enquiry_notify($messageId, $to);
        // The confirmation is opt-in, never repeats the message and is limited per address.
        if (input('send_copy') === '1' && ($form === null || !empty($form['show_copy'])) && unsolicited_mail_allowed('contact_copy', $values['email'])) {
            send_template_mail($values['email'], $values['name'], 'contact_copy', ['subject' => $values['subject'] !== '' ? $values['subject'] : 'Message from the website']);
        }
        $_SESSION['contact_sent'] = time();
        redirect($return . '#cf-name');
    }
}
