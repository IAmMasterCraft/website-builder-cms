<?php
declare(strict_types=1);

/*
 * Addendum L4, L6 and L7: what the owner allows AI assistants to do, the
 * summary for them (/llms.txt), codes that prove who owns the site, telling
 * search engines about changes (IndexNow), and daily counts of where visits
 * came from.
 */

/** Setting => [label, <meta> name, where to get the code]. */
const SITE_VERIFICATIONS = [
    'google' => ['Google Search Console', 'google-site-verification', 'search.google.com/search-console'],
    'bing' => ['Bing Webmaster Tools', 'msvalidate.01', 'www.bing.com/webmasters'],
    'yandex' => ['Yandex Webmaster', 'yandex-verification', 'webmaster.yandex.com'],
    'pinterest' => ['Pinterest', 'p:domain_verify', 'www.pinterest.com/settings/claim'],
];

/** Crawlers that fetch pages to answer people with a link (robots.txt names from each company's documentation). */
const AI_ANSWER_AGENTS = ['OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User'];
/** Crawlers and robots.txt names that stand for training AI models. */
const AI_TRAINING_AGENTS = ['GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'meta-externalagent'];

/** Crawler name in its User-Agent => how the counts call it. The first match wins. */
const READER_AGENTS = [
    'OAI-SearchBot' => 'ChatGPT search', 'ChatGPT-User' => 'ChatGPT, asked by a person', 'GPTBot' => 'OpenAI training',
    'Claude-SearchBot' => 'Claude search', 'Claude-User' => 'Claude, asked by a person', 'ClaudeBot' => 'Anthropic training',
    'PerplexityBot' => 'Perplexity', 'Perplexity-User' => 'Perplexity, asked by a person', 'meta-externalagent' => 'Meta AI', 'CCBot' => 'Common Crawl',
    'Googlebot' => 'Google', 'bingbot' => 'Bing', 'Applebot' => 'Apple', 'DuckDuckBot' => 'DuckDuckGo', 'YandexBot' => 'Yandex',
];

/** Site a visitor came from (the whole host name) => [name, is it an AI assistant?]. */
const VISIT_SOURCES = [
    '(?:www\.)?google\.(?:com|[a-z]{2}|com?\.[a-z]{2})' => ['Google', false], '(?:[a-z]+\.)?bing\.com' => ['Bing', false], '(?:[a-z]+\.)?duckduckgo\.com' => ['DuckDuckGo', false],
    '(?:[a-z]+\.)?search\.yahoo\.com' => ['Yahoo', false], '(?:www\.)?ecosia\.org' => ['Ecosia', false], 'search\.brave\.com' => ['Brave Search', false],
    '(?:www\.)?yandex\.(?:com|ru|[a-z]{2})' => ['Yandex', false], '(?:www\.)?startpage\.com' => ['Startpage', false], '(?:www\.)?qwant\.com' => ['Qwant', false],
    '(?:chatgpt\.com|chat\.openai\.com)' => ['ChatGPT', true], 'claude\.ai' => ['Claude', true], '(?:www\.)?perplexity\.ai' => ['Perplexity', true], 'gemini\.google\.com' => ['Gemini', true],
    'copilot\.(?:microsoft\.com|com)' => ['Copilot', true], 'chat\.mistral\.ai' => ['Mistral', true], '(?:www\.)?grok\.com' => ['Grok', true], 'chat\.deepseek\.com' => ['DeepSeek', true], '(?:www\.)?meta\.ai' => ['Meta AI', true],
];
const VISIT_MONTHS = 13;
const LLMS_TXT_ITEMS = 100;
const INDEXNOW_BATCH = 1000;
const INDEXNOW_ENDPOINT = 'https://api.indexnow.org/indexnow';

/** Two separate choices: be read for answers that link here, and be used for training. */
function ai_choices(): array
{
    $c = (array) setting('ai.access', []);
    return ['answers' => (bool) ($c['answers'] ?? true), 'training' => (bool) ($c['training'] ?? true), 'llms_txt' => (bool) ($c['llms_txt'] ?? true)];
}

/** Is an update's database step still to run? Until then the new columns and tables are missing. */
function visibility_ready(): bool
{
    static $ready = false;
    return $ready = $ready || !in_array('061_search_visibility.sql', health_pending_migrations(), true);
}

/** SQL condition: not kept out of search engines. */
function listed_sql(string $alias = ''): string
{
    return visibility_ready() ? ($alias !== '' ? $alias . '.' : '') . 'noindex = 0' : '1=1';
}

// ---- Ownership codes ---------------------------------------------------------------------

/** The code out of what was pasted: the whole <meta> tag or the code alone. Null when it is neither. */
function verification_code(string $pasted): ?string
{
    $pasted = trim($pasted);
    if (str_contains($pasted, '<') && preg_match('/\bcontent\s*=\s*["\']?([^"\'\s>]+)/i', $pasted, $m)) {
        $pasted = $m[1];
    }
    return preg_match('/^[A-Za-z0-9_=.-]{6,200}$/', $pasted) ? $pasted : null;
}

/** <meta> tags that prove ownership, for the home page (where the services look). */
function verification_tags(): string
{
    $out = '';
    foreach ((array) setting('site.verification', []) as $key => $code) {
        if (isset(SITE_VERIFICATIONS[$key]) && is_string($code) && $code !== '') {
            $out .= '<meta name="' . e(SITE_VERIFICATIONS[$key][1]) . '" content="' . e($code) . '">' . "\n";
        }
    }
    return $out;
}

// ---- robots.txt and llms.txt ---------------------------------------------------------------

function robots_txt(): string
{
    $ai = ai_choices();
    $out = "User-agent: *\nDisallow: /admin\nDisallow: /account\nDisallow: /login\nDisallow: /search\nDisallow: /media/\n";
    // A crawler follows only the group with its own name, so these need nothing else.
    foreach ([[!$ai['answers'], AI_ANSWER_AGENTS, 'AI assistants may not use this site for answers'], [!$ai['training'], AI_TRAINING_AGENTS, 'This site may not be used to train AI models']] as [$refused, $agents, $why]) {
        if ($refused) {
            $out .= "\n# $why\n" . implode('', array_map(static fn (string $a): string => "User-agent: $a\n", $agents)) . "Disallow: /\n";
        }
    }
    if (!search_hidden()) { // J2: while hidden, pages stay open to crawlers, which must read them to see “noindex”
        $out .= "\nSitemap: " . base_url('/sitemap.xml') . "\n";
    }
    return $out;
}

/** Is there a summary for AI tools now? */
function llms_txt_on(): bool
{
    return ai_choices()['llms_txt'] && ai_choices()['answers'] && !search_hidden();
}

/** One line of text, safe inside Markdown. */
function md_line(string $s, int $max = 300): string
{
    return str_replace(['\\', '[', ']', '<', '>', '`'], ['\\\\', '\[', '\]', '&lt;', '&gt;', "'"], excerpt($s, $max));
}

/** /llms.txt: who this is, and the public pages with what each is about. Everything in it is on the site already or a public fact from the settings. */
function llms_txt(): string
{
    $f = org_facts();
    $out = '# ' . md_line((string) setting('site.name'), 120) . "\n";
    if (org_about() !== '') {
        $out .= "\n> " . md_line(org_about()) . "\n";
    }
    $number = trim((string) setting('org.charity_number', ''));
    $facts = array_filter([
        'Legal name' => $f['legal_name'], 'Also known as' => $f['other_name'], 'Founded' => $f['founded'],
        (string) setting('org.registration_label', 'Registration number') => $number,
        'Works in' => implode(', ', $f['areas']), 'Topics' => implode(', ', $f['topics']),
        'Address' => (string) setting('contact.address', ''), 'Phone' => (string) setting('contact.phone', ''), 'Email' => (string) setting('contact.email', ''),
    ], static fn (string $v): bool => trim($v) !== '');
    foreach ($facts as $label => $v) {
        $out .= ($label === array_key_first($facts) ? "\n" : '') . '- ' . md_line((string) $label, 80) . ': ' . md_line($v) . "\n";
    }
    foreach (org_profiles() as $u) {
        $out .= "- Profile: $u\n";
    }
    $sections = [];
    foreach (seo_items(false, true) as $i) {
        $sections[$i['group']][] = $i;
    }
    foreach ($sections as $group => $items) {
        $out .= "\n## $group\n\n";
        foreach ($items as $i) {
            $out .= '- [' . md_line($i['title'], 200) . '](' . base_url($i['loc']) . ')' . ($i['description'] !== '' ? ': ' . md_line($i['description']) : '') . "\n";
        }
    }
    $lists = array_intersect_key(['/faq' => 'Questions and answers', '/leaders' => 'People', '/chapters' => 'Places', '/podcast' => 'Podcast'], array_flip(array_filter(sitemap_lists(), feature_path_on(...))));
    if ($lists !== []) {
        $out .= "\n## More\n\n";
        foreach ($lists as $loc => $label) {
            $out .= "- [$label](" . base_url($loc) . ")\n";
        }
    }
    return $out;
}

/**
 * The public items with a page of their own and a search title: pages, services,
 * case studies, news and events, newest first within each kind.
 * $brief is for llms.txt: a short start of each text, a limited number, and only events to come, soonest first.
 * @return list<array{type:string, group:string, id:int, loc:string, title:string, seo_title:string, seo_description:string, summary:string, description:string, body:string, cover:int, upcoming:bool, updated_at:string, listed:bool}>
 */
function seo_items(bool $withUnlisted = false, bool $brief = false): array
{
    $body = $brief ? 'LEFT(body, 2000) AS body' : 'body';
    $max = $brief ? ' LIMIT ' . LLMS_TXT_ITEMS : '';
    $out = [];
    $flag = visibility_ready() ? 'noindex' : '0 AS noindex';
    $listed = static fn (string $alias = ''): string => $withUnlisted ? '1=1' : listed_sql($alias);
    $open = published_sql() . " AND visibility = 'public'";
    $sets = [
        ['page', 'Pages', "SELECT id, slug, title, seo_title, seo_description, summary, $body, cover_media_id, updated_at, $flag FROM pages WHERE $open AND " . $listed() . ' ORDER BY title, id' . $max],
        ['service', 'Services', "SELECT id, slug, name AS title, seo_title, seo_description, summary, $body, cover_media_id, updated_at, $flag FROM services WHERE status = 'published' AND " . $listed() . ' ORDER BY sort, name' . $max],
        ['project', 'Portfolio', "SELECT id, slug, title, seo_title, seo_description, summary, $body, cover_media_id, updated_at, $flag FROM portfolio_projects WHERE status = 'published' AND " . $listed() . ' ORDER BY featured DESC, sort, id DESC' . $max],
        ['post', 'Articles', 'SELECT p.id, p.slug, p.title, p.seo_title, p.seo_description, p.summary, ' . ($brief ? 'LEFT(p.body, 2000) AS body' : 'p.body') . ', p.cover_media_id, p.updated_at, p.publish_at, ' . (visibility_ready() ? 'p.noindex' : '0 AS noindex') . ', c.base FROM posts p JOIN categories c ON c.id = p.category_id WHERE ' . published_sql('p') . " AND p.visibility = 'public' AND " . $listed('p') . ' ORDER BY p.publish_at DESC, p.id DESC' . ($max ?: ' LIMIT 2000')],
        ['event', 'Coming events', "SELECT id, slug, title, seo_title, seo_description, summary, $body, cover_media_id, updated_at, start_at, end_at, $flag FROM events WHERE $open AND " . $listed() . ($brief ? ' AND COALESCE(end_at, start_at) >= UTC_TIMESTAMP() ORDER BY start_at' . $max : ' ORDER BY start_at DESC LIMIT 1000')],
    ];
    foreach ($sets as [$type, $group, $sql]) {
        foreach (q_all($sql) as $r) {
            $loc = content_public_url($type, $r);
            if (!feature_path_on((string) parse_url($loc, PHP_URL_PATH))) {
                break; // the whole kind is switched off
            }
            $own = trim((string) $r['seo_description']);
            $summary = trim((string) $r['summary']);
            $out[] = ['type' => $type, 'group' => $group, 'id' => (int) $r['id'], 'loc' => $loc, 'title' => (string) $r['title'], 'seo_title' => trim((string) $r['seo_title']), 'seo_description' => $own, 'summary' => $summary,
                'description' => excerpt($own !== '' ? $own : ($summary !== '' ? $summary : (string) $r['body']), 300), 'body' => (string) $r['body'], 'cover' => (int) $r['cover_media_id'],
                'upcoming' => isset($r['start_at']) && (string) ($r['end_at'] ?: $r['start_at']) >= utc_now(), 'updated_at' => (string) $r['updated_at'], 'listed' => (int) $r['noindex'] === 0];
        }
    }
    return $out;
}

// ---- IndexNow (L7) ---------------------------------------------------------------------------

/** The settings; the key is made when it is first switched on. */
function indexnow_settings(): array
{
    $s = (array) setting('indexnow', []);
    return ['enabled' => ($s['enabled'] ?? false) === true, 'key' => (string) ($s['key'] ?? ''), 'host' => (string) ($s['host'] ?? '')];
}

/** On or off. The address it works for is set when it is switched on; on a copy of the site it stays with the original unless $here is chosen. */
function indexnow_switch(bool $on, bool $here = false): void
{
    $s = indexnow_settings();
    $host = $on && (!$s['enabled'] || $here) ? site_host() : $s['host'];
    if ($host !== $s['host'] && visibility_ready()) {
        q('DELETE FROM indexnow_sent'); // another address: everything is new there
        setting_set('indexnow.last', []);
    }
    setting_set('indexnow', ['enabled' => $on, 'key' => $s['key'] !== '' ? $s['key'] : ($on ? bin2hex(random_bytes(16)) : ''), 'host' => $host]);
}

function site_host(): string
{
    return strtolower((string) parse_url(base_url('/'), PHP_URL_HOST));
}

/** Switched on for another address: this is a copy, or the site has moved. */
function indexnow_elsewhere(): bool
{
    $s = indexnow_settings();
    return $s['enabled'] && $s['host'] !== site_host();
}

/** Why nothing is sent although it is switched on, or null. */
function indexnow_paused(): ?string
{
    $s = indexnow_settings();
    return match (true) {
        search_hidden() => 'the site is hidden from search engines',
        $s['host'] !== site_host() => 'it was switched on for ' . $s['host'],
        !str_starts_with(base_url(), 'https://') && config('indexnow.endpoint') === null => 'the site’s address does not start with https://',
        default => null,
    };
}

/** What changed since the last time: new and changed addresses, and those that are gone. @return array{changed:array<string,string>, gone:list<string>} */
function indexnow_changes(): array
{
    $now = [];
    foreach (sitemap_urls() as $u) {
        $now[$u['loc']] = (string) $u['lastmod'];
    }
    $sent = [];
    foreach (q_all('SELECT path, lastmod FROM indexnow_sent') as $r) {
        $sent[(string) $r['path']] = (string) $r['lastmod'];
    }
    return ['changed' => array_filter($now, static fn (string $at, string $loc): bool => ($sent[$loc] ?? null) !== $at, ARRAY_FILTER_USE_BOTH),
        'gone' => array_map(strval(...), array_keys(array_diff_key($sent, $now)))];
}

/** Cron, every 10 minutes: one request with everything that changed. After a refusal it waits an hour. */
function cron_indexnow(?callable $send = null): string
{
    $s = indexnow_settings();
    if (!$s['enabled'] || !visibility_ready()) {
        return 'off';
    }
    if (($why = indexnow_paused()) !== null) {
        return 'paused: ' . $why;
    }
    $last = (array) setting('indexnow.last', []);
    if (($last['ok'] ?? true) === false && (int) ($last['at'] ?? 0) > time() - 3600) {
        return 'waiting after a refusal';
    }
    ['changed' => $changed, 'gone' => $gone] = indexnow_changes();
    $paths = array_slice(array_merge($gone, array_map(strval(...), array_keys($changed))), 0, INDEXNOW_BATCH);
    if ($paths === []) {
        return 'nothing new';
    }
    $body = json_encode(['host' => site_host(), 'key' => $s['key'], 'keyLocation' => base_url('/indexnow-key.txt'), 'urlList' => array_map(base_url(...), $paths)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $send ??= static fn (string $body): array => Core\Outbound::send('POST', (string) config('indexnow.endpoint', INDEXNOW_ENDPOINT), ['Content-Type: application/json; charset=utf-8'], $body, 'IndexNow', 'indexnow.allow_private_hosts', 20);
    try {
        [$status] = $send($body);
    } catch (Throwable $e) {
        error_log('IndexNow: ' . $e->getMessage());
        $status = 0;
    }
    $ok = $status === 200 || $status === 202;
    setting_set('indexnow.last', ['at' => time(), 'ok' => $ok, 'status' => $status, 'count' => count($paths)]);
    if (!$ok) {
        return 'refused: ' . indexnow_status_text($status);
    }
    db_tx(static function () use ($paths, $changed): void {
        foreach ($paths as $path) {
            $hash = hash('sha256', $path);
            isset($changed[$path])
                ? q('REPLACE INTO indexnow_sent (url_hash, path, lastmod, sent_at) VALUES (?, ?, ?, UTC_TIMESTAMP())', [$hash, $path, $changed[$path]])
                : q('DELETE FROM indexnow_sent WHERE url_hash = ?', [$hash]);
        }
    });
    return pluralise(count($paths), 'address', 'addresses') . ' sent';
}

function indexnow_status_text(int $status): string
{
    return match ($status) {
        200, 202 => 'accepted',
        0 => 'no connection',
        403 => 'the key file ' . base_url('/indexnow-key.txt') . ' could not be read',
        422 => 'the addresses do not belong to this site or the key does not fit',
        429 => 'too many requests',
        default => 'answer ' . $status,
    };
}

// ---- Where visits come from (L6) -----------------------------------------------------------------

function visits_counted(): bool
{
    return setting('search.count_visits', true) === true;
}

/** A person who came from a search engine or an AI assistant: its name, or null. Only the host and our own address's label are looked at. */
function visit_source(string $referer, string $utm): ?string
{
    foreach ([strtolower((string) parse_url($referer, PHP_URL_HOST)), strtolower(trim($utm))] as $host) {
        foreach ($host === '' ? [] : VISIT_SOURCES as $re => [$name]) {
            if (preg_match('~^' . $re . '$~', $host)) {
                return $name;
            }
        }
    }
    return null;
}

/** A crawler we know, by the name it gives: how the counts call it, or null. */
function reader_source(string $agent): ?string
{
    foreach (READER_AGENTS as $token => $name) {
        if (stripos($agent, $token) !== false) {
            return $name;
        }
    }
    return null;
}

/**
 * After a page was sent: add one to today's total. Never stops a page. What is stored is the
 * page's own address as the layout named it, never the requested path: that can hold a secret.
 */
function visit_count(string $path, int $status, ?string $contentType = null): void
{
    try {
        if ($status !== 200 || request_method() !== 'GET' || !visits_counted() || str_contains(strtolower((string) ($_SERVER['HTTP_SEC_PURPOSE'] ?? '')), 'prefetch')) {
            return;
        }
        $counted = $path === '/llms.txt' ? $path : page_flag('counted_path');
        if (!is_string($counted) || $counted === '') {
            return;
        }
        $agent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $kind = 'read';
        $source = reader_source($agent);
        if ($source === null) {
            $kind = 'visit';
            $source = preg_match('/bot\b|crawl|spider|preview/i', $agent) ? null : visit_source((string) ($_SERVER['HTTP_REFERER'] ?? ''), query_param('utm_source'));
        }
        if ($source === null) {
            return;
        }
        if ($contentType === null) {
            foreach (headers_list() as $h) {
                $contentType = stripos($h, 'content-type:') === 0 ? trim(substr($h, 13)) : $contentType;
            }
        }
        if ((!str_starts_with((string) $contentType, 'text/html') && $path !== '/llms.txt') || is_staff(current_user()) || !visibility_ready()) {
            return;
        }
        q('INSERT INTO search_visits (day, kind, source, path, hits) VALUES (UTC_DATE(), ?, ?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$kind, $source, mb_substr($counted, 0, 190)]);
    } catch (Throwable $e) {
        error_log('visit_count: ' . $e->getMessage());
    }
}

/** Cron, daily: totals older than 13 months go. */
function cron_search_visits(): string
{
    return visibility_ready() ? pluralise(q('DELETE FROM search_visits WHERE day < UTC_DATE() - INTERVAL ' . VISIT_MONTHS . ' MONTH')->rowCount(), 'old total') . ' deleted' : 'waiting for the update';
}

/**
 * The last $days days against the days before, per source, and the pages people landed on.
 * @return array{search:int, ai:int, search_before:int, ai_before:int, reads:int, sources:list<array>, readers:list<array>, pages:list<array>}
 */
function visit_report(int $days = 28): array
{
    $ai = [];
    foreach (VISIT_SOURCES as [$name, $isAi]) {
        $ai[$name] = $isAi;
    }
    $rows = q_all('SELECT kind, source, SUM(IF(day > UTC_DATE() - INTERVAL ? DAY, hits, 0)) AS now_hits, SUM(IF(day > UTC_DATE() - INTERVAL ? DAY, 0, hits)) AS before_hits, MAX(day) AS last_day
        FROM search_visits WHERE day > UTC_DATE() - INTERVAL ? DAY GROUP BY kind, source ORDER BY now_hits DESC, source', [$days, $days, $days * 2]);
    $out = ['search' => 0, 'ai' => 0, 'search_before' => 0, 'ai_before' => 0, 'reads' => 0, 'sources' => [], 'readers' => []];
    foreach ($rows as $r) {
        $r = ['source' => (string) $r['source'], 'now' => (int) $r['now_hits'], 'before' => (int) $r['before_hits'], 'last' => (string) $r['last_day'], 'ai' => $ai[$r['source']] ?? false] + ['kind' => $r['kind']];
        if ($r['kind'] === 'read') {
            $out['reads'] += $r['now'];
            $out['readers'][] = $r;
            continue;
        }
        $k = $r['ai'] ? 'ai' : 'search';
        $out[$k] += $r['now'];
        $out[$k . '_before'] += $r['before'];
        $out['sources'][] = $r;
    }
    $out['pages'] = q_all("SELECT path, SUM(hits) AS hits FROM search_visits WHERE kind = 'visit' AND day > UTC_DATE() - INTERVAL ? DAY GROUP BY path ORDER BY hits DESC, path LIMIT 10", [$days]);
    return $out;
}
