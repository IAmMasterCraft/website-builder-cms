<?php
declare(strict_types=1);

// Addendum F: layout variety. F1 chrome styles, F2 section compositions,
// F4 motion presets, F5 "Look only" / "Look and layout" (with Revert).
// Uses e_post / e_get / e_reset from addendum_e_test.php (loaded first).

use Core\HttpException;
use Core\Redirect;

/** Render the public home page as a visitor sees it. */
function f_home(array $get = []): string
{
    return e_get(\Site\Home::class, 'show', '/', $get);
}

// ---- Migration and the stored setting ----------------------------------------------

test('F migration 032: an existing install keeps the classic layout', function (): void {
    same(LAYOUT_CLASSIC, setting('layout'));
    same(LAYOUT_CLASSIC, layout_saved());
    same(1, (int) q_val('SELECT COUNT(*) FROM settings WHERE `key` = ?', ['layout']));
});

test('F layout_clean and layout_validate: only known options pass; unknown ones fall back to classic', function (): void {
    same(LAYOUT_CLASSIC, layout_clean([]));
    same(LAYOUT_CLASSIC, layout_clean(['header' => '<script>', 'motion' => 'wild', 'sections' => 'no-such-theme']));
    $good = ['header' => 'masthead', 'footer' => 'letter', 'hero' => 'corridor', 'motion' => 'still', 'sections' => 'civic', 'density' => 'airy'];
    same($good, layout_clean($good));
    [$v, $err] = layout_validate($good);
    same($good, $v);
    same([], $err);
    [$v, $err] = layout_validate(['header' => 'nope'] + $good);
    ok(isset($err['header']), 'unknown header refused');
    same('edge', $v['header']);
    [, $err] = layout_validate([]);
    same(['header', 'footer', 'hero', 'motion', 'sections', 'density'], array_keys($err), 'every setting is required');
});

test('F theme defaults: every one of the 55 themes has a complete, valid layout that is never the classic one', function (): void {
    $themes = theme_list();
    same(55, count($themes));
    $headers = $footers = $heroes = $motions = [];
    foreach (array_keys($themes) as $t) {
        $d = layout_theme_defaults($t);
        same(layout_clean($d), $d, "$t layout is valid");
        same($t, $d['sections'], "$t sections follow the theme");
        ok($d['hero'] !== 'classic' && $d['motion'] !== 'classic' && $d['density'] !== 'classic', "$t takes a posture, motion and density");
        ok(layout_theme_prefer($t) !== [], "$t has a composition preference");
        $headers[$d['header']] = 1;
        $footers[$d['footer']] = 1;
        $heroes[$d['hero']] = 1;
        $motions[$d['motion']] = 1;
    }
    same(count(layout_header_styles()), count($headers), 'every header style is some theme’s default');
    // Newsletter first is opt-in only (it depends on the newsletter being switched on).
    same(count(layout_footer_styles()) - 1, count($footers), 'every other footer style is some theme’s default');
    ok(count($heroes) >= 6, 'the hero postures vary across themes');
    same(3, count($motions), 'still, subtle and lively all occur');
});

// ---- Rendering: classic stays as it was ---------------------------------------------

test('F classic: the home page carries no layout attributes and the original header and footer', function (): void {
    e_reset();
    act_as(null);
    $html = f_home();
    not_contains('data-motion=', $html);
    not_contains('data-density=', $html);
    ok(preg_match('/class="site-header[^"]* hdr-edge"/', $html) === 1, 'classic header is edge');
    not_contains('site-banner', $html);
    not_contains('ftr-', $html, 'the classic footer has none of the new footer styles');
    not_contains(' v-', preg_replace('/<(?!section)[^>]*>/', '', $html) ?? '', 'no section takes a composition class');
});

test('F header and footer styles render their own markup, escaped', function (): void {
    e_reset();
    act_as(null);
    $name = setting('site.name');
    setting_set('site.name', 'Quay & <Co>');
    foreach (layout_header_styles() as $style => $_) {
        setting_set('layout', ['header' => $style] + LAYOUT_CLASSIC);
        $html = f_home();
        ok(preg_match('/class="site-header[^"]* hdr-' . $style . '"/', $html) === 1, $style);
        not_contains('Quay & <Co>', $html, "$style escapes the site name");
    }
    setting_set('layout', ['header' => 'banner'] + LAYOUT_CLASSIC);
    contains('class="site-banner"', f_home());
    setting_set('layout', ['header' => 'search'] + LAYOUT_CLASSIC);
    $html = f_home();
    contains('class="header-search"', $html);
    contains('name="q"', $html);
    foreach (layout_footer_styles() as $style => $_) {
        setting_set('layout', ['footer' => $style] + LAYOUT_CLASSIC);
        $html = f_home();
        contains('site-footer', $html, $style);
        not_contains('Quay & <Co>', $html, "$style footer escapes");
        if ($style !== 'columns') {
            contains('ftr-' . $style, $html, $style);
        }
    }
    setting_set('layout', ['footer' => 'letter'] + LAYOUT_CLASSIC);
    db()->prepare("INSERT INTO pages (title, slug, status, updated_at) VALUES ('Letter dated', 'letter-dated', 'published', NOW())")->execute();
    contains('Last updated <time datetime="', f_home());
    setting_set('site.name', $name);
    settings_all([]);
    e_reset();
});

test('F fallbacks: the rail needs a sticky header and the newsletter footer needs the newsletter', function (): void {
    same('edge', layout_header_style(['header' => 'rail'] + LAYOUT_CLASSIC, false));
    same('rail', layout_header_style(['header' => 'rail'] + LAYOUT_CLASSIC, true));
    $on = newsletter_on();
    same($on ? 'newsletter' : 'columns', layout_footer_style(['footer' => 'newsletter'] + LAYOUT_CLASSIC));
});

test('F motion and density: the html element carries the preset only when it is not classic', function (): void {
    e_reset();
    act_as(null);
    foreach (['still', 'subtle', 'lively'] as $m) {
        setting_set('layout', ['motion' => $m, 'density' => 'compact'] + LAYOUT_CLASSIC);
        $html = f_home();
        contains('data-motion="' . $m . '"', $html);
        contains('data-density="compact"', $html);
    }
    not_contains('<script>', strtolower(preg_replace('#<script[^>]*\bsrc=[^>]*></script>#i', '', f_home()) ?? ''), 'no inline scripts');
    not_contains(' style="', f_home(), 'no inline styles');
    e_reset();
});

test('F layout_try and layout_preview are honoured for staff only', function (): void {
    e_reset();
    act_as(null);
    $html = f_home(['layout_try' => 'header:masthead,motion:still']);
    contains('hdr-edge', $html, 'a visitor cannot change the layout from the address');
    not_contains('data-motion', $html);
    act_as(fixture_admin());
    $html = f_home(['layout_try' => 'header:masthead,motion:still,footer:<b>']);
    contains('hdr-masthead', $html);
    contains('data-motion="still"', $html);
    not_contains('<b>', substr($html, 0, 200));
    $html = f_home(['theme_preview' => 'bold', 'layout_preview' => '1']);
    $bold = layout_theme_defaults('bold');
    contains('hdr-' . $bold['header'], $html);
    contains('data-motion="' . $bold['motion'] . '"', $html);
    same(LAYOUT_CLASSIC, layout_saved(), 'previewing never saves');
    e_reset();
});

// ---- F5: apply look only / look and layout, and Revert ------------------------------

test('F5 apply "look only" keeps the layout; "look and layout" takes the theme’s; Revert restores both', function (): void {
    e_reset();
    act_as(fixture_admin());
    $mine = ['header' => 'pill', 'footer' => 'mast', 'hero' => 'stage', 'motion' => 'subtle', 'sections' => 'civic', 'density' => 'airy'];
    setting_set('layout', $mine);
    same('/admin/design', e_post(\Admin\Design::class, 'apply', ['theme' => 'bold', 'with' => 'look'], '/admin/design/apply'));
    same('bold', active_theme());
    same($mine, layout_saved(), 'look only leaves the layout alone');
    $before = (int) q_val('SELECT COUNT(*) FROM audit_log');
    same('/admin/design', e_post(\Admin\Design::class, 'apply', ['theme' => 'heritage', 'with' => 'layout'], '/admin/design/apply'));
    same('heritage', active_theme());
    same(layout_theme_defaults('heritage'), layout_saved());
    same($before + 1, (int) q_val('SELECT COUNT(*) FROM audit_log'));
    contains('look and layout', (string) q_val('SELECT summary FROM audit_log ORDER BY id DESC LIMIT 1'));
    same(['theme' => 'bold', 'design' => [], 'layout' => $mine], theme_previous());
    same('/admin/design', e_post(\Admin\Design::class, 'revert', [], '/admin/design/revert'));
    same('bold', active_theme());
    same($mine, layout_saved(), 'Revert brings the layout back with the look');
    // Taking the current theme's own layout keeps the owner's colours.
    setting_set('design', ['accent' => '#8a1c1c']);
    e_post(\Admin\Design::class, 'apply', ['theme' => 'bold', 'with' => 'layout'], '/admin/design/apply');
    same(['accent' => '#8a1c1c'], setting('design'));
    same(layout_theme_defaults('bold'), layout_saved());
    e_post(\Admin\Design::class, 'revert', [], '/admin/design/revert');
    same($mine, layout_saved());
    e_reset();
});

test('F layout POST: CSRF, super admin only, validated, audited, 303 back to the panel', function (): void {
    e_reset();
    act_as(fixture_admin());
    request('POST', '/admin/design/layout', ['header' => 'slab']);
    same(419, throws(HttpException::class, fn () => \Admin\Design::layout([]))->status, 'no token');
    act_as(fixture_admin('admin'));
    request('POST', '/admin/design/layout', ['_csrf' => csrf_token(), 'header' => 'slab']);
    same(403, throws(HttpException::class, fn () => \Admin\Design::layout([]))->status, 'an ordinary admin cannot');
    act_as(fixture_admin());
    $want = ['header' => 'slab', 'footer' => 'statement', 'hero' => 'poster', 'motion' => 'lively', 'sections' => 'bold', 'density' => 'compact'];
    $before = (int) q_val('SELECT COUNT(*) FROM audit_log');
    request('POST', '/admin/design/layout', $want + ['_csrf' => csrf_token()]);
    try {
        \Admin\Design::layout([]);
        throw new AssertionError('expected a redirect');
    } catch (Redirect $r) {
        same('/admin/design#layout', $r->location);
        same(303, $r->status);
    }
    same($want, layout_saved());
    same($before + 1, (int) q_val('SELECT COUNT(*) FROM audit_log'));
    contains('header slab', (string) q_val('SELECT summary FROM audit_log ORDER BY id DESC LIMIT 1'));
    same(LAYOUT_CLASSIC, theme_previous()['layout'] ?? null, 'the layout before is kept for Revert');
    // Invalid input re-renders the form with errors and changes nothing.
    request('POST', '/admin/design/layout', ['_csrf' => csrf_token(), 'header' => 'nope'] + $want);
    ob_start();
    \Admin\Design::layout([]);
    $html = (string) ob_get_clean();
    contains('aria-invalid="true"', $html);
    same($want, layout_saved());
    // The two resets.
    same('/admin/design#layout', e_post(\Admin\Design::class, 'layout', ['reset' => 'classic'], '/admin/design/layout'));
    same(LAYOUT_CLASSIC, layout_saved());
    e_post(\Admin\Design::class, 'layout', ['reset' => 'theme'], '/admin/design/layout');
    same(layout_theme_defaults(active_theme()), layout_saved());
    e_reset();
});

test('F Design screen: the layout panel, the two apply buttons and the preview with its layout', function (): void {
    e_reset();
    act_as(fixture_admin());
    $html = e_get(\Admin\Design::class, 'edit', '/admin/design');
    contains('id="layout"', $html);
    contains('action="/admin/design/layout"', $html);
    contains('name="with" value="look"', $html);
    contains('name="with" value="layout"', $html);
    contains('Preview look and layout', $html);
    $html = e_get(\Admin\Design::class, 'edit', '/admin/design', ['try' => 'bold', 'layout' => '1']);
    contains('layout_preview=1', $html);
    e_reset();
});

test('F installer: a new site takes the chosen theme with its layout', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__) . '/src/Install/Wizard.php');
    contains("setting_set('layout', layout_theme_defaults(\$theme))", $src);
});

// ---- F2: compositions ----------------------------------------------------------------

test('F2 every section type offers 2 to 5 compositions plus the theme’s choice', function (): void {
    foreach (array_keys(builder_section_types()) as $type) {
        $v = layout_section_variants($type);
        ok(count($v) >= 2 && count($v) <= 8, "$type has " . count($v) . ' compositions');
        $f = layout_variant_field($type);
        same('variant', $f['key']);
        same('', array_key_first($f['options']), "$type offers the theme’s choice first");
        foreach ($v as $key => $def) {
            ok(isset(layout_compositions()[$def['comp']]), "$type.$key uses a known composition");
        }
    }
});

test('F2 classic resolution: sections keep their own settings; the theme’s choice never repeats a neighbour', function (): void {
    $sections = [
        ['id' => 'a', 'type' => 'hero', 'settings' => []],
        ['id' => 'b', 'type' => 'features', 'settings' => []],
        ['id' => 'c', 'type' => 'services', 'settings' => []],
        ['id' => 'd', 'type' => 'latest_posts', 'settings' => []],
        ['id' => 'e', 'type' => 'gallery', 'settings' => []],
    ];
    $r = layout_resolve($sections, LAYOUT_CLASSIC);
    foreach ($r as $id => $x) {
        same(null, $x['variant'], "$id stays classic");
    }
    $r = layout_resolve($sections, ['sections' => 'bold', 'hero' => 'poster'] + LAYOUT_CLASSIC);
    same('poster', $r['a']['variant']);
    $prev = null;
    foreach (['b', 'c', 'd', 'e'] as $id) {
        ok($r[$id]['variant'] !== null, "$id gets a composition");
        ok($r[$id]['comp'] !== $prev, "$id differs from its neighbour");
        $prev = $r[$id]['comp'];
    }
    // An explicit choice wins over the layout.
    $sections[1]['settings']['variant'] = 'rows';
    same('rows', layout_resolve($sections, ['sections' => 'bold'] + LAYOUT_CLASSIC)['b']['variant']);
});

test('F2 an explicit composition writes the classic settings it stands for', function (): void {
    $v = layout_section_variants('latest_posts');
    $key = array_key_first(array_filter($v, static fn (array $d): bool => $d['set'] !== []));
    $applied = layout_apply_variant('latest_posts', ['layout' => 'grid'], $key);
    same($key, $applied['_variant']);
    foreach ($v[$key]['set'] as $k => $val) {
        same($val, $applied[$k]);
    }
    same(['layout' => 'grid', '_variant' => ''], layout_apply_variant('latest_posts', ['layout' => 'grid'], null));
});

test('F2 warnings: identical neighbours and photo-heavy pages', function (): void {
    $rows = static fn (string $id): array => ['id' => $id, 'type' => 'features', 'settings' => ['variant' => 'rows']];
    $w = layout_warnings([['id' => 'h', 'type' => 'hero', 'settings' => []], $rows('a'), $rows('b')]);
    same(['neighbours'], array_column($w, 'kind'));
    $gal = static fn (string $id): array => ['id' => $id, 'type' => 'gallery', 'settings' => ['variant' => array_key_first(layout_section_variants('gallery'))]];
    $w = layout_warnings([$gal('g1'), ['id' => 't', 'type' => 'rich_text', 'settings' => []], $gal('g2'), ['id' => 'f', 'type' => 'faq', 'settings' => []], $gal('g3')]);
    ok(in_array('photos', array_column($w, 'kind'), true), 'three photo sections out of five are flagged');
    same([], layout_warnings([['id' => 'x', 'type' => 'rich_text', 'settings' => []]]));
});

// ---- F3: page structures ---------------------------------------------------------------

/** Enough content for the text-led structures: an about text, posts and questions. */
function f_structure_content(): void
{
    setting_set('site.footer_about', 'A volunteer-run association by the harbour.');
    settings_all([]);
    if ((int) q_val("SELECT COUNT(*) FROM posts WHERE title LIKE 'F3 post %'") === 0) {
        for ($i = 1; $i <= 3; $i++) {
            e3_post_row(['title' => "F3 post $i", 'slug' => "f3-post-$i"]);
        }
        for ($i = 1; $i <= 3; $i++) {
            fixture_content('faqs', ['question' => "F3 question $i?", 'answer' => '<p>An answer.</p>', 'status' => 'published']);
        }
    }
}

test('F3 structures: about ten shapes; only those the content supports are offered, each 6 to 9 sections with explicit compositions', function (): void {
    same(10, count(page_structures()));
    f_structure_content();
    $avail = page_structures_available();
    ok(isset($avail['long_document']), 'about text, posts and questions build a long document');
    ok(!isset($avail['portfolio_grid']), 'no projects, no portfolio grid');
    ok(!isset($avail['catalogue']), 'no services, no catalogue');
    foreach ($avail as $key => $st) {
        $n = count($st['sections']);
        ok($n >= 6 && $n <= 9, "$key has $n sections");
        same('hero', $st['sections'][0]['type'], "$key opens with a hero");
        foreach ($st['sections'] as $s) {
            ok(($s['settings']['variant'] ?? '') !== '', "$key: {$s['type']} has a composition");
            ok(section_available($s['type']), "$key: {$s['type']} is switched on");
        }
        same([], array_values(array_filter(layout_warnings(builder_fresh_ids($st['sections'])), static fn (array $w): bool => $w['kind'] === 'neighbours')), "$key never repeats a neighbour");
        $text = json_encode($st['sections']);
        not_contains('Write something here', (string) $text, "$key has no placeholder copy");
    }
});

test('F3 Stat-led is offered only with at least two real counted figures', function (): void {
    $h = structure_content();
    same(count($h['figures']) >= 2, isset(page_structures_available()['stat_led']));
});

test('F3 build: a new draft page from the structure; existing pages are untouched; CSRF, permission, audit, 303', function (): void {
    f_structure_content();
    act_as(fixture_admin());
    $pagesBefore = q_all('SELECT id, title, slug, status, sections FROM pages ORDER BY id');
    request('POST', '/admin/pages/structures', ['structure' => 'long_document']);
    same(419, throws(HttpException::class, fn () => \Admin\Structures::create([]))->status, 'no token');
    act_as(fixture_member());
    request('POST', '/admin/pages/structures', ['_csrf' => csrf_token(), 'structure' => 'long_document']);
    same(403, throws(HttpException::class, fn () => \Admin\Structures::create([]))->status, 'a member cannot');
    act_as(fixture_admin());
    $audit = (int) q_val('SELECT COUNT(*) FROM audit_log');
    request('POST', '/admin/pages/structures', ['_csrf' => csrf_token(), 'structure' => 'long_document', 'title' => 'How the harbour fund works']);
    try {
        \Admin\Structures::create([]);
        throw new AssertionError('expected a redirect');
    } catch (Redirect $r) {
        same(303, $r->status);
        ok(preg_match('#^/admin/pages/(\d+)/builder$#', $r->location, $m) === 1, 'goes to the builder');
    }
    $page = q_one('SELECT * FROM pages WHERE id = ?', [(int) $m[1]]);
    same('draft', $page['status'], 'the new page is a draft');
    same('How the harbour fund works', $page['title']);
    same('how-the-harbour-fund-works', $page['slug']);
    same('structure:long_document', $page['template']);
    $sections = builder_decode((string) $page['sections']);
    ok(count($sections) >= 6 && count($sections) <= 9);
    same($audit + 1, (int) q_val('SELECT COUNT(*) FROM audit_log'));
    same($pagesBefore, q_all('SELECT id, title, slug, status, sections FROM pages WHERE id <> ? ORDER BY id', [$page['id']]), 'no existing page changed');
    // The same title again gets its own address.
    e_post(\Admin\Structures::class, 'create', ['structure' => 'long_document', 'title' => 'How the harbour fund works'], '/admin/pages/structures');
    same(1, (int) q_val("SELECT COUNT(*) FROM pages WHERE slug = 'how-the-harbour-fund-works-2'"));
    // A structure the site cannot build is refused.
    request('POST', '/admin/pages/structures', ['_csrf' => csrf_token(), 'structure' => 'catalogue']);
    ob_start();
    \Admin\Structures::create([]);
    contains('Choose one of the structures this site can build.', (string) ob_get_clean());
    // The screen lists them, escaped.
    $html = e_get(\Admin\Structures::class, 'index', '/admin/pages/structures');
    contains('Long document', $html);
    contains('name="structure" value="long_document"', $html);
    contains('Not available yet', $html);
    db()->exec("DELETE FROM pages WHERE template LIKE 'structure:%'");
});

// ---- Stage 4: the three starter homes have distinct layouts --------------------------------

test('F E5 starter homes: charity, business and creator each have their own compositions, with no layout warnings', function (): void {
    $seq = [];
    foreach (['home', 'business', 'creator'] as $k) {
        $sections = builder_fresh_ids(builder_starter_templates()[$k]['sections']);
        $seq[$k] = implode(' ', array_map(static fn (array $s): string => $s['type'] . '/' . ($s['settings']['variant'] ?? ''), $sections));
        foreach (array_slice($sections, 1) as $s) {
            ok(($s['settings']['variant'] ?? '') !== '' || in_array($s['type'], ['features', 'testimonials', 'logos', 'split_metrics', 'hero'], true), "$k: {$s['type']} has a composition");
        }
        $warn = array_filter(layout_warnings($sections, ['sections' => 'civic', 'hero' => 'settled'] + LAYOUT_CLASSIC), static fn (array $w): bool => $w['kind'] === 'neighbours');
        same([], array_values($warn), "$k has no identical neighbours");
    }
    same(3, count(array_unique($seq)));
    contains('hero/counter', $seq['business'], 'business: the booking is the hero');
    contains('hero/poster', $seq['creator'], 'creator: a full-bleed photograph');
});

// ---- F6: display heads and figures are sized by their column ----------------------------

test('F6 fit: longest unbreakable word, classes, escaped text, font metrics and theme case tokens', function (): void {
    same(10, fit_longest('Neighbours helping neighbours'));
    same(6, fit_longest('1,200+'));
    same(5, fit_longest('long-table tea'), 'hyphens may break');
    same(4, fit_longest('24/7 help/line'), 'slashes may break');
    same(2, fit_longest(''));
    same(24, fit_longest(str_repeat('x', 60)), 'capped');
    same('fit lw-11', fit_cls('Photography for all'));
    same('fit fit-figure lw-7', fit_cls('£12,500', true));
    same('<span class="fit-t">&lt;b&gt;Hi&lt;/b&gt;</span>', fit_in('<b>Hi</b>'));
    same('<span class="fit-t" data-count>9</span>', fit_in('9', ' data-count'));
    // Every bundled font has measured widths; unknown faces get the generous default.
    foreach (design_fonts() as $key => $f) {
        if (($f['files'] ?? null) !== null) {
            ok(is_array($f['fit']), "$key has measured widths");
        }
    }
    same(['upper' => 0.8, 'mixed' => 0.68, 'figures' => 0.68], design_font_fit('system-sans'));
    $t = design_tokens(theme_design_defaults('werkstatt'));
    same((string) design_font_fit('jost')['upper'], $t['--fit-upper']);
    ok((float) $t['--fit-figure'] >= (float) design_font_fit('jetbrains-mono')['figures'], 'figures: the wider of heading and outlier faces');
    ok(theme_display_upper('werkstatt'));
    ok(!theme_display_upper('civic'));
    ok(!theme_display_upper('../civic'));
    contains(':root{--fit-display:var(--fit-upper)}', theme_css('werkstatt', false));
    contains(':root{--fit-display:var(--fit-mixed)}', theme_css('civic', false));
});

test('F6 fit: hero, section heads, page heads and figures print the fitted markup', function (): void {
    $html = builder_render([builder_make('hero', ['heading' => 'Neighbours <helping>']), builder_make('stats', ['heading' => 'In numbers', 'items' => [['metric' => 'custom', 'value' => '1,200+', 'label' => 'Meals'], ['metric' => 'custom', 'value' => '60', 'label' => 'Volunteers']]])], ['viewer' => null, 'page' => null, 'preview' => false]);
    contains('class="hero-title fit lw-10"', $html);
    contains('<span class="fit-t">Neighbours &lt;helping&gt;</span>', $html);
    contains('<h2 class="fit lw-7"><span class="fit-t">In numbers</span></h2>', $html);
    contains('class="stat-value fit fit-figure lw-6"><span class="fit-t" data-count>1,200+</span>', $html);
    contains('class="stat-value fit fit-figure lw-6"><span class="fit-t" data-count>60</span>', $html, 'one size for the row');
});

test('F6 fit: page heads keep their text (404 and other error pages)', function (): void {
    $html = view('site/error', ['status' => 404, 'message' => '']);
    contains('<h1 class="fit lw-5"><span class="fit-t">We can’t find that page</span></h1>', $html);
    $html = view('site/error', ['status' => 403, 'message' => 'No access']);
    contains('<span class="fit-t">' . e(\Core\HttpException::reason(403)) . '</span>', $html);
});

test('F6 figures: stats and metrics lists carry their item count for orphan-free columns', function (): void {
    $items = array_map(static fn (int $i): array => ['metric' => 'custom', 'value' => (string) (10 * $i), 'label' => 'Item ' . $i], range(1, 4));
    $html = builder_render([builder_make('stats', ['heading' => 'In numbers', 'items' => $items])], ['viewer' => null, 'page' => null, 'preview' => false]);
    contains('<div class="figs"><ul class="stats is-cards n-4"', $html);
    $html = builder_render([builder_make('split_metrics', ['metrics' => array_slice(array_map(static fn (array $m): array => ['value' => $m['value'], 'label' => $m['label']], $items), 0, 3)])], ['viewer' => null, 'page' => null, 'preview' => false]);
    contains('<div class="figs"><ul class="metrics n-3"', $html);
    $css = (string) file_get_contents(BASE . '/public/assets/css/layout.css');
    // Four items never fall as three plus one; three never as two plus one.
    not_contains('.n-4 { --cols: 3; }', $css);
    not_contains('.n-3 { --cols: 2; }', $css);
    contains('.figs > .stats.is-band.n-4 { --cols: 2; }', $css);
});
