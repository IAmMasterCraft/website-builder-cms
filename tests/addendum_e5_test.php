<?php
declare(strict_types=1);

// Addendum E5: starters and demo content. Each kind's install path (kind,
// three suggested themes, its own demo), the starter home pages (six to nine
// sections, the right ones leading), no invented figures, samples labelled
// in the admin, and "Remove all demo content" removing only what the demo
// created.

use Core\Redirect;

/** Every row of every recorded table: table => row key => hash of the row. */
function e5_rows(): array
{
    $out = [];
    foreach (demo_tables() as $t => $pk) {
        if (in_array($t, DEMO_UNTRACKED, true)) {
            continue;
        }
        $cols = implode(', ', array_map('db_ident', $pk));
        foreach (q_all('SELECT * FROM ' . db_ident($t) . " ORDER BY $cols") as $r) {
            $out[$t][demo_row_key($r, $pk)] = md5(json_encode($r, JSON_THROW_ON_ERROR));
        }
    }
    return $out;
}

/** @return array<string,?string> raw settings */
function e5_settings(): array
{
    $out = [];
    foreach (q_all('SELECT `key`, `value` FROM settings') as $r) {
        $out[(string) $r['key']] = $r['value'];
    }
    return $out;
}

/** The demo's own rows: table => [row key => true]. */
function e5_demo_keys(): array
{
    $out = [];
    foreach (q_all('SELECT table_name, row_key FROM demo_rows') as $r) {
        $out[(string) $r['table_name']][(string) $r['row_key']] = true;
    }
    return $out;
}

/** Sections of the home page, with the types in order. */
function e5_home_types(): array
{
    $home = (int) setting('home.page_id', 0);
    ok($home > 0, 'a home page is set');
    return array_column(builder_decode((string) q_val('SELECT sections FROM pages WHERE id = ?', [$home])), 'type');
}

/** No invented figures in any page the demo built: live metrics only, no proof counts or counters. */
function e5_assert_no_invented_figures(): void
{
    $ids = array_map('intval', array_keys(e5_demo_keys()['pages'] ?? []));
    ok($ids !== [], 'the demo built pages');
    foreach ($ids as $id) {
        foreach (builder_decode((string) q_val('SELECT sections FROM pages WHERE id = ?', [$id])) as $s) {
            $set = $s['settings'];
            if ($s['type'] === 'stats') {
                foreach ($set['items'] as $it) {
                    ok(($it['metric'] ?? 'custom') !== 'custom', 'stats use counts from the site, not typed-in numbers');
                }
            }
            ok(!in_array($s['type'], ['split_metrics', 'about_band'], true), 'no sections with typed-in figures');
            same('', (string) ($set['proof_count'] ?? ''), 'no proof count in a hero');
            if ($s['type'] === 'logos') {
                ok(!empty($set['sample']), 'demo partners are flagged as samples');
            }
        }
    }
    same(0, (int) q_val('SELECT COUNT(*) FROM testimonials WHERE id IN (' . implode(',', array_map('intval', array_keys(e5_demo_keys()['testimonials'] ?? [0 => true]))) . ') AND is_sample = 0'), 'demo testimonials are samples');
}

/** Render a controller action's page. */
function e5_get(string $class, string $method, array $params): string
{
    request('GET', '/');
    ob_start();
    try {
        $class::$method($params);
    } finally {
        $html = (string) ob_get_clean();
    }
    return $html;
}

/** Run a controller action that ends in a redirect. */
function e5_post(string $class, string $method, array $post): string
{
    request('POST', '/', $post + ['_csrf' => csrf_token()]);
    try {
        $class::$method([]);
    } catch (Redirect $r) {
        return $r->location;
    }
    throw new AssertionError('expected a redirect');
}

/** Load a kind's demo the way the installer does, check the basics, return the state before it. */
function e5_install_path(string $kind, int $admin): array
{
    if (demo_present()) {
        demo_remove(); // left over by an earlier failure in this file
    }
    $before = ['rows' => e5_rows(), 'settings' => e5_settings()];
    site_kind_apply($kind, true);
    same(3, count(theme_suggest($kind, '', '')), 'three suggested themes for ' . $kind);
    $page = view('install/content', ['step' => 'content', 'demo' => demo_kinds()[$kind]]);
    contains(e(demo_kinds()[$kind]['description']), $page);
    demo_load($kind, $admin);
    ok(demo_present());
    same($kind, demo_loaded_kind());
    $types = e5_home_types();
    ok(count($types) >= 6 && count($types) <= 9, $kind . ' starter home has 6 to 9 sections, got ' . count($types));
    same('hero', $types[0]);
    e5_assert_no_invented_figures();
    return $before;
}

/** After removal: every row from before is unchanged and every demo row is gone. */
/** The tests choose a kind before loading (as the installer does); later test files expect the fixture's settings back. */
function e5_restore_settings(array $before): void
{
    foreach (['site.kind', 'features', 'site.tagline'] as $key) {
        if (array_key_exists($key, $before['settings'])) {
            q('UPDATE settings SET `value` = ? WHERE `key` = ?', [$before['settings'][$key], $key]);
        } else {
            q('DELETE FROM settings WHERE `key` = ?', [$key]);
        }
    }
    settings_all([]);
}

function e5_assert_removed(array $before, array $demo, array $keep = []): void
{
    e5_restore_settings($before);
    $after = e5_rows();
    foreach ($before['rows'] as $t => $rows) {
        foreach ($rows as $k => $hash) {
            same($hash, $after[$t][$k] ?? null, "row $t/$k untouched");
        }
    }
    foreach ($demo as $t => $keys) {
        foreach (array_keys($keys) as $k) {
            if (!isset($keep[$t][$k])) {
                ok(!isset($after[$t][$k]), "demo row $t/$k removed");
            }
        }
    }
}

test('E5 business: install path, services with prices, hours with an exception, team with services, bookings, samples, contact page; removal', function (): void {
    $admin = fixture_admin();
    act_as($admin);
    $before = e5_install_path('business', $admin);
    $types = e5_home_types();
    same(['services', 'hours'], array_slice($types, 1, 2), 'services and hours lead the business home');
    $sids = array_map('intval', array_keys(e5_demo_keys()['services']));
    same(6, count($sids));
    $types = array_column(q_all('SELECT price_type FROM services WHERE id IN (' . implode(',', $sids) . ')'), 'price_type');
    foreach (['fixed', 'from', 'range', 'request'] as $pt) {
        ok(in_array($pt, $types, true), "a $pt price");
    }
    same(6, (int) q_val('SELECT COUNT(*) FROM services WHERE is_sample = 1 AND id IN (' . implode(',', $sids) . ')'));
    $loc = (int) array_key_first(e5_demo_keys()['business_locations']);
    ok(count(location_week_rows($loc)) > 0, 'weekly hours');
    same(1, (int) q_val('SELECT COUNT(*) FROM hours_exceptions WHERE location_id = ?', [$loc]), 'one exception');
    ok((int) q_val('SELECT COUNT(*) FROM leader_services WHERE service_id IN (' . implode(',', $sids) . ')') >= 3, 'team members offer services');
    $bookings = array_map('intval', array_keys(e5_demo_keys()['bookings']));
    same(3, count($bookings));
    $st = array_column(q_all('SELECT status FROM bookings WHERE id IN (' . implode(',', $bookings) . ')'), 'status');
    sort($st);
    same(['confirmed', 'new', 'replied'], $st);
    ok((int) q_val("SELECT COUNT(*) FROM testimonials WHERE is_sample = 1") >= 3, 'sample testimonials');
    $contact = q_one("SELECT * FROM pages WHERE slug = 'contact' AND id IN (" . implode(',', array_keys(e5_demo_keys()['pages'])) . ')');
    ok($contact !== null && in_array('contact', array_column(builder_decode((string) $contact['sections']), 'type'), true), 'a contact page with the contact form');
    same('Quayside Kitchen', setting('site.name'));
    ok(count(menu_tree('main')) >= 4, 'a main menu');
    // Labelled in the admin.
    ok(demo_row('services', $sids[0]));
    contains('badge sample', e5_get(Admin\Content::class, 'index', ['type' => 'services']));
    contains('badge sample', e5_get(Admin\Bookings::class, 'index', []));
    contains('badge sample', e5_get(Admin\Content::class, 'edit', ['type' => 'services', 'id' => (string) $sids[0]]));

    $demo = e5_demo_keys();
    $files = array_map(static fn (string $id): array => media_find((int) $id), array_keys($demo['media']));
    $r = demo_remove();
    ok($r['removed'] > 0 && $r['files'] === count($files));
    same([], array_filter($r['kept']));
    foreach ($files as $m) {
        ok(!is_file(BASE . '/storage/originals/' . $m['path']), 'demo files deleted');
    }
    e5_assert_removed($before, $demo);
    same($before['settings']['site.name'] ?? null, e5_settings()['site.name'] ?? null, 'the site name is back');
    ok(!demo_present());
});

test('E5 creator: install path, portfolio, two authors, an issue, a podcast with two generated episodes, subscribers; removal', function (): void {
    $admin = fixture_admin();
    act_as($admin);
    $before = e5_install_path('creator', $admin);
    $types = e5_home_types();
    same(['portfolio', 'latest_issue', 'latest_episodes'], array_slice($types, 1, 3), 'work, the latest issue and episodes lead the creator home');
    $demo = e5_demo_keys();
    ok(count($demo['portfolio_projects']) >= 4, 'portfolio projects');
    same(2, count($demo['authors']));
    same(1, count($demo['issues']));
    $issue = (int) array_key_first($demo['issues']);
    ok(count(issue_contents($issue)) >= 3, 'the issue has ordered contents');
    same(1, count($demo['podcast_shows']));
    same(2, count($demo['podcast_episodes']));
    foreach (array_keys($demo['podcast_episodes']) as $eid) {
        $ep = q_one('SELECT e.*, m.mime, m.size FROM podcast_episodes e JOIN media m ON m.id = e.audio_media_id WHERE e.id = ?', [(int) $eid]);
        ok($ep !== null && str_starts_with((string) $ep['mime'], 'audio/') && (int) $ep['size'] > 1000, 'episode audio is the generated file: ' . json_encode($ep));
        ok((int) $ep['duration_seconds'] > 10, 'episode duration read from the file');
    }
    $show = q_one('SELECT * FROM podcast_shows WHERE id = ?', [(int) array_key_first($demo['podcast_shows'])]);
    $xml = podcast_feed_xml($show, episodes_published((int) $show['id'], 100)['rows']);
    same(2, substr_count($xml, '<enclosure '));
    ok(count($demo['subscribers']) >= 2, 'subscribers');
    same(0, (int) q_val("SELECT COUNT(*) FROM users u WHERE u.id IN (" . implode(',', array_keys($demo['users'] ?? [0 => true])) . ')'), 'subscribers are not accounts');
    // The latest issue section renders the issue.
    $html = builder_render([builder_make('latest_issue')], ['viewer' => null, 'page' => null, 'preview' => false]);
    contains('The water issue', $html);

    $r = demo_remove();
    same([], array_filter($r['kept']));
    e5_assert_removed($before, $demo);
});

test('E5 charity: install path, nine-section home, live numbers only, sample logos and quotes; removal', function (): void {
    $admin = fixture_admin();
    act_as($admin);
    $before = e5_install_path('charity', $admin);
    $types = e5_home_types();
    same(9, count($types));
    ok(in_array('upcoming_events', $types, true) && in_array('latest_posts', $types, true));
    $logos = array_values(array_filter(builder_decode((string) q_val('SELECT sections FROM pages WHERE id = ?', [(int) setting('home.page_id')])), static fn (array $s): bool => $s['type'] === 'logos'))[0];
    $preview = builder_render([$logos], ['viewer' => null, 'page' => null, 'preview' => true]);
    contains('Sample logos', $preview);
    not_contains('Sample logos', builder_render([$logos], ['viewer' => null, 'page' => null, 'preview' => false]));
    $demo = e5_demo_keys();
    $r = demo_remove();
    same([], array_filter($r['kept']));
    e5_assert_removed($before, $demo);
});

test('E5 remove: the owner\'s content that uses demo rows keeps them; owner changes to settings stay; super admin, CSRF and audit', function (): void {
    $admin = fixture_admin();
    act_as($admin);
    $before = e5_install_path('creator', $admin);
    $demo = e5_demo_keys();
    // The owner's own content, some of it using demo rows.
    $mediaIds = array_map('intval', array_keys($demo['media']));
    $postsDemo = array_map('intval', array_keys($demo['posts']));
    $blog = (string) q_val("SELECT id FROM categories WHERE slug = 'blog'");
    $own = fixture_content('posts', ['title' => 'Owner post', 'category_id' => $blog, 'body' => '<p>Mine.</p>', 'status' => 'published', 'publish_at' => utc_now(), 'visibility' => 'public', 'cover_media_id' => (string) $mediaIds[0]], $admin);
    $ownPage = fixture_content('pages', ['title' => 'Owner page', 'status' => 'published', 'visibility' => 'public'], $admin);
    builder_initialise($ownPage, [builder_make('text_image', ['heading' => 'Mine', 'media_id' => $mediaIds[1]])], $admin);
    $member = fixture_member();
    [$commentId] = comment_add(q_one('SELECT * FROM users WHERE id = ?', [$member]), 'post', $postsDemo[0], 'A real comment', null);
    ok($commentId !== null);
    $menu = (int) q_val("SELECT id FROM menus WHERE id IN (" . implode(',', array_keys($demo['menus'])) . ') ORDER BY id LIMIT 1');
    $ownItem = db_insert('menu_items', ['menu_id' => $menu, 'label' => 'Owner link', 'target_type' => 'url', 'url' => 'https://example.com/', 'sort' => 99]);
    setting_set('site.tagline', 'The owner wrote this');
    $ownRows = e5_rows();

    // Only a super admin, with CSRF and a confirmation; audited.
    act_as(fixture_admin('admin', ['content']));
    throws(Throwable::class, fn () => e5_post(Admin\Demo::class, 'remove', ['confirm' => '1']));
    ok(demo_present());
    act_as($admin);
    request('POST', '/', ['confirm' => '1']);
    throws(Throwable::class, fn () => Admin\Demo::remove([]));
    same('/admin/settings/demo', e5_post(Admin\Demo::class, 'remove', []));
    ok(demo_present(), 'not removed without the confirmation tick');
    same('/admin/settings/demo', e5_post(Admin\Demo::class, 'remove', ['confirm' => '1']));
    ok((int) q_val("SELECT COUNT(*) FROM audit_log WHERE action = 'delete' AND item_type = 'demo'") >= 1, 'audited');

    $after = e5_rows();
    // Kept: the two media items, the demo post with a real comment, the menu holding the owner's link.
    ok(isset($after['media'][(string) $mediaIds[0]]) && isset($after['media'][(string) $mediaIds[1]]), 'media used by the owner kept');
    ok(isset($after['posts'][(string) $postsDemo[0]]), 'a demo post with a real comment kept');
    ok(isset($after['menus'][(string) $menu]), 'a demo menu holding the owner\'s link kept');
    ok(demo_row('posts', $postsDemo[0]), 'kept demo rows stay labelled as samples');
    // Everything of the owner's is exactly as it was.
    foreach ([['posts', $own], ['pages', $ownPage], ['comments', $commentId], ['menu_items', $ownItem], ['users', $member]] as [$t, $id]) {
        same($ownRows[$t][(string) $id], $after[$t][(string) $id] ?? null, "$t/$id untouched");
    }
    foreach ($before['rows'] as $t => $rows) {
        foreach ($rows as $k => $hash) {
            same($hash, $after[$t][$k] ?? null, "row $t/$k untouched");
        }
    }
    same('The owner wrote this', setting('site.tagline'), 'a setting the owner changed stays');
    same($before['settings']['site.name'] ?? null, e5_settings()['site.name'] ?? null, 'other settings go back');
    // Other demo rows are gone.
    $gone = array_diff(array_keys($demo['podcast_episodes']), array_keys($after['podcast_episodes'] ?? []));
    same(2, count($gone), 'unused demo rows removed');

    // Tidy up for later tests: the owner's rows, then the rest of the demo.
    q('DELETE FROM comments WHERE id = ?', [$commentId]);
    q('DELETE FROM menu_items WHERE id = ?', [$ownItem]);
    q('DELETE FROM posts WHERE id = ?', [$own]);
    q('DELETE FROM pages WHERE id = ?', [$ownPage]);
    $r = demo_remove();
    ok(!demo_present(), 'a second removal clears what is no longer used');
    same([], array_filter($r['kept']));
    e5_restore_settings($before);
});

test('E5 admin: Demo content screen, sidebar entry and help; bin/demo takes a kind', function (): void {
    $admin = fixture_admin();
    act_as($admin);
    if (demo_present()) {
        demo_remove();
    }
    $html = e5_get(Admin\Demo::class, 'show', []);
    contains('There is no demo content', $html);
    contains('/admin/settings/demo', json_encode(admin_nav(q_one('SELECT * FROM users WHERE id = ?', [$admin])), JSON_UNESCAPED_SLASHES));
    same('manager-guide/getting-started', help_slug_for_admin_path('/admin/settings/demo'));
    ok(is_file(BASE . '/docs/manager-guide/getting-started.md'));
    $src = (string) file_get_contents(BASE . '/bin/demo');
    contains('--kind=', $src);
    contains('demo_load(', $src);
});

test('E5 business and creator starter homes carry none of the charity default copy', function (): void {
    preg_match_all("/\\\$ph\\['(\\w+)'\\]/", (string) file_get_contents(__DIR__ . '/../src/lib/demo_kinds.php'), $m);
    $ph = array_fill_keys(array_unique($m[1]), 1);
    foreach (['business' => demo_business_home_sections($ph), 'creator' => demo_creator_home_sections($ph)] as $kind => $sections) {
        $text = json_encode($sections, JSON_THROW_ON_ERROR);
        foreach (['Membership', 'membership', 'neighbours', 'Become a member', 'volunteer'] as $word) {
            not_contains($word, $text, "$kind home contains charity copy: $word");
        }
    }
});
