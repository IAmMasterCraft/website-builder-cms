<?php
declare(strict_types=1);

/*
 * Addendum L5: the search check-up. It reads what is saved and names what can
 * be fixed, with a link to the screen that fixes it. No score: nobody outside
 * the search engines knows one.
 */

const SEO_TITLE_LONG = 65;
const SEO_DESCRIPTION_LONG = 165;
const SEO_THIN_WORDS = 60;

/** The edit screen of an item from seo_items(). */
function seo_edit_url(array $i): string
{
    return '/admin/' . ['page' => 'pages', 'service' => 'services', 'project' => 'portfolio', 'post' => 'posts', 'event' => 'events'][$i['type']] . '/' . $i['id'] . '/edit';
}

/** @return list<array{label:string, href:string}> */
function seo_item_links(array $items): array
{
    return array_values(array_map(static fn (array $i): array => ['label' => $i['title'], 'href' => seo_edit_url($i)], $items));
}

/** Items that share the same text, as groups. @return list<list<array>> */
function seo_same(array $items, callable $text): array
{
    $by = [];
    foreach ($items as $i) {
        $t = mb_strtolower(trim($text($i)));
        if ($t !== '') {
            $by[$t][] = $i;
        }
    }
    return array_values(array_filter($by, static fn (array $g): bool => count($g) > 1));
}

/** Sections whose words are all stored in the page itself. A page with any other section shows more than it stores (prices, people, a form), so its length says nothing. */
const SEO_OWN_WORDS = ['hero', 'rich_text', 'text_image', 'cta', 'features', 'process', 'points', 'stats', 'spacer', 'about_band', 'logos', 'split_metrics', 'tiers'];

function seo_only_own_words(?string $sections): bool
{
    return array_diff(array_column(builder_decode($sections), 'type'), SEO_OWN_WORDS) === [];
}

/** Public pages that no menu, footer or other page links to. @param list<array> $items */
function seo_orphans(array $items): array
{
    $homeId = (int) setting('home.page_id', 0);
    $pages = array_filter($items, static fn (array $i): bool => $i['type'] === 'page' && $i['id'] !== $homeId);
    if ($pages === []) {
        return [];
    }
    $linked = [];
    foreach (q_all('SELECT * FROM menu_items WHERE is_hidden = 0') as $m) {
        $linked[(string) parse_url((string) menu_item_href($m), PHP_URL_PATH)] = true;
    }
    $texts = [json_encode([setting('header.cta_url', ''), setting('footer.cta_url', ''), setting('footer.columns', []), setting('donate.links', [])], JSON_UNESCAPED_SLASHES)];
    foreach (q_all('SELECT id, sections, body FROM pages WHERE ' . published_sql() . " AND visibility = 'public'") as $p) {
        $texts[(int) $p['id'] . ':'] = $p['sections'] ?? $p['body'];
    }
    foreach (['posts', 'events'] as $table) {
        array_push($texts, ...array_column(q_all("SELECT body FROM $table WHERE " . published_sql() . " AND visibility = 'public'"), 'body'));
    }
    foreach (['services', 'portfolio_projects'] as $table) {
        array_push($texts, ...array_column(q_all("SELECT body FROM $table WHERE status = 'published'"), 'body'));
    }
    return array_values(array_filter($pages, static function (array $i) use ($linked, $texts): bool {
        if (isset($linked[$i['loc']])) {
            return false;
        }
        $re = '~(?:["\'\s(]|\\\\")(?:' . preg_quote(base_url(), '~') . ')?' . preg_quote($i['loc'], '~') . '(?:["\'\s)#?\\\\]|$)~';
        foreach ($texts as $from => $t) {
            if ($from !== $i['id'] . ':' && preg_match($re, str_replace('\/', '/', (string) $t))) {
                return false;
            }
        }
        return true;
    }));
}

/**
 * @return array{problems:list<array{key:string, level:string, title:string, why:string, items:list<array{label:string, href:string}>, fix:?array{0:string,1:string}}>, passed:list<string>, checked:int}
 * level: stop = keeps the site or a page from being found; improve = makes it clearer.
 */
function seo_checkup(): array
{
    $problems = [];
    $passed = [];
    $check = static function (string $key, string $level, bool $bad, string $good, string $title, string $why, array $items = [], ?array $fix = null) use (&$problems, &$passed): void {
        if ($bad) {
            $problems[] = compact('key', 'level', 'title', 'why', 'items', 'fix');
        } else {
            $passed[] = $good;
        }
    };
    $settings = ['Site settings', '/admin/settings'];
    $mine = ['Search and AI settings', '/admin/settings/visibility'];
    $all = seo_items(true);
    $items = array_values(array_filter($all, static fn (array $i): bool => $i['listed']));
    $homeId = (int) setting('home.page_id', 0);
    $isHome = static fn (array $i): bool => $i['type'] === 'page' && $i['id'] === $homeId;
    $inner = array_values(array_filter($items, static fn (array $i): bool => !$isHome($i)));
    $n = static fn (array $list, string $one, string $many): string => count($list) . ' ' . (count($list) === 1 ? $one : $many);

    $check('hidden', 'stop', search_hidden(), 'Search engines may list the site', 'The site asks search engines not to list it',
        search_hidden_forced() ? 'hide_from_search in config.php is on. Right for a test site. On the real site, remove that line.' : 'Right for a test site. On the real site, switch it off.', [], $settings);
    $host = site_host();
    $check('https', 'stop', !str_starts_with(base_url(), 'https://') && !in_array($host, ['localhost', '127.0.0.1'], true), 'The site uses a secure address', 'The site’s address does not start with https://',
        'Every page names ' . base_url() . ' as its address. Browsers warn about such sites. Switch on HTTPS with your host, then change base_url in config.php.');
    $home = array_values(array_filter($all, static fn (array $i): bool => $isHome($i) && !$i['listed']));
    $check('home', 'stop', $home !== [], 'The home page may be listed', 'The home page is kept out of search engines', 'Somebody ticked “Keep out of search engines” on it.', seo_item_links($home));

    $check('about', 'improve', org_about() === '' || org_about() === settings_defaults()['site.tagline'], 'The site says what it is', 'The site does not say what it is in one sentence',
        'Search engines and AI assistants read this sentence to learn who you are. Say what you do, for whom and where.', [], $mine);
    $missing = array_keys(array_filter(['kind of organisation' => org_facts()['type'] === '', 'logo' => !setting('site.logo_media_id'), 'phone or email' => trim((string) setting('contact.phone', '') . (string) setting('contact.email', '')) === '',
        'address or area' => trim((string) setting('contact.address', '')) === '' && org_facts()['areas'] === [], 'profiles elsewhere' => org_profiles() === []]));
    $check('facts', 'improve', $missing !== [], 'The facts about the organisation are filled in', 'Some facts about the organisation are missing: ' . implode(', ', $missing),
        'Search engines and assistants use them to tell you apart from others with a similar name. Only fill in what is true and public.', [], $mine);
    $check('share', 'improve', !setting('site.share_image_media_id'), 'Shared links show a picture', 'Pages without their own picture are shared without one', 'Choose a share image, used by WhatsApp, LinkedIn and others.', [], $settings);

    $bad = array_filter($inner, static fn (array $i): bool => $i['seo_description'] === '' && $i['summary'] === '');
    $check('descriptions', 'improve', $bad !== [], 'Every page has its own description', $n($bad, 'page has', 'pages have') . ' no description of their own',
        'Search results then show whatever text comes first. Write one or two sentences that answer: what will I find here?', seo_item_links($bad));
    $bad = array_filter($inner, static fn (array $i): bool => mb_strlen($i['seo_description']) > SEO_DESCRIPTION_LONG);
    $check('long_descriptions', 'improve', $bad !== [], 'Descriptions are short enough to be shown whole', $n($bad, 'description is', 'descriptions are') . ' likely to be cut short', 'Put the important words first, or keep it under about ' . SEO_DESCRIPTION_LONG . ' characters.', seo_item_links($bad));
    $title = static fn (array $i): string => $i['seo_title'] !== '' ? $i['seo_title'] : $i['title'];
    $bad = array_filter($inner, static fn (array $i): bool => mb_strlen($title($i)) > SEO_TITLE_LONG);
    $check('long_titles', 'improve', $bad !== [], 'Titles are short enough to be shown whole', $n($bad, 'title is', 'titles are') . ' likely to be cut short', 'Give it a shorter SEO title with the important words first. The title on the page can stay.', seo_item_links($bad));
    $bad = array_merge([], ...seo_same($inner, $title));
    $check('same_titles', 'improve', $bad !== [], 'No two pages have the same title', $n($bad, 'page shares its', 'pages share their') . ' title with another page', 'People and search engines cannot tell them apart. Say in the title what is different, such as the place or the year.', seo_item_links($bad));
    $bad = array_merge([], ...seo_same($inner, static fn (array $i): string => $i['seo_description']));
    $check('same_descriptions', 'improve', $bad !== [], 'No two pages have the same description', $n($bad, 'page shares its', 'pages share their') . ' description with another page', 'Describe what only this page has.', seo_item_links($bad));
    $full = array_column(array_filter(q_all('SELECT id, sections FROM pages WHERE sections IS NOT NULL'), static fn (array $p): bool => !seo_only_own_words((string) $p['sections'])), 'id', 'id');
    $words = static fn (array $i): int => (int) preg_match_all('/[\p{L}\p{N}]+/u', strip_tags(str_replace('<', ' <', $i['summary'] . ' ' . $i['body'])));
    $bad = array_filter($inner, static fn (array $i): bool => in_array($i['type'], ['page', 'service', 'project', 'post'], true) && !($i['type'] === 'page' && isset($full[$i['id']])) && $words($i) < SEO_THIN_WORDS);
    $check('thin', 'improve', $bad !== [], 'Every page has something to read', $n($bad, 'page has', 'pages have') . ' very little text', 'Under ' . SEO_THIN_WORDS . ' words there is little to find or quote. Answer the questions people ask you, with your own facts, prices, places and dates. A page that is only a form or a gallery is fine.', seo_item_links($bad));
    $bad = seo_orphans($items);
    $check('orphans', 'improve', $bad !== [], 'Every page can be reached by a link', $n($bad, 'page is', 'pages are') . ' not linked from any menu or page', 'Visitors and crawlers find pages through links. Add it to a menu or link to it from a related page.', seo_item_links($bad));

    $uses = media_reference_map();
    $pictures = array_values(array_filter(q_all("SELECT id, title, original_name FROM media WHERE kind = 'image' AND visibility = 'public' AND TRIM(alt) = '' ORDER BY id DESC"), static fn (array $m): bool => array_filter($uses[(int) $m['id']] ?? [], static fn (array $u): bool => $u['needs'] === 'public' && !in_array($u['label'], ['Page revision', 'Saved template', 'Campaign'], true)) !== []));
    $check('pictures', 'improve', $pictures !== [], 'Pictures on the site have descriptions', $n($pictures, 'picture on the site has', 'pictures on the site have') . ' no description',
        'The description is what people who cannot see the picture hear, and what image search reads. Say what it shows. A picture that is only decoration may stay without.',
        array_map(static fn (array $m): array => ['label' => (string) ($m['title'] ?: $m['original_name']), 'href' => '/admin/media/' . (int) $m['id']], $pictures));
    $posts = array_filter($items, static fn (array $i): bool => $i['type'] === 'post');
    $newest = $posts !== [] ? (string) q_val('SELECT MAX(publish_at) FROM posts WHERE ' . published_sql() . " AND visibility = 'public'") : '';
    $check('stale', 'improve', $newest !== '' && strtotime($newest . ' UTC') < time() - 365 * 86400, 'News is not out of date', 'Nothing new has been published for more than a year', 'The newest article is from ' . fmt_date($newest) . '. An update about what changed tells everybody that the site is looked after.', [], ['Posts', '/admin/posts']);
    usort($problems, static fn (array $a, array $b): int => ($b['level'] === 'stop') <=> ($a['level'] === 'stop'));
    return ['problems' => $problems, 'passed' => $passed, 'checked' => count($all)];
}

/** Steps outside Gather that only the owner can take. @return list<array{done:bool, title:string, why:string, href:string, link:string}> */
function seo_steps(): array
{
    $codes = (array) setting('site.verification', []);
    $steps = [
        ['done' => !empty($codes['google']), 'title' => 'Add the site to Google Search Console', 'why' => 'Shows the searches that lead to you, and where Google can be told about the sitemap. Google’s choices about AI answers are there too.', 'href' => 'https://search.google.com/search-console', 'link' => 'Open Search Console'],
        ['done' => !empty($codes['bing']), 'title' => 'Add the site to Bing Webmaster Tools', 'why' => 'The same for Bing. It can copy the site over from Search Console.', 'href' => 'https://www.bing.com/webmasters', 'link' => 'Open Webmaster Tools'],
        ['done' => indexnow_settings()['enabled'], 'title' => 'Tell search engines about changes', 'why' => 'Gather can report new and changed pages to Bing and others within minutes.', 'href' => '/admin/settings/visibility#indexnow', 'link' => 'Open the setting'],
    ];
    if (feature_on('services') && business_locations() !== []) {
        $steps[] = ['done' => false, 'title' => 'Claim your Google Business Profile', 'why' => 'For a business people visit or call, this is what appears on Google Maps. Use the same name, address and phone as here.', 'href' => 'https://business.google.com', 'link' => 'Open Business Profile'];
    }
    return $steps;
}
