<?php
declare(strict_types=1);

namespace Admin;

/** Addendum L: how well search engines and AI assistants can find and understand the site, and the choices about them. */
final class Visibility
{
    private const MIGRATION = '061_search_visibility.sql';
    /** Lists typed one per line: setting key => [most lines, longest line]. */
    private const LISTS = ['areas' => [20, 100], 'topics' => [20, 100], 'profiles' => [15, 300]];

    public static function index(array $p): void
    {
        $user = require_permission('pages_menus');
        update_finished_or_abort(self::MIGRATION);
        render('admin/visibility', [
            'title' => 'Search and AI', 'check' => seo_checkup(), 'steps' => seo_steps(), 'report' => visit_report(), 'counting' => visits_counted(),
            'owner' => user_can($user, 'super_admin'), 'llms' => llms_txt_on(),
        ], 'admin');
    }

    public static function settings(array $p): void
    {
        require_permission('super_admin');
        update_finished_or_abort(self::MIGRATION);
        $old = take_old_input();
        $f = org_facts();
        $codes = (array) setting('site.verification', []);
        $ai = ai_choices();
        $values = ['org_type' => $f['type'], 'legal_name' => $f['legal_name'], 'other_name' => $f['other_name'], 'founded' => $f['founded'], 'about' => $f['about'],
            'ai_answers' => $ai['answers'] ? '1' : '', 'ai_training' => $ai['training'] ? '1' : '', 'llms_txt' => $ai['llms_txt'] ? '1' : '',
            'indexnow' => indexnow_settings()['enabled'] ? '1' : '', 'count_visits' => visits_counted() ? '1' : ''];
        foreach (array_keys(self::LISTS) as $k) {
            $values[$k] = implode("\n", $f[$k]);
        }
        foreach (array_keys(SITE_VERIFICATIONS) as $k) {
            $values['verify_' . $k] = (string) ($codes[$k] ?? '');
        }
        render('admin/visibility_settings', [
            'title' => 'Search and AI settings', 'errors' => $old['errors'],
            // A switched-off checkbox is not sent, so after a mistake everything comes from what was typed.
            'values' => $old['errors'] ? $old['values'] + array_fill_keys(array_keys($values), '') : $values,
            'last' => (array) setting('indexnow.last', []), 'paused' => indexnow_settings()['enabled'] ? indexnow_paused() : null,
        ], 'admin');
    }

    public static function save(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        update_finished_or_abort(self::MIGRATION);
        $errors = [];
        $facts = ['type' => input('org_type'), 'legal_name' => input('legal_name'), 'other_name' => input('other_name'), 'founded' => input('founded'), 'about' => input('about')];
        if ($facts['type'] !== '' && !isset(ORG_TYPES[$facts['type']])) {
            $errors['org_type'] = 'Choose one from the list.';
        }
        foreach (['legal_name' => 160, 'other_name' => 120, 'about' => 300] as $k => $max) {
            if (mb_strlen($facts[$k]) > $max) {
                $errors[$k] = "Keep this under $max characters.";
            }
        }
        if ($facts['founded'] !== '' && !self::dateOk($facts['founded'])) {
            $errors['founded'] = 'Enter a year such as 1998, or a date such as 1998-04-21, not in the future.';
        }
        foreach (self::LISTS as $k => [$most, $long]) {
            $lines = array_values(array_unique(array_filter(array_map(trim(...), explode("\n", str_replace("\r", '', input($k)))), static fn (string $l): bool => $l !== '')));
            $facts[$k] = $lines;
            if (count($lines) > $most) {
                $errors[$k] = "Enter at most $most, one per line.";
            } elseif (array_filter($lines, static fn (string $l): bool => mb_strlen($l) > $long) !== []) {
                $errors[$k] = "Keep each line under $long characters.";
            } elseif ($k === 'profiles' && array_filter($lines, static fn (string $l): bool => !preg_match('#^https://[^\s"<>]+$#i', $l)) !== []) {
                $errors[$k] = 'Each line must be a full https:// link.';
            }
        }
        $codes = [];
        foreach (SITE_VERIFICATIONS as $k => [$label]) {
            $typed = input('verify_' . $k);
            $code = $typed === '' ? '' : verification_code($typed);
            if ($code === null) {
                $errors['verify_' . $k] = "Paste the meta tag $label gives you, or only the code in it.";
            }
            $codes[$k] = (string) $code;
        }
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/admin/settings/visibility');
        }
        $ai = ['answers' => input('ai_answers') === '1', 'training' => input('ai_training') === '1', 'llms_txt' => input('llms_txt') === '1'];
        $was = ai_choices();
        $wasOn = indexnow_settings()['enabled'];
        setting_set('org.facts', $facts);
        setting_set('site.verification', array_filter($codes, static fn (string $c): bool => $c !== ''));
        setting_set('ai.access', $ai);
        setting_set('search.count_visits', input('count_visits') === '1');
        indexnow_switch(input('indexnow') === '1', input('indexnow_here') === '1');
        $notes = [];
        foreach (['answers' => 'AI assistants may use the site', 'training' => 'AI training', 'llms_txt' => 'llms.txt'] as $k => $label) {
            if ($ai[$k] !== $was[$k]) {
                $notes[] = $label . ': ' . ($ai[$k] ? 'on' : 'off');
            }
        }
        if ($wasOn !== indexnow_settings()['enabled']) {
            $notes[] = 'IndexNow: ' . ($wasOn ? 'off' : 'on');
        }
        audit('update', 'settings', null, 'search and AI settings' . ($notes ? '; ' . implode('; ', $notes) : ''));
        flash('Search and AI settings saved.');
        redirect('/admin/settings/visibility');
    }

    private static function dateOk(string $v): bool
    {
        if (!preg_match('/^(\d{4})(?:-(\d{2})-(\d{2}))?$/', $v, $m) || (int) $m[1] < 1000) {
            return false;
        }
        return $v <= gmdate(isset($m[2]) ? 'Y-m-d' : 'Y') && (!isset($m[2]) || checkdate((int) $m[2], (int) $m[3], (int) $m[1]));
    }
}
