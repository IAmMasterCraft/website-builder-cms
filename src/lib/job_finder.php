<?php
declare(strict_types=1);

/*
 * Job finder: reads vacancies from employers' own published job lists (the
 * feeds of Greenhouse, Lever, Ashby, Workable and SmartRecruiters), from
 * ReliefWeb, and from web pages that describe jobs in the schema.org
 * JobPosting format. Every vacancy is checked and waits for a person; nothing
 * goes on the board by itself. Only facts are kept (title, employer, place,
 * dates, links), never the text of the advert.
 *
 * The same reading later takes jobs off the board again when the employer does.
 */

const JOB_FINDER_ALLOW_KEY = 'jobs.allow_private_hosts';
const JOB_FINDER_MAX = 400;          // vacancies kept per source and reading
const JOB_FINDER_PAGES = 30;         // pages opened per web-page source and reading
const JOB_FINDER_BYTES = 12582912;
const JOB_FINDER_SECONDS = 240;      // one scheduled round
const JOB_FINDER_MISSED = 2;         // readings in a row without a vacancy before it counts as closed
const JOB_FINDER_STALE_DAYS = 7;     // not seen for this long (the source cannot be read): off the board
const JOB_FINDER_OLD_DAYS = 180;     // advertised longer ago than this: held back

/** kind => [label, hosts its adverts live on] */
const JOB_SOURCE_KINDS = [
    'greenhouse' => ['Greenhouse', ['greenhouse.io']],
    'lever' => ['Lever', ['lever.co']],
    'ashby' => ['Ashby', ['ashbyhq.com']],
    'workable' => ['Workable', ['workable.com']],
    'smartrecruiters' => ['SmartRecruiters', ['smartrecruiters.com']],
    'reliefweb' => ['ReliefWeb', ['reliefweb.int']],
    'page' => ['Web page', []],
];

/** What a pasted address is. @return array{kind:string, key:string, eu:bool} */
function job_source_kind(string $url): array
{
    $p = parse_url(trim($url));
    $host = strtolower((string) ($p['host'] ?? ''));
    $path = array_values(array_filter(explode('/', (string) ($p['path'] ?? '')), static fn (string $s): bool => $s !== ''));
    parse_str((string) ($p['query'] ?? ''), $query);
    $is = static fn (string $kind, mixed $key, bool $eu = false): array => is_string($key) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/', $key) ? ['kind' => $kind, 'key' => $key, 'eu' => $eu] : ['kind' => 'page', 'key' => '', 'eu' => false];
    return match (true) {
        $host === 'boards-api.greenhouse.io' => $is('greenhouse', $path[2] ?? null),
        str_ends_with($host, '.greenhouse.io') => $is('greenhouse', ($path[0] ?? '') === 'embed' ? ($query['for'] ?? null) : ($path[0] ?? null)),
        $host === 'jobs.lever.co', $host === 'jobs.eu.lever.co' => $is('lever', $path[0] ?? null, $host === 'jobs.eu.lever.co'),
        $host === 'jobs.ashbyhq.com' => $is('ashby', $path[0] ?? null),
        $host === 'apply.workable.com' => $is('workable', $path[0] ?? null),
        (bool) preg_match('/^([a-z0-9-]+)\.workable\.com$/', $host, $m) && !in_array($m[1], ['www', 'jobs', 'help'], true) => $is('workable', $m[1]),
        $host === 'careers.smartrecruiters.com', $host === 'jobs.smartrecruiters.com' => $is('smartrecruiters', $path[0] ?? null),
        $host === 'api.reliefweb.int' => $is('reliefweb', $query['appname'] ?? null),
        default => ['kind' => 'page', 'key' => '', 'eu' => false],
    };
}

/**
 * The web client: fn(string $url): array{0:int, 1:string, 2?:string} status, body, where a redirect points.
 * Pass one to replace it (tests).
 */
function job_finder_client(?callable $set = null, bool $reset = false): callable
{
    static $client = null;
    if ($set !== null || $reset) {
        $client = $set;
    }
    return $client ?? static function (string $url): array {
        [$status, $body] = Core\Outbound::send('GET', $url, ['Accept: */*'], '', 'the job list', JOB_FINDER_ALLOW_KEY, 30, null, JOB_FINDER_BYTES, $next);
        return [$status, $body, (string) $next];
    };
}

/** The body of a page. Redirects are followed only within $domain. Throws DomainException with a message for the admin. */
function job_finder_get(string $url, string $domain = ''): string
{
    for ($hop = 0; $hop < 5; $hop++) {
        [$status, $body, $next] = job_finder_client()($url) + [2 => ''];
        if ($status < 300 || $status >= 400 || !job_host_within($next, $domain)) {
            break;
        }
        $url = $next;
    }
    if ($status === 200) {
        return $body;
    }
    throw new DomainException(match (true) {
        $status === 0 => 'The address did not answer.',
        $status === 404 => 'There is no job list at this address (404).',
        in_array($status, [401, 403, 429], true) => "The site does not let us read this list ($status).",
        $status >= 300 && $status < 400 => 'The address sends visitors on to another one. Paste the address it ends at.',
        default => "The site answered with an error ($status).",
    });
}

function job_finder_json(string $url): array
{
    $d = json_decode(job_finder_get($url), true, 64);
    if (!is_array($d)) {
        throw new DomainException('The job list could not be read.');
    }
    return $d;
}

/** The list of vacancies in a feed. A missing list is an error: taken as empty it would close every job. */
function job_finder_list(string $url, string $key): array
{
    $d = job_finder_json($url);
    $list = $key === '' ? $d : ($d[$key] ?? null);
    if (!is_array($list) || !array_is_list($list)) {
        throw new DomainException('The job list could not be read.');
    }
    return array_filter($list, 'is_array');
}

/** Text from a feed on one line; anything that is not text becomes ''. */
function job_finder_line(mixed $v, int $max): string
{
    $s = is_scalar($v) ? html_entity_decode(strip_tags((string) $v), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    return mb_substr(trim((string) preg_replace('/[\s\p{C}]+/u', ' ', mb_scrub($s))), 0, $max);
}

/** The advert as plain text, for the checks only. */
function job_finder_text(mixed ...$parts): string
{
    $s = implode("\n", array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $parts));
    $s = str_contains($s, '&lt;') ? html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $s;
    $s = (string) preg_replace('#<(br|/p|/li|/div|/h\d)\b[^>]*>#i', "\n", $s);
    return mb_substr(html_entity_decode(strip_tags(mb_scrub($s)), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 0, 60000);
}

function job_finder_date(mixed $v): ?string
{
    if (is_int($v) || (is_string($v) && ctype_digit($v) && strlen($v) >= 12)) {
        return gmdate('Y-m-d', intdiv((int) $v, 1000));
    }
    return is_string($v) && preg_match('/^(\d{4})-(\d\d)-(\d\d)/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "$m[1]-$m[2]-$m[3]" : null;
}

function job_finder_url(mixed $v): string
{
    return is_string($v) && strlen($v) <= 500 && preg_match('#^https?://[^\s"<>]+$#i', $v) ? $v : '';
}

function job_finder_type(mixed $v): string
{
    $s = strtolower(is_array($v) ? implode(' ', array_filter($v, 'is_string')) : (is_scalar($v) ? (string) $v : ''));
    return match (true) {
        str_contains($s, 'volunt') => 'volunteer',
        str_contains($s, 'intern') && !str_contains($s, 'internat') => 'internship',
        str_contains($s, 'part') => 'part_time',
        (bool) preg_match('/contract|tempor|consult|fixed/', $s) => 'contract',
        default => 'full_time',
    };
}

/** One vacancy in the shape the checks and the table use. */
function job_finder_item(array $v): array
{
    return [
        'id' => (string) ($v['id'] ?? ''), 'url' => job_finder_url($v['url'] ?? ''), 'apply_url' => job_finder_url($v['apply'] ?? '') ?: job_finder_url($v['url'] ?? ''),
        'title' => job_finder_line($v['title'] ?? '', 200), 'organisation' => job_finder_line($v['organisation'] ?? '', 200), 'location' => job_finder_line($v['location'] ?? '', 200),
        'job_type' => job_finder_type($v['type'] ?? ''), 'is_remote' => ($v['remote'] ?? null) === true ? 1 : 0, 'salary_text' => job_finder_line($v['salary'] ?? '', 120),
        'posted_on' => job_finder_date($v['posted'] ?? null), 'closing_date' => job_finder_date($v['closes'] ?? null), 'text' => (string) ($v['text'] ?? ''),
    ];
}

/** "NG" -> "Nigeria"; anything else, or a server without the intl extension, unchanged. */
function job_finder_country(string $code): string
{
    return preg_match('/^[A-Z]{2}$/', $code) && class_exists(Locale::class) ? (Locale::getDisplayRegion('-' . $code, 'en') ?: $code) : $code;
}

/** Does the vacancy belong to one of the source's places? */
function job_finder_place_fits(string $places, string $location): bool
{
    $words = array_filter(array_map('trim', explode(',', $places)), static fn (string $w): bool => $w !== '');
    foreach ($words as $w) {
        if (preg_match('/(?<![\p{L}])' . preg_quote($w, '/') . '(?![\p{L}])/iu', $location)) {
            return true;
        }
    }
    return $words === [];
}

/**
 * Read a source now.
 * @param array<string,bool> $known refs (sha1) already stored => read recently; only used for web pages
 * @return array{items:list<array>, seen:list<string>} seen: refs still listed but not opened
 */
function job_source_read(array $source, array $known = []): array
{
    $k = job_source_kind((string) $source['address']);
    $key = rawurlencode($k['key']);
    $name = (string) $source['name'];
    $raw = [];
    switch ($k['kind']) {
        case 'greenhouse':
            foreach (job_finder_list("https://boards-api.greenhouse.io/v1/boards/$key/jobs?content=true", 'jobs') as $j) {
                $raw[] = ['id' => $j['id'] ?? '', 'url' => $j['absolute_url'] ?? '', 'title' => $j['title'] ?? '', 'organisation' => $name, 'location' => $j['location']['name'] ?? '', // not its "offices": those list the whole company
                    'posted' => $j['first_published'] ?? null, 'closes' => $j['application_deadline'] ?? null, 'text' => job_finder_text($j['content'] ?? '')];
            }
            break;
        case 'lever':
            foreach (job_finder_list('https://api.' . ($k['eu'] ? 'eu.' : '') . "lever.co/v0/postings/$key?mode=json", '') as $j) {
                $lists = implode("\n", array_map(static fn (mixed $l): string => is_array($l) ? (string) ($l['content'] ?? '') : '', (array) ($j['lists'] ?? [])));
                $raw[] = ['id' => $j['id'] ?? '', 'url' => $j['hostedUrl'] ?? '', 'apply' => $j['applyUrl'] ?? '', 'title' => $j['text'] ?? '', 'organisation' => $name, 'location' => implode('; ', array_unique(array_filter([$j['categories']['location'] ?? '', ...array_values((array) ($j['categories']['allLocations'] ?? []))], 'is_string'))),
                    'country' => job_finder_country((string) ($j['country'] ?? '')),
                    'type' => $j['categories']['commitment'] ?? '', 'remote' => ($j['workplaceType'] ?? '') === 'remote', 'posted' => $j['createdAt'] ?? null, 'text' => job_finder_text($j['descriptionPlain'] ?? '', $lists, $j['additionalPlain'] ?? '')];
            }
            break;
        case 'ashby':
            foreach (job_finder_list("https://api.ashbyhq.com/posting-api/job-board/$key", 'jobs') as $j) {
                if (($j['isListed'] ?? true) === false) {
                    continue;
                }
                $a = (array) ($j['address']['postalAddress'] ?? []);
                $other = array_map(static fn (mixed $l): string => is_array($l) ? (string) ($l['location'] ?? '') : '', (array) ($j['secondaryLocations'] ?? []));
                $raw[] = ['id' => $j['id'] ?? '', 'url' => $j['jobUrl'] ?? '', 'apply' => $j['applyUrl'] ?? '', 'title' => $j['title'] ?? '', 'organisation' => $name,
                    'location' => implode('; ', array_unique(array_filter([job_finder_join([$j['location'] ?? '', $a['addressCountry'] ?? '']), ...$other]))),
                    'type' => $j['employmentType'] ?? '', 'remote' => $j['isRemote'] ?? null, 'posted' => $j['publishedAt'] ?? null, 'text' => job_finder_text($j['descriptionPlain'] ?? '')];
            }
            break;
        case 'workable':
            foreach (job_finder_list("https://apply.workable.com/api/v1/widget/accounts/$key?details=true", 'jobs') as $j) {
                $raw[] = ['id' => $j['shortcode'] ?? '', 'url' => $j['url'] ?? '', 'title' => $j['title'] ?? '', 'organisation' => $name, 'location' => job_finder_join([$j['city'] ?? '', $j['state'] ?? '', $j['country'] ?? '']),
                    'type' => $j['employment_type'] ?? '', 'remote' => $j['telecommuting'] ?? null, 'posted' => $j['published_on'] ?? null, 'text' => job_finder_text($j['description'] ?? '')];
            }
            break;
        case 'smartrecruiters':
            $details = 0;
            foreach (job_finder_list("https://api.smartrecruiters.com/v1/companies/$key/postings?limit=100", 'content') as $j) {
                $loc = (array) ($j['location'] ?? []);
                $v = ['id' => $j['id'] ?? '', 'url' => "https://jobs.smartrecruiters.com/$key/" . rawurlencode((string) ($j['id'] ?? '')), 'title' => $j['name'] ?? '', 'organisation' => $name,
                    'location' => $loc['fullLocation'] ?? job_finder_join([$loc['city'] ?? '', $loc['country'] ?? '']), 'type' => $j['typeOfEmployment']['label'] ?? '', 'remote' => $loc['remote'] ?? null, 'posted' => $j['releasedDate'] ?? null];
                if (job_finder_place_fits((string) $source['places'], job_finder_line($v['location'], 400)) && $details++ < JOB_FINDER_PAGES) {
                    $ad = job_finder_json("https://api.smartrecruiters.com/v1/companies/$key/postings/" . rawurlencode((string) ($j['id'] ?? '')));
                    $v['text'] = job_finder_text(...array_map(static fn (mixed $s): string => is_array($s) ? (string) ($s['text'] ?? '') : '', array_values((array) ($ad['jobAd']['sections'] ?? []))));
                }
                $raw[] = $v;
            }
            break;
        case 'reliefweb':
            $fields = '';
            foreach (['title', 'url', 'source.name', 'date.created', 'date.closing', 'body', 'how_to_apply', 'city.name', 'country.name', 'type.name'] as $f) {
                $fields .= '&fields[include][]=' . $f;
            }
            $country = trim(explode(',', (string) $source['places'])[0]);
            $filter = $country !== '' ? '&filter[field]=country.name&filter[value]=' . rawurlencode($country) : '';
            foreach (job_finder_list("https://api.reliefweb.int/v2/jobs?appname=$key&limit=200&sort[]=date.created:desc$filter$fields", 'data') as $j) {
                $f = (array) ($j['fields'] ?? []);
                $names = static fn (string $w): string => implode(', ', array_map(static fn (mixed $x): string => is_array($x) ? (string) ($x['name'] ?? '') : '', (array) ($f[$w] ?? [])));
                $raw[] = ['id' => $j['id'] ?? '', 'url' => $f['url'] ?? '', 'title' => $f['title'] ?? '', 'organisation' => $names('source'), 'location' => job_finder_join([$names('city'), $names('country')]),
                    'type' => $names('type'), 'posted' => $f['date']['created'] ?? null, 'closes' => $f['date']['closing'] ?? null, 'text' => job_finder_text($f['body'] ?? '', $f['how_to_apply'] ?? '')];
            }
            break;
        default:
            return job_finder_read_pages($source, $known);
    }
    $items = [];
    foreach ($raw as $v) {
        $i = job_finder_item($v);
        if ($i['id'] === '' || $i['title'] === '' || $i['url'] === '' || !job_finder_place_fits((string) $source['places'], $i['location'] . ', ' . job_finder_line($v['country'] ?? '', 100))) {
            continue;
        }
        if (isset($items[$i['id']])) { // Workable lists a job once for every place
            $items[$i['id']]['location'] = mb_substr(implode('; ', array_unique([...explode('; ', $items[$i['id']]['location']), $i['location']])), 0, 200);
        } elseif (count($items) < JOB_FINDER_MAX) {
            $items[$i['id']] = $i;
        }
    }
    return ['items' => array_values($items), 'seen' => []];
}

/** "Lagos, Lagos, Nigeria" -> "Lagos, Nigeria" */
function job_finder_join(array $parts): string
{
    $out = [];
    foreach ($parts as $p) {
        $p = is_scalar($p) ? trim((string) $p) : '';
        if ($p !== '' && !in_array(mb_strtolower($p), array_map('mb_strtolower', $out), true) && !str_ends_with(mb_strtolower(implode(', ', $out)), mb_strtolower($p))) {
            $out[] = $p;
        }
    }
    return implode(', ', $out);
}

/** May we read this path? The rules for everyone (*) and for Gather in robots.txt; no file = yes. */
function job_finder_robots_allow(string $robots, string $path): bool
{
    $rules = ['*' => [], 'gather' => []];
    $agents = [];
    $open = false;
    foreach (preg_split('/\R/', $robots) ?: [] as $line) {
        if (!preg_match('/^\s*([a-z-]+)\s*:\s*([^#]*)/i', $line, $m)) {
            continue;
        }
        $field = strtolower($m[1]);
        $value = trim($m[2]);
        if ($field === 'user-agent') {
            $agents = $open ? [...$agents, strtolower($value)] : [strtolower($value)];
            $open = true;
        } elseif ($field === 'allow' || $field === 'disallow') {
            $open = false;
            foreach ($agents as $a) {
                if (isset($rules[$a]) && $value !== '') {
                    $rules[$a][] = [$field === 'allow', $value];
                }
            }
        } else {
            $open = false;
        }
    }
    $best = [-1, true];
    foreach ($rules['gather'] ?: $rules['*'] as [$allow, $rule]) {
        $re = '#^' . str_replace(['\*', '\$'], ['.*', '$'], preg_quote($rule, '#')) . '#';
        if (preg_match($re, $path) && (strlen($rule) > $best[0] || (strlen($rule) === $best[0] && $allow))) {
            $best = [strlen($rule), $allow];
        }
    }
    return $best[1];
}

/** schema.org JobPosting entries of a page. @return list<array> */
function job_finder_postings(string $html): array
{
    $out = [];
    preg_match_all('#<script[^>]+type=["\']?application/ld\+json["\']?[^>]*>(.*?)</script>#is', $html, $m);
    $walk = static function (mixed $d, int $depth) use (&$walk, &$out): void {
        if (!is_array($d) || $depth > 5) {
            return;
        }
        if (in_array('JobPosting', (array) ($d['@type'] ?? []), true)) {
            $out[] = $d;
            return;
        }
        foreach ($d as $v) {
            $walk($v, $depth + 1);
        }
    };
    foreach ($m[1] as $json) {
        $walk(json_decode(trim($json), true, 64), 0);
    }
    return $out;
}

function job_finder_from_posting(array $j, string $url, string $fallbackName): array
{
    $places = [];
    $loc = $j['jobLocation'] ?? [];
    foreach (is_array($loc) && array_is_list($loc) ? $loc : [$loc] as $l) {
        $a = is_array($l) ? ($l['address'] ?? '') : '';
        $country = is_array($a) ? ($a['addressCountry'] ?? '') : '';
        $country = is_array($country) ? ($country['name'] ?? '') : $country;
        $country = is_string($country) ? job_finder_country($country) : '';
        $places[] = is_array($a) ? job_finder_join([$a['addressLocality'] ?? '', $a['addressRegion'] ?? '', $country]) : (is_string($a) ? $a : '');
    }
    $org = $j['hiringOrganization'] ?? '';
    $id = $j['identifier'] ?? '';
    return job_finder_item(['id' => $url . '#' . (is_array($id) ? (string) ($id['value'] ?? '') : (is_scalar($id) ? (string) $id : '')), 'url' => $url, 'title' => $j['title'] ?? '',
        'organisation' => (is_array($org) ? ($org['name'] ?? '') : $org) ?: $fallbackName, 'location' => implode('; ', array_slice(array_unique(array_filter($places)), 0, 4)),
        'type' => $j['employmentType'] ?? '', 'remote' => ($j['jobLocationType'] ?? '') === 'TELECOMMUTE', 'posted' => $j['datePosted'] ?? null, 'closes' => $j['validThrough'] ?? null, 'text' => job_finder_text($j['description'] ?? '')]);
}

/** A page or sitemap: open what looks like vacancies on the same site, newest first, a few at a time. */
function job_finder_read_pages(array $source, array $known): array
{
    $address = (string) $source['address'];
    $p = parse_url($address);
    $origin = ($p['scheme'] ?? '') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
    [$status, $robots] = job_finder_client()($origin . '/robots.txt');
    $robots = $status === 200 ? $robots : '';
    $pathOf = static fn (string $u): string => ((string) (parse_url($u, PHP_URL_PATH) ?: '/')) . (($q = parse_url($u, PHP_URL_QUERY)) ? '?' . $q : '');
    if (!job_finder_robots_allow($robots, $pathOf($address))) {
        throw new DomainException('The site asks automatic readers to stay away from this page (robots.txt).');
    }
    $body = job_finder_get($address);
    $items = array_map(static fn (array $j): array => job_finder_from_posting($j, job_finder_url($j['url'] ?? '') ?: $address, (string) $source['name']), job_finder_postings($body));
    $links = [];
    if ($items === []) {
        preg_match_all(str_contains(substr($body, 0, 2000), '<urlset') ? '#<loc>\s*([^<\s]+)\s*</loc>#i' : '#<a\s[^>]*href=["\']([^"\']+)["\']#i', $body, $m);
        foreach ($m[1] as $href) {
            $href = strtok(html_entity_decode($href, ENT_QUOTES | ENT_XML1, 'UTF-8'), '#') ?: '';
            $u = str_starts_with($href, '/') && !str_starts_with($href, '//') ? $origin . $href : $href;
            if (str_starts_with($u, $origin . '/') && job_finder_url($u) !== '' && $u !== $address && preg_match('#/[^/]*(job|career|vacanc|position|opening|posting|opportunit)[^/]*/.#i', $pathOf($u)) && job_finder_robots_allow($robots, $pathOf($u))) {
                $links[$u] = true;
            }
        }
    }
    $seen = [];
    $opened = 0;
    $links = array_reverse(array_keys($links));
    // Pages never opened come first, then those not read lately, as far as the limit allows.
    usort($links, static fn (int|string $a, int|string $b): int => isset($known[sha1((string) $a)]) <=> isset($known[sha1((string) $b)]));
    foreach ($links as $u) {
        $ref = sha1((string) $u);
        if (($known[$ref] ?? false) || $opened++ >= JOB_FINDER_PAGES) {
            $seen[] = $ref; // still listed
            continue;
        }
        try {
            $posting = job_finder_postings(job_finder_get((string) $u))[0] ?? null;
        } catch (DomainException) {
            continue;
        }
        $item = $posting !== null ? job_finder_from_posting($posting, (string) $u, (string) $source['name']) : job_finder_item(['url' => $u]);
        $items[] = ['id' => (string) $u] + $item;
    }
    if ($items === [] && $seen === []) {
        throw new DomainException('No vacancies in a format we can read were found on this page.');
    }
    foreach ($items as &$i) {
        $i['skip'] = $i['title'] === '' || !job_finder_place_fits((string) $source['places'], $i['location']);
    }
    return ['items' => array_slice($items, 0, JOB_FINDER_MAX), 'seen' => $seen];
}

/* ---- Is the list really the employer's? ------------------------------------------------- */

/** Does a page of the employer's website lead to the job list? */
function job_source_linked(string $html, string $address): bool
{
    $k = job_source_kind($address);
    $html = html_entity_decode(str_replace('\/', '/', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($k['kind'] === 'page') {
        return false; // a page on the employer's own site needs no link; anything else needs a person
    }
    $key = preg_quote($k['key'], '#');
    $host = preg_quote(JOB_SOURCE_KINDS[$k['kind']][1][0], '#');
    return (bool) preg_match('#(?:[a-z0-9.-]+\.)?' . $host . '/(?:v\d/boards/|embed/job_board(?:/js)?\?(?:[^"\'\s]*&)?for=)?' . $key . '(?![A-Za-z0-9._-])#i', $html)
        || ($k['kind'] === 'workable' && preg_match('#//' . $key . '\.workable\.com#i', $html));
}

function job_host_within(string $url, string $domain): bool
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    return $domain !== '' && ($host === $domain || str_ends_with($host, '.' . $domain));
}

/** The employer's domain, from the page on its website. */
function job_source_domain(array $source): string
{
    return (string) preg_replace('/^www\./', '', strtolower((string) parse_url((string) $source['employer_site'], PHP_URL_HOST)));
}

/** Look at the employer's page and record a match. Returns whether the source now counts as confirmed. */
function job_source_confirm_by_link(array $source): bool
{
    if ($source['confirmed_how'] !== '' || $source['role'] !== 'employer' || $source['employer_site'] === '') {
        return $source['confirmed_how'] !== '';
    }
    $own = job_source_kind((string) $source['address'])['kind'] === 'page' && job_host_within((string) $source['address'], job_source_domain($source));
    try {
        $ok = $own || job_source_linked(job_finder_get((string) $source['employer_site'], job_source_domain($source)), (string) $source['address']);
    } catch (DomainException) {
        $ok = false;
    }
    if ($ok) {
        db_update('job_sources', (int) $source['id'], ['confirmed_how' => 'link', 'confirmed_at' => utc_now()]);
    }
    return $ok;
}

/* ---- Checks on one vacancy -------------------------------------------------------------- */

/** Sentences that ask applicants for money or bank secrets (warnings against that are left out). @return list<string> */
function job_scam_sentences(string $text): array
{
    $out = [];
    foreach (preg_split('/(?<=[.!?])\s+|\R+/u', $text) ?: [] as $s) {
        $s = trim($s);
        if ($s === '' || preg_match('/\b(never|(do|does|did|will|would|shall|should|must|can)\s*n[o’\']?t|cannot|no\s+(fee|fees|payment|charge|charges|money)|beware|scam\w*|fraud\w*|impost\w*|free of charge|without\s+(any\s+)?(fee|payment|charge|cost))\b/iu', $s)) {
            continue;
        }
        $asks = preg_match('/\b(application|registration|interview|screening|recruitment|acceptance|enrol?ment|processing|training|medical|uniform|form)\s+(fee|fees|charge|charges|deposit)\b/iu', $s)
            && preg_match('/\b(pay|paid|payable|payment|transfer|send|deposit|refundable|non-refundable|applicants?|candidates?|you|your)\b/iu', $s) && !preg_match('/\b(customers?|clients?|merchants?|revenue|reconcil\w*)\b/iu', $s);
        $money = preg_match('/\b(pay|transfer|deposit|send|remit)\b.{0,40}(₦|NGN|naira|\bN)\s?\d[\d,.]*.{0,80}\b(interview|application|apply|form|slot|employment|training|secure)\b/iu', $s);
        $secret = preg_match('/\b(send|provide|submit|share|enter|supply|forward|give)\b.{0,60}\b(your|their)\b.{0,30}\b(BVN|ATM\s+card|card\s+number|PIN|OTP|bank\s+(account\s+)?details|account\s+number)\b/iu', $s);
        $buy = preg_match('/\b(buy|purchase|obtain)\b.{0,30}\b(application\s+form|employment\s+form|job\s+slot|slot)\b/iu', $s);
        if ($asks || $money || $secret || $buy) {
            $out[] = mb_substr($s, 0, 160);
        }
    }
    return array_slice($out, 0, 3);
}

/**
 * Check one vacancy. Pure apart from the mail-domain lookup.
 * @return array{0:string, 1:list<array{0:string,1:string}>} verdict and [ok|note|bad, text]
 */
function job_find_check(array $item, array $source, ?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable('now', utc());
    $kind = job_source_kind((string) $source['address'])['kind'];
    $domain = job_source_domain($source);
    $checks = [];
    $hold = false;

    if ($source['role'] !== 'employer') {
        $hold = true;
        $checks[] = ['note', "Listed by {$source['name']}, not by the employer itself."];
    } elseif ($source['confirmed_how'] === '') {
        $hold = true;
        $checks[] = ['note', "Nobody has confirmed yet that this job list belongs to {$source['name']}."];
    } else {
        $checks[] = ['ok', "On {$source['name']}’s own job list" . ($source['confirmed_how'] === 'link' ? ', which its website leads to.' : ', as checked by an administrator.')];
    }

    $apply = $item['apply_url'] !== '' ? $item['apply_url'] : $item['url'];
    $host = (string) parse_url($apply, PHP_URL_HOST);
    $fits = job_host_within($apply, $domain);
    foreach ($kind === 'page' ? [(string) preg_replace('/^www\./', '', strtolower((string) parse_url((string) $source['address'], PHP_URL_HOST)))] : JOB_SOURCE_KINDS[$kind][1] as $d) {
        $fits = $fits || job_host_within($apply, $d);
    }
    if (preg_match('/(^|\.)(wa\.me|whatsapp\.com|t\.me|telegram\.me|bit\.ly|tinyurl\.com|forms\.gle)$/i', $host)) {
        $checks[] = ['bad', "People would apply through $host, which hides who is behind it."];
    } elseif ($fits) {
        $checks[] = ['ok', "The application page is on $host."];
    } else {
        $hold = true;
        $checks[] = ['note', "The application page is on $host, which is neither the employer’s site nor its job system."];
    }

    $scam = job_scam_sentences($item['text']);
    foreach ($scam as $s) {
        $checks[] = ['bad', "Asks for money or bank details: “{$s}”"];
    }
    if ($scam === [] && $item['text'] !== '') {
        $checks[] = ['ok', 'The advert does not ask for money or bank details.'];
    } elseif ($item['text'] === '') {
        $hold = true;
        $checks[] = ['note', 'The text of the advert could not be read.'];
    }

    preg_match_all('/[a-z0-9._%+-]+@([a-z0-9-]+(?:\.[a-z0-9-]+)+)/i', $item['text'], $m);
    foreach (array_slice(array_unique(array_map('strtolower', $m[1])), 0, 3) as $d) {
        if (in_array($d, DNS_KNOWN_DOMAINS, true)) {
            $hold = true;
            $checks[] = ['note', "The advert gives a free email address ($d)."];
        } elseif ($domain !== '' && $d !== $domain && !str_ends_with($d, '.' . $domain)) {
            $checks[] = ['note', "The advert gives an email address at $d, not $domain."];
        }
        if (email_domain_status($d) === 'none') {
            $checks[] = ['bad', "No mail can reach the address at $d."];
        }
    }

    if ($item['posted_on'] !== null) {
        $days = (int) floor(($now->getTimestamp() - (int) strtotime($item['posted_on'] . ' UTC')) / 86400);
        if ($days > JOB_FINDER_OLD_DAYS) {
            $hold = true;
            $checks[] = ['note', 'First advertised on ' . fmt_date($item['posted_on'] . ' 12:00:00', 'j F Y') . ': it may be a standing advert with no opening behind it.'];
        }
    }
    $bad = in_array('bad', array_column($checks, 0), true);
    return [$bad ? 'suspicious' : ($hold ? 'unconfirmed' : 'confirmed'), $checks];
}

/* ---- Reading and storing ---------------------------------------------------------------- */

/** Read one source and bring the stored vacancies up to date. Returns a line for the log. */
function job_source_run(array $source, ?DateTimeImmutable $now = null): string
{
    $now = ($now ?? new DateTimeImmutable('now', utc()))->setTimezone(utc());
    $sql = $now->format('Y-m-d H:i:s');
    $today = $now->setTimezone(site_tz())->format('Y-m-d');
    $sid = (int) $source['id'];
    $known = [];
    foreach (q_all('SELECT ref, status, read_at FROM job_finds WHERE source_id = ? ORDER BY read_at', [$sid]) as $r) {
        $known[$r['ref']] = in_array($r['status'], ['skipped', 'dismissed'], true) || $r['read_at'] > $now->modify($r['status'] === 'approved' ? '-20 hours' : '-3 days')->format('Y-m-d H:i:s');
    }
    try {
        job_source_confirm_by_link($source);
        $source = job_source_find($sid) ?? $source;
        $read = job_source_read($source, $known);
    } catch (DomainException $e) {
        db_update('job_sources', $sid, ['last_run_at' => $sql, 'last_error' => mb_substr($e->getMessage(), 0, 300)]);
        return $source['name'] . ': ' . $e->getMessage();
    }
    $new = 0;
    $listed = $read['seen'];
    foreach ($read['items'] as $i) {
        $ref = sha1($i['id']);
        $listed[] = $ref;
        [$verdict, $checks] = job_find_check($i, $source, $now);
        $same = sha1(mb_strtolower($i['title'] . '|' . $i['organisation'] . '|' . $i['location']));
        $row = ['same_key' => $same, 'url' => $i['url'], 'apply_url' => $i['apply_url'], 'title' => $i['title'], 'organisation' => $i['organisation'], 'location' => $i['location'], 'job_type' => $i['job_type'],
            'is_remote' => $i['is_remote'], 'salary_text' => $i['salary_text'], 'posted_on' => $i['posted_on'], 'closing_date' => $i['closing_date'], 'checks' => json_encode($checks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            'verdict' => $verdict, 'missed' => 0, 'last_seen_at' => $sql, 'read_at' => $sql];
        $old = q_one('SELECT f.id, f.status, f.job_id, j.status AS job_status FROM job_finds f LEFT JOIN jobs j ON j.id = f.job_id WHERE f.source_id = ? AND f.ref = ?', [$sid, $ref]);
        $closed = $i['closing_date'] !== null && $i['closing_date'] < $today;
        $twin = q_val("SELECT id FROM job_finds WHERE same_key = ? AND status IN ('new','approved') AND id <> ? LIMIT 1", [$same, $old['id'] ?? 0]) !== null;
        $status = match (true) {
            !empty($i['skip']) => 'skipped',
            $closed => 'gone',
            ($old['status'] ?? '') === 'approved' && $old['job_status'] === 'expired' => 'new', // its time on the board ran out, but the employer still lists it
            in_array($old['status'] ?? '', ['approved', 'dismissed'], true) => $old['status'],
            $twin => 'duplicate',
            default => 'new',
        };
        if ($old === null) {
            db_insert('job_finds', $row + ['source_id' => $sid, 'ref' => $ref, 'status' => $status, 'first_seen_at' => $sql]);
            $new += $status === 'new' ? 1 : 0;
            continue;
        }
        if ($old['status'] === 'approved' && $status === 'approved' && $old['job_id'] !== null) {
            if ($verdict === 'suspicious') {
                job_find_take_down((int) $old['job_id'], $sql);
                $status = 'new';
            } else {
                job_find_refresh_job((int) $old['job_id'], $i, $verdict, $sql);
            }
        } elseif ($status === 'gone' && $old['job_id'] !== null) {
            job_find_take_down((int) $old['job_id'], $sql);
        }
        db_update('job_finds', (int) $old['id'], $row + ['status' => $status]);
    }
    foreach (array_chunk($read['seen'], 200) as $refs) {
        q('UPDATE job_finds SET missed = 0, last_seen_at = ? WHERE source_id = ? AND ref IN (' . implode(',', array_fill(0, count($refs), '?')) . ')', [$sql, $sid, ...$refs]);
    }
    // No longer listed: after two readings in a row it is closed, and leaves the board.
    q("UPDATE job_finds SET missed = LEAST(missed + 1, 250) WHERE source_id = ? AND status <> 'gone' AND last_seen_at < ?", [$sid, $sql]);
    $gone = 0;
    foreach (q_all("SELECT id, job_id FROM job_finds WHERE source_id = ? AND status <> 'gone' AND missed >= ?", [$sid, JOB_FINDER_MISSED]) as $f) {
        if ($f['job_id'] !== null) {
            job_find_take_down((int) $f['job_id'], $sql);
        }
        db_update('job_finds', (int) $f['id'], ['status' => 'gone']);
        $gone++;
    }
    db_update('job_sources', $sid, ['last_run_at' => $sql, 'last_ok_at' => $sql, 'last_error' => '', 'last_found' => count(array_filter($read['items'], static fn (array $i): bool => empty($i['skip']))) + count($read['seen'])]);
    return "{$source['name']}: $new new, $gone closed";
}

function job_find_take_down(int $jobId, string $nowSql): void
{
    q("UPDATE jobs SET status = 'expired', expires_at = ? WHERE id = ? AND status = 'published'", [$nowSql, $jobId]);
}

/** A vacancy on the board that is still listed: new date of the check, and the employer's closing date. */
function job_find_refresh_job(int $jobId, array $item, string $verdict, string $nowSql): void
{
    $job = q_one("SELECT id, published_at, confirmed_how FROM jobs WHERE id = ? AND status = 'published'", [$jobId]);
    if ($job === null) {
        return;
    }
    db_update('jobs', $jobId, ['closing_date' => $item['closing_date'], 'expires_at' => job_expiry((string) $job['published_at'], $item['closing_date'])]
        + ($job['confirmed_how'] === 'employer' && $verdict === 'confirmed' ? ['confirmed_at' => $nowSql] : []));
}

/** Read all sources that are switched on, oldest reading first. */
function job_finder_run(?DateTimeImmutable $now = null, int $seconds = JOB_FINDER_SECONDS): string
{
    $start = microtime(true);
    $lines = [];
    if ((int) q_val("SELECT GET_LOCK('gather_job_finder', 0)") !== 1) {
        return 'already running';
    }
    try {
        foreach (q_all('SELECT * FROM job_sources WHERE is_active = 1 ORDER BY last_run_at IS NOT NULL, last_run_at, id') as $s) {
            if (microtime(true) - $start > $seconds) {
                $lines[] = 'the rest next time';
                break;
            }
            $lines[] = job_source_run($s, $now);
        }
        // Jobs whose source could not be read for a week, or was switched off: we no longer know that they are open.
        $sql = ($now ?? new DateTimeImmutable('now', utc()))->setTimezone(utc());
        foreach (q_all("SELECT f.id, f.job_id FROM job_finds f JOIN jobs j ON j.id = f.job_id WHERE f.status = 'approved' AND j.status = 'published' AND f.last_seen_at < ?", [$sql->modify('-' . JOB_FINDER_STALE_DAYS . ' days')->format('Y-m-d H:i:s')]) as $f) {
            job_find_take_down((int) $f['job_id'], $sql->format('Y-m-d H:i:s'));
            db_update('job_finds', (int) $f['id'], ['status' => 'gone']);
        }
        q("DELETE FROM job_finds WHERE status = 'gone' AND last_seen_at < ?", [$sql->modify('-180 days')->format('Y-m-d H:i:s')]);
    } finally {
        q_val("SELECT RELEASE_LOCK('gather_job_finder')");
    }
    return $lines === [] ? 'no sources' : implode('; ', $lines);
}

/* ---- Sources and approval ---------------------------------------------------------------- */

function job_source_find(int $id): ?array
{
    return q_one('SELECT * FROM job_sources WHERE id = ?', [$id]);
}

/** @return array{0:array, 1:array<string,string>} */
function job_source_validate(array $in): array
{
    $s = static fn (string $k): string => trim(is_string($in[$k] ?? null) ? $in[$k] : '');
    $d = ['name' => $s('name'), 'role' => $s('role') === 'service' ? 'service' : 'employer', 'address' => $s('address'), 'employer_site' => $s('employer_site'),
        'places' => $s('places'), 'permission_note' => $s('permission_note'), 'is_active' => $s('is_active') === '1' ? 1 : 0];
    $e = [];
    if ($d['name'] === '' || mb_strlen($d['name']) > 160) {
        $e['name'] = 'Enter the name (up to 160 characters).';
    }
    foreach (['address' => true, 'employer_site' => $d['role'] === 'employer'] as $k => $needed) {
        if ($d[$k] === '' ? $needed : (strlen($d[$k]) > 500 || job_finder_url($d[$k]) === '' || !str_starts_with(strtolower($d[$k]), 'https://'))) {
            $e[$k] = 'Use a full link starting with https://';
        }
    }
    foreach (['places' => 300, 'permission_note' => 300] as $k => $max) {
        if (mb_strlen($d[$k]) > $max) {
            $e[$k] = "Keep this under $max characters.";
        }
    }
    if (!isset($e['address']) && $d['role'] === 'employer' && $d['employer_site'] !== '' && job_source_kind($d['employer_site'])['kind'] !== 'page') {
        $e['employer_site'] = 'This is the job system again. Give a page on the employer’s own website.';
    }
    if (!isset($e['address']) && $d['role'] === 'service' && job_source_kind($d['address'])['kind'] === 'page' && $d['permission_note'] === '') {
        $e['permission_note'] = 'Say who gave permission to use this list, and when.';
    }
    return [$d, $e];
}

/** Save a source. A new address or employer page needs confirming again. */
function job_source_save(array $d, ?array $old, bool $confirmed, int $adminId): int
{
    if ($old !== null && ($old['address'] !== $d['address'] || $old['employer_site'] !== $d['employer_site'] || $old['role'] !== $d['role'])) {
        $d += ['confirmed_how' => '', 'confirmed_at' => null, 'confirmed_by' => null];
        $old['confirmed_how'] = '';
    } elseif (!$confirmed && ($old['confirmed_how'] ?? '') === 'person') {
        $d += ['confirmed_how' => '', 'confirmed_at' => null, 'confirmed_by' => null];
    }
    if ($confirmed && $d['role'] === 'employer' && ($old['confirmed_how'] ?? '') === '') {
        $d = ['confirmed_how' => 'person', 'confirmed_at' => utc_now(), 'confirmed_by' => $adminId] + $d;
    }
    if ($old === null) {
        return db_insert('job_sources', $d);
    }
    db_update('job_sources', (int) $old['id'], $d);
    return (int) $old['id'];
}

/** Delete a source; what it put on the board goes too, since nobody checks it any more. */
function job_source_delete(int $id): void
{
    foreach (q_all("SELECT job_id FROM job_finds WHERE source_id = ? AND job_id IS NOT NULL AND status = 'approved'", [$id]) as $f) {
        job_find_take_down((int) $f['job_id'], utc_now());
    }
    q('DELETE FROM job_sources WHERE id = ?', [$id]);
}

/** The text on the board: facts only, in our own words. */
function job_find_summary(array $f): string
{
    $out = $f['organisation'] . ' is looking for: ' . $f['title'] . ($f['location'] !== '' ? ' (' . $f['location'] . ')' : '') . '.';
    if ($f['posted_on'] !== null) {
        $out .= "\n\nFirst advertised on " . fmt_date($f['posted_on'] . ' 12:00:00', 'j F Y') . '.';
    }
    return $out . "\n\nThe duties, the requirements and how to apply are on the original advert. Read it in full before you apply.";
}

/**
 * Put a vacancy on the board. One that is not confirmed needs $checked: the admin has asked the employer.
 * @return ?int the job, or null when it cannot be approved
 */
function job_find_approve(int $id, int $adminId, bool $checked = false, ?DateTimeImmutable $now = null): ?int
{
    $now = ($now ?? new DateTimeImmutable('now', utc()))->setTimezone(utc());
    $sql = $now->format('Y-m-d H:i:s');
    $f = q_one("SELECT f.*, s.name AS source_name FROM job_finds f JOIN job_sources s ON s.id = f.source_id WHERE f.id = ? AND f.status = 'new'", [$id]);
    if ($f === null || ($f['verdict'] !== 'confirmed' && !$checked) || job_expiry($sql, $f['closing_date']) <= $sql) {
        return null;
    }
    if (q("UPDATE job_finds SET status = 'approved' WHERE id = ? AND status = 'new'", [$id])->rowCount() !== 1) {
        return null; // another admin was first
    }
    $employer = $f['verdict'] === 'confirmed';
    $job = db_insert('jobs', ['user_id' => null, 'title' => $f['title'], 'organisation' => $f['organisation'], 'location' => $f['location'], 'job_type' => $f['job_type'], 'is_remote' => $f['is_remote'],
        'salary_text' => $f['salary_text'], 'description' => job_find_summary($f), 'apply_url' => $f['url'], 'closing_date' => $f['closing_date'], 'status' => 'published', 'published_at' => $sql,
        'expires_at' => job_expiry($sql, $f['closing_date']), 'reviewed_by' => $adminId, 'reviewed_at' => $sql, 'source_name' => $f['source_name'],
        'confirmed_how' => $employer ? 'employer' : 'person', 'confirmed_at' => $employer ? $f['last_seen_at'] : $sql]);
    db_update('job_finds', $id, ['job_id' => $job]);
    return $job;
}

function job_find_dismiss(int $id): bool
{
    return q("UPDATE job_finds SET status = 'dismissed' WHERE id = ? AND status = 'new'", [$id])->rowCount() === 1;
}

/** Waiting vacancies per verdict. */
function job_finds_counts(): array
{
    $out = ['confirmed' => 0, 'unconfirmed' => 0, 'suspicious' => 0];
    foreach (q_all("SELECT verdict, COUNT(*) AS n FROM job_finds WHERE status = 'new' GROUP BY verdict") as $r) {
        $out[$r['verdict']] = (int) $r['n'];
    }
    return $out;
}

/** What the board says about where a job comes from; '' for posts by members. */
function job_confirmed_text(array $job): string
{
    $day = $job['confirmed_at'] !== null ? fmt_date($job['confirmed_at'], 'j F Y') : '';
    return match ($job['confirmed_how']) {
        'employer' => "This vacancy was on {$job['organisation']}’s own job list when we last looked, on $day.",
        'person' => "Our team checked this vacancy on $day.",
        default => '',
    };
}
