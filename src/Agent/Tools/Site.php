<?php
declare(strict_types=1);

namespace Agent\Tools;

use Agent\Brief;
use Agent\Changes;
use Agent\Context;
use Agent\Facts;
use Agent\Plan;
use Agent\Result;
use Agent\Tool;
use Agent\ToolError;

/** Site kind, features, settings, design, menus and opening hours. */
final class Site
{
    /** Agent argument => [setting key, longest text]. Nothing else can be set (rule T2). */
    private const TEXTS = [
        'name' => ['site.name', 120], 'tagline' => ['site.tagline', 200], 'footer_about' => ['site.footer_about', 600],
        'contact_email' => ['contact.email', 190], 'contact_phone' => ['contact.phone', 40], 'contact_address' => ['contact.address', 300],
        'registration_label' => ['org.registration_label', 60], 'registration_number' => ['org.charity_number', 60],
        'footer_cta_heading' => ['footer.cta_heading', 120], 'footer_cta_text' => ['footer.cta_text', 300],
    ];
    private const SWITCHES = ['show_topbar' => 'header.topbar', 'show_login' => 'header.show_auth', 'sticky_header' => 'header.sticky', 'footer_cta' => 'footer.cta', 'footer_wordmark' => 'footer.wordmark'];
    private const PICTURES = ['logo_media_id' => 'site.logo_media_id', 'share_image_media_id' => 'site.share_image_media_id', 'icon_media_id' => 'site.favicon_media_id'];

    /** @return list<Tool> */
    public static function tools(): array
    {
        $texts = array_map(static fn (array $t): array => ['type' => 'string', 'maxLength' => $t[1]], self::TEXTS);
        $link = ['type' => 'string', 'maxLength' => 500];
        $item = ['label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120], 'link' => $link + ['description' => 'A page address such as /about, or a full https:// link']];
        return [
            new Tool('site_overview', 'The state of the site: kind, features, settings, theme, pages, menus and content counts. Start here.', [], [], '', false, self::overview(...)),
            new Tool('site_kind_set', 'Set what kind of site it is. This also sets the features that kind normally uses.', ['kind' => ['type' => 'string', 'enum' => array_keys(site_kinds())]], ['kind'], 'super_admin', true, self::kindSet(...)),
            new Tool('features_set', 'Switch features on or off. Only name the ones to change. Switch off what the client does not need.',
                ['features' => ['type' => 'object', 'additionalProperties' => false, 'properties' => array_map(static fn (array $f): array => ['type' => 'boolean', 'description' => $f['label']], array_diff_key(feature_registry(), ['agent' => 1]))]], ['features'], 'super_admin', true, self::featuresSet(...)),
            new Tool('settings_update', 'Change site settings. Only send what changes. An empty text clears it. footer_columns replaces all columns (up to 4). header_button is the main button in the header; it shows whatever show_login is. show_login covers the log-in link (which also needs membership or comments on) and the standard button used when header_button is empty.',
                $texts + array_map(static fn (): array => ['type' => 'boolean'], self::SWITCHES) + array_map(static fn (): array => ['type' => 'integer', 'minimum' => 1], self::PICTURES) + [
                    'timezone' => ['type' => 'string', 'maxLength' => 60],
                    'currency' => ['type' => 'string', 'maxLength' => 3, 'description' => 'Currency of all prices, such as GBP. Set it before adding prices'],
                    'header_button' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['label', 'link'], 'properties' => ['label' => ['type' => 'string', 'maxLength' => 30], 'link' => $link]],
                    'social' => ['type' => 'object', 'additionalProperties' => false, 'properties' => array_map(static fn (): array => $link, \Admin\Settings::SOCIAL)],
                    'footer_columns' => ['type' => 'array', 'maxItems' => 4, 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['widget'], 'properties' => [
                        'widget' => ['type' => 'string', 'enum' => array_keys(footer_widgets())], 'title' => ['type' => 'string', 'maxLength' => 60], 'text' => ['type' => 'string', 'maxLength' => 500],
                        'menu' => ['type' => 'string', 'enum' => ['footer_1', 'footer_2', 'footer_3', 'footer_4']]]]],
                ], [], 'super_admin', true, self::settingsUpdate(...)),
            new Tool('list_intro_set', 'Set the introduction under the heading of a built-in list page: events, services or faqs. Empty text removes it.',
                ['list' => ['type' => 'string', 'enum' => array_keys(list_intro_defaults())], 'text' => ['type' => 'string', 'maxLength' => 300]], ['list', 'text'], '', true, self::listIntroSet(...)),
            new Tool('themes_find', 'Find themes. With words (a mood, trade, genre or font): matching themes. Without: a list of all themes, and three suggestions made from kind and about. The suggestions only match keywords; judge for yourself from the list.', ['kind' => ['type' => 'string', 'enum' => array_keys(site_kinds())], 'words' => ['type' => 'string', 'maxLength' => 80], 'about' => ['type' => 'string', 'maxLength' => 600, 'description' => 'For suggestions: a few words about the client']], [], 'pages_menus', false, self::themesFind(...)),
            new Tool('design_options', 'The choices design_set accepts: fonts, corner shapes, buttons, header and footer styles, hero postures, motion and spacing.', [], [], 'pages_menus', false, self::designOptions(...)),
            new Tool('design_set', 'Set the theme and, on top of it, brand and accent colours (#rrggbb), fonts, shapes and layout. with_theme_layout uses the theme\'s own header, footer, hero and section layouts (recommended). Colours that make text hard to read are refused.',
                ['theme' => ['type' => 'string', 'maxLength' => 60], 'with_theme_layout' => ['type' => 'boolean'], 'layout' => ['type' => 'object', 'additionalProperties' => false, 'properties' => array_fill_keys(array_keys(LAYOUT_CLASSIC), ['type' => 'string', 'maxLength' => 60])]]
                + array_fill_keys(['brand', 'accent', 'heading_font', 'body_font', 'radius', 'button', 'logo', 'photos'], ['type' => 'string', 'maxLength' => 40]), ['theme'], 'super_admin', true, self::designSet(...)),
            new Tool('menu_read', 'Read the menus and their places.', [], [], 'pages_menus', false, static fn (array $in, Context $c): Result => new Result(['menus' => array_map(self::menuSnapshot(...), array_combine(array_keys(menu_locations()), array_keys(menu_locations())))])),
            new Tool('menu_set', 'Replace one menu as a whole. Two levels. Create the pages first.',
                ['place' => ['type' => 'string', 'enum' => array_keys(menu_locations())], 'name' => ['type' => 'string', 'maxLength' => 80, 'description' => 'Shown as the heading of footer menus'],
                    'items' => ['type' => 'array', 'maxItems' => 20, 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['label', 'link'], 'properties' => $item + ['children' => ['type' => 'array', 'maxItems' => 12, 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['label', 'link'], 'properties' => $item]]]]]],
                ['place', 'name', 'items'], 'pages_menus', true, self::menuSet(...)),
            new Tool('hours_set', 'Set the opening hours of a location (the Hours section and booking form use them). Creates the location, or updates the one with that name. Days left out are closed.',
                ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160], 'address' => ['type' => 'string', 'maxLength' => 300], 'phone' => ['type' => 'string', 'maxLength' => 40], 'email' => ['type' => 'string', 'maxLength' => 190],
                    'days' => ['type' => 'object', 'additionalProperties' => false, 'description' => 'Each day: up to two [opens, closes] pairs in 24-hour HH:MM',
                        'properties' => array_fill_keys(array_map('strtolower', array_values(WEEKDAYS)), ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 2, 'items' => ['type' => 'string', 'maxLength' => 5]]])]],
                ['name', 'days'], 'content', true, self::hoursSet(...)),
        ];
    }

    private static function overview(array $in, Context $ctx): Result
    {
        $home = (int) setting('home.page_id', 0);
        $counts = [];
        foreach (array_filter(Content::TYPES, Content::mine(...)) as $key) {
            $t = content_types()[$key];
            $counts[$key] = (int) q_val('SELECT COUNT(*) FROM ' . db_ident($t['table']));
        }
        return new Result([
            'mode' => Context::mode()] + ($ctx->live ? [] : ['plan' => Plan::current()['status'] ?? 'none']) + [
            'kind' => site_kind(), 'kinds' => array_map(static fn (array $k): string => (string) ($k['label'] ?? ''), site_kinds()),
            'features' => array_map(static fn (string $k): array => ['on' => feature_on($k), 'what' => feature_registry()[$k]['help']], array_combine(array_keys(feature_registry()), array_keys(feature_registry()))),
            'settings' => ['name' => setting('site.name'), 'tagline' => setting('site.tagline'), 'footer_about' => setting('site.footer_about'), 'timezone' => setting('site.timezone'), 'contact_email' => setting('contact.email'),
                'currency' => site_currency(), 'contact_phone' => setting('contact.phone'), 'contact_address' => setting('contact.address'), 'header_button' => [setting('header.cta_label', ''), setting('header.cta_url', '')], 'social' => setting('social'), 'logo_media_id' => setting('site.logo_media_id'),
                'footer_columns' => footer_columns()],
            'list_introductions' => array_map(static fn (string $t): string => list_intro($t), array_combine(array_keys(list_intro_defaults()), array_keys(list_intro_defaults()))),
            'settings_note' => 'A new Gather site starts with sample wording in tagline and footer_about. Replace both.',
            'theme' => active_theme(), 'design' => design_effective(), 'layout' => layout_saved(),
            'pages' => !user_can(current_user(), 'pages_menus') ? 'The person does not work with pages.' : array_map(static fn (array $p): array => ['id' => (int) $p['id'], 'title' => $p['title'], 'address' => (int) $p['id'] === $home ? '/' : '/' . $p['slug'], 'status' => $p['status']], q_all('SELECT id, title, slug, status FROM pages ORDER BY id')),
            'content' => $counts,
            'built_in_addresses' => array_map(static fn (array $l): string => $l[1], menu_list_targets()),
        ]);
    }

    // ---- Settings -------------------------------------------------------------

    /** A setting's name for people. */
    public static function label(string $key): string
    {
        foreach ([array_map(static fn (array $s): string => $s[0], self::TEXTS), self::SWITCHES, self::PICTURES] as $names) {
            $name = array_search($key, $names, true);
            if ($name !== false) {
                $key = str_replace('_media_id', '', (string) $name);
                break;
            }
        }
        if ($key === 'name') {
            return 'Site name';
        }
        if (preg_match('/^lists\.(\w+)_intro$/', $key, $m)) {
            return 'Introduction of the ' . $m[1] . ' list';
        }
        return ucfirst(trim((string) preg_replace('/[._]+/', ' ', $key)));
    }

    /** The wording kept in settings, by the name the tools use. @return array<string,string> */
    public static function texts(): array
    {
        $out = array_map(static fn (array $s): string => (string) setting($s[0], ''), self::TEXTS);
        $out['header_button'] = setting('header.cta_label', '') . "\n" . self::external((string) setting('header.cta_url', ''));
        foreach (footer_columns() as $n => $c) {
            $out['footer_columns ' . ($n + 1)] = ($c['title'] ?? '') . "\n" . ($c['text'] ?? '');
        }
        foreach (array_keys(list_intro_defaults()) as $l) {
            $out["list_intro_set $l"] = list_intro($l);
        }
        return $out;
    }

    /** Stored values, null for "not stored". @param list<string> $keys */
    public static function rawSettings(array $keys): array
    {
        $out = array_fill_keys($keys, null);
        if (in_array('payments.currency', $keys, true)) {
            // Only this one value: the payment settings also hold bank details, which stay out of the log.
            $out['payments.currency'] = site_currency();
        }
        if ($keys !== []) {
            foreach (q_all('SELECT `key`, `value` FROM settings WHERE `key` IN (' . db_placeholders(count($keys)) . ')', $keys) as $r) {
                $out[$r['key']] = json_decode((string) $r['value'], true);
            }
        }
        return $out;
    }

    public static function restoreSettings(array $values): void
    {
        foreach ($values as $k => $v) {
            if ($k === 'payments.currency') {
                setting_set('payments', ['currency' => $v] + (array) setting('payments', []));
                continue;
            }
            $v === null ? q('DELETE FROM settings WHERE `key` = ?', [$k]) : setting_set($k, $v);
        }
        settings_all([]);
        favicon_ensure(null, true);
    }

    /** Save settings through $apply and log the keys that changed. */
    private static function changing(Context $ctx, string $tool, string $summary, array $keys, callable $apply, string $itemType = 'settings'): void
    {
        $before = self::rawSettings($keys);
        $apply();
        $after = self::rawSettings($keys);
        if ($before !== $after) {
            Changes::record($ctx, $tool, 'settings', $itemType, null, $summary, $before, $after);
        }
    }

    private static function kindSet(array $in, Context $ctx): Result
    {
        self::changing($ctx, 'site_kind_set', 'site kind: ' . $in['kind'], ['site.kind', 'features'], static function () use ($in): void {
            $own = feature_switches()['agent'] ?? false;
            site_kind_apply($in['kind'], true);
            setting_set('features', ['agent' => $own] + (array) setting('features', [])); // its own switch is not the agent's to change
        });
        return new Result(['kind' => site_kind(), 'features_on' => array_values(array_filter(array_keys(feature_registry()), 'feature_on'))]);
    }

    private static function featuresSet(array $in, Context $ctx): Result
    {
        self::changing($ctx, 'features_set', 'features: ' . implode(', ', array_keys($in['features'])), ['features'], static fn () => setting_set('features', $in['features'] + feature_switches()));
        $waiting = array_values(array_filter(array_keys($in['features']), static fn (string $k): bool => $in['features'][$k] && !feature_on($k)));
        return new Result(['features_on' => array_values(array_filter(array_keys(feature_registry()), 'feature_on'))] + ($waiting ? ['still_off_until_what_they_need_is_on' => $waiting] : []));
    }

    private static function settingsUpdate(array $in, Context $ctx): Result
    {
        $errors = [];
        $new = [];
        $texts = [];
        foreach (self::TEXTS as $arg => [$key]) {
            if (isset($in[$arg])) {
                $new[$key] = trim($in[$arg]);
                if ($arg !== 'name') {
                    $texts[$arg] = $new[$key];
                }
            }
        }
        if (($new['site.name'] ?? 'x') === '') {
            $errors['name'] = 'must not be empty';
        }
        if (($new['contact.email'] ?? '') !== '' && !filter_var($new['contact.email'], FILTER_VALIDATE_EMAIL)) {
            $errors['contact_email'] = 'is not an email address. Leave it empty and use missing_add if it is not known';
        }
        foreach (['contact.phone' => 'contact_phone', 'org.charity_number' => 'registration_number'] as $k => $arg) {
            if (($new[$k] ?? '') !== '' && Facts::placeholders($new[$k])) {
                $errors[$arg] = 'cannot be a placeholder. Leave it empty and use missing_add';
            }
        }
        if (($new['contact.address'] ?? '') !== '' && !Facts::settled() && !Facts::placeholders($new['contact.address']) && !self::partsKnown($new['contact.address'])) {
            $errors['contact_address'] = 'is not in the recorded facts';
        }
        foreach (self::SWITCHES as $arg => $key) {
            if (isset($in[$arg])) {
                $new[$key] = $in[$arg];
            }
        }
        foreach (self::PICTURES as $arg => $key) {
            if (isset($in[$arg])) {
                $m = media_find($in[$arg]);
                if ($m === null || $m['kind'] !== 'image' || $m['visibility'] !== 'public') {
                    $errors[$arg] = 'is not a public picture in the media library';
                }
                $new[$key] = $in[$arg];
            }
        }
        if (isset($in['timezone'])) {
            if (!in_array($in['timezone'], \DateTimeZone::listIdentifiers(), true)) {
                $errors['timezone'] = 'is not a time zone such as Europe/London';
            }
            $new['site.timezone'] = $in['timezone'];
        }
        if (isset($in['currency'])) {
            if (!isset(currency_table()[$in['currency']])) {
                $errors['currency'] = 'is not a currency code such as GBP';
            }
            $new['payments.currency'] = $in['currency'];
        }
        if (isset($in['header_button'])) {
            ['label' => $label, 'link' => $link] = array_map('trim', $in['header_button']);
            if (($label === '') !== ($link === '') || ($link !== '' && safe_url($link) === '')) {
                $errors['header_button'] = 'needs both a label and a link (/page or https://), or both empty';
            }
            $texts['header_button'] = $label . ' ' . self::external($link);
            $new += ['header.cta_label' => $label, 'header.cta_url' => $link];
        }
        if (isset($in['social'])) {
            foreach ($in['social'] as $k => $u) {
                if ($u !== '' && !preg_match('#^https://[^\s"<>]+$#i', $u)) {
                    $errors["social.$k"] = 'must be a full https:// link';
                }
                $texts["social.$k"] = $u;
            }
            $new['social'] = $in['social'] + (array) setting('social', []);
        }
        if (isset($in['footer_columns'])) {
            $new['footer.columns'] = array_map(static fn (array $c): array => $c + ['title' => '', 'menu' => 'footer_1', 'text' => ''], $in['footer_columns']);
            $texts['footer_columns'] = implode("\n", array_map(static fn (array $c): string => ($c['title'] ?? '') . "\n" . ($c['text'] ?? ''), $in['footer_columns']));
        }
        if ($errors) {
            throw ToolError::fields($errors);
        }
        Facts::require($texts);
        self::changing($ctx, 'settings_update', 'settings: ' . implode(', ', array_map(static fn (string $k): string => lcfirst(self::label($k)), array_keys($in))), array_keys($new), static function () use ($new): void {
            self::restoreSettings($new);
        });
        return new Result(['saved' => array_keys($in)]);
    }

    private static function listIntroSet(array $in, Context $ctx): Result
    {
        if (!Content::mine($in['list'])) {
            throw new ToolError('The person you work for does not have permission for this.');
        }
        Facts::require(['text' => $in['text']]);
        self::changing($ctx, 'list_intro_set', 'introduction of ' . list_intro_defaults()[$in['list']][0], ["lists.{$in['list']}_intro"], static fn () => setting_set("lists.{$in['list']}_intro", trim($in['text'])), $in['list']);
        return new Result(['saved' => true]);
    }

    /** Each comma or line of an address is in the facts. */
    private static function partsKnown(string $address): bool
    {
        $known = Facts::text();
        foreach (preg_split('/[,\n]+/', $address) ?: [] as $part) {
            if (trim($part) !== '' && !Facts::hasPhrase($part, $known)) {
                return false;
            }
        }
        return true;
    }

    /** A link's text for the fact check: links inside the site need no fact. */
    public static function external(string $link): string
    {
        $link = trim($link);
        return preg_match('#^(https?://|mailto:|tel:)#i', $link) ? (string) preg_replace('#^(mailto:|tel:)#i', '', $link) : '';
    }

    /** The outside links in formatted text, for the fact check. Pictures come from the media library, never from elsewhere. */
    public static function links(string $html): string
    {
        preg_match_all('/\b(href|src)\s*=\s*"([^"]*)"/i', \Core\Sanitizer::clean($html), $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [, $what, $url]) {
            $url = self::external(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($url !== '' && strtolower($what) === 'src') {
                throw new ToolError('Pictures and frames from other websites cannot be used in text. Add the picture with media_add.');
            }
            $out[] = $url;
        }
        return implode("\n", array_filter($out));
    }

    // ---- Design ---------------------------------------------------------------

    private static function themeRow(string $key, array $t): array
    {
        return ['key' => $key, 'name' => $t['name'], 'genre' => theme_genre_label($t), 'summary' => $t['summary'], 'paper' => $t['paper'] ?? 'light', 'keywords' => array_slice((array) ($t['keywords'] ?? []), 0, 10)];
    }

    private static function themesFind(array $in, Context $ctx): Result
    {
        $words = trim($in['words'] ?? '');
        if ($words === '') {
            $about = trim($in['about'] ?? '');
            return new Result(['suggested' => array_map(static fn (array $s): array => self::themeRow($s['key'], theme_list()[$s['key']]) + ['matched' => $s['hits']], theme_suggest($in['kind'] ?? null, $about !== '' ? $about : null, null, 3)),
                'all' => array_map(static fn (array $t): string => $t['summary'] . (empty($t['keywords']) ? '' : '. For: ' . implode(', ', array_slice((array) $t['keywords'], 0, 5))), theme_list())]);
        }
        $found = [];
        foreach (theme_gallery('', $words) ?: theme_gallery($words) as $k => $t) {
            $found[] = self::themeRow((string) $k, $t);
        }
        return new Result(['found' => array_slice($found, 0, 15)]);
    }

    private static function designOptions(array $in, Context $ctx): Result
    {
        $label = static fn (array $o): array => array_map(static fn (mixed $v): string => is_array($v) ? (string) ($v['label'] ?? $v[0] ?? '') : (string) $v, $o);
        return new Result([
            'heading_font and body_font' => $label(design_fonts()), 'radius' => $label(design_radius_scales()), 'button' => $label(design_button_styles()), 'logo' => $label(design_logo_sizes()), 'photos' => $label(design_photo_styles()),
            'layout' => ['header' => $label(layout_header_styles()), 'footer' => $label(layout_footer_styles()), 'hero' => $label(layout_hero_postures()), 'motion' => $label(layout_motion_presets()), 'density' => $label(layout_densities()), 'sections' => 'a theme key, or classic'],
        ]);
    }

    private static function designSet(array $in, Context $ctx): Result
    {
        $theme = $in['theme'];
        if (!isset(theme_list()[$theme])) {
            throw ToolError::fields(['theme' => 'is not a theme key (see themes_find)']);
        }
        $defaults = theme_design_defaults($theme);
        $own = array_intersect_key($in, array_flip(['brand', 'accent', 'heading_font', 'body_font', 'radius', 'button', 'logo', 'photos']));
        [$values, $errors] = design_validate($own + $defaults);
        $layout = !empty($in['with_theme_layout']) ? layout_theme_defaults($theme) : layout_saved();
        [$layout, $layoutErrors] = layout_validate(($in['layout'] ?? []) + $layout);
        foreach ($layoutErrors as $k => $m) {
            $errors["layout.$k"] = $m;
        }
        if ($errors) {
            throw ToolError::fields($errors);
        }
        $custom = array_filter($values, static fn (string $v, string $k): bool => ($defaults[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);
        $failing = array_values(array_filter(design_contrast_report(design_effective($theme, $custom) + ['surface' => $defaults['surface'] ?? '#ffffff']), static fn (array $r): bool => !$r['ok']));
        if ($failing && array_intersect_key($custom, ['brand' => 1, 'accent' => 1])) {
            throw new ToolError('Nothing was saved. These colours are hard to read together: ' . implode('; ', array_map(static fn (array $r): string => "{$r['label']}: {$r['fg']} on {$r['bg']} is {$r['ratio']}:1, needs {$r['min']}:1", $failing)) . '. Choose a darker or lighter shade.');
        }
        self::changing($ctx, 'design_set', 'design: ' . $theme, ['site.theme', 'design', 'layout', 'site.theme_previous'], static fn () => theme_switch($theme, $custom, $layout));
        return new Result(['theme' => active_theme(), 'own_choices' => $custom, 'layout' => layout_saved()]);
    }

    // ---- Menus ----------------------------------------------------------------

    /** @return array{name:string, items:list<array>}|null */
    public static function menuSnapshot(string $place): ?array
    {
        $m = q_one('SELECT id, name FROM menus WHERE location = ?', [$place]);
        if ($m === null) {
            return null;
        }
        $items = [];
        foreach (menu_items((int) $m['id']) as $i) {
            $row = ['label' => $i['label'], 'link' => menu_item_href($i)] + array_intersect_key($i, array_flip(['target_type', 'target_ref', 'target_id', 'url', 'open_new_tab', 'is_hidden']));
            if ($i['depth'] === 0) {
                $items[] = $row + ['children' => []];
            } else {
                $items[array_key_last($items)]['children'][] = $row;
            }
        }
        return ['name' => (string) $m['name'], 'items' => $items];
    }

    /** What an internal or external link points to, as menu item columns. */
    private static function target(string $link): ?array
    {
        $none = ['target_type' => 'url', 'target_ref' => null, 'target_id' => null, 'url' => null];
        if (preg_match('#^(https?://|mailto:|tel:)#i', $link)) {
            return safe_url($link) !== '' ? ['url' => $link] + $none : null;
        }
        foreach (menu_list_targets() as $ref => [, $path]) {
            if ($path === $link && $ref !== 'home') {
                return feature_path_on($path) ? ['target_type' => 'list', 'target_ref' => $ref] + $none : null;
            }
        }
        if ($link === '/') {
            return ['target_type' => 'list', 'target_ref' => 'home'] + $none;
        }
        [$path, $rest] = [strtok($link, '#?'), strpbrk($link, '#?')];
        $page = q_val('SELECT id FROM pages WHERE slug = ?', [ltrim((string) $path, '/')]);
        if ($page !== null && str_starts_with($link, '/')) {
            return $rest === false ? ['target_type' => 'page', 'target_id' => (int) $page] + $none : ['url' => $link] + $none;
        }
        // Gather's own list and form pages that are not in the menu picker (/services, /book, /portfolio …).
        return safe_url($link) !== '' && feature_for_path((string) $path) !== null && feature_path_on((string) $path) ? ['url' => $link] + $none : null;
    }

    private static function menuSet(array $in, Context $ctx): Result
    {
        $errors = [];
        $texts = ['name' => $in['name']];
        $resolve = static function (array $it, string $at) use (&$errors, &$texts): array {
            $t = self::target($it['link']);
            if ($t === null) {
                $errors["$at.link"] = "{$it['link']} does not exist on this site. Create the page first, or switch its feature on";
            }
            $texts[$at] = $it['label'] . ' ' . self::external($it['link']);
            return ['label' => trim($it['label'])] + ($t ?? []) + ['open_new_tab' => 0, 'is_hidden' => 0];
        };
        $items = [];
        foreach ($in['items'] as $n => $it) {
            $row = $resolve($it, "items.$n");
            $row['children'] = [];
            foreach ($it['children'] ?? [] as $c => $child) {
                $row['children'][] = $resolve($child, "items.$n.children.$c");
            }
            $items[] = $row;
        }
        if ($errors) {
            throw ToolError::fields($errors);
        }
        Facts::require($texts);
        $before = self::menuSnapshot($in['place']);
        self::restoreMenu($in['place'], ['name' => trim($in['name']) !== '' ? trim($in['name']) : menu_locations()[$in['place']], 'items' => $items]);
        $after = self::menuSnapshot($in['place']);
        Changes::record($ctx, 'menu_set', 'menu', $in['place'], null, 'menu: ' . menu_locations()[$in['place']], $before, $after);
        return new Result(['menu' => $after]);
    }

    public static function restoreMenu(string $place, ?array $menu): void
    {
        db_tx(static function () use ($place, $menu): void {
            $id = q_val('SELECT id FROM menus WHERE location = ?', [$place]);
            if ($menu === null) {
                q('DELETE FROM menu_items WHERE menu_id = ?', [(int) $id]);
                q('DELETE FROM menus WHERE id = ?', [(int) $id]);
                return;
            }
            if ($id === null) {
                $id = db_insert('menus', ['name' => $menu['name'], 'location' => $place]);
            } else {
                db_update('menus', (int) $id, ['name' => $menu['name']]);
                q('DELETE FROM menu_items WHERE menu_id = ? AND parent_id IS NOT NULL', [(int) $id]);
                q('DELETE FROM menu_items WHERE menu_id = ?', [(int) $id]);
            }
            $add = static function (array $rows, ?int $parent) use (&$add, $id): void {
                foreach ($rows as $n => $r) {
                    $new = db_insert('menu_items', ['menu_id' => (int) $id, 'parent_id' => $parent, 'sort' => $n]
                        + array_intersect_key($r, array_flip(['label', 'target_type', 'target_ref', 'target_id', 'url', 'open_new_tab', 'is_hidden'])));
                    $add($r['children'] ?? [], $new);
                }
            };
            $add($menu['items'], null);
        });
    }

    // ---- Opening hours --------------------------------------------------------

    public static function hoursSnapshot(int $id): ?array
    {
        $l = q_one('SELECT name, address, phone, email, map_url, sort FROM business_locations WHERE id = ?', [$id]);
        return $l === null ? null : ['location' => $l, 'week' => q_all('SELECT weekday, opens, closes FROM opening_hours WHERE location_id = ? ORDER BY weekday, opens', [$id])];
    }

    public static function restoreHours(int $id, ?array $snap): void
    {
        db_tx(static function () use ($id, $snap): void {
            q('DELETE FROM opening_hours WHERE location_id = ?', [$id]);
            if ($snap === null) {
                if ((int) q_val('SELECT COUNT(*) FROM hours_exceptions WHERE location_id = ?', [$id]) > 0) {
                    throw new ToolError('This location has holiday hours. Delete it by hand if you are sure.');
                }
                q('DELETE FROM business_locations WHERE id = ?', [$id]);
                return;
            }
            db_update('business_locations', $id, $snap['location']);
            foreach ($snap['week'] as $w) {
                db_insert('opening_hours', ['location_id' => $id] + $w);
            }
        });
        hours_cache('', null, true);
    }

    private static function hoursSet(array $in, Context $ctx): Result
    {
        if (!feature_on('services')) {
            throw new ToolError('Opening hours belong to the feature "services". Switch it on first (features_set).');
        }
        $form = [];
        $said = [];
        foreach (WEEKDAYS as $wd => $day) {
            foreach ($in['days'][strtolower($day)] ?? [] as $n => [$o, $c]) {
                $form["opens_{$wd}_" . ($n + 1)] = $o;
                $form["closes_{$wd}_" . ($n + 1)] = $c;
                $said[] = "$o $c";
            }
        }
        [$errors, $rows] = location_hours_from_input($form);
        if (($in['email'] ?? '') !== '' && !filter_var($in['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'is not an email address';
        }
        if ($errors) {
            throw ToolError::fields($errors);
        }
        Facts::require(['days' => implode("\n", $said), 'name' => $in['name'], 'address' => $in['address'] ?? '', 'phone' => $in['phone'] ?? '', 'email' => $in['email'] ?? '']);
        $id = q_val('SELECT id FROM business_locations WHERE name = ?', [trim($in['name'])]);
        $before = $id !== null ? self::hoursSnapshot((int) $id) : null;
        $id = $id !== null ? (int) $id : db_insert('business_locations', ['name' => trim($in['name'])]);
        self::restoreHours($id, [
            'location' => array_intersect_key($in, array_flip(['name', 'address', 'phone', 'email'])) + ($before['location'] ?? []),
            'week' => array_map(static fn (array $r): array => ['weekday' => $r[0], 'opens' => $r[1], 'closes' => $r[2]], $rows),
        ]);
        Changes::record($ctx, 'hours_set', 'hours', 'location', $id, 'opening hours: ' . $in['name'], $before, self::hoursSnapshot($id));
        return new Result(['id' => $id, 'saved' => count($rows) . ' opening periods']);
    }
}
