<?php
declare(strict_types=1);

/*
 * Addendum L1 and L2: what a page tells search engines and AI assistants about
 * itself. One schema.org graph per page whose parts point at each other by
 * @id. Only what the owner filled in; nothing is guessed.
 */

/** schema.org type => label on the settings screen. */
const ORG_TYPES = [
    'Organization' => 'Organisation (general)', 'NGO' => 'Charity or non-profit', 'Corporation' => 'Company',
    'EducationalOrganization' => 'School, college or training provider', 'MedicalOrganization' => 'Health organisation',
    'NewsMediaOrganization' => 'News publisher', 'SportsOrganization' => 'Sports club or body', 'PerformingGroup' => 'Performing group',
    'GovernmentOrganization' => 'Public body', 'Person' => 'One person (a personal site)',
];

/** List filters that stand for a topic and may be listed; any other filter is only a view of the same list. */
const SEO_TOPIC_FILTERS = ['category' => 1];

function seo_id(string $name): string
{
    return base_url('/#' . $name);
}

/** The facts from the Search and AI settings, each a plain string or list. */
function org_facts(): array
{
    $f = (array) setting('org.facts', []);
    $list = static fn (string $k): array => array_values(array_filter(array_map(static fn (mixed $v): string => is_string($v) ? trim($v) : '', (array) ($f[$k] ?? [])), static fn (string $v): bool => $v !== ''));
    $type = (string) ($f['type'] ?? '');
    return ['type' => isset(ORG_TYPES[$type]) ? $type : '', 'legal_name' => trim((string) ($f['legal_name'] ?? '')), 'other_name' => trim((string) ($f['other_name'] ?? '')),
        'founded' => trim((string) ($f['founded'] ?? '')), 'about' => trim((string) ($f['about'] ?? '')), 'areas' => $list('areas'), 'topics' => $list('topics'), 'profiles' => $list('profiles')];
}

/** Profiles elsewhere: the social links of Site settings and the extra ones. @return list<string> */
function org_profiles(): array
{
    $all = array_merge(array_values((array) setting('social', [])), org_facts()['profiles']);
    return array_values(array_unique(array_filter($all, static fn (mixed $u): bool => is_string($u) && str_starts_with($u, 'https://'))));
}

/** One sentence about the organisation: the owner's, else the tagline. */
function org_about(): string
{
    return org_facts()['about'] !== '' ? org_facts()['about'] : trim((string) setting('site.tagline', ''));
}

/** The organisation in full, for the home page. */
function seo_org_node(): array
{
    $f = org_facts();
    $node = seo_organization();
    $person = $node['@type'] === 'Person';
    $names = array_values(array_filter([$f['other_name']]));
    $node += array_filter([
        'alternateName' => $names[0] ?? '', 'description' => org_about(), 'email' => trim((string) setting('contact.email', '')), 'telephone' => trim((string) setting('contact.phone', '')),
    ], static fn (string $v): bool => $v !== '');
    $address = trim((string) preg_replace('/\s*\n\s*/', ', ', (string) setting('contact.address', '')));
    if ($address !== '') {
        $node['address'] = ['@type' => 'PostalAddress', 'streetAddress' => $address];
    }
    if (org_profiles() !== []) {
        $node['sameAs'] = org_profiles();
    }
    if ($f['topics'] !== []) {
        $node['knowsAbout'] = $f['topics'];
    }
    if ($person) {
        return $node; // a person has no founding date, registration or service area
    }
    if ($f['legal_name'] !== '') {
        $node['legalName'] = $f['legal_name'];
    }
    if ($f['founded'] !== '') {
        $node['foundingDate'] = $f['founded'];
    }
    if ($f['areas'] !== []) {
        $node['areaServed'] = $f['areas'];
    }
    $number = trim((string) setting('org.charity_number', ''));
    if ($number !== '') {
        $node['identifier'] = ['@type' => 'PropertyValue', 'name' => (string) setting('org.registration_label', 'Registration number'), 'value' => $number];
    }
    return $node;
}

/** The breadcrumbs the page shows, read from its own HTML so that the data cannot differ. @return list<array{0:string,1:?string}> label, path */
function seo_breadcrumbs(string $html): array
{
    if (!preg_match('~<nav class="breadcrumbs"[^>]*>(.*?)</nav>~s', $html, $nav) || !preg_match_all('~<li[^>]*>(.*?)</li>~s', $nav[1], $items)) {
        return [];
    }
    $out = [];
    foreach ($items[1] as $li) {
        $label = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($li), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $href = preg_match('/<a [^>]*href="([^"]*)"/', $li, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : null;
        if ($label !== '') {
            $out[] = [$label, $href !== null && str_starts_with($href, '/') ? $href : null];
        }
    }
    return $out;
}

/** Questions and answers shown on this page, collected while it renders. Call without arguments to take them. @return list<array{0:string,1:string}> */
function seo_questions(?string $question = null, string $answer = ''): array
{
    static $all = [];
    if ($question !== null) {
        $answer = trim(strip_tags($answer, '<p><br><ul><ol><li><a><strong><em><b><i>'));
        if (trim($question) !== '' && trim(strip_tags($answer)) !== '') {
            $all[mb_strtolower(trim($question))] = [trim($question), $answer];
        }
        return [];
    }
    $out = array_values($all);
    $all = [];
    return $out;
}

/**
 * Title, address and listing of a public page, from what its controller passed
 * to the layout: each page of a list stands for itself, and a filtered list
 * asks not to be listed.
 * @return array{title:string, canonical:?string, noindex:bool}
 */
function seo_head(array $d): array
{
    $title = (string) ($d['title'] ?? '');
    $canonical = !empty($d['canonical']) ? (string) $d['canonical'] : null;
    $noindex = !empty($d['noindex']);
    $page = is_int($d['page'] ?? null) ? $d['page'] : 1;
    $query = is_array($d['query'] ?? null) ? $d['query'] : [];
    $noindex = $noindex || array_diff_key($query, SEO_TOPIC_FILTERS) !== [];
    if ($canonical !== null && !$noindex) {
        $own = array_filter(array_intersect_key($query, SEO_TOPIC_FILTERS) + ($page > 1 ? ['page' => $page] : []), static fn (mixed $v): bool => $v !== '');
        if ($own !== []) {
            $canonical .= (str_contains($canonical, '?') ? '&' : '?') . http_build_query($own, '', '&', PHP_QUERY_RFC3986);
        }
    }
    if ($page > 1) {
        $title = ($title !== '' ? $title . ', page ' : 'Page ') . $page;
        // A page past the end has nothing on it.
        $noindex = $noindex || (isset($d['total'], $d['per']) && ($page - 1) * (int) $d['per'] >= (int) $d['total']);
    }
    return ['title' => $title, 'canonical' => $canonical, 'noindex' => $noindex];
}

/** The whole graph of one page, or null for pages that are not to be listed. */
function seo_graph(array $d, array $head, string $html, string $pageTitle, string $description, ?string $image): ?array
{
    $questions = seo_questions();
    if ($head['noindex'] || $head['canonical'] === null) {
        return null;
    }
    $url = base_url($head['canonical']);
    $home = $head['canonical'] === '/';
    $main = is_array($d['jsonld'] ?? null) ? $d['jsonld'] : null;
    $graph = [];
    $graph[] = $home ? seo_org_node() : seo_organization();
    $graph[] = array_filter(['@type' => 'WebSite', '@id' => seo_id('website'), 'url' => base_url('/'), 'name' => (string) setting('site.name'),
        'alternateName' => org_facts()['other_name'], 'description' => trim((string) setting('site.tagline', '')), 'publisher' => ['@id' => seo_id('organization')], 'inLanguage' => 'en'], static fn (mixed $v): bool => $v !== '');
    $types = ['WebPage'];
    if (is_int($d['page'] ?? null)) {
        $types = ['CollectionPage'];
    } elseif (($main['@type'] ?? '') === 'Person') {
        $types = ['ProfilePage'];
    }
    if ($questions !== []) {
        $types[] = 'FAQPage';
    }
    $page = ['@type' => count($types) === 1 ? $types[0] : $types, '@id' => $url . '#webpage', 'url' => $url, 'name' => $pageTitle, 'isPartOf' => ['@id' => seo_id('website')], 'inLanguage' => 'en'];
    if (trim($description) !== '') {
        $page['description'] = excerpt($description, 300);
    }
    if ($home) {
        $page['about'] = ['@id' => seo_id('organization')];
    }
    if ($image !== null) {
        $page['primaryImageOfPage'] = ['@type' => 'ImageObject', 'url' => base_url($image)];
    }
    if (isset($d['og_article']['modified'])) {
        $page += ['datePublished' => $d['og_article']['published'], 'dateModified' => $d['og_article']['modified']];
    }
    $crumbs = seo_breadcrumbs($html);
    if (count($crumbs) > 1) {
        $page['breadcrumb'] = ['@id' => $url . '#breadcrumb'];
    }
    if ($main !== null) {
        unset($main['@context']);
        $page['mainEntity'] = ['@id' => $url . '#main'];
    }
    if ($questions !== []) {
        $list = array_map(static fn (array $q): array => ['@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]]], $questions);
        $page['mainEntity'] = $main !== null ? [$page['mainEntity'], ...$list] : $list;
    }
    $graph[] = $page;
    if (count($crumbs) > 1) {
        $items = [];
        foreach ($crumbs as $i => [$label, $href]) {
            $last = $i === count($crumbs) - 1;
            $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $label] + ($last ? ['item' => $url] : ($href !== null ? ['item' => base_url($href)] : []));
        }
        $graph[] = ['@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items];
    }
    if ($main !== null) {
        $graph[] = ['@id' => $url . '#main'] + $main;
    }
    if (business_jsonld_request() && feature_on('services') && ($places = business_jsonld()) !== null) {
        foreach ($places['@graph'] ?? [$places] as $n => $place) {
            unset($place['@context']);
            $graph[] = ['@id' => seo_id('location-' . ($n + 1))] + $place + (org_facts()['type'] === 'Person' ? [] : ['parentOrganization' => ['@id' => seo_id('organization')]]);
        }
    }
    return ['@context' => 'https://schema.org', '@graph' => $graph];
}

// ---- The main item of a page -----------------------------------------------------------

/** An amount in minor units as schema.org wants it: "45.00". */
function seo_price(int $minor): string
{
    return number_format($minor / 10 ** currency_decimals(), currency_decimals(), '.', '');
}

function service_jsonld(array $s, ?string $image = null): array
{
    $out = ['@type' => 'Service', 'name' => (string) $s['name'], 'url' => base_url('/services/' . $s['slug']), 'provider' => ['@id' => seo_id('organization')]];
    $description = excerpt((string) ($s['summary'] ?: $s['body']), 500);
    $out += array_filter(['description' => $description, 'serviceType' => trim((string) ($s['category'] ?? '')), 'image' => $image !== null ? base_url($image) : ''], static fn (string $v): bool => $v !== '');
    if (org_facts()['areas'] !== [] && org_facts()['type'] !== 'Person') {
        $out['areaServed'] = org_facts()['areas'];
    }
    // The same price the page shows; "on request" has none.
    $low = isset($s['price_minor']) ? (int) $s['price_minor'] : null;
    $high = isset($s['price_max_minor']) ? (int) $s['price_max_minor'] : null;
    $currency = site_currency();
    if ($low !== null && $s['price_type'] === 'fixed') {
        $out['offers'] = ['@type' => 'Offer', 'price' => seo_price($low), 'priceCurrency' => $currency, 'url' => $out['url']];
    } elseif ($low !== null && in_array($s['price_type'], ['from', 'range'], true)) {
        $spec = ['@type' => 'PriceSpecification', 'minPrice' => seo_price($low), 'priceCurrency' => $currency];
        if ($s['price_type'] === 'range' && $high !== null) {
            $spec['maxPrice'] = seo_price($high);
        }
        $out['offers'] = ['@type' => 'Offer', 'priceSpecification' => $spec, 'url' => $out['url']];
    }
    return $out;
}

/** A leader or an author, with what their page shows. $works: one of the organisation's own people (an author may be a guest). */
function person_jsonld(string $name, string $url, string $role, string $bio, array $social, ?string $image, bool $works = false): array
{
    $links = array_values(array_filter($social, static fn (mixed $u): bool => is_string($u) && str_starts_with($u, 'https://')));
    return ['@type' => 'Person', 'name' => $name, 'url' => base_url($url)]
        + array_filter(['jobTitle' => trim($role), 'description' => excerpt($bio, 500), 'image' => $image !== null ? base_url($image) : ''], static fn (string $v): bool => $v !== '')
        + ($links !== [] ? ['sameAs' => $links] : []) + ($works && org_facts()['type'] !== 'Person' ? ['worksFor' => ['@id' => seo_id('organization')]] : []);
}

function project_jsonld(array $p, ?string $image = null): array
{
    $words = array_values(array_filter(array_map(static fn (mixed $d): string => is_array($d) ? (string) ($d['name'] ?? '') : '', (array) ($p['disciplines'] ?? []))));
    return ['@type' => 'CreativeWork', 'name' => (string) $p['title'], 'url' => base_url(portfolio_url($p)), 'creator' => ['@id' => seo_id('organization')]]
        + array_filter(['description' => excerpt((string) ($p['summary'] ?: $p['body']), 500), 'dateCreated' => (string) ($p['year'] ?? ''), 'image' => $image !== null ? base_url($image) : ''], static fn (string $v): bool => $v !== '')
        + ($words !== [] ? ['keywords' => $words] : []);
}

function podcast_jsonld(array $show, ?string $image = null): array
{
    return ['@type' => 'PodcastSeries', 'name' => (string) $show['title'], 'url' => base_url(podcast_show_url($show)), 'webFeed' => base_url(podcast_feed_url($show)), 'publisher' => ['@id' => seo_id('organization')]]
        + array_filter(['description' => excerpt((string) ($show['summary'] ?: $show['description']), 500), 'image' => $image !== null ? base_url($image) : ''], static fn (string $v): bool => $v !== '');
}

function episode_jsonld(array $ep, array $show, ?array $audio, ?string $image = null): array
{
    $out = ['@type' => 'PodcastEpisode', 'name' => (string) $ep['title'], 'url' => base_url(episode_url($ep, $show)),
        'partOfSeries' => ['@type' => 'PodcastSeries', 'name' => (string) $show['title'], 'url' => base_url(podcast_show_url($show))]]
        + array_filter(['description' => excerpt((string) ($ep['summary'] ?: $ep['show_notes']), 500), 'datePublished' => !empty($ep['publish_at']) ? iso_date((string) $ep['publish_at']) : '',
            'image' => $image !== null ? base_url($image) : ''], static fn (string $v): bool => $v !== '');
    if ((int) ($ep['duration_seconds'] ?? 0) > 0) {
        $out['duration'] = 'PT' . (int) $ep['duration_seconds'] . 'S';
    }
    if ($audio !== null) {
        $out['associatedMedia'] = ['@type' => 'AudioObject', 'contentUrl' => $audio['url'], 'encodingFormat' => $audio['type']];
    }
    return $out;
}
