<?php
declare(strict_types=1);

use Core\Mail\Message;

/*
 * Replies to contact messages. The inbox screen and the assistant
 * (docs/agent.md) both use these, so they follow the same rules.
 */

/** @return array<string,string> what is wrong with a reply by email, by field */
function reply_errors(string $subject, string $body): array
{
    $errors = [];
    if ($subject === '' || mb_strlen($subject) > 200 || preg_match('/[\r\n]/', $subject)) {
        $errors['subject'] = 'Enter a subject (one line, up to 200 characters).';
    }
    if (trim($body) === '' || mb_strlen($body) > 10000) {
        $errors['body'] = 'Write your reply (up to 10,000 characters).';
    }
    return $errors;
}

/** Answer a contact message by email and keep the reply. @return bool false: saved, but not sent right away */
function contact_reply_send(array $m, string $subject, string $body, array $user): bool
{
    $orgEmail = (string) setting('contact.email', '');
    $parts = email_template_render('contact_reply', [
        'first_name' => $m['name'], 'reply' => $body, 'original' => $m['body'], 'sender' => (string) $user['display_name'], 'subject' => preg_replace('/^(Re:\s*)+/i', '', $subject),
    ]);
    try {
        $msg = new Message((string) $m['email'], (string) $m['name'], $subject, $parts['text'], $parts['html'], filter_var($orgEmail, FILTER_VALIDATE_EMAIL) ? $orgEmail : null);
        $ok = mail_send_now($msg, $m['kind'] === 'concern' ? 'concern' : 'reply');
    } catch (InvalidArgumentException) {
        $ok = false;
    }
    db_insert('contact_replies', ['message_id' => $m['id'], 'user_id' => $user['id'], 'subject' => $subject, 'body' => $body, 'sent_ok' => $ok ? 1 : 0]);
    q('UPDATE contact_messages SET replied_at = UTC_TIMESTAMP(), last_activity_at = UTC_TIMESTAMP(), read_at = COALESCE(read_at, UTC_TIMESTAMP()) WHERE id = ?', [$m['id']]);
    // K1: an answer moves an enquiry on. Stages further along stay as they are.
    if (feature_on('enquiries') && in_array($m['stage'] ?? '', ['new', 'in_review'], true)) {
        enquiry_set_stage($m, 'contacted', (int) $user['id']);
    }
    return $ok;
}
