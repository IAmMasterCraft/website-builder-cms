<?php
declare(strict_types=1);

// Addendum G stage 1: chapters (G1 chapters, G2 chapter pages and sections,
// G3 chapter content, G4 members' chapters and the chapter audiences).

use Core\HttpException;
use Core\Redirect;

const G_LAGOS = '05';
const G_IKEJA = '25011';
const G_KANO = '29';

/** Remove every chapter and the chapter settings (each test starts clean). */
function g_reset(): void
{
    q('UPDATE members SET chapter_id = NULL, chapter_override = 0');
    q('DELETE FROM admin_chapters'); // security review H1: chapters an admin is limited to cannot be deleted
    q('UPDATE branches SET parent_id = NULL');
    q('DELETE FROM branches');
    setting_set('chapters', []);
    setting_set('chapters.signature', null);
    setting_set('chapters.recalc', []);
    chapters_reset();
}

/** A chapter through the content model (with its place as form input). */
function g_chapter(string $name, string $level, array $place = [], array $extra = []): int
{
    $input = $extra + ['name' => $name, 'level' => $level, 'status' => 'published'];
    foreach ($place as $k => $v) {
        $input['place_' . $k] = $v;
    }
    $id = fixture_content('branches', $input);
    chapters_reset();
    return $id;
}

/** An active member living somewhere (residence saved the normal way). */
function g_member(string $cc, string $state = '', string $city = '', string $stateText = ''): int
{
    $uid = fixture_member();
    $mid = db_insert('members', ['user_id' => $uid, 'first_name' => 'Mem', 'last_name' => 'Ber' . $uid, 'prefs' => json_encode(['newsletters' => true])]);
    [$loc] = geo_validate(['res_country' => $cc, 'res_state' => $state, 'res_state_text' => $stateText, 'res_city' => $city], 'res', member_location_configs(true)['residence']);
    member_locations_save($mid, ['residence' => $loc]);
    return $mid;
}

function g_chapter_of(int $memberId): ?int
{
    $v = q_val('SELECT chapter_id FROM members WHERE id = ?', [$memberId]);
    return $v === null ? null : (int) $v;
}

/** Run a public GET handler and return its HTML. */
function g_page(string $class, string $method, string $uri, array $p = [], array $get = []): string
{
    request('GET', $uri, [], $get);
    ob_start();
    try {
        $class::$method($p);
    } finally {
        $html = (string) ob_get_clean();
    }
    return $html;
}

test('G1 migration: chapter columns, content and member chapters, chapter audiences', function (): void {
    foreach (['level', 'parent_id', 'country_code', 'admin1_code', 'admin2_code', 'coordinator_leader_id', 'desk_body', 'desk_photo_media_id'] as $col) {
        ok(q_val("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'branches' AND COLUMN_NAME = ?", [$col]) !== null, "branches.$col");
    }
    foreach (['posts', 'events', 'albums', 'downloads', 'leaders', 'members', 'contact_messages'] as $t) {
        ok(q_val("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'chapter_id'", [$t]) !== null, "$t.chapter_id");
    }
    ok(str_contains((string) q_val("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_items' AND COLUMN_NAME = 'applies_to'"), "'chapter'"));
    same('1', (string) q_val("SELECT 1 FROM schema_migrations WHERE version = '033_chapters.sql'"));
});

test('G1 an old branch keeps its slug, has no place, and /branches redirects to /chapters', function (): void {
    g_reset();
    // As a branch saved before the migration: only the old columns.
    q("INSERT INTO branches (name, slug, region, contact_person, status) VALUES ('Old Town', 'old-town', 'Old Town', 'Pat', 'published')");
    chapters_reset();
    $c = chapter_by_slug('old-town');
    ok($c !== null);
    same('local', $c['level']);
    same(null, chapter_place($c));
    same('Old Town', chapter_place_label($c), 'the typed area is shown until a place is set');
    same('/chapters/old-town', content_public_url('branch', $c));
    $r = throws(Redirect::class, static fn () => \Site\Chapters::legacy([]));
    same('/chapters', $r->location);
    same(301, $r->status);
    ok(in_array('chapters', RESERVED_SLUGS, true));
    ok(feature_for_path('/chapters/old-town') === 'branches' && feature_for_path('/admin/settings/chapters') === 'branches');
});

test('G1 validation: place depth follows the level, parents sit a level up, no loops', function (): void {
    g_reset();
    $type = content_type('branches');
    [, $e] = content_validate($type, ['name' => 'Nigeria', 'level' => 'national', 'place_country' => 'NG', 'place_state' => G_LAGOS, 'status' => 'published']);
    ok(isset($e['place_country']), 'a national chapter covers a whole country');
    [, $e] = content_validate($type, ['name' => 'Lagos', 'level' => 'state', 'place_country' => 'NG', 'place_state' => G_LAGOS, 'place_area' => G_IKEJA, 'status' => 'published']);
    ok(isset($e['place_country']), 'a state chapter has no local area');
    [, $e] = content_validate($type, ['name' => 'X', 'level' => 'local', 'place_country' => 'ZZ', 'status' => 'published']);
    ok(isset($e['place_country']), 'unknown country');
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    $lagos = g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['parent_id' => (string) $ng]);
    $ikeja = g_chapter('Ikeja', 'local', ['country' => 'NG', 'state' => G_LAGOS, 'area' => G_IKEJA], ['parent_id' => (string) $lagos]);
    [, $e] = content_validate($type, ['name' => 'Bad', 'level' => 'national', 'parent_id' => (string) $lagos, 'status' => 'published']);
    ok(isset($e['parent_id']), 'a national chapter cannot sit under a state one');
    $row = chapter_find($ng);
    [, $e] = content_validate($type, ['name' => 'Nigeria', 'level' => 'national', 'parent_id' => (string) $ikeja, 'place_country' => 'NG', 'status' => 'published'], $row);
    ok(isset($e['parent_id']), 'no loops through its own local chapters');
    [, $e] = content_validate($type, ['name' => 'Lagos State', 'level' => 'local', 'parent_id' => (string) $ng, 'place_country' => 'NG', 'place_state' => G_LAGOS, 'status' => 'published'], chapter_find($lagos));
    ok(isset($e['level']), 'cannot drop below its own local chapters');
    same([$lagos, $ikeja], array_slice(chapter_descendant_ids($lagos), 0, 2));
    same([(int) $lagos, (int) $ng], array_map(static fn (array $c): int => (int) $c['id'], chapter_ancestors(chapter_find($ikeja))));
    $tree = array_map(static fn (array $x): string => $x[1] . ':' . $x[0]['name'], chapter_tree());
    same(['0:Nigeria', '1:Lagos State', '2:Ikeja'], $tree);
    same('Ikeja, Lagos, Nigeria', chapter_place_label(chapter_find($ikeja)));
});

test('G4 a member gets the deepest published chapter for where they live', function (): void {
    g_reset();
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    $lagos = g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['parent_id' => (string) $ng]);
    $ikeja = g_chapter('Ikeja', 'local', ['country' => 'NG', 'state' => G_LAGOS, 'area' => G_IKEJA], ['parent_id' => (string) $lagos]);
    $kanoDraft = g_chapter('Kano State', 'state', ['country' => 'NG', 'state' => G_KANO], ['parent_id' => (string) $ng, 'status' => 'draft']);
    same($lagos, g_chapter_of(g_member('NG', G_LAGOS)), 'Lagos State, Nigeria gives the Lagos State chapter');
    same($ikeja, g_chapter_of(g_member('NG', G_LAGOS, 'Ikeja')), 'the town typed by the member matches a local area by name');
    same($ng, g_chapter_of(g_member('NG', G_KANO)), 'a draft chapter is skipped: the national one');
    same($ng, g_chapter_of(g_member('NG')), 'country only');
    same(null, g_chapter_of(g_member('GH')), 'no chapter in Ghana');
    // Direct matching, with codes and with names typed for a country without lists.
    $index = chapter_match_index();
    same($ikeja, chapter_match(['country_code' => 'NG', 'admin1_code' => G_LAGOS, 'admin1_name' => 'Lagos', 'admin2_code' => G_IKEJA, 'admin2_name' => 'Ikeja'], $index));
    same($lagos, chapter_match(['country_code' => 'NG', 'admin1_code' => null, 'admin1_name' => 'Lagos State'], $index), 'typed "Lagos State" matches by name');
    same(null, chapter_match(null, $index));
    unset($kanoDraft);
});

test('G4 admins override a member’s chapter; recalculation keeps it; automatic again on request', function (): void {
    g_reset();
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    $gb = g_chapter('United Kingdom', 'national', ['country' => 'GB']);
    $m = g_member('NG', G_LAGOS);
    same($ng, g_chapter_of($m));
    member_chapter_set($m, $gb);
    same($gb, g_chapter_of($m));
    same('1', (string) q_val('SELECT chapter_override FROM members WHERE id = ?', [$m]));
    member_chapter_refresh($m);
    same($gb, g_chapter_of($m), 'a refresh never undoes an admin’s choice');
    chapters_recalc_request();
    while (!chapters_recalc_batch(2)[1]) {
    }
    same($gb, g_chapter_of($m), 'nor does the background recalculation');
    member_chapter_set($m, null);
    same($ng, g_chapter_of($m), 'back to automatic');
    // An overridden chapter that is deleted falls back to automatic.
    member_chapter_set($m, $gb);
    content_delete(content_type('branches'), $gb);
    chapters_reset();
    same(null, g_chapter_of($m), 'the foreign key clears it');
    while (!chapters_recalc_batch(2)[1]) {
    }
    same($ng, g_chapter_of($m));
    same('0', (string) q_val('SELECT chapter_override FROM members WHERE id = ?', [$m]));
});

test('G4 chapter changes recalculate members in background batches, restarting on a new change', function (): void {
    g_reset();
    $members = [];
    for ($i = 0; $i < 5; $i++) {
        $members[] = g_member('NG', G_LAGOS);
    }
    foreach ($members as $m) {
        same(null, g_chapter_of($m));
    }
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    ok(chapters_recalc_pending(), 'adding a chapter with a place asks for a recalculation');
    [$n, $done] = chapters_recalc_batch(2);
    ok(!$done, 'first batch of two');
    ok(chapters_recalc_state()['cursor'] > 0);
    // A second chapter arrives half way: the run starts again from the first member.
    $lagos = g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['parent_id' => (string) $ng]);
    same(0, chapters_recalc_state()['cursor'], 'restarted');
    $rounds = 0;
    do {
        [, $done] = chapters_recalc_batch(2);
        $rounds++;
    } while (!$done && $rounds < 50);
    ok(!chapters_recalc_pending());
    foreach ($members as $m) {
        same($lagos, g_chapter_of($m));
    }
    // Saving a chapter without changing any place asks for nothing.
    $type = content_type('branches');
    $row = chapter_find($ng);
    [$data] = content_validate($type, ['name' => 'Nigeria', 'level' => 'national', 'place_country' => 'NG', 'description' => '<p>New words</p>', 'status' => 'published'], $row);
    content_save($type, $data, [], $ng);
    ok(!chapters_recalc_pending(), 'a description edit changes no member');
    // Unpublishing Lagos moves its members to Nigeria through the cron job.
    [$data] = content_validate($type, ['name' => 'Lagos State', 'level' => 'state', 'parent_id' => (string) $ng, 'place_country' => 'NG', 'place_state' => G_LAGOS, 'status' => 'draft'], chapter_find($lagos));
    content_save($type, $data, [], $lagos);
    ok(chapters_recalc_pending());
    contains('member chapter(s) updated', cron_chapters_recalc());
    foreach ($members as $m) {
        same($ng, g_chapter_of($m));
    }
    ok(isset(cron_jobs_all()['chapters_recalc']));
    ok(in_array('chapters_recalc', feature_registry()['branches']['cron'], true));
});

test('G4 audiences: members of a chapter and its local chapters, for campaigns and dues', function (): void {
    g_reset();
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    $lagos = g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['parent_id' => (string) $ng]);
    $inLagos = g_member('NG', G_LAGOS);
    $inKano = g_member('NG', G_KANO);
    $inGhana = g_member('GH');
    [$a, $e] = audience_validate(['audience_type' => 'chapter', 'audience_chapter' => (string) $ng]);
    same([], $e);
    $emails = array_column(audience_resolve($a, false)['recipients'], 'email');
    $email = static fn (int $mid): string => (string) q_val('SELECT u.email FROM users u JOIN members m ON m.user_id = u.id WHERE m.id = ?', [$mid]);
    ok(in_array($email($inLagos), $emails, true) && in_array($email($inKano), $emails, true), 'Nigeria includes Lagos State members');
    ok(!in_array($email($inGhana), $emails, true));
    [$a] = audience_validate(['audience_type' => 'chapter', 'audience_chapter' => (string) $lagos]);
    same([$email($inLagos)], array_column(audience_resolve($a, false)['recipients'], 'email'));
    contains('Members of Lagos State', audience_label($a));
    [, $e] = audience_validate(['audience_type' => 'chapter', 'audience_chapter' => '999999']);
    ok(isset($e['audience']));
    ok(isset(audience_choices()['types']['chapter']), 'offered while chapters are on');
    // Dues: an item that applies to a chapter's members.
    [$cond, $params] = payment_item_audience_sql(['applies_to' => 'chapter', 'applies_value' => (string) $ng]);
    same(2, (int) q_val("SELECT COUNT(*) FROM members m JOIN users u ON u.id = m.user_id WHERE $cond AND m.id IN (?, ?, ?)", [...$params, $inLagos, $inKano, $inGhana]));
    ok(payment_item_has_audience(['applies_to' => 'chapter', 'amount_minor' => 500]));
    contains('Members of Nigeria', payment_item_applies_label(['applies_to' => 'chapter', 'applies_value' => (string) $ng]));
    ok(isset(payment_applies_options()['chapter']));
    $features = setting('features');
    setting_set('features', ['branches' => false] + (is_array($features) ? $features : []));
    ok(!isset(audience_choices()['types']['chapter']) && !isset(payment_applies_options()['chapter']), 'hidden while chapters are off');
    setting_set('features', $features);
});

test('G3 content gets an optional chapter; lists filter by chapter; a chapter is kept while the feature is off', function (): void {
    g_reset();
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    $lagos = g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['parent_id' => (string) $ng]);
    $cat = (string) q_val("SELECT id FROM categories WHERE slug = 'news'");
    $p1 = fixture_content('posts', ['title' => 'Lagos clean-up day', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => (string) $lagos]);
    $p2 = fixture_content('posts', ['title' => 'Global annual report', 'category_id' => $cat, 'status' => 'published']);
    same((string) $lagos, (string) q_val('SELECT chapter_id FROM posts WHERE id = ?', [$p1]));
    same(null, q_val('SELECT chapter_id FROM posts WHERE id = ?', [$p2]), 'no chapter = global');
    [, $e] = content_validate(content_type('posts'), ['title' => 'x', 'category_id' => $cat, 'chapter_id' => '999999']);
    ok(isset($e['chapter_id']), 'an unknown chapter is refused');
    foreach (['events', 'albums', 'downloads', 'leaders'] as $k) {
        ok(content_field(content_type($k), 'chapter_id') !== null, "$k has a chapter");
    }
    // News list: ?chapter=nigeria covers its local chapters.
    $f = chapter_filter('nigeria');
    same([$ng, $lagos], $f[1]);
    $titles = array_column(posts_public('news', ['chapter_ids' => $f[1]], 20, 0)['rows'], 'title');
    same(['Lagos clean-up day'], $titles);
    same(null, chapter_filter('no-such-chapter'));
    $html = g_page(\Site\Posts::class, 'index_news', '/news', [], ['chapter' => 'lagos-state']);
    contains('Lagos clean-up day', $html);
    not_contains('Global annual report', $html);
    contains('aria-label="Branch"', $html, 'chapter chips in the owner’s word');
    $ev = fixture_content('events', ['title' => 'Ikeja meetup', 'start_at' => local_in('+5 days'), 'timezone' => 'Europe/London', 'status' => 'published', 'chapter_id' => (string) $lagos]);
    fixture_content('events', ['title' => 'Global webinar', 'start_at' => local_in('+6 days'), 'timezone' => 'Europe/London', 'status' => 'published']);
    $html = g_page(\Site\Events::class, 'index', '/events', [], ['chapter' => 'nigeria']);
    contains('Ikeja meetup', $html);
    not_contains('Global webinar', $html);
    // Chapter pages: own content first, then global only when the owner says so.
    same(['Lagos clean-up day'], array_column(chapter_posts([$lagos], null, 4, false), 'title'));
    same(['Lagos clean-up day', 'Global annual report'], array_slice(array_column(chapter_posts([$lagos], null, 4, true), 'title'), 0, 2));
    same(['Ikeja meetup'], array_column(chapter_events([$lagos], null, 4, false), 'title'));
    $withGlobal = array_column(chapter_events([$lagos], null, 50, true), 'title');
    same('Ikeja meetup', $withGlobal[0], 'its own event first');
    ok(in_array('Global webinar', $withGlobal, true), 'then the organisation’s');
    // Switched off: saving a post keeps its chapter.
    $features = setting('features');
    setting_set('features', ['branches' => false] + (is_array($features) ? $features : []));
    $type = content_type('posts');
    [$data] = content_validate($type, ['title' => 'Lagos clean-up day (edited)', 'category_id' => $cat, 'status' => 'published'], content_find($type, $p1));
    ok(!array_key_exists('chapter_id', $data));
    content_save($type, $data, [], $p1);
    same((string) $lagos, (string) q_val('SELECT chapter_id FROM posts WHERE id = ?', [$p1]));
    same(null, chapter_filter('lagos-state'), 'no chapter filter while off');
    setting_set('features', $features);
    unset($ev);
});

test('G2 /chapters lists published chapters by country with search and a country filter', function (): void {
    g_reset();
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG'], ['email' => 'ng@example.test']);
    g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['parent_id' => (string) $ng, 'meeting_venue' => 'Tafawa Balewa Square']);
    g_chapter('United Kingdom', 'national', ['country' => 'GB']);
    g_chapter('Hidden draft', 'national', ['country' => 'GH'], ['status' => 'draft']);
    g_chapter('Old Town', 'local');
    $html = g_page(\Site\Chapters::class, 'index', '/chapters');
    contains('<h1', $html);
    contains('>Nigeria</h2>', $html);
    contains('>United Kingdom</h2>', $html);
    contains('Other branches', $html, 'chapters without a place are listed last');
    not_contains('Hidden draft', $html);
    ok(strpos($html, '>Nigeria</h2>') < strpos($html, '>United Kingdom</h2>'), 'countries in alphabetical order');
    contains('id="lagos-state"', $html, 'old #slug anchors still land');
    contains('href="/chapters/lagos-state"', $html);
    $html = g_page(\Site\Chapters::class, 'index', '/chapters', [], ['q' => 'balewa']);
    contains('Lagos State', $html);
    not_contains('United Kingdom</h2>', $html);
    contains('1 branch found', $html);
    $html = g_page(\Site\Chapters::class, 'index', '/chapters', [], ['country' => 'GB']);
    contains('United Kingdom', $html);
    not_contains('Lagos State', $html);
    // The owner's word.
    setting_set('chapters', ['word' => 'chapters']);
    $html = g_page(\Site\Chapters::class, 'index', '/chapters');
    contains('>Chapters</span></h1>', $html);
    same('Chapters', menu_list_targets()['branches'][0]);
    same('/chapters', menu_list_targets()['branches'][1]);
    setting_set('chapters', []);
});

test('G2 a chapter page: place, parent, coordinator’s desk, leaders, events, news, local chapters, contact, join', function (): void {
    g_reset();
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    $group = fixture_content('leader-groups', ['name' => 'Coordinators ' . bin2hex(random_bytes(2))]);
    $leader = fixture_content('leaders', ['name' => 'Ada Coordinator', 'role_title' => 'Coordinator', 'group_id' => (string) $group, 'status' => 'published']);
    $photo = fixture_image_media();
    $lagos = g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], [
        'parent_id' => (string) $ng, 'coordinator_leader_id' => (string) $leader, 'email' => 'lagos@example.test', 'phone' => '+234 1 234',
        'meeting_venue' => 'First Saturday, Yaba', 'desk_body' => '<p>Welcome from the coordinator.</p>', 'desk_photo_media_id' => (string) $photo,
    ]);
    q('UPDATE leaders SET chapter_id = ? WHERE id = ?', [$lagos, $leader]);
    g_chapter('Ikeja', 'local', ['country' => 'NG', 'state' => G_LAGOS, 'area' => G_IKEJA], ['parent_id' => (string) $lagos]);
    $cat = (string) q_val("SELECT id FROM categories WHERE slug = 'news'");
    fixture_content('posts', ['title' => 'Lagos news item', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => (string) $lagos]);
    fixture_content('events', ['title' => 'Lagos town hall', 'start_at' => local_in('+4 days'), 'timezone' => 'Europe/London', 'status' => 'published', 'chapter_id' => (string) $lagos]);
    g_member('NG', G_LAGOS);
    $html = g_page(\Site\Chapters::class, 'show', '/chapters/lagos-state', ['slug' => 'lagos-state']);
    contains('Lagos State', $html);
    contains('Lagos, Nigeria', $html, 'place');
    contains('href="/chapters/nigeria"', $html, 'parent');
    contains('Coordinator’s desk', $html);
    contains('Welcome from the coordinator.', $html);
    contains('Ada Coordinator', $html, 'coordinator and leader');
    contains('Lagos town hall', $html);
    contains('Lagos news item', $html);
    contains('Local branches', $html);
    contains('href="/chapters/ikeja"', $html);
    contains('name="chapter" value="' . $lagos . '"', $html, 'contact form for the chapter');
    not_contains('lagos@example.test" name', $html);
    contains('href="/join?country=NG&amp;state=' . G_LAGOS . '"', $html, 'join with the country and state chosen');
    not_contains('<strong>Members</strong>', $html, 'no member count unless switched on');
    setting_set('chapters', ['member_count' => true]);
    $html = g_page(\Site\Chapters::class, 'show', '/chapters/lagos-state', ['slug' => 'lagos-state']);
    contains('<strong>Members</strong><span class="tabular">1</span>', $html, 'counted from real members');
    setting_set('chapters', []);
    // Heading order: h1 then h2 sections, h3 inside.
    preg_match_all('/<h([1-6])\b/', $html, $m);
    $levels = array_map('intval', $m[1]);
    for ($i = 1; $i < count($levels); $i++) {
        ok($levels[$i] <= $levels[$i - 1] + 1, 'no skipped heading level');
    }
    // No email: no form. Drafts and unknown slugs: 404.
    $html = g_page(\Site\Chapters::class, 'show', '/chapters/ikeja', ['slug' => 'ikeja']);
    not_contains('action="/contact"', $html);
    $e = throws(HttpException::class, static fn () => g_page(\Site\Chapters::class, 'show', '/chapters/nope', ['slug' => 'nope']));
    same(404, $e->status ?? $e->getCode());
    // Join opens with the chapter's place chosen.
    $html = g_page(\Site\Join::class, 'form', '/join', [], ['country' => 'NG', 'state' => G_LAGOS]);
    ok((bool) preg_match('/<option value="NG" selected>/', $html), 'country chosen');
    ok((bool) preg_match('/<option value="' . G_LAGOS . '" selected>/', $html), 'state chosen');
    $html = g_page(\Site\Join::class, 'form', '/join', [], ['country' => 'XX', 'state' => '<b>']);
    not_contains('<b>', $html);
});

test('G2 the chapter contact form reaches only the chapter’s own address', function (): void {
    g_reset();
    $lagos = g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['email' => 'lagos@example.test']);
    $draft = g_chapter('Draft chapter', 'local', [], ['email' => 'draft@example.test', 'status' => 'draft']);
    $before = (int) q_val('SELECT COALESCE(MAX(id), 0) FROM contact_messages');
    $post = static function (array $extra): string {
        $_SESSION = [];
        request('POST', '/contact', $extra + ['_csrf' => csrf_token(), 'name' => 'Visitor', 'email' => 'visitor@example.test', 'message' => 'Hello chapter',
            'return' => '/chapters/lagos-state', 'form_ts' => '', 'to' => 'attacker@example.test']);
        $ts = time() - 10;
        $_POST['form_ts'] = $ts . '.' . substr(app_sign('contact|' . $ts), 0, 32);
        try {
            \Site\Contact::send([]);
        } catch (Redirect $r) {
            return $r->location;
        }
        throw new AssertionError('expected a redirect');
    };
    $dir = capture_mail();
    try {
        same('/chapters/lagos-state#cf-name', $post(['chapter' => (string) $lagos]));
        $mails = captured($dir);
    } finally {
        mailer(null, true);
    }
    $msg = q_one('SELECT * FROM contact_messages WHERE id > ? ORDER BY id DESC LIMIT 1', [$before]);
    same((string) $lagos, (string) $msg['chapter_id']);
    contains('[Lagos State]', (string) $msg['subject']);
    same(1, count($mails), 'one email: to the chapter');
    ok((bool) preg_match('/^To: .*lagos@example\.test/m', $mails[0]), 'sent to the chapter’s address');
    not_contains('attacker@example.test', $mails[0], 'a posted address is ignored');
    ok(!isset($_SESSION['contact_errors']));
    // A draft chapter, an unknown one, or chapters switched off: refused.
    $post(['chapter' => (string) $draft]);
    ok(isset($_SESSION['contact_errors']['form']), 'draft chapter refused');
    $post(['chapter' => '999999']);
    ok(isset($_SESSION['contact_errors']['form']), 'unknown chapter refused');
    same(1, (int) q_val('SELECT COUNT(*) FROM contact_messages WHERE id > ?', [$before]), 'only the valid message was stored');
});

test('G2 builder sections: Chapters and Chapter news and events render with every composition', function (): void {
    g_reset();
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['parent_id' => (string) $ng]);
    $cat = (string) q_val("SELECT id FROM categories WHERE slug = 'news'");
    fixture_content('posts', ['title' => 'Section news item', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => (string) $ng]);
    foreach (['chapters', 'chapter_feed'] as $type) {
        ok(builder_section_class($type) !== null, "$type registered");
        same('branches', feature_for_section($type));
        $variants = layout_section_variants($type);
        ok(count($variants) >= 2);
        foreach (array_keys($variants) as $v) {
            $s = layout_with_variant(builder_new_section($type), $v);
            [, $errors] = builder_validate_settings($type, $s['settings']);
            same([], $errors, "$type.$v validates");
            $html = builder_render([$s], ['viewer' => null, 'page' => null, 'preview' => false]);
            contains('blk-' . str_replace('_', '-', $type), $html);
            contains('v-' . $v, $html);
        }
    }
    $s = builder_new_section('chapters');
    $html = builder_render([$s], ['viewer' => null, 'page' => null, 'preview' => false]);
    contains('href="/chapters/lagos-state"', $html);
    contains('action="/chapters"', $html, 'search box');
    $s['settings']['layout'] = 'grouped';
    $html = builder_render([$s], ['viewer' => null, 'page' => null, 'preview' => false]);
    contains('chapter-index-country', $html);
    $f = builder_new_section('chapter_feed');
    $f['settings']['chapter'] = (string) $ng;
    $html = builder_render([$f], ['viewer' => null, 'page' => null, 'preview' => false]);
    contains('Section news item', $html);
    contains('/news?chapter=nigeria', $html);
    [, $errors] = builder_validate_settings('chapter_feed', ['chapter' => '999999'] + builder_new_section('chapter_feed')['settings']);
    ok(isset($errors['chapter']), 'only existing chapters');
});

test('G1 admin: chapter form with place, settings screen, member override field, account card', function (): void {
    g_reset();
    $admin = fixture_admin();
    act_as($admin);
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    $html = g_page(\Admin\Content::class, 'edit', '/admin/branches/' . $ng . '/edit', ['type' => 'branches', 'id' => (string) $ng]);
    contains('name="place_country"', $html);
    ok((bool) preg_match('/<option value="NG" selected>/', $html), 'stored place shown');
    contains('name="parent_id"', $html);
    contains('Coordinator’s desk', $html);
    // "Update the lists" without JavaScript re-shows the form and saves nothing.
    request('POST', '/admin/branches', ['_csrf' => csrf_token(), 'name' => 'Refresh probe', 'level' => 'state', 'place_country' => 'NG', '_loc_refresh' => 'place', 'status' => 'published']);
    ob_start();
    \Admin\Content::store(['type' => 'branches']);
    $html = (string) ob_get_clean();
    contains('Lagos', $html, 'the state list for Nigeria');
    same(null, q_val("SELECT id FROM branches WHERE name = 'Refresh probe'"));
    // Settings: word, counts, global content; audited.
    $loc = e_post(\Admin\ChapterSettings::class, 'update', ['word' => 'groups', 'member_count' => '1'], '/admin/settings/chapters');
    same('/admin/settings/chapters', $loc);
    same(['word' => 'groups', 'member_count' => true, 'global_content' => false], chapter_settings());
    contains('chapters: word groups, member_count on', (string) q_val("SELECT summary FROM audit_log WHERE item_type = 'settings' ORDER BY id DESC LIMIT 1"));
    same('Groups', chapter_word());
    contains('/admin/settings/chapters', e_flat(admin_nav(current_user(true))));
    $html = e_get(\Admin\ChapterSettings::class, 'edit', '/admin/settings/chapters');
    contains('Groups settings', $html);
    e_post(\Admin\ChapterSettings::class, 'recalculate', [], '/admin/settings/chapters/recalculate');
    ok(chapters_recalc_pending());
    e_post(\Admin\ChapterSettings::class, 'update', ['word' => 'nonsense'], '/admin/settings/chapters');
    same('groups', chapter_settings()['word'], 'unknown words are refused');
    setting_set('chapters', []);
    // Only the super admin.
    act_as(fixture_admin('admin', ['content', 'members']));
    throws(HttpException::class, static fn () => e_get(\Admin\ChapterSettings::class, 'edit', '/admin/settings/chapters'));
    // Member edit page offers the override; the account shows the chapter.
    act_as($admin);
    $mid = g_member('NG', G_LAGOS);
    $html = g_page(\Admin\Members::class, 'edit', '/admin/members/' . $mid, ['id' => (string) $mid]);
    contains('name="chapter_choice"', $html);
    contains('Automatic (from where they live): Nigeria', $html);
    $uid = (int) q_val('SELECT user_id FROM members WHERE id = ?', [$mid]);
    q("UPDATE users SET status = 'active' WHERE id = ?", [$uid]);
    act_as($uid);
    $html = g_page(\Account\Account::class, 'home', '/account');
    contains('Your branch', $html);
    contains('Nigeria', $html);
    contains('Based on where you live', $html);
    act_as(null);
});
