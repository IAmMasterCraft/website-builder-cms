<?php
declare(strict_types=1);

// Addendum E stages 1 and 2: site kinds and the feature switches (E1), the
// fifty Hallmark themes, their self-hosted fonts and the Design gallery (E4).

use Core\HttpException;
use Core\Redirect;

/** Run an admin POST handler with a valid token; returns the redirect target. */
function e_post(string $class, string $method, array $post, string $uri = '/admin'): string
{
    request('POST', $uri, $post + ['_csrf' => csrf_token()]);
    try {
        $class::$method([]);
    } catch (Redirect $r) {
        return $r->location;
    }
    throw new AssertionError('expected a redirect');
}

/** Render an admin GET handler to HTML. */
function e_get(string $class, string $method, string $uri, array $get = []): string
{
    request('GET', $uri, [], $get);
    ob_start();
    try {
        $class::$method([]);
    } finally {
        $html = (string) ob_get_clean();
    }
    return $html;
}

/** Restore the charity defaults after a test switched things. */
function e_reset(): void
{
    site_kind_apply('charity', true);
    setting_set('site.theme', 'civic');
    setting_set('design', []);
    setting_set('site.theme_previous', null);
    setting_set('layout', LAYOUT_CLASSIC);
}

/** Flatten nested arrays of strings (admin nav, menus) into one string. */
function e_flat(array $a): string
{
    return json_encode($a, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

// ---- E1: kinds and the feature registry -------------------------------------------

test('E1 migration 025: an existing install is a charity with every pre-E feature on and the later ones off', function (): void {
    same('charity', setting('site.kind'));
    $stored = setting('features');
    ok(is_array($stored), 'features setting stored');
    // E2 built services and bookings; an existing charity keeps them off until switched on.
    $preE = ['membership', 'payments', 'birthdays', 'messages', 'jobs', 'radio', 'events', 'gallery', 'downloads', 'team', 'awards', 'branches', 'donations', 'campaigns', 'comments'];
    foreach (feature_registry() as $key => $f) {
        if ($key === 'forms') {
            ok(feature_on('forms'), 'J1: forms are on everywhere, and show nothing until one is made');
            continue;
        }
        $want = in_array($key, $preE, true);
        same($want, $stored[$key] ?? false, "$key stored as " . ($want ? 'on' : 'off')); // keys added after 025 (H) are missing: the kind's default, off
        same($want, feature_on($key), "$key effective");
    }
    $sql = (string) file_get_contents(BASE . '/migrations/025_site_kind.sql');
    contains('INSERT IGNORE', $sql, 'never overwrites a kind already chosen');
});

test('E1 registry: twenty-two features, all built (services and bookings in E2; portfolio, publishing and podcast in E3; volunteering and tier changes in H), dependencies on membership', function (): void {
    $reg = feature_registry();
    same(32, count($reg)); // K added enquiries, listings and case studies; J1 forms one; H2 proposals and H3 reports added two, H4 certificates one, H6 expenses one, H7 partner tools one, the AI assistant one
    same([], array_keys(array_filter($reg, static fn (array $f): bool => !$f['built'])));
    setting_set('features', ['portfolio' => true, 'podcast' => true] + kind_default_features('charity'));
    ok(feature_on('portfolio') && feature_on('podcast') && !feature_on('publishing'), 'the E3 features follow their switches on a charity site');
    setting_set('features', ['membership' => false, 'volunteering' => true, 'tier_changes' => true] + kind_default_features('charity'));
    foreach (['payments', 'birthdays', 'messages', 'jobs', 'volunteering', 'tier_changes'] as $dep) {
        ok(!feature_on($dep), "$dep needs membership");
        ok(feature_switches()[$dep], "$dep keeps its own switch");
    }
    e_reset();
});

test('E1 kind defaults: charity = today, business and creator = the spec lists; kind change keeps content', function (): void {
    $on = static fn (string $kind): array => array_keys(array_filter(kind_default_features($kind)));
    same(array_keys(array_filter(feature_registry(), static fn (array $f, string $k): bool => $f['built'] && !in_array($k, ['services', 'bookings', 'portfolio', 'publishing', 'podcast', 'volunteering', 'tier_changes', 'proposals', 'reports', 'certificates', 'expenses', 'partner_tools', 'agent', 'enquiries', 'listings', 'case_studies'], true), ARRAY_FILTER_USE_BOTH)), $on('charity'), 'charity: every pre-E feature (E2, E3, H and K features stay off)');
    same(['gallery', 'downloads', 'team', 'campaigns', 'services', 'bookings', 'forms'], $on('business'));
    same(['gallery', 'campaigns', 'comments', 'portfolio', 'publishing', 'podcast', 'forms'], $on('creator'));
    $eventId = fixture_content('events', ['title' => 'Kept while hidden', 'start_at' => local_in('+3 days'), 'status' => 'published']);
    site_kind_apply('business', true);
    same('business', site_kind());
    ok(!feature_on('events') && !feature_on('membership') && !feature_on('radio'), 'business: events, membership and radio off');
    ok(feature_on('team') && feature_on('gallery'), 'business: team and gallery on');
    same(1, (int) q_val('SELECT COUNT(*) FROM ' . content_type('events')['table'] . ' WHERE id = ?', [$eventId]), 'content is never deleted');
    site_kind_apply('creator', false);
    same('creator', site_kind());
    ok(!feature_on('events') && feature_on('team'), 'without defaults the switches stay as they were');
    throws(InvalidArgumentException::class, fn () => site_kind_apply('shop', true));
    e_reset();
});

test('E1 off means 404: public, account and admin routes of a switched-off feature', function (): void {
    setting_set('features', ['events' => false, 'radio' => false, 'membership' => false] + kind_default_features('charity'));
    foreach (['/events', '/events/2027/summer-fair', '/events.ics', '/account/events', '/admin/events', '/admin/events/new', '/radio', '/api/radio/now', '/admin/radio', '/join', '/join/group/3', '/account/card', '/admin/members', '/jobs', '/account/payments'] as $p) {
        same(404, throws(HttpException::class, fn () => feature_guard($p))->status, $p);
    }
    foreach (['/', '/news', '/about', '/contact', '/faq', '/admin', '/admin/design', '/login', '/gallery', '/admin/settings/features'] as $p) {
        feature_guard($p);
        ok(true, "$p stays open");
    }
    same('events', feature_for_path('/events/2027/x'));
    same('birthdays', feature_for_path('/admin/members/birthdays'), 'longest prefix wins over membership');
    e_reset();
    feature_guard('/events');
    feature_guard('/join');
});

test('E1 off hides: admin sidebar, main menu, menu items, sections, permissions, cron jobs, email templates, sitemap, CTA', function (): void {
    act_as(fixture_admin());
    $nav = e_flat(admin_nav(current_user()));
    contains('"/admin/events"', $nav);
    contains('/admin/settings/features', $nav, 'the Features screen is in the System group');
    setting_set('features', ['events' => false, 'radio' => false, 'gallery' => false, 'membership' => false, 'birthdays' => false] + kind_default_features('charity'));
    $nav = e_flat(admin_nav(current_user()));
    foreach (['/admin/events', '/admin/radio', '/admin/albums', '/admin/members'] as $p) {
        not_contains('"' . $p . '"', $nav, "sidebar hides $p");
    }
    $menu = e_flat(default_main_menu());
    not_contains('"/events"', $menu);
    not_contains('"/radio"', $menu);
    // A menu item that points at a hidden feature stays in the menu manager but not on the site.
    $menuId = (int) q_val("SELECT id FROM menus WHERE location = 'main'");
    if ($menuId > 0) {
        not_contains('"/events"', e_flat(menu_tree('main')));
    }
    ok(!section_available('upcoming_events') && !section_available('radio_player') && !section_available('gallery') && !section_available('birthdays'), 'sections hidden');
    ok(section_available('hero') && section_available('faq'), 'core sections stay');
    $html = builder_render([['id' => 'sabcdef9', 'type' => 'upcoming_events', 'hidden' => false, 'settings' => [], 'style' => []]], ['viewer' => null, 'page' => null]);
    same('', trim($html), 'a section of a switched-off feature renders nothing for visitors');
    $perms = array_keys(admin_permissions_visible());
    foreach (['events', 'radio', 'members', 'impersonate'] as $p) {
        ok(!in_array($p, $perms, true), "permission $p hidden");
    }
    ok(in_array('content', $perms, true), 'content permission stays');
    $jobs = array_keys(cron_jobs());
    ok(!in_array('birthdays', $jobs, true) && !in_array('purge_unverified', $jobs, true), 'cron skips switched-off jobs');
    ok(in_array('publish_scheduled', $jobs, true), 'core cron jobs stay');
    ok(!email_template_available('verify_email') && !email_template_available('welcome_member') && !email_template_available('event_reminder'), 'emails of switched-off features hidden');
    ok(email_template_available('password_reset'), 'core emails stay');
    $sitemap = e_flat(sitemap_urls());
    not_contains('/events', $sitemap);
    not_contains('/radio', $sitemap);
    ok(!link_available('/events?when=past') && !link_available('/radio'), 'section buttons to a switched-off feature are hidden');
    ok(link_available('/about') && link_available('https://example.org/events') && link_available('#top'), 'other links stay');
    $btn = view('sections/_buttons', ['s' => ['button1_label' => 'See what is on', 'button1_url' => '/events', 'button2_label' => 'About', 'button2_url' => '/about'], 'first' => 'highlight', 'second' => 'ghost']);
    not_contains('href="/events"', $btn);
    contains('href="/about"', $btn);
    not_contains('href="/events"', view('sections/_button', ['s' => ['button_label' => 'Events', 'button_url' => '/events'], 'cls' => 'btn']));
    not_contains('href="/events"', view('sections/_head', ['s' => ['heading' => 'What is on', 'link_label' => 'See events', 'link_url' => '/events'], 'h' => 'h2']));
    same(null, kind_cta(), 'no Join us without membership');
    ok(!public_login_visible() || feature_on('comments'), 'Log in shows only for members or commenters');
    e_reset();
    same('/join', kind_cta()['href'] ?? null);
    contains('"/admin/events"', e_flat(admin_nav(current_user())), 'switching back brings everything back');
});

test('E1 wording follows the kind: Leaders for a charity, Team for a business or creator', function (): void {
    same('Our leaders', kind_word('leaders_heading'));
    site_kind_apply('business', false);
    same('Our team', kind_word('leaders_heading'));
    same('Team', kind_word('leaders'));
    site_kind_apply('creator', false);
    same('The team', kind_word('leaders_heading'));
    same('unknown_key', kind_word('unknown_key'));
    e_reset();
});

test('E1 Features screen: super admin only, CSRF, audit, kind with or without defaults, reset', function (): void {
    act_as(fixture_admin('admin', ['content', 'events', 'members']));
    same(403, throws(HttpException::class, fn () => e_get(\Admin\Features::class, 'edit', '/admin/settings/features'))->status);
    act_as(fixture_member());
    same(403, throws(HttpException::class, fn () => e_get(\Admin\Features::class, 'edit', '/admin/settings/features'))->status);
    act_as(fixture_admin());
    $html = e_get(\Admin\Features::class, 'edit', '/admin/settings/features');
    contains('action="/admin/settings/kind"', $html);
    contains('name="features[]" value="events"', $html);
    contains('name="features[]" value="podcast"', $html, 'E3 features are offered');
    request('POST', '/admin/settings/features', ['features' => ['gallery']]);
    same(419, throws(HttpException::class, fn () => \Admin\Features::update([]))->status, 'no token');
    $before = (int) q_val('SELECT COUNT(*) FROM audit_log');
    same('/admin/settings/features', e_post(\Admin\Features::class, 'update', ['features' => ['gallery', 'team', 'bogus']]));
    ok(feature_on('gallery') && feature_on('team') && !feature_on('events') && !feature_on('membership'), 'switches saved; unknown keys ignored');
    same('/admin/settings/features', e_post(\Admin\Features::class, 'update', ['reset' => '1']));
    ok(feature_on('events') && feature_on('membership'), 'reset to the kind defaults');
    same('/admin/settings/features', e_post(\Admin\Features::class, 'kind', ['kind' => 'business', 'apply_defaults' => '1']));
    same('business', site_kind());
    ok(!feature_on('events'), 'business defaults applied');
    e_post(\Admin\Features::class, 'kind', ['kind' => 'charity']);
    same('charity', site_kind());
    ok(!feature_on('events'), 'kind without defaults keeps the switches');
    ok((int) q_val('SELECT COUNT(*) FROM audit_log') >= $before + 4, 'every POST is audited');
    e_post(\Admin\Features::class, 'kind', ['kind' => 'nonsense']);
    same('charity', site_kind(), 'unknown kind refused');
    e_reset();
});

test('E1 a user keeps permissions of a switched-off feature when an admin saves them', function (): void {
    act_as(fixture_admin());
    $u = fixture_admin('admin', ['events', 'content']);
    setting_set('features', ['events' => false] + kind_default_features('charity'));
    request('POST', '/admin/users/' . $u, ['_csrf' => csrf_token(), 'display_name' => 'Kept Perms', 'email' => (string) q_val('SELECT email FROM users WHERE id = ?', [$u]), 'role' => 'admin', 'status' => 'active', 'permissions' => ['content', 'radio']]);
    try {
        \Admin\Users::update(['id' => (string) $u]);
    } catch (Redirect) {
    }
    $perms = array_column(q_all('SELECT permission FROM admin_permissions WHERE user_id = ? ORDER BY permission', [$u]), 'permission');
    ok(in_array('events', $perms, true), 'hidden events permission kept: ' . implode(',', $perms));
    ok(in_array('radio', $perms, true), 'visible permissions still saved');
    e_reset();
});

// ---- E4: themes, fonts and the gallery ------------------------------------------------

test('E4 themes: all 55 load, tokens complete, overrides tokens-only, defaults pass AA', function (): void {
    $themes = theme_list();
    same(55, count($themes));
    same(50, count(array_filter($themes, static fn (array $t): bool => ($t['source'] ?? '') === 'hallmark')));
    $genres = array_count_values(array_map(static fn (array $t): string => (string) ($t['genre'] ?? ''), array_filter($themes, static fn (array $t): bool => ($t['source'] ?? '') === 'hallmark')));
    ksort($genres);
    same(['atmospheric' => 9, 'editorial' => 20, 'modern-minimal' => 12, 'playful' => 9], $genres);
    $required = ['--c-brand', '--c-accent', '--c-highlight', '--c-highlight-ink', '--c-ink', '--c-ink-soft', '--c-muted', '--c-surface', '--c-surface-2', '--c-line', '--c-dark', '--c-light', '--heading-weight'];
    $hallmarkOnly = ['--photo-filter', '--display-weight', '--rule-bar', '--body-leading', '--c-rule-strong'];
    foreach ($themes as $key => $t) {
        $tokens = (string) file_get_contents(BASE . "/themes/$key/tokens.css");
        foreach ([...$required, ...(($t['source'] ?? '') === 'hallmark' ? $hallmarkOnly : [])] as $var) {
            contains($var . ':', $tokens, "$key declares $var");
        }
        $over = (string) file_get_contents(BASE . "/themes/$key/overrides.css");
        ok(!preg_match('/#[0-9a-f]{3,8}\b|(?:rgb|hsl|oklch)a?\(\s*[\d.]/i', $over), "$key overrides use tokens only");
        if (preg_match('/--body-leading:\s*([\d.]+)/', $tokens, $lm)) {
            ok((float) $lm[1] >= 1.4, "$key running text leaded 1.4 or more");
        }
        ok(!preg_match('/letter-spacing:\s*0\.[1-9]|text-transform:\s*uppercase[^}]*letter-spacing:\s*0\.0[5-9]/i', $over), "$key has no tracked-caps labels");
        $d = theme_design_defaults($key);
        ok(isset(design_fonts()[$d['heading_font']], design_fonts()[$d['body_font']]), "$key fonts are registered");
        same([], array_column(array_filter(design_contrast_report($d), static fn (array $r): bool => !$r['ok']), 'label'), "$key defaults pass AA");
        $css = theme_css($key, false);
        contains('/* theme: ' . $key . ' */', $css);
        ok(is_file(BASE . "/themes/$key/preview.webp"), "$key has a gallery picture");
        foreach (['name', 'description', 'summary', 'swatches'] as $field) {
            ok(!empty($t[$field]), "$key theme.json has $field");
        }
        if (($t['source'] ?? '') === 'hallmark') {
            ok(mb_strlen($t['summary']) <= 90, "$key card line is one line");
            ok(in_array($t['paper'] ?? '', ['light', 'mid', 'dark'], true), "$key paper");
            ok(count((array) $t['keywords']) >= 5, "$key keywords for suggestions");
        }
    }
    ok(is_file(BASE . '/dev-tools/hallmark-themes/LICENSE'), 'Hallmark licence copied beside the sources');
    contains('Hallmark', (string) file_get_contents(BASE . '/CREDITS.md'));
});

test('E4 owner overrides and the contrast table keep working on top of a Hallmark theme', function (): void {
    setting_set('site.theme', 'darkroom');
    setting_set('design', ['brand' => '#1d4ed8', 'heading_font' => 'lora']);
    $d = design_effective();
    same('#1d4ed8', $d['brand']);
    same('lora', $d['heading_font']);
    $t = design_tokens($d);
    contains('Lora', $t['--font-heading']);
    ok(contrast_ratio($t['--c-link'], $d['surface']) >= 4.5, 'links stay readable on the dark paper');
    $css = theme_css();
    contains('"Lora', $css, 'the override font loads');
    not_contains('"Sofia Sans Extra Condensed', $css, 'the replaced theme heading font does not');
    same(6, count(design_contrast_report($d)), "five text pairs and the focus ring");
    e_reset();
});

test('E4 fonts: every family self-hosted with its licence, Latin Extended Additional, only the active faces preloaded', function (): void {
    $reg = json_decode((string) file_get_contents(BASE . '/themes/fonts.json'), true);
    ok(is_array($reg) && count($reg['families']) >= 40, 'font registry');
    contains('github.com/google/fonts', (string) $reg['source']);
    contains('U+1E00-1EFF', (string) $reg['unicodes'], 'Latin Extended Additional (Yoruba dot-below letters)');
    $credits = (string) file_get_contents(BASE . '/CREDITS.md');
    $bytes = 0;
    $rfn = 0;
    foreach ($reg['families'] as $key => $f) {
        ok(is_file(BASE . '/public/assets/fonts/LICENSE-' . $key . '.txt'), "$key licence beside the files");
        ok(in_array($f['licence'], ['SIL Open Font License 1.1', 'Apache License 2.0', 'Ubuntu Font Licence 1.0'], true), "$key licence " . $f['licence']);
        contains($f['family'], $credits, "$key credited");
        foreach ($f['faces'] as $face) {
            $file = BASE . '/public/assets/fonts/' . $face['file'];
            ok(is_file($file), $face['file']);
            if (!empty($f['reserved_font_name'])) {
                // Reserved Font Name: the published TrueType file, never subset or re-encoded.
                ok(str_ends_with($face['file'], '.ttf') && !empty($face['unmodified']), $face['file'] . ' ships unmodified');
                same($face['sha256'], hash_file('sha256', $file), $face['file'] . ' matches the published file');
                $rfn++;
            } else {
                same('wOF2', (string) file_get_contents($file, false, null, 0, 4), $face['file'] . ' is woff2');
            }
            $bytes += filesize($file);
        }
    }
    ok($rfn >= 10, 'the reserved-font-name families ship their published files');
    ok($bytes < 8 * 1024 * 1024, 'all fonts under 8 MB');
    setting_set('site.theme', 'riso');
    setting_set('design', []);
    $css = theme_css();
    $faces = substr_count($css, '@font-face');
    ok($faces >= 2 && $faces <= 6, "only the active theme's faces load ($faces)");
    $pre = design_preload_fonts();
    same(2, count($pre), 'heading and body preloaded');
    foreach ($pre as $p) {
        ok(is_file(BASE . '/public' . $p), $p);
        contains($p, $css, 'a preloaded file is one the theme uses');
    }
    e_reset();
});

test('E4 gallery: genre filter, search, suggestions never the current theme', function (): void {
    same(55, count(theme_gallery()));
    same(20, count(theme_gallery('editorial')));
    same(5, count(theme_gallery('gather')));
    same(['civic', 'bold', 'harvest', 'heritage', 'monochrome'], array_keys(theme_gallery('gather')));
    ok(isset(theme_gallery('', 'risograph')['riso']), 'search matches keywords');
    ok(isset(theme_gallery('', 'DARKROOM')['darkroom']), 'search ignores case');
    same([], theme_gallery('', 'zzzz-no-such-theme'));
    ok(array_keys(theme_gallery('playful', 'paper')) === array_values(array_filter(array_keys(theme_gallery('', 'paper')), static fn (string $k): bool => (theme_list()[$k]['genre'] ?? '') === 'playful')), 'genre and search combine');
    foreach (['charity', 'business', 'creator'] as $kind) {
        foreach (array_keys(theme_list()) as $current) {
            if (!in_array($current, ['civic', 'hum', 'ink', 'specimen'], true)) {
                continue;
            }
            $s = array_column(theme_suggest($kind, '', $current), 'key');
            same(3, count($s), "$kind suggests three");
            ok(!in_array($current, $s, true), "$kind never suggests the current theme $current");
            same(3, count(array_unique($s)));
            foreach ($s as $k) {
                same('hallmark', theme_list()[$k]['source'] ?? null);
            }
        }
    }
    $podcast = array_column(theme_suggest('creator', 'podcast magazine about print zines and risograph posters', 'civic'), 'key');
    ok(array_intersect($podcast, ['riso', 'pasteup', 'overprint', 'halftone', 'broadside']) !== [], 'description keywords steer the hand: ' . implode(',', $podcast));
    same(theme_suggest('business', 'Harbour dental clinic', 'civic'), theme_suggest('business', 'Harbour dental clinic', 'civic'), 'a stable hand');
});

test('E4 Design screen: gallery, suggestions, preview pages; permissions and CSRF', function (): void {
    e_reset();
    act_as(fixture_admin('admin', ['pages_menus', 'content']));
    same(403, throws(HttpException::class, fn () => e_get(\Admin\Design::class, 'edit', '/admin/design'))->status);
    foreach (['apply', 'revert', 'update'] as $m) {
        request('POST', '/admin/design/' . $m, ['_csrf' => csrf_token(), 'theme' => 'riso']);
        same(403, throws(HttpException::class, fn () => \Admin\Design::$m([]))->status, "$m needs super admin");
    }
    act_as(fixture_admin());
    foreach (['apply', 'revert', 'update'] as $m) {
        request('POST', '/admin/design/' . $m, ['theme' => 'riso']);
        same(419, throws(HttpException::class, fn () => \Admin\Design::$m([]))->status, "$m checks CSRF first");
    }
    $html = e_get(\Admin\Design::class, 'edit', '/admin/design');
    contains('Suggested for this site', $html);
    contains('Showing 55 of 55 themes.', $html);
    contains('href="https://github.com/nutlope/hallmark"', $html, 'Hallmark credited on the Design screen');
    contains('/theme-preview/riso.webp', $html);
    contains('<optgroup label="Serif">', $html, 'font picker grouped');
    contains('src="/?theme_preview=civic"', $html);
    // F5: every card has an apply form (the current theme's offers "Use its layout" only).
    same(58, substr_count($html, 'action="/admin/design/apply"'), '55 gallery cards + 3 suggestions');
    same(57, substr_count($html, 'name="with" value="look"'), 'the current theme has no "Apply look only"');
    not_contains('/admin/design/revert', $html, 'no Revert before a switch');
    $html = e_get(\Admin\Design::class, 'edit', '/admin/design', ['genre' => 'atmospheric', 'q' => 'dark']);
    preg_match('/Showing (\d+) of 55 themes/', $html, $m);
    same(count(theme_gallery('atmospheric', 'dark')), (int) ($m[1] ?? -1));
    contains('value="atmospheric" checked', $html);
    $html = e_get(\Admin\Design::class, 'edit', '/admin/design', ['try' => 'darkroom', 'genre' => 'bogus']);
    contains('src="/?theme_preview=darkroom"', $html, 'the frame shows the theme being tried');
    contains('Customise Darkroom', $html);
    contains('name="theme" value="darkroom"', $html);
    contains('Apply Darkroom with these settings', $html);
    contains('Showing 55 of 55', $html, 'unknown genre shows all');
    $html = e_get(\Admin\Design::class, 'edit', '/admin/design', ['page' => '/admin', 'try' => '../civic']);
    contains('src="/?theme_preview=civic"', $html, 'only listed pages and installed themes reach the frame');
    ok(isset(theme_preview_pages()['/']), 'home is always a preview page');
    foreach (array_keys(theme_preview_pages()) as $p) {
        ok(str_starts_with($p, '/') && !str_starts_with($p, '//'), "local page $p");
    }
    e_reset();
});

test('E4 apply and revert: the previous theme and its customisations come back, and Revert swaps again', function (): void {
    e_reset();
    act_as(fixture_admin());
    setting_set('site.theme', 'bold');
    setting_set('design', ['brand' => '#204060']);
    same(null, theme_previous());
    $before = (int) q_val('SELECT COUNT(*) FROM audit_log');
    same('/admin/design', e_post(\Admin\Design::class, 'apply', ['theme' => 'riso'], '/admin/design/apply'));
    same('riso', active_theme());
    same([], setting('design'), 'a gallery apply uses the theme’s own look');
    same(['theme' => 'bold', 'design' => ['brand' => '#204060'], 'layout' => LAYOUT_CLASSIC], theme_previous());
    contains('set aside', (string) ($_SESSION['flash']['message'] ?? ''));
    same('/admin/design', e_post(\Admin\Design::class, 'revert', [], '/admin/design/revert'));
    same('bold', active_theme());
    same(['brand' => '#204060'], setting('design'), 'customisations restored');
    same('riso', theme_previous()['theme'] ?? null, 'Revert again goes back to Riso');
    $html = e_get(\Admin\Design::class, 'edit', '/admin/design');
    contains('Revert to the previous Riso theme', $html);
    request('POST', '/admin/design/apply', ['_csrf' => csrf_token(), 'theme' => 'nope']);
    ob_start();
    \Admin\Design::apply([]);
    contains('Choose an installed theme.', (string) ob_get_clean());
    same('bold', active_theme(), 'unknown theme refused');
    // Saving the customise form for a theme being tried applies it and keeps the one before.
    same('/admin/design', e_post(\Admin\Design::class, 'update', ['theme' => 'newsprint', 'accent' => '#8a1c1c'] + theme_design_defaults('newsprint'), '/admin/design'));
    same('newsprint', active_theme());
    same(['accent' => '#8a1c1c'], setting('design'));
    same('bold', theme_previous()['theme'] ?? null);
    // Saving the same theme does not move the previous one.
    e_post(\Admin\Design::class, 'update', ['theme' => 'newsprint'] + theme_design_defaults('newsprint'), '/admin/design');
    same('bold', theme_previous()['theme'] ?? null);
    ok((int) q_val('SELECT COUNT(*) FROM audit_log') >= $before + 4, 'apply, revert and save are audited');
    setting_set('site.theme_previous', ['theme' => 'deleted-theme', 'design' => []]);
    same(null, theme_previous(), 'a previous theme that is no longer installed is ignored');
    same('/admin/design', e_post(\Admin\Design::class, 'revert', [], '/admin/design/revert'));
    same('error', $_SESSION['flash']['type'] ?? null);
    e_reset();
});

test('E4 installer: the theme step offers three suggestions for the kind and every other theme', function (): void {
    $html = view('install/theme', ['themes' => theme_list(), 'suggested' => array_column(theme_suggest('business', '', ''), 'key'), 'current' => 'civic', 'step' => 'theme', 'steps' => [], 'errors' => [], 'value' => 'civic']);
    contains('Suggested for your kind of site', $html);
    contains('Every other theme', $html);
    same(55, substr_count($html, 'name="theme"'));
});
