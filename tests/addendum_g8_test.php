<?php
declare(strict_types=1);

// Addendum G stage 4: G6 choose your country, G7 the public member check,
// G8 demo chapters, chapter page wording and per-currency totals.

use Core\HttpException;
use Core\Redirect;

/** Two countries with chapters, a newer global post/event and an older one of each country. */
function g8_world(): array
{
    g_reset();
    q('DELETE FROM posts');
    q('DELETE FROM events');
    $_COOKIE = [];
    setting_set('header.country_chooser', false);
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    $lagos = g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['parent_id' => (string) $ng]);
    $gh = g_chapter('Ghana', 'national', ['country' => 'GH']);
    g_chapter('Draft land', 'national', ['country' => 'KE'], ['status' => 'draft']);
    $cat = (string) q_val("SELECT id FROM categories WHERE slug = 'news'");
    $post = static fn (string $t, string $when, ?int $ch): int => fixture_content('posts', ['title' => $t, 'category_id' => $cat, 'status' => 'published', 'publish_at' => local_in($when), 'visibility' => 'public'] + ($ch !== null ? ['chapter_id' => (string) $ch] : []));
    $post('Global newest', '-1 day', null);
    $post('Ghana news', '-3 days', $gh);
    $post('Lagos news', '-5 days', $lagos);
    $event = static fn (string $t, string $when, ?int $ch): int => fixture_content('events', ['title' => $t, 'start_at' => local_in($when), 'timezone' => 'Europe/London', 'status' => 'published', 'visibility' => 'public'] + ($ch !== null ? ['chapter_id' => (string) $ch] : []));
    $event('Global soonest', '+1 day', null);
    $event('Ghana meetup', '+3 days', $gh);
    $event('Lagos town hall', '+9 days', $lagos);
    return ['ng' => $ng, 'lagos' => $lagos, 'gh' => $gh];
}

/** Titles in the order they appear in the HTML. */
function g8_order(string $html, array $titles): array
{
    $pos = [];
    foreach ($titles as $t) {
        $p = strpos($html, $t);
        if ($p !== false) {
            $pos[$t] = $p;
        }
    }
    asort($pos);
    return array_keys($pos);
}

/** POST /country with a token; returns the redirect target. */
function g8_choose(array $post): string
{
    request('POST', '/country', $post + ['_csrf' => csrf_token()]);
    try {
        \Site\Country::choose([]);
    } catch (Redirect $r) {
        return $r->location;
    }
    throw new AssertionError('expected a redirect');
}

test('G6 off by default: no chooser, the cookie is ignored, /country is 404', function (): void {
    g8_world();
    same(false, country_chooser_on());
    $_COOKIE[VISITOR_COUNTRY_COOKIE] = 'NG';
    same(null, visitor_country(), 'ignored while off');
    same(null, site_chrome()['country']);
    $html = g_page(\Site\Posts::class, 'index_news', '/news');
    same(['Global newest', 'Ghana news', 'Lagos news'], g8_order($html, ['Global newest', 'Ghana news', 'Lagos news']), 'date order');
    $e = throws(HttpException::class, static fn () => g8_choose(['country' => 'NG']));
    same(404, $e->status);
});

test('G6 the chooser offers only countries with published chapters; choosing, clearing and PRG', function (): void {
    g8_world();
    setting_set('header.country_chooser', true);
    same(['GH' => 'Ghana', 'NG' => 'Nigeria'], country_chooser_options(), 'Kenya has only a draft chapter');
    $c = site_chrome()['country'];
    ok($c !== null && $c['current'] === null);
    // The header: a labelled select in a <details> form, working without JavaScript.
    request('GET', '/news');
    $html = g_page(\Site\Posts::class, 'index_news', '/news');
    contains('<details class="country-pick" data-country-pick>', $html);
    contains('<label for="hdr-country">Choose your country</label>', $html);
    contains('<select id="hdr-country" name="country"', $html);
    contains('<form class="country-panel" method="post" action="/country">', $html);
    contains('name="_csrf"', $html);
    contains('<input type="hidden" name="back" value="/news">', $html);
    // Phones: the same form in the menu (the header has no room beside the name), with its own ids.
    contains('<form class="country-nav" method="post" action="/country">', $html);
    contains('<label for="nav-country">Choose your country</label>', $html);
    // Choosing: a cookie, then back to the page (303 PRG).
    same('/news', g8_choose(['country' => 'ng', 'back' => '/news']));
    same('NG', $_COOKIE[VISITOR_COUNTRY_COOKIE] ?? null);
    same('NG', visitor_country());
    // Unknown codes, other sites and /country itself are refused as targets.
    same('/', g8_choose(['country' => 'ng', 'back' => 'https://evil.example/']));
    same('/', g8_choose(['country' => 'ng', 'back' => '//evil.example/']));
    same('/', g8_choose(['country' => 'ng', 'back' => '/country']));
    g8_choose(['country' => 'KE', 'back' => '/']);
    same('NG', visitor_country(), 'a country without published chapters is not taken');
    // CSRF first.
    request('POST', '/country', ['country' => 'GH']);
    $e = throws(HttpException::class, static fn () => \Site\Country::choose([]));
    same(419, $e->status);
    // Clearing (the button, or "All countries").
    same('/events', g8_choose(['country' => 'NG', 'clear' => '1', 'back' => '/events']));
    same(null, visitor_country());
    g8_choose(['country' => 'GH']);
    same('GH', visitor_country());
    g8_choose(['country' => '']);
    same(null, visitor_country());
    // A tampered cookie or a country that lost its chapters counts as no choice.
    $_COOKIE[VISITOR_COUNTRY_COOKIE] = 'xx<script>';
    same(null, visitor_country());
    $_COOKIE[VISITOR_COUNTRY_COOKIE] = 'KE';
    same(null, visitor_country());
    same([], visitor_country_chapter_ids());
});

test('G6 the chosen country comes first on /news, /events and the home sections; nothing is hidden', function (): void {
    $w = g8_world();
    setting_set('header.country_chooser', true);
    $_COOKIE[VISITOR_COUNTRY_COOKIE] = 'NG';
    $ids = visitor_country_chapter_ids();
    sort($ids);
    same([$w['ng'], $w['lagos']], $ids, 'the national chapter and the chapters below it');
    $news = g_page(\Site\Posts::class, 'index_news', '/news');
    same(['Lagos news', 'Global newest', 'Ghana news'], g8_order($news, ['Global newest', 'Ghana news', 'Lagos news']), 'Nigeria first, then the rest by date');
    contains('3 posts', $news, 'never a gate: every post is still listed');
    contains('Posts from Nigeria come first.', $news);
    contains('name="clear" value="1">Show in date order', $news);
    $events = g_page(\Site\Events::class, 'index', '/events');
    same(['Lagos town hall', 'Global soonest', 'Ghana meetup'], g8_order($events, ['Global soonest', 'Ghana meetup', 'Lagos town hall']));
    contains('Events from Nigeria come first.', $events);
    // A ?chapter= filter wins (its list is that chapter's own).
    $gh = g_page(\Site\Posts::class, 'index_news', '/news', [], ['chapter' => 'ghana']);
    not_contains('Posts from Nigeria come first', $gh);
    // Home page sections that list posts and events.
    $posts = \Sections\LatestPosts::data(['category' => 'all', 'count' => 3], []);
    same(['Lagos news', 'Global newest', 'Ghana news'], array_column($posts['posts'], 'title'));
    $ev = \Sections\UpcomingEvents::data(['count' => 3], []);
    same(['Lagos town hall', 'Global soonest', 'Ghana meetup'], array_column($ev['events'], 'title'));
    $feed = \Sections\ChapterFeed::data(['chapter' => '', 'include_local' => true, 'show' => 'both', 'count' => 3], []);
    same(['Lagos news', 'Ghana news'], array_column($feed['posts'], 'title'));
    same(['Lagos town hall', 'Ghana meetup'], array_column($feed['events'], 'title'));
    // With a small count the country's content takes the first places; the rest is a page away.
    same(['Lagos news'], array_column(\Sections\LatestPosts::data(['category' => 'all', 'count' => 1], [])['posts'], 'title'));
    // Ghana instead.
    $_COOKIE[VISITOR_COUNTRY_COOKIE] = 'GH';
    same(['Ghana news', 'Global newest', 'Lagos news'], array_column(\Sections\LatestPosts::data(['category' => 'all', 'count' => 3], [])['posts'], 'title'));
    // No choice: date order, as before.
    unset($_COOKIE[VISITOR_COUNTRY_COOKIE]);
    same(['Global newest', 'Ghana news', 'Lagos news'], array_column(\Sections\LatestPosts::data(['category' => 'all', 'count' => 3], [])['posts'], 'title'));
    same(['Global soonest', 'Ghana meetup', 'Lagos town hall'], array_column(\Sections\UpcomingEvents::data(['count' => 3], [])['events'], 'title'));
    not_contains('Posts from', g_page(\Site\Posts::class, 'index_news', '/news'));
});

test('G6 Design setting: super admin only, audited, the help names the cookie', function (): void {
    g8_world();
    $admin = fixture_admin();
    act_as($admin);
    $html = e_get(\Admin\Design::class, 'edit', '/admin/design');
    contains('action="/admin/design/country"', $html);
    contains('Add “Choose your country” to the header', $html);
    contains('no cookie banner is needed', $html);
    same('/admin/design#country', e_post(\Admin\Design::class, 'country', ['country_chooser' => '1'], '/admin/design/country'));
    same(true, country_chooser_on());
    ok((int) q_val("SELECT COUNT(*) FROM audit_log WHERE summary = 'country chooser on'") >= 1, 'audited');
    e_post(\Admin\Design::class, 'country', [], '/admin/design/country');
    same(false, country_chooser_on());
    act_as(fixture_admin('admin', ['content', 'pages_menus']));
    $e = throws(HttpException::class, static fn () => e_post(\Admin\Design::class, 'country', ['country_chooser' => '1'], '/admin/design/country'));
    same(403, $e->status);
    same(false, country_chooser_on());
});

/** A verified member with a number, living in Lagos, opted in or not. */
function g8_member(string $number, bool $optIn, string $validUntil = '+1 year', string $status = 'active'): int
{
    $uid = fixture_member($status);
    $mid = db_insert('members', ['user_id' => $uid, 'member_number' => $number, 'first_name' => 'Ada', 'last_name' => 'Check' . $uid,
        'card_code' => card_code_new(), 'card_valid_until' => (new DateTimeImmutable($validUntil))->format('Y-m-d'), 'verified_at' => utc_now(),
        'prefs' => json_encode(['newsletters' => false, 'public_check' => $optIn])]);
    [$loc] = geo_validate(['res_country' => 'NG', 'res_state' => G_LAGOS], 'res', member_location_configs(true)['residence']);
    member_locations_save($mid, ['residence' => $loc]);
    return $mid;
}

/** POST /verify; returns [status, location or html]. */
function g8_check(string $number, ?string $ip = null): array
{
    $_SERVER['REMOTE_ADDR'] = $ip ?? '203.0.113.7';
    request('POST', '/verify', ['number' => $number, '_csrf' => csrf_token()]);
    ob_start();
    try {
        \Site\Verify::check([]);
        return [200, (string) ob_get_clean()];
    } catch (Redirect $r) {
        ob_end_clean();
        return [303, $r->location];
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }
}

function g8_check_result(): string
{
    return e_get(\Site\Verify::class, 'index', '/verify');
}

test('G7 off by default; members opt in from their account (default off)', function (): void {
    g8_world();
    q('DELETE FROM rate_hits');
    setting_set('members', ['public_check' => false] + member_settings());
    same(false, member_settings()['public_check']);
    same(false, member_check_on());
    $e = throws(HttpException::class, static fn () => g8_check_result());
    same(404, $e->status);
    same(false, member_pref_defaults()['public_check'], 'members start opted out');
    // The account preference: shown only while the check is on; kept as is while it is off.
    $mid = g8_member('G8-0001', false);
    $uid = (int) q_val('SELECT user_id FROM members WHERE id = ?', [$mid]);
    act_as($uid);
    not_contains('name="public_check"', e_get(\Account\Account::class, 'preferences', '/account/preferences'));
    setting_set('members', ['public_check' => true] + member_settings());
    same(true, member_check_on());
    contains('name="public_check"', e_get(\Account\Account::class, 'preferences', '/account/preferences'));
    e_post(\Account\Account::class, 'preferencesSave', ['public_check' => '1'], '/account/preferences');
    same(true, member_pref(member_for_user($uid), 'public_check'));
    ok((int) q_val("SELECT COUNT(*) FROM audit_log WHERE summary = 'public member check allowed'") >= 1, 'consent audited');
    setting_set('members', ['public_check' => false] + member_settings());
    e_post(\Account\Account::class, 'preferencesSave', [], '/account/preferences');
    same(true, member_pref(member_for_user($uid), 'public_check'), 'saving while the check is off keeps the answer');
    // The membership setting (super admin screen).
    act_as(fixture_admin());
    $html = e_get(\Admin\MembershipSettings::class, 'edit', '/admin/settings/membership');
    contains('name="public_check"', $html);
});

test('G7 the check shows only name, current and chapter, and the same answer for unknown and not opted in', function (): void {
    $w = g8_world();
    q('DELETE FROM rate_hits');
    setting_set('members', ['public_check' => true] + member_settings());
    act_as(null);
    g8_member('G8-1001', true);
    g8_member('G8-1002', false);
    g8_member('G8-1003', true, '-1 day');
    g8_member('G8-1004', true, '+1 year', 'suspended');
    $form = g8_check_result();
    contains('<label for="mc-number">Member number</label>', $form);
    contains('action="/verify"', $form);
    contains('name="_csrf"', $form);
    contains('scan the QR code', $form);
    // Opted in and current.
    same([303, '/verify#result'], g8_check('g8-1001'));
    $html = g8_check_result();
    contains('Ada Check', $html);
    contains('Current', $html);
    contains('Lagos State', $html, 'the member\'s chapter');
    not_contains('card_code', $html);
    // The result is shown once (PRG).
    not_contains('Ada Check', g8_check_result());
    // Expired card: not current.
    g8_check('G8-1003');
    contains('Not current', g8_check_result());
    // Unknown, not opted in and a suspended account: one and the same answer.
    $answers = [];
    foreach (['G8-9999', 'G8-1002', 'G8-1004'] as $n) {
        same([303, '/verify#result'], g8_check($n), 'same redirect for ' . $n);
        $answers[] = str_replace($n, 'NUMBER', g8_check_result());
        same(['number' => $n, 'found' => false], $_SESSION['member_check'] ?? ['number' => $n, 'found' => false]);
    }
    same(1, count(array_unique(array_map(static fn (string $h): string => preg_replace('/name="_csrf" value="[^"]*"/', '', $h), $answers))), 'identical pages');
    contains('No public record', $answers[0]);
    not_contains('Ada', $answers[1]);
    // An empty number is a form error (not counted; 422 over HTTP, see the smoke test).
    [, $html] = g8_check('  ');
    contains('Enter a member number', $html);
    // CSRF.
    request('POST', '/verify', ['number' => 'G8-1001']);
    $e = throws(HttpException::class, static fn () => \Site\Verify::check([]));
    same(419, $e->status);
});

test('G7 rate limit: 10 checks an hour from one address, then 429 for every number', function (): void {
    g8_world();
    q('DELETE FROM rate_hits');
    setting_set('members', ['public_check' => true] + member_settings());
    g8_member('G8-2001', true);
    for ($i = 0; $i < MEMBER_CHECK_LIMIT; $i++) {
        same(303, g8_check('G8-X' . $i, '198.51.100.9')[0]);
    }
    [$st, $html] = g8_check('G8-2001', '198.51.100.9');
    ok($st !== 303, 'no result stored');
    contains('Too many checks', $html);
    not_contains('Ada Check', $html);
    same(303, g8_check('G8-2001', '198.51.100.10')[0], 'another address is not affected');
});

test('G8 charity demo: two national chapters and a local one, desks, a tagged post and event; removal takes them', function (): void {
    g_reset();
    $admin = fixture_admin();
    // The demo needs an empty site: run it on the test database the way the E5 tests do.
    if (demo_present()) {
        demo_remove();
    }
    q('DELETE FROM posts');
    q('DELETE FROM events');
    demo_seed_chapters($admin, ['meeting' => fixture_image_media($admin), 'wave' => fixture_image_media($admin), 'field' => fixture_image_media($admin)]);
    $rows = q_all('SELECT name, level, country_code, parent_id, currency, desk_body FROM branches ORDER BY sort');
    same(2, count(array_filter($rows, static fn (array $r): bool => $r['level'] === 'national')));
    $by = array_column($rows, null, 'name');
    same('GB', $by['Harbourside UK']['country_code']);
    same('IE', $by['Harbourside Ireland']['country_code']);
    same('EUR', $by['Harbourside Ireland']['currency']);
    same('local', $by['Cork Harbour']['level']);
    ok(trim(strip_tags((string) $by['Harbourside UK']['desk_body'])) !== '', 'a coordinator\'s desk');
    $cork = (int) q_val("SELECT id FROM branches WHERE slug = 'cork-harbour'");
    same(1, (int) q_val('SELECT COUNT(*) FROM posts WHERE chapter_id = ?', [$cork]));
    same(1, (int) q_val('SELECT COUNT(*) FROM events WHERE chapter_id = ?', [$cork]));
    // The local branches without a place are listed under their national chapter's country.
    $groups = chapters_by_country();
    same(['Harbourside UK', 'Harbourside Central', 'North Shore', 'Riverside'], array_column($groups['GB']['rows'], 'name'));
    same(['Harbourside Ireland', 'Cork Harbour'], array_column($groups['IE']['rows'], 'name'));
    ok(!isset($groups['~']));
    // The full charity demo has them, and removing the demo removes them.
    g_reset();
    q('DELETE FROM posts');
    q('DELETE FROM events');
    demo_load('charity', $admin);
    same(1, (int) q_val("SELECT COUNT(*) FROM branches WHERE slug = 'cork-harbour'"));
    same(2, (int) q_val("SELECT COUNT(*) FROM branches WHERE level = 'national'"));
    same((int) q_val("SELECT id FROM branches WHERE slug = 'harbourside-uk'"), (int) q_val("SELECT chapter_id FROM members WHERE first_name = 'Amara'"), 'UK members belong to the UK chapter');
    ok(member_pref(q_one("SELECT * FROM members WHERE first_name = 'Amara'"), 'public_check'), 'one demo member allows the public check');
    demo_remove();
    same(0, (int) q_val('SELECT COUNT(*) FROM branches'));
    same(0, (int) q_val("SELECT COUNT(*) FROM posts WHERE title = 'Letter from Cork Harbour'"));
    same(0, (int) q_val("SELECT COUNT(*) FROM events WHERE title = 'Twin-town harbour walk'"));
});

test('G8 chapter page: a plain sentence instead of a dot-joined meta line; empty blocks are left out', function (): void {
    g_reset();
    q('DELETE FROM posts');
    q('DELETE FROM events');
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    $plain = g_chapter('North Shore', 'local', [], ['region' => 'North Shore', 'slug' => 'north-shore']);
    $html = g_page(\Site\Chapters::class, 'show', '/chapters/north-shore', ['slug' => 'north-shore']);
    contains('A local branch in North Shore.', $html);
    not_contains(' · North Shore', $html);
    not_contains('No upcoming events right now', $html);
    not_contains('No news yet', $html);
    not_contains('id="events-h"', $html);
    $html = g_page(\Site\Chapters::class, 'show', '/chapters/nigeria', ['slug' => 'nigeria']);
    contains('A national branch in Nigeria.', $html);
    fixture_content('events', ['title' => 'Abuja picnic', 'start_at' => local_in('+3 days'), 'timezone' => 'Europe/London', 'status' => 'published', 'chapter_id' => (string) $ng]);
    contains('id="events-h"', g_page(\Site\Chapters::class, 'show', '/chapters/nigeria', ['slug' => 'nigeria']));
    // The Chapters section's rows layout uses separate meta items, never a middle dot.
    $src = (string) file_get_contents(BASE . '/templates/sections/chapters.php');
    not_contains("' · '", $src);
    contains(' and ', money_totals(['GBP' => 100, 'NGN' => 200]));
    not_contains('·', money_totals_html(['GBP' => 100, 'NGN' => 200]));
    unset($plain);
});
