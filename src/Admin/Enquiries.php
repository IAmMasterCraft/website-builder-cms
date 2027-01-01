<?php
declare(strict_types=1);

namespace Admin;

/** Addendum K1 and K2: who gets which enquiries, how long they are kept, and where enquiry buttons lead (super admin). */
final class Enquiries
{
    private static function guard(): void
    {
        require_permission('super_admin');
        if (!feature_on('enquiries') && !feature_on('listings')) {
            abort(404);
        }
    }

    /** Form field of a topic. */
    private static function key(string $topic): string
    {
        return 'topic_' . substr(hash('sha256', mb_strtolower($topic)), 0, 16);
    }

    public static function settings(array $p): void
    {
        self::guard();
        $old = take_old_input();
        $owners = enquiry_topic_owners();
        $topics = [];
        foreach (enquiry_topics() as $t) {
            $topics[] = ['topic' => $t, 'key' => self::key($t), 'owner' => (string) ($old['values'][self::key($t)] ?? $owners[mb_strtolower($t)] ?? '')];
        }
        render('admin/enquiry_settings', [
            'title' => 'Enquiry settings', 'errors' => $old['errors'], 'topics' => $topics, 'staff' => enquiry_staff(null), 'pipeline' => feature_on('enquiries'),
            'values' => $old['values'] + ['default_owner' => (string) (setting('enquiries.default_owner', '') ?: ''), 'retention_months' => (string) enquiry_retention_months(), 'page_id' => (string) (setting('enquiries.page_id', '') ?: '')],
            'pages' => enquiry_form_pages(), 'found' => enquiry_form_url(), 'expired' => enquiry_expired_count(enquiry_retention_months()),
        ], 'admin');
    }

    public static function saveSettings(array $p): void
    {
        csrf_check();
        self::guard();
        $staff = enquiry_staff(null);
        $errors = [];
        $person = static function (string $field) use ($staff, &$errors): int {
            $v = input($field);
            if ($v !== '' && (!ctype_digit($v) || !isset($staff[(int) $v]))) {
                $errors[$field] = 'Choose somebody from the list.';
            }
            return (int) $v;
        };
        $page = input('page_id');
        if ($page !== '' && !isset(enquiry_form_pages()[$page])) {
            $errors['page_id'] = 'Choose a published page that has a contact form.';
        }
        $save = ['enquiries.page_id' => $page === '' ? 0 : (int) $page];
        $months = enquiry_retention_months();
        if (feature_on('enquiries')) {
            $raw = input('retention_months');
            if (!preg_match('/^\d{1,2}$/', $raw) || ((int) $raw !== 0 && ((int) $raw < ENQUIRY_RETENTION_MIN || (int) $raw > ENQUIRY_RETENTION_MAX))) {
                $errors['retention_months'] = 'Enter ' . ENQUIRY_RETENTION_MIN . ' to ' . ENQUIRY_RETENTION_MAX . ' months, or 0 to keep enquiries.';
            }
            $rules = [];
            foreach (enquiry_topics() as $t) {
                $owner = $person(self::key($t));
                if ($owner > 0) {
                    $rules[] = ['topic' => $t, 'owner' => $owner];
                }
            }
            $save += ['enquiries.default_owner' => $person('default_owner'), 'enquiries.topic_owners' => $rules, 'enquiries.retention_months' => $months = (int) $raw];
        }
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/admin/settings/enquiries');
        }
        foreach ($save as $k => $v) {
            setting_set($k, $v);
        }
        audit('update', 'settings', null, 'enquiry settings' . (feature_on('enquiries') ? ': kept ' . ($months === 0 ? 'until deleted' : $months . ' months') : ''));
        $gone = feature_on('enquiries') ? enquiry_expired_count($months) : 0;
        flash('Enquiry settings saved.' . ($gone > 0 ? ' ' . pluralise($gone, 'enquiry is', 'enquiries are') . ' past this limit and will be deleted tonight.' : ''), $gone > 0 ? 'info' : 'success');
        redirect('/admin/settings/enquiries');
    }
}
