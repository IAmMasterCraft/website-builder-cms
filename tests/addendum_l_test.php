<?php
declare(strict_types=1);

// Addendum L: page heads (L1), the page graph (L2), keeping items out (L3), the settings (L4),
// the check-up (L5), visit counts (L6), sitemap and IndexNow (L7), the assistant's tool (L8).

function l_page(array $set = []): int
{
    return db_insert('pages', $set + ['title' => 'L page', 'slug' => 'l-' . bin2hex(random_bytes(4)), 'body' => '<p>Words about it.</p>', 'status' => 'published', 'visibility' => 'public', 'template' => 'default']);
}

function l_html(callable $fn, string $uri): string
{
    parse_str((string) parse_url($uri, PHP_URL_QUERY), $get);
    request('GET', $uri, [], $get);
    return j_run($fn)['html'];
}

/** The graph in a page, by the last part of each @id. */
function l_graph(string $html): array
{
    if (!preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m)) {
        return [];
    }
    $out = [];
    foreach (json_decode($m[1], true, 64, JSON_THROW_ON_ERROR)['@graph'] as $n) {
        $out[substr($n['@id'], strpos($n['@id'], '#') + 1)] = $n;
    }
    return $out;
}

/** Run with settings that are put back afterwards. */
function l_with(array $settings, callable $fn): void
{
    $was = array_map(static fn (string $k): mixed => setting($k), array_combine(array_keys($settings), array_keys($settings)));
    foreach ($settings as $k => $v) {
        setting_set($k, $v);
    }
    try {
        $fn();
    } finally {
        foreach ($was as $k => $v) {
            setting_set($k, $v);
        }
    }
}

// ---- L1 ----------------------------------------------------------------------------------

test('L1 each page of a list stands for itself; filtered and empty pages are not listed', function (): void {
    $d = ['title' => 'News', 'canonical' => '/news', 'page' => 1, 'per' => 9, 'total' => 30, 'query' => []];
    same(['title' => 'News', 'canonical' => '/news', 'noindex' => false], seo_head($d));
    same(['title' => 'News, page 2', 'canonical' => '/news?page=2', 'noindex' => false], seo_head(['page' => 2] + $d));
    same('/news?category=fairs&page=2', seo_head(['page' => 2, 'query' => ['category' => 'fairs']] + $d)['canonical']);
    same('/services?category=A%20b', seo_head(['canonical' => '/services?category=A%20b', 'title' => 'x'])['canonical'], 'an address with a filter stays as it is');
    foreach (['when', 'tag', 'chapter'] as $k) {
        ok(seo_head(['query' => [$k => 'x']] + $d)['noindex'], $k);
    }
    ok(seo_head(['page' => 5] + $d)['noindex'], 'past the end');
    same(false, seo_head(['title' => 'A page', 'canonical' => '/a', 'page' => ['id' => 3]])['noindex'], 'a page row is not a page number');
});

test('L1 the head of a list page', function (): void {
    $html = l_html(static fn () => \Site\Posts::index_news([]), '/news');
    contains('<link rel="canonical" href="' . base_url('/news') . '">', $html);
    contains('content="max-image-preview:large"', $html);
    $html = l_html(static fn () => \Site\Posts::index_news([]), '/news?tag=nothing');
    contains('<meta name="robots" content="noindex">', $html);
    not_contains('rel="canonical"', $html);
    same([], l_graph($html), 'no markup for a page that asks not to be listed');
});

// ---- L2 ----------------------------------------------------------------------------------

test('L2 the home page describes the organisation with what is filled in, and nothing else', function (): void {
    l_with(['org.facts' => [], 'social' => [], 'contact.phone' => '', 'contact.email' => '', 'contact.address' => '', 'org.charity_number' => ''], function (): void {
        $org = l_graph(l_html(static fn () => \Site\Home::show([]), '/'))['organization'];
        same('Organization', $org['@type']);
        same([], array_intersect(array_keys($org), ['legalName', 'foundingDate', 'telephone', 'email', 'address', 'identifier', 'sameAs', 'areaServed', 'knowsAbout']));
    });
    l_with(['org.facts' => ['type' => 'NGO', 'legal_name' => 'Harbour Relief Ltd', 'founded' => '1998', 'about' => 'We "help" <people>.', 'areas' => ['Leeds'], 'topics' => ['Food aid'], 'profiles' => ['https://example.org/us']],
        'social' => ['x' => 'https://x.com/us', 'facebook' => ''], 'org.charity_number' => '123'], function (): void {
        $html = l_html(static fn () => \Site\Home::show([]), '/');
        $g = l_graph($html);
        $org = $g['organization'];
        same(['NGO', 'Harbour Relief Ltd', '1998', 'We "help" <people>.', ['Leeds'], ['Food aid'], ['https://x.com/us', 'https://example.org/us'], '123'],
            [$org['@type'], $org['legalName'], $org['foundingDate'], $org['description'], $org['areaServed'], $org['knowsAbout'], $org['sameAs'], $org['identifier']['value']]);
        same($org['@id'], $g['website']['publisher']['@id']);
        same($g['website']['@id'], $g['webpage']['isPartOf']['@id']);
        same(1, substr_count($html, 'application/ld+json'));
        not_contains('<people>', $html);
    });
    l_with(['org.facts' => ['type' => 'Person', 'legal_name' => 'x', 'founded' => '1998', 'areas' => ['Leeds']]], function (): void {
        $org = l_graph(l_html(static fn () => \Site\Home::show([]), '/'))['organization'];
        same('Person', $org['@type']);
        same([], array_intersect(array_keys($org), ['legalName', 'foundingDate', 'areaServed', 'logo', 'identifier']));
    });
});

test('L2 breadcrumbs come from the breadcrumbs on the page', function (): void {
    $html = view('partials/page_hero', ['heading' => 'x', 'intro' => '', 'crumbs' => ['Tea & cake' => '/tea?a=1&b=2', 'Scones' => null]]);
    same([['Home', '/'], ['Tea & cake', '/tea?a=1&b=2'], ['Scones', null]], seo_breadcrumbs($html));
    same([], seo_breadcrumbs('<nav aria-label="Main"><ol><li>x</li></ol></nav>'));
});

test('L2 a service has the price its page shows; on request has none', function (): void {
    $s = ['name' => 'Cut', 'slug' => 'cut', 'summary' => 'A cut.', 'body' => '', 'category' => 'Hair', 'price_type' => 'fixed', 'price_minor' => 4500, 'price_max_minor' => null];
    same(['45.00', site_currency()], [service_jsonld($s)['offers']['price'], service_jsonld($s)['offers']['priceCurrency']]);
    $range = service_jsonld(['price_type' => 'range', 'price_max_minor' => 9000] + $s)['offers']['priceSpecification'];
    same(['45.00', '90.00'], [$range['minPrice'], $range['maxPrice']]);
    ok(!isset(service_jsonld(['price_type' => 'request'] + $s)['offers']));
    same(seo_id('organization'), service_jsonld($s)['provider']['@id']);
});

test('L2 the questions a page shows are in its markup once, without scripts; members-only ones are not', function (): void {
    $ids = [db_insert('faqs', ['question' => 'When are you open?', 'answer' => '<p>At <b>nine</b>.</p>', 'category' => 'L', 'visibility' => 'public', 'status' => 'published']),
        db_insert('faqs', ['question' => 'The secret handshake?', 'answer' => '<p>Left.</p>', 'category' => 'L', 'visibility' => 'members', 'status' => 'published'])];
    act_as(null);
    $page = l_graph(l_html(static fn () => \Site\Directory::faq([]), '/faq'))['webpage'];
    ok(in_array('FAQPage', (array) $page['@type'], true));
    $names = array_column($page['mainEntity'], 'name');
    ok(in_array('When are you open?', $names, true) && !in_array('The secret handshake?', $names, true));
    same([], seo_questions(), 'taken, so the next page starts empty');
    seo_questions('x', '<script>alert(1)</script>y');
    same('alert(1)y', seo_questions()[0][1]);
    q('DELETE FROM faqs WHERE id IN (?, ?)', $ids);
});

test('L2 a person’s page is a profile; the biography is left out when it is hidden', function (): void {
    $g = db_insert('leader_groups', ['name' => 'L team', 'slug' => 'l-team']);
    $id = db_insert('leaders', ['group_id' => $g, 'name' => 'Ada L', 'slug' => 'ada-l', 'role_title' => 'Chair', 'bio' => '<p>Private past.</p>', 'show_bio' => 0, 'email' => 'ada@example.test', 'show_email' => 0, 'social' => '{"linkedin":"https://linkedin.com/in/ada"}', 'status' => 'published']);
    $n = l_graph(l_html(static fn () => \Site\Leaders::show(['group' => 'l-team', 'slug' => 'ada-l']), '/leaders/l-team/ada-l'));
    same(['ProfilePage', 'Person', 'Chair', ['https://linkedin.com/in/ada']], [$n['webpage']['@type'], $n['main']['@type'], $n['main']['jobTitle'], $n['main']['sameAs']]);
    same(4, count($n['breadcrumb']['itemListElement']));
    not_contains('Private past', json_encode($n));
    not_contains('ada@example', json_encode($n));
    q('DELETE FROM leaders WHERE id = ?', [$id]);
    q('DELETE FROM leader_groups WHERE id = ?', [$g]);
});

// ---- L3 ----------------------------------------------------------------------------------

test('L3 an item kept out of search engines leaves the sitemap and llms.txt, and its page says so', function (): void {
    $id = l_page(['title' => 'Quiet page', 'slug' => 'l-quiet']);
    $locs = static fn (): array => array_column(sitemap_urls(), 'loc');
    ok(in_array('/l-quiet', $locs(), true));
    contains('(' . base_url('/l-quiet') . ')', llms_txt());
    $row = content_find(content_types()['pages'], $id);
    [$data, $errors] = content_validate(content_types()['pages'], ['noindex' => '1'] + content_row_values(content_types()['pages'], $row), $row);
    same([[], 1], [$errors, $data['noindex']]);
    content_save(content_types()['pages'], $data, ['noindex' => '1'], $id);
    ok(!in_array('/l-quiet', $locs(), true));
    not_contains('l-quiet', llms_txt());
    $html = l_html(static fn () => \Site\Pages::show(['slug' => 'l-quiet']), '/l-quiet');
    contains('<meta name="robots" content="noindex">', $html);
    foreach (['posts', 'events', 'albums', 'services', 'portfolio'] as $type) {
        ok(in_array('noindex', array_column(content_types()[$type]['fields'], 'name'), true), $type);
    }
    q('DELETE FROM pages WHERE id = ?', [$id]);
});

// ---- L4 ----------------------------------------------------------------------------------

test('L4 robots.txt: everybody is welcome by default; answers and training are refused separately', function (): void {
    not_contains('GPTBot', robots_txt());
    l_with(['ai.access' => ['answers' => true, 'training' => false]], function (): void {
        $r = robots_txt();
        contains("User-agent: GPTBot\nUser-agent: ClaudeBot\nUser-agent: Google-Extended\n", $r);
        ok(preg_match('/User-agent: meta-externalagent\nDisallow: \/\n/', $r) === 1);
        not_contains('OAI-SearchBot', $r);
        same(true, llms_txt_on());
    });
    l_with(['ai.access' => ['answers' => false, 'training' => true]], function (): void {
        contains('User-agent: OAI-SearchBot', robots_txt());
        not_contains('GPTBot', robots_txt());
        same(404, j_run(static fn () => \Site\Feeds::llms([]))['status']);
    });
    l_with(['site.hide_from_search' => true], static fn () => same(404, j_run(static fn () => \Site\Feeds::llms([]))['status']));
});

test('L4 llms.txt holds public things only, and titles cannot break its links', function (): void {
    $ids = [l_page(['title' => 'Odd ](https://evil.test) [title', 'slug' => 'l-odd', 'seo_description' => "Two\nlines <b>here</b>"]), l_page(['title' => 'Members plan', 'slug' => 'l-members', 'visibility' => 'members']), l_page(['title' => 'Draft plan', 'slug' => 'l-draft', 'status' => 'draft'])];
    $t = llms_txt();
    contains('- [Odd \](https://evil.test) \[title](' . base_url('/l-odd') . '): Two lines here', $t);
    not_contains('Members plan', $t);
    not_contains('Draft plan', $t);
    ok(str_starts_with($t, '# '));
    q('DELETE FROM pages WHERE id IN (?, ?, ?)', $ids);
});

test('L4 a pasted tag gives its code; anything else is refused', function (): void {
    same('abc_DEF-123', verification_code('<meta name="google-site-verification" content="abc_DEF-123" />'));
    same('abc_DEF-123', verification_code(' abc_DEF-123 '));
    foreach (['"><script>', '<meta name="x">', 'a b c d e f', 'abc', 'x" onload="y'] as $bad) {
        same(null, verification_code($bad), $bad);
    }
    l_with(['site.verification' => ['google' => 'abc_DEF-123', 'other' => 'zzzzzz']], function (): void {
        same('<meta name="google-site-verification" content="abc_DEF-123">' . "\n", verification_tags());
        contains('google-site-verification', l_html(static fn () => \Site\Home::show([]), '/'));
        not_contains('google-site-verification', l_html(static fn () => \Site\Posts::index_news([]), '/news'));
    });
});

test('L4 the settings screen: super admins only, mistakes come back, what is saved is used', function (): void {
    $admin = (int) q_val("SELECT id FROM users WHERE role = 'super_admin' AND status = 'active' ORDER BY id LIMIT 1") ?: db_insert('users', ['email' => 'l-super@example.test', 'password_hash' => 'x', 'role' => 'super_admin', 'status' => 'active', 'display_name' => 'L']);
    act_as(null);
    request('GET', '/admin/settings/visibility');
    ok(j_run(static fn () => \Admin\Visibility::settings([]))['html'] === '');
    act_as($admin);
    $send = static function (array $post): array {
        request('POST', '/admin/settings/visibility', $post + ['_csrf' => csrf_token()]);
        return j_run(static fn () => \Admin\Visibility::save([]));
    };
    l_with(['org.facts' => [], 'site.verification' => [], 'ai.access' => [], 'indexnow' => [], 'search.count_visits' => true], function () use ($send): void {
        $send(['founded' => '3050', 'profiles' => 'http://plain.test', 'org_type' => 'Robot', 'verify_google' => '<b>', 'about' => 'Kept words', 'ai_answers' => '1']);
        same('', org_facts()['about'], 'nothing is saved with a mistake');
        request('GET', '/admin/settings/visibility');
        $html = j_run(static fn () => \Admin\Visibility::settings([]))['html'];
        contains('Kept words', $html);
        same(4, substr_count($html, 'aria-invalid="true"'));
        $r = $send(['founded' => '1998', 'profiles' => "https://a.test/x\r\n\r\nhttps://a.test/x", 'org_type' => 'NGO', 'verify_google' => '<meta content="abcdef1">', 'about' => 'We help.', 'ai_answers' => '1', 'indexnow' => '1', 'areas' => "Leeds\nYork"]);
        same('/admin/settings/visibility', $r['location']);
        same(['NGO', '1998', ['https://a.test/x'], ['Leeds', 'York']], [org_facts()['type'], org_facts()['founded'], org_facts()['profiles'], org_facts()['areas']]);
        same(['answers' => true, 'training' => false, 'llms_txt' => false], ai_choices());
        same(false, visits_counted());
        same(['google' => 'abcdef1'], setting('site.verification'));
        $key = indexnow_settings()['key'];
        ok(preg_match('/^[a-f0-9]{32}$/', $key) === 1);
        same($key, j_run(static fn () => \Site\Feeds::indexNowKey([]))['html']);
        $send(['ai_answers' => '1']);
        same(404, j_run(static fn () => \Site\Feeds::indexNowKey([]))['status']);
        same($key, indexnow_settings()['key'], 'the key stays for the next time');
    });
    act_as(null);
});

// ---- L5 ----------------------------------------------------------------------------------

test('L5 the check-up finds each kind of problem and names the item', function (): void {
    $long = str_repeat('Very long words ', 6);
    $text = '<p>' . str_repeat('useful words about harbours ', 30) . '</p>';
    $ids = [
        'bare' => l_page(['title' => 'Bare page', 'slug' => 'l-bare', 'body' => '<p>Hi.</p>']),
        'long' => l_page(['title' => $long, 'slug' => 'l-long', 'body' => $text, 'seo_description' => str_repeat('d ', 120)]),
        'a' => l_page(['title' => 'Same name', 'slug' => 'l-a', 'body' => $text, 'seo_description' => 'Twice.']),
        'b' => l_page(['title' => 'Other', 'seo_title' => 'same NAME', 'slug' => 'l-b', 'body' => $text . '<p><a href="/l-a">a</a></p>', 'seo_description' => 'twice.']),
        'unlisted' => l_page(['title' => 'Unlisted', 'slug' => 'l-un', 'noindex' => 1]),
    ];
    $c = seo_checkup();
    $by = array_column($c['problems'], null, 'key');
    $has = static fn (string $key, string $id): bool => in_array('/admin/pages/' . $ids[$id] . '/edit', array_column($by[$key]['items'] ?? [], 'href'), true);
    ok($has('descriptions', 'bare') && !$has('descriptions', 'a'), 'descriptions');
    ok($has('thin', 'bare') && !$has('thin', 'a'), 'thin');
    ok($has('long_titles', 'long') && $has('long_descriptions', 'long') && !$has('long_titles', 'a'), 'long');
    ok($has('same_titles', 'a') && $has('same_titles', 'b'), 'titles');
    ok($has('same_descriptions', 'a') && $has('same_descriptions', 'b'), 'descriptions twice');
    ok($has('orphans', 'bare') && !$has('orphans', 'a'), 'a link in a text counts');
    foreach ($by as $p) {
        ok(!in_array('Unlisted', array_column($p['items'], 'label'), true), 'an unlisted page needs nothing: ' . $p['key']);
    }
    ok(!isset($by['hidden']));
    l_with(['site.hide_from_search' => true], function (): void {
        $c = seo_checkup();
        same(['hidden', 'stop'], [$c['problems'][0]['key'], $c['problems'][0]['level']]);
    });
    q('DELETE FROM pages WHERE id IN (' . db_placeholders(count($ids)) . ')', array_values($ids));
});

// ---- L6 ----------------------------------------------------------------------------------

test('L6 where a visitor came from: known hosts only, no lookalikes', function (): void {
    $is = static fn (?string $name, string $ref, string $utm = '') => same($name, visit_source($ref, $utm), $ref . ' ' . $utm);
    $is('Google', 'https://www.google.co.uk/');
    $is('Google', 'https://www.google.com/');
    $is('Gemini', 'https://gemini.google.com/app');
    $is(null, 'https://mail.google.com/');
    $is(null, 'https://google.com.evil.test/');
    $is('ChatGPT', 'https://chatgpt.com/');
    $is('ChatGPT', '', 'chatgpt.com');
    $is('Claude', 'https://claude.ai/chat/1');
    $is(null, 'https://notclaude.ai/');
    $is(null, 'https://example.test/?q=chatgpt.com', 'newsletter');
    same('ChatGPT search', reader_source('Mozilla/5.0 (compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot)'));
    same('Bing', reader_source('Mozilla/5.0 (compatible; bingbot/2.0)'));
    same(null, reader_source('Mozilla/5.0 (Macintosh) Safari/605'));
});

test('L6 totals per day; nobody is counted twice over, by mistake, or against the setting', function (): void {
    q('DELETE FROM search_visits');
    act_as(null);
    $go = static function (string $path, string $ref = '', string $ua = 'Mozilla/5.0 Safari', int $status = 200, string $type = 'text/html; charset=utf-8', string $method = 'GET'): void {
        request($method, $path);
        $_SERVER['HTTP_REFERER'] = $ref;
        $_SERVER['HTTP_USER_AGENT'] = $ua;
        page_flag('counted_path', str_starts_with($path, '/admin') ? null : $path); // what the page's layout says
        visit_count($path, $status, $type);
        unset($_SERVER['HTTP_REFERER'], $_SERVER['HTTP_USER_AGENT']);
    };
    $go('/about', 'https://chatgpt.com/');
    $go('/about', 'https://chatgpt.com/');
    $go('/about', 'https://www.google.com/');
    $go('/about', '', 'GPTBot/1.1');
    $go('/llms.txt', '', 'ClaudeBot/1.0', 200, 'text/plain');
    $go('/about'); // typed the address
    $go('/gone', 'https://chatgpt.com/', 'Mozilla/5.0 Safari', 404);
    $go('/admin/pages', 'https://chatgpt.com/');
    $go('/feed.xml', 'https://chatgpt.com/', 'Mozilla/5.0 Safari', 200, 'application/rss+xml');
    $go('/about', 'https://chatgpt.com/', 'SomeBot/1.0');
    $go('/about', 'https://chatgpt.com/', 'Mozilla/5.0 Safari', 200, 'text/html', 'POST');
    l_with(['search.count_visits' => false], static fn () => $go('/about', 'https://chatgpt.com/'));
    same([['visit', 'ChatGPT', '/about', 2], ['visit', 'Google', '/about', 1], ['read', 'Anthropic training', '/llms.txt', 1], ['read', 'OpenAI training', '/about', 1]],
        array_map(static fn (array $r): array => [$r['kind'], $r['source'], $r['path'], (int) $r['hits']], q_all("SELECT * FROM search_visits ORDER BY kind DESC, source")));
    q("INSERT INTO search_visits (day, kind, source, path, hits) VALUES (UTC_DATE() - INTERVAL 30 DAY, 'visit', 'ChatGPT', '/about', 5), (UTC_DATE() - INTERVAL 14 MONTH, 'visit', 'ChatGPT', '/about', 9)");
    $r = visit_report();
    same([1, 2, 0, 5, 2], [$r['search'], $r['ai'], $r['search_before'], $r['ai_before'], $r['reads']]);
    same(['/about', 3], [$r['pages'][0]['path'], (int) $r['pages'][0]['hits']]);
    contains('1 old total', cron_search_visits());
    same(['day', 'kind', 'source', 'path', 'hits'], array_column(q_all('SHOW COLUMNS FROM search_visits'), 'Field'), 'nothing about the visitor');
    q('DELETE FROM search_visits');
});

test('L6 a secret in a link is never stored: only listable pages count, under their own address', function (): void {
    q('DELETE FROM search_visits');
    act_as(null);
    $_SERVER['HTTP_REFERER'] = 'https://www.google.com/';
    $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Safari';
    $token = bin2hex(random_bytes(32));
    foreach (["/reset/$token" => static fn () => \Site\Auth::resetForm(['token' => $token]), '/login' => static fn () => \Site\Auth::loginForm([]), '/news?tag=x' => static fn () => \Site\Posts::index_news([])] as $uri => $page) {
        l_html($page, $uri);
        visit_count($uri, 200, 'text/html');
    }
    same(0, (int) q_val('SELECT COUNT(*) FROM search_visits'));
    l_html(static fn () => \Site\Posts::index_news([]), '/news');
    visit_count('/news/' . $token, 200, 'text/html');
    same('/news', q_val('SELECT path FROM search_visits'), 'the address of the page, not the one asked for');
    unset($_SERVER['HTTP_REFERER'], $_SERVER['HTTP_USER_AGENT']);
    q('DELETE FROM search_visits');
});

// ---- L7 ----------------------------------------------------------------------------------

test('L7 an unpublished draft does not change a page’s date in the sitemap', function (): void {
    $id = l_page(['slug' => 'l-draftdate']);
    $pub = db_insert('page_revisions', ['page_id' => $id, 'revision' => 1, 'sections' => '[]', 'body' => '', 'created_at' => '2026-01-01 10:00:00', 'published_at' => '2026-01-02 10:00:00']);
    $draft = db_insert('page_revisions', ['page_id' => $id, 'revision' => 2, 'sections' => '[]', 'body' => '']);
    q('UPDATE pages SET published_revision_id = ?, draft_revision_id = ? WHERE id = ?', [$pub, $draft, $id]);
    same('2026-01-02 10:00:00', array_column(sitemap_urls(), 'lastmod', 'loc')['/l-draftdate']);
    contains('<lastmod>2026-01-02T10:00:00Z</lastmod>', sitemap_xml(sitemap_urls()));
    q('UPDATE pages SET draft_revision_id = NULL, published_revision_id = NULL WHERE id = ?', [$id]);
    q('DELETE FROM page_revisions WHERE page_id = ?', [$id]);
    q('DELETE FROM pages WHERE id = ?', [$id]);
});

test('L7 IndexNow: off until switched on, then new, changed and removed addresses, once each', function (): void {
    q('DELETE FROM indexnow_sent');
    $calls = [];
    $status = 200;
    $run = static function () use (&$calls, &$status): string {
        return cron_indexnow(static function (string $body) use (&$calls, &$status): array {
            $calls[] = json_decode($body, true);
            return [$status, ''];
        });
    };
    l_with(['indexnow' => [], 'indexnow.last' => []], function () use ($run, &$calls, &$status): void {
        same('off', $run());
        indexnow_switch(true);
        contains('paused', $run(), 'not for an address without https');
        same([], $calls);
        $saved = config_all();
        config_all(['base_url' => 'https://gather.example'] + $saved);
        indexnow_switch(true, true);
        try {
            $id = l_page(['slug' => 'l-now']);
            contains('sent', $run());
            $c = $calls[0];
            same([site_host(), indexnow_settings()['key'], base_url('/indexnow-key.txt')], [$c['host'], $c['key'], $c['keyLocation']]);
            ok(in_array(base_url('/l-now'), $c['urlList'], true) && !array_filter($c['urlList'], static fn (string $u): bool => !str_starts_with($u, base_url('/'))));
            same('nothing new', $run());
            q("UPDATE pages SET title = 'Changed', updated_at = '2031-01-01 00:00:00' WHERE id = ?", [$id]);
            $run();
            ok(in_array(base_url('/l-now'), $calls[1]['urlList'], true));
            q('DELETE FROM pages WHERE id = ?', [$id]);
            $status = 429;
            contains('too many requests', $run());
            same('waiting after a refusal', $run());
            setting_set('indexnow.last', ['at' => time() - 4000, 'ok' => false, 'status' => 429, 'count' => 1]);
            $status = 202;
            contains('sent', $run());
            ok(in_array(base_url('/l-now'), end($calls)['urlList'], true), 'a removed address is reported too');
            same('nothing new', $run());
            setting_set('indexnow', ['host' => 'live.example'] + indexnow_settings());
            contains('paused', $run(), 'a copy of the site on another address sends nothing');
            indexnow_switch(true);
            same('live.example', indexnow_settings()['host'], 'saving other settings on the copy changes nothing');
            ok(indexnow_elsewhere());
            indexnow_switch(true, true);
            same([site_host(), 0, null], [indexnow_settings()['host'], (int) q_val('SELECT COUNT(*) FROM indexnow_sent'), indexnow_paused()], 'moved on purpose: everything is new');
            contains('no connection', cron_indexnow(static fn (string $b): array => throw new RuntimeException('no such host')));
            same('waiting after a refusal', $run());
        } finally {
            config_all($saved);
        }
    });
    q('DELETE FROM indexnow_sent');
});

// ---- L8 ----------------------------------------------------------------------------------

test('L8 the assistant has the check-up as a tool that changes nothing', function (): void {
    $tool = array_values(array_filter(\Agent\Tools\Check::tools(), static fn (\Agent\Tool $t): bool => $t->name === 'search_checkup'))[0];
    same([false, 'pages_menus'], [$tool->writes, $tool->permission]);
});

// ---- Independent review --------------------------------------------------------------------

test('L review: a members-only post or event gives visitors none of its text and asks not to be listed', function (): void {
    act_as(null);
    $cat = q_one("SELECT id FROM categories WHERE base = 'news' LIMIT 1")['id'] ?? db_insert('categories', ['name' => 'L', 'slug' => 'l-cat', 'base' => 'news']);
    $post = db_insert('posts', ['category_id' => $cat, 'title' => 'Inside', 'slug' => 'l-inside', 'body' => '<p>Secretplan.</p>', 'status' => 'published', 'visibility' => 'members', 'publish_at' => '2026-01-01 00:00:00']);
    $event = db_insert('events', ['title' => 'Inside', 'slug' => 'l-inside', 'body' => '<p>Secretplan.</p>', 'start_at' => '2031-01-01 10:00:00', 'status' => 'published', 'visibility' => 'members']);
    foreach ([l_html(static fn () => \Site\Posts::show_news(['slug' => 'l-inside']), '/news/l-inside'), l_html(static fn () => \Site\Events::show(['slug' => 'l-inside']), '/events/l-inside')] as $html) {
        contains('Inside', $html);
        not_contains('Secretplan', $html);
        contains('<meta name="robots" content="noindex">', $html);
        same([], l_graph($html));
    }
    q('DELETE FROM posts WHERE id = ?', [$post]);
    q('DELETE FROM events WHERE id = ?', [$event]);
});

test('L review: a home page kept out of search leaves the sitemap', function (): void {
    $id = l_page(['slug' => 'l-home', 'noindex' => 1]);
    l_with(['home.page_id' => $id], static fn () => ok(!in_array('/', array_column(sitemap_urls(), 'loc'), true)));
    q('UPDATE pages SET noindex = 0 WHERE id = ?', [$id]);
    l_with(['home.page_id' => $id], static fn () => ok(in_array('/', array_column(sitemap_urls(), 'loc'), true)));
    q('DELETE FROM pages WHERE id = ?', [$id]);
});

test('L review: a guest author does not work for the site; one person has a picture, not a logo', function (): void {
    ok(!isset(person_jsonld('A', '/authors/a', '', '', [], null)['worksFor']));
    ok(isset(person_jsonld('A', '/leaders/b/a', '', '', [], null, true)['worksFor']));
    l_with(['org.facts' => ['type' => 'Person']], function (): void {
        ok(!isset(person_jsonld('A', '/leaders/b/a', '', '', [], null, true)['worksFor']));
        same(['Person', false], [seo_organization()['@type'], isset(seo_organization()['logo'])]);
    });
});

test('L review: coming events are listed soonest first in llms.txt and past ones are not', function (): void {
    $ids = [];
    foreach (['Far' => '2032-01-01', 'Near' => '2031-01-01', 'Gone' => '2020-01-01'] as $t => $d) {
        $ids[] = db_insert('events', ['title' => "L$t", 'slug' => 'l-' . strtolower($t), 'body' => '', 'start_at' => "$d 10:00:00", 'status' => 'published', 'visibility' => 'public']);
    }
    $t = llms_txt();
    ok(strpos($t, '[LNear]') < strpos($t, '[LFar]') && str_contains($t, '[LNear]') && !str_contains($t, '[LGone]'));
    q('DELETE FROM events WHERE id IN (?, ?, ?)', $ids);
});
