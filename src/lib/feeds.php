<?php
declare(strict_types=1);

// ---- iCalendar (RFC 5545) ---------------------------------------------------

function ics_escape(string $text): string
{
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\\,', '\\n'], $text);
}

/** Fold a content line at 75 octets without splitting UTF-8 characters. */
function ics_fold(string $line): string
{
    $out = '';
    $current = '';
    foreach (mb_str_split($line) as $char) {
        $limit = $out === '' ? 75 : 74; // continuation lines start with a space
        if (strlen($current) + strlen($char) > $limit) {
            $out .= ($out === '' ? '' : "\r\n ") . $current;
            $current = '';
        }
        $current .= $char;
    }
    return $out . ($out === '' ? '' : "\r\n ") . $current;
}

function ics_utc(string $utc): string
{
    return str_replace([' ', '-', ':'], ['T', '', ''], $utc) . 'Z';
}

/** @return list<string> VEVENT lines for one event row */
function ics_event_lines(array $event, string $host, string $baseUrl): array
{
    $end = $event['end_at'] ?: gmdate('Y-m-d H:i:s', strtotime($event['start_at'] . ' UTC') + 3600);
    $location = trim(implode(', ', array_filter([(string) $event['venue_name'], (string) $event['venue_address']])));
    if ($location === '' && !empty($event['online_url'])) {
        $location = (string) $event['online_url'];
    }
    $lines = [
        'BEGIN:VEVENT',
        'UID:event-' . (int) $event['id'] . '@' . $host,
        'DTSTAMP:' . ics_utc(gmdate('Y-m-d H:i:s', strtotime((string) $event['updated_at'] . ' UTC'))),
        'DTSTART:' . ics_utc((string) $event['start_at']),
        'DTEND:' . ics_utc((string) $end),
        'SUMMARY:' . ics_escape((string) $event['title']),
        'URL:' . $baseUrl . event_url($event),
    ];
    $desc = excerpt((string) ($event['summary'] ?: $event['body']), 1000);
    if ($desc !== '') {
        $lines[] = 'DESCRIPTION:' . ics_escape($desc);
    }
    if ($location !== '') {
        $lines[] = 'LOCATION:' . ics_escape($location);
    }
    $lines[] = 'END:VEVENT';
    return $lines;
}

/** A whole VCALENDAR document for the given events. */
function ics_calendar(array $events, string $calendarName): string
{
    $baseUrl = base_url();
    $host = (string) (parse_url($baseUrl, PHP_URL_HOST) ?: 'localhost');
    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Gather//Community CMS//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'X-WR-CALNAME:' . ics_escape($calendarName),
    ];
    foreach ($events as $event) {
        array_push($lines, ...ics_event_lines($event, $host, $baseUrl));
    }
    $lines[] = 'END:VCALENDAR';
    return implode("\r\n", array_map('ics_fold', $lines)) . "\r\n";
}

// ---- RSS 2.0 ----------------------------------------------------------------

function xml_e(string $s): string
{
    return htmlspecialchars(xml_clean($s), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** L9: drop characters XML 1.0 does not allow (control characters other than tab, LF and CR), which would make feed readers reject the whole feed. */
function xml_clean(string $s): string
{
    return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', $s) ?? preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s) ?? '';
}

/** CDATA block with the text cleaned and any "]]>" split. */
function xml_cdata(string $s): string
{
    return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', xml_clean($s)) . ']]>';
}

/** RSS 2.0 for posts; $self is the feed's own path (E3: author and category feeds), $link the page it mirrors. */
function rss_feed(array $posts, string $title, string $description, string $self = '/feed.xml', string $link = '/'): string
{
    $base = base_url();
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel>'
        . '<title>' . xml_e($title) . '</title>'
        . '<link>' . xml_e($base . $link) . '</link>'
        . '<description>' . xml_e($description) . '</description>'
        . '<language>en</language>'
        . '<atom:link href="' . xml_e($base . $self) . '" rel="self" type="application/rss+xml"/>';
    foreach ($posts as $p) {
        $url = $base . post_url($p);
        $x .= '<item><title>' . xml_e((string) $p['title']) . '</title>'
            . '<link>' . xml_e($url) . '</link><guid isPermaLink="true">' . xml_e($url) . '</guid>'
            . '<pubDate>' . gmdate(DATE_RSS, strtotime((string) $p['publish_at'] . ' UTC')) . '</pubDate>'
            . '<category>' . xml_e((string) ($p['category_name'] ?? '')) . '</category>'
            . (isset($p['byline']) && $p['byline'] !== '' ? '<dc:creator>' . xml_e((string) $p['byline']) . '</dc:creator>' : '')
            . '<description>' . xml_e(excerpt((string) ($p['summary'] ?: $p['body']), 400)) . '</description></item>';
    }
    return $x . '</channel></rss>' . "\n";
}

// ---- Sitemap ----------------------------------------------------------------

/**
 * List pages that show a visitor at least one item now. An empty list still
 * opens, but search engines are not sent to it. Switched-off features are not
 * left out here. $only: look at these paths alone (fewer queries).
 * @param list<string> $only
 * @return list<string>
 */
function sitemap_lists(array $only = []): array
{
    $pub = published_sql();
    $open = "$pub AND visibility = 'public'";
    $posts = static fn (string $base): string => 'posts p JOIN categories c ON c.id = p.category_id WHERE ' . published_sql('p') . " AND p.visibility = 'public' AND c.base = '$base'";
    $lists = [
        '/news' => $posts('news'), '/blog' => $posts('blog'), '/projects' => $posts('projects'),
        '/events' => "events WHERE $open", '/events/calendar' => "events WHERE $open", '/gallery' => "albums WHERE $open",
        '/downloads' => 'downloads WHERE ' . $pub, // members-only files are listed for everyone, with a lock
        '/leaders' => "leaders WHERE $pub", '/awards' => "awards WHERE $pub", '/faq' => "faqs WHERE $open", '/chapters' => "branches WHERE $pub",
        '/groups' => "groups_orgs WHERE status = 'active'", '/services' => "services WHERE status = 'published'",
        '/portfolio' => "portfolio_projects WHERE status = 'published'", '/authors' => "authors WHERE status = 'published'",
        '/issues' => "issues WHERE status = 'published'", '/podcast' => "podcast_shows WHERE status = 'published'",
    ];
    $lists = $only === [] ? $lists : array_intersect_key($lists, array_flip($only));
    return array_keys(array_filter($lists, static fn (string $from): bool => q_val("SELECT 1 FROM $from LIMIT 1") !== null));
}

/**
 * Links for the error page: only lists that are switched on and have something
 * to show. Never throws: the error page must come out whatever has failed.
 * @return array<string, string> path => label
 */
function error_page_links(): array
{
    $links = ['/news' => 'News', '/events' => 'Events', '/gallery' => 'Gallery'];
    try {
        $on = array_values(array_filter(array_keys($links), feature_path_on(...)));
        return $on === [] ? [] : array_intersect_key($links, array_flip(sitemap_lists($on)));
    } catch (Throwable $e) {
        error_log('Error page links: ' . $e->getMessage());
        return [];
    }
}

/** @return list<array{loc:string, lastmod:?string}> public URLs only */
function sitemap_urls(): array
{
    $urls = [['loc' => '/', 'lastmod' => null]];
    // The booking and newsletter pages are forms: they have something to show from the start.
    foreach ([...sitemap_lists(), '/book', '/newsletter'] as $p) {
        $urls[] = ['loc' => $p, 'lastmod' => null];
    }
    $pub = published_sql();
    foreach (q_all("SELECT id, slug, updated_at FROM pages WHERE $pub AND visibility = 'public'") as $r) {
        $loc = content_public_url('page', $r);
        if ($loc === '/') {
            $urls[0]['lastmod'] = $r['updated_at']; // the home page is in the list already
            continue;
        }
        $urls[] = ['loc' => $loc, 'lastmod' => $r['updated_at']];
    }
    foreach (q_all("SELECT p.slug, p.updated_at, c.base FROM posts p JOIN categories c ON c.id = p.category_id WHERE " . published_sql('p') . " AND p.visibility = 'public'") as $r) {
        $urls[] = ['loc' => post_url($r), 'lastmod' => $r['updated_at']];
    }
    foreach (q_all("SELECT slug, updated_at FROM events WHERE $pub AND visibility = 'public'") as $r) {
        $urls[] = ['loc' => event_url($r), 'lastmod' => $r['updated_at']];
    }
    foreach (q_all("SELECT slug, updated_at FROM albums WHERE $pub AND visibility = 'public'") as $r) {
        $urls[] = ['loc' => '/gallery/' . $r['slug'], 'lastmod' => $r['updated_at']];
    }
    foreach (q_all('SELECT g.slug FROM leader_groups g WHERE EXISTS (SELECT 1 FROM leaders l WHERE l.group_id = g.id AND ' . published_sql('l') . ')') as $r) {
        $urls[] = ['loc' => '/leaders/' . $r['slug'], 'lastmod' => null];
    }
    foreach (q_all("SELECT l.slug, l.updated_at, g.slug AS gslug FROM leaders l JOIN leader_groups g ON g.id = l.group_id WHERE " . published_sql('l')) as $r) {
        $urls[] = ['loc' => '/leaders/' . $r['gslug'] . '/' . $r['slug'], 'lastmod' => $r['updated_at']];
    }
    foreach (q_all("SELECT slug, updated_at FROM services WHERE status = 'published'") as $r) {
        $urls[] = ['loc' => '/services/' . rawurlencode((string) $r['slug']), 'lastmod' => $r['updated_at']];
    }
    // G2: chapter pages.
    foreach (q_all("SELECT slug, updated_at FROM branches WHERE $pub") as $r) {
        $urls[] = ['loc' => chapter_url($r), 'lastmod' => $r['updated_at']];
    }
    // E3: portfolio, authors, series, issues and podcast pages.
    foreach (q_all("SELECT slug, updated_at FROM portfolio_projects WHERE status = 'published'") as $r) {
        $urls[] = ['loc' => portfolio_url($r), 'lastmod' => $r['updated_at']];
    }
    foreach (q_all("SELECT slug, updated_at FROM authors WHERE status = 'published'") as $r) {
        $urls[] = ['loc' => author_url($r), 'lastmod' => $r['updated_at']];
    }
    foreach (q_all("SELECT s.slug, s.updated_at FROM series s WHERE EXISTS (SELECT 1 FROM posts p WHERE p.series_id = s.id AND " . published_sql('p') . " AND p.visibility = 'public')") as $r) {
        $urls[] = ['loc' => series_url($r), 'lastmod' => $r['updated_at']];
    }
    foreach (q_all("SELECT slug, updated_at FROM issues WHERE status = 'published'") as $r) {
        $urls[] = ['loc' => issue_url($r), 'lastmod' => $r['updated_at']];
    }
    foreach (q_all("SELECT slug, updated_at FROM podcast_shows WHERE status = 'published'") as $r) {
        $urls[] = ['loc' => podcast_show_url($r), 'lastmod' => $r['updated_at']];
    }
    foreach (episodes_published(null, 5000)['rows'] as $r) {
        $urls[] = ['loc' => episode_url($r), 'lastmod' => $r['updated_at']];
    }
    // E1: pages of switched-off features answer 404, so they leave the sitemap.
    return array_values(array_filter($urls, static fn (array $u): bool => feature_path_on((string) parse_url($u['loc'], PHP_URL_PATH))));
}

function sitemap_xml(array $urls): string
{
    $base = base_url();
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach ($urls as $u) {
        $x .= '<url><loc>' . xml_e($base . $u['loc']) . '</loc>'
            . ($u['lastmod'] ? '<lastmod>' . gmdate('Y-m-d', strtotime($u['lastmod'] . ' UTC')) . '</lastmod>' : '') . '</url>';
    }
    return $x . '</urlset>' . "\n";
}
