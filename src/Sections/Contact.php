<?php
declare(strict_types=1);

namespace Sections;

final class Contact extends Section
{
    public const KEY = 'contact';
    public const LABEL = 'Contact';
    public const DESCRIPTION = 'Contact form, map and your address, phone and email.';
    public const GROUP = 'Contact & embeds';
    public const MAX_QUESTIONS = 3;

    public static function schema(): array
    {
        return [
            ['key' => 'heading', 'type' => 'text', 'label' => 'Heading', 'max' => 120, 'default' => 'Get in touch'],
            ['key' => 'intro', 'type' => 'textarea', 'label' => 'Intro text', 'max' => 400, 'default' => 'Send us a message and a volunteer will reply, usually within two working days.'],
            ['key' => 'show_form', 'type' => 'checkbox', 'label' => 'Show the contact form', 'default' => true],
            ['key' => 'purpose', 'type' => 'select', 'label' => 'What the form is for', 'options' => ['message' => 'Messages to the organisation', 'concern' => 'Confidential concerns (safeguarding, whistleblowing)'], 'default' => 'message', 'show_if' => ['show_form', [true]],
                'help' => 'Concerns can be sent without a name or email. They go to the safeguarding email in Site settings (the email says only that one arrived) and only super admins can read them in the inbox.'],
            // Form setup (messages only): labels, optional fields, up to three dropdowns, and the texts around the form.
            ['key' => 'name_label', 'type' => 'text', 'label' => 'Name field label', 'max' => 60, 'default' => 'Your name', 'show_if' => ['purpose', ['message']]],
            ['key' => 'email_label', 'type' => 'text', 'label' => 'Email field label', 'max' => 60, 'default' => 'Email', 'show_if' => ['purpose', ['message']]],
            ['key' => 'show_phone', 'type' => 'checkbox', 'label' => 'Ask for a phone number (optional for the sender)', 'default' => true, 'show_if' => ['purpose', ['message']]],
            ['key' => 'phone_label', 'type' => 'text', 'label' => 'Phone field label', 'max' => 60, 'default' => 'Phone', 'show_if' => ['show_phone', [true]]],
            ['key' => 'show_subject', 'type' => 'checkbox', 'label' => 'Ask for a subject (optional for the sender)', 'default' => true, 'show_if' => ['purpose', ['message']]],
            ['key' => 'show_organisation', 'type' => 'checkbox', 'label' => 'Ask for an organisation (optional for the sender)', 'default' => false, 'show_if' => ['purpose', ['message']]],
            ['key' => 'organisation_label', 'type' => 'text', 'label' => 'Organisation field label', 'max' => 60, 'default' => 'Organisation', 'show_if' => ['show_organisation', [true]]],
            ['key' => 'show_role', 'type' => 'checkbox', 'label' => 'Ask for a role or job title (optional for the sender)', 'default' => false, 'show_if' => ['purpose', ['message']]],
            ['key' => 'role_label', 'type' => 'text', 'label' => 'Role field label', 'max' => 60, 'default' => 'Your role', 'show_if' => ['show_role', [true]]],
            ['key' => 'questions', 'type' => 'repeater', 'label' => 'Dropdown questions', 'max' => self::MAX_QUESTIONS, 'item_label' => 'label', 'add_label' => 'Add a dropdown', 'default' => [], 'show_if' => ['purpose', ['message']],
                'help' => 'For other kinds of question, or file uploads, make a form under Communications → Forms and use the Form section. One choice per line. To pick a choice from a link, add “= ” and short codes after it, for example “Employer training = employer”; a link to this page ending ?interest=employer then opens with that choice selected.',
                'fields' => [
                    ['key' => 'label', 'type' => 'text', 'label' => 'Question', 'max' => 80, 'required' => true],
                    ['key' => 'options', 'type' => 'textarea', 'label' => 'Choices, one per line', 'max' => 2000, 'required' => true],
                    ['key' => 'required', 'type' => 'checkbox', 'label' => 'An answer is required', 'default' => false],
                ]],
            ['key' => 'ask_listing', 'type' => 'checkbox', 'label' => 'Ask which business or product it is about (optional for the sender)', 'default' => false, 'show_if' => ['purpose', ['message']], 'help' => 'A list of your published businesses and products. It works while that feature is on.'],
            ['key' => 'listing_label', 'type' => 'text', 'label' => 'Business or product field label', 'max' => 60, 'default' => 'Business or product', 'show_if' => ['ask_listing', [true]]],
            ['key' => 'message_label', 'type' => 'text', 'label' => 'Message field label', 'max' => 80, 'default' => 'Message', 'show_if' => ['purpose', ['message']]],
            ['key' => 'message_hint', 'type' => 'textarea', 'label' => 'Hint under the message field', 'max' => 300, 'default' => '', 'show_if' => ['purpose', ['message']], 'help' => 'For example what people should not send you through this form.'],
            ['key' => 'submit_label', 'type' => 'text', 'label' => 'Button text', 'max' => 40, 'default' => 'Send message', 'show_if' => ['purpose', ['message']]],
            ['key' => 'subject_prefix', 'type' => 'text', 'label' => 'Subject of the email you receive', 'max' => 80, 'default' => '', 'show_if' => ['purpose', ['message']],
                'help' => 'For example “Demonstration request”. The first dropdown’s answer is added after it. Empty: the sender’s subject, or “Message from the website”.'],
            ['key' => 'privacy_note', 'type' => 'textarea', 'label' => 'Note under the button', 'max' => 400, 'default' => 'We use your details only to reply to you.', 'show_if' => ['purpose', ['message']]],
            ['key' => 'privacy_link_text', 'type' => 'text', 'label' => 'Words in the note to link', 'max' => 60, 'default' => '', 'show_if' => ['purpose', ['message']], 'help' => 'For example “Privacy notice”, linked to the address below.'],
            ['key' => 'privacy_url', 'type' => 'url', 'label' => 'Link for those words', 'default' => '', 'show_if' => ['purpose', ['message']]],
            ['key' => 'success_message', 'type' => 'textarea', 'label' => 'Message after sending', 'max' => 300, 'default' => 'Thank you, your message has been sent. We will reply by email.', 'show_if' => ['purpose', ['message']]],
            ['key' => 'error_message', 'type' => 'textarea', 'label' => 'Message when something needs fixing', 'max' => 300, 'default' => '', 'show_if' => ['purpose', ['message']], 'help' => 'Shown above the form, beside the notes on each field. Empty: only the notes on each field.'],
            ['key' => 'required_text', 'type' => 'text', 'label' => 'Note on a field left empty', 'max' => 160, 'default' => '', 'show_if' => ['purpose', ['message']], 'help' => 'For example “Please complete this field.” Empty: a note that fits each field.'],
            ['key' => 'email_error_text', 'type' => 'text', 'label' => 'Note on a wrong email address', 'max' => 160, 'default' => '', 'show_if' => ['purpose', ['message']]],
            ['key' => 'failed_text', 'type' => 'textarea', 'label' => 'Message when sending failed', 'max' => 300, 'default' => '', 'show_if' => ['purpose', ['message']]],
            ['key' => 'show_copy', 'type' => 'checkbox', 'label' => 'Offer the sender an email confirmation', 'default' => true, 'show_if' => ['purpose', ['message']]],
            ['key' => 'show_details', 'type' => 'checkbox', 'label' => 'Show address, phone and email (from Site settings)', 'default' => true],
            ['key' => 'show_map', 'type' => 'checkbox', 'label' => 'Show a map', 'default' => true],
            ['key' => 'map_query', 'type' => 'text', 'label' => 'Map location', 'max' => 200, 'help' => 'An address or place name. Leave empty to use the address from Site settings.', 'show_if' => ['show_map', [true]]],
        ];
    }

    public static function data(array $settings, array $ctx): array
    {
        $query = trim((string) $settings['map_query']) !== '' ? (string) $settings['map_query'] : (string) setting('contact.address', '');
        // One-time messages from the last submission (like flash()).
        $sent = isset($_SESSION['contact_sent']) && is_int($_SESSION['contact_sent']) && $_SESSION['contact_sent'] > time() - 600;
        $errors = is_array($_SESSION['contact_errors'] ?? null) ? $_SESSION['contact_errors'] : [];
        $old = is_array($_SESSION['contact_old'] ?? null) ? $_SESSION['contact_old'] : [];
        if (empty($ctx['preview'])) {
            unset($_SESSION['contact_sent'], $_SESSION['contact_errors'], $_SESSION['contact_old']);
        }
        return [
            'map_src' => $settings['show_map'] && $query !== '' ? 'https://www.google.com/maps?q=' . rawurlencode($query) . '&output=embed' : '',
            'address' => (string) setting('contact.address', ''),
            'phone' => (string) setting('contact.phone', ''),
            'email' => (string) setting('contact.email', ''),
            'sent' => $sent,
            'errors' => $errors,
            'old' => $old,
            'questions' => self::questions($settings),
            // K2: ?about=<record> names a business or product; any other word works like ?interest=.
            'about' => listing_public((string) ($old['about'] ?? query_param('about'))),
            'listings' => !empty($settings['ask_listing']) ? listings_public() : [],
            'interest' => self::interest(query_param('interest') !== '' ? query_param('interest') : query_param('about')),
        ];
    }

    /**
     * The form's dropdowns with their choices. A choice line is “Label” or “Label = code, code”.
     * @return list<array{label:string, required:bool, options:list<array{label:string, codes:list<string>}>}>
     */
    public static function questions(array $settings): array
    {
        if (($settings['purpose'] ?? 'message') !== 'message') {
            return [];
        }
        $out = [];
        foreach (array_slice(is_array($settings['questions'] ?? null) ? $settings['questions'] : [], 0, self::MAX_QUESTIONS) as $q) {
            $label = trim((string) ($q['label'] ?? ''));
            $options = [];
            foreach (preg_split('/\R/', (string) ($q['options'] ?? '')) ?: [] as $line) {
                [$text, $codes] = array_pad(explode('=', $line, 2), 2, '');
                $text = trim($text);
                if ($text === '' || mb_strlen($text) > 120) {
                    continue;
                }
                $list = array_values(array_filter(array_map(static fn (string $c): string => self::interest($c), explode(',', $codes)), static fn (string $c): bool => $c !== ''));
                $options[] = ['label' => $text, 'codes' => $list];
            }
            if ($label !== '' && $options) {
                $out[] = ['label' => $label, 'required' => builder_truthy($q['required'] ?? false), 'options' => array_slice($options, 0, 40)];
            }
        }
        return $out;
    }

    /** A choice code from a link (?interest=…): lower-case letters, digits and dashes, or ''. */
    public static function interest(string $raw): string
    {
        $v = strtolower(trim($raw));
        return preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/', $v) ? $v : '';
    }

    /** The choice a dropdown opens with: the sender's last answer, else the one whose code the link names. */
    public static function preselect(array $question, string $old, string $interest): string
    {
        foreach ($question['options'] as $o) {
            if ($old !== '' && $o['label'] === $old) {
                return $o['label'];
            }
        }
        if ($old === '' && $interest !== '') {
            foreach ($question['options'] as $o) {
                if (in_array($interest, $o['codes'], true)) {
                    return $o['label'];
                }
            }
        }
        return '';
    }

    /** The contact section with this id on a live public page, for the form handler; null when there is none. */
    public static function liveSettings(int $pageId, string $sectionId): ?array
    {
        if ($pageId <= 0 || !preg_match('/^[A-Za-z0-9_-]{1,40}$/', $sectionId)) {
            return null;
        }
        $page = q_one("SELECT sections FROM pages WHERE id = ? AND status = 'published' AND visibility <> 'members'", [$pageId]);
        if ($page === null || $page['sections'] === null) {
            return null;
        }
        foreach (builder_decode((string) $page['sections']) as $sec) {
            if (($sec['type'] ?? '') === self::KEY && (string) ($sec['id'] ?? '') === $sectionId && empty($sec['hidden'])) {
                return array_merge(self::defaults(), is_array($sec['settings'] ?? null) ? $sec['settings'] : []);
            }
        }
        return null;
    }
}
