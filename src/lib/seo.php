<?php
declare(strict_types=1);

/*
 * Addendum J: what search engines are told. J2: hide a test site from them.
 * J3: schema.org details of events and posts. Everything printed comes from
 * the item itself; what is not filled in is left out.
 */

/** J2: is the whole site hidden from search engines? config.php can force it on (a test copy of a live database). */
function search_hidden(): bool
{
    return config('hide_from_search', null) === true || setting('site.hide_from_search', false) === true;
}

/** Forced on in config.php: the switch in Site settings cannot turn it off. */
function search_hidden_forced(): bool
{
    return config('hide_from_search', null) === true;
}

/** The <script type="application/ld+json"> block (data, never executed; JSON escaped for HTML). */
function jsonld_html(?array $data): string
{
    if ($data === null) {
        return '';
    }
    return '<script type="application/ld+json">' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . '</script>';
}

/** Is an event or post public and out now? Drafts, future and members-only items describe themselves to nobody. */
function item_is_public(array $row): bool
{
    return $row['visibility'] === 'public'
        && ($row['status'] === 'published' || ($row['status'] === 'scheduled' && $row['publish_at'] !== null && $row['publish_at'] <= utc_now()));
}

/** The site's owner for schema.org: the kind chosen in the settings (one person has a picture, an organisation a logo). */
function seo_organization(): array
{
    $type = org_facts()['type'] ?: 'Organization';
    $out = ['@type' => $type, '@id' => seo_id('organization'), 'name' => (string) setting('site.name'), 'url' => base_url('/')];
    // The whole logo: the share picture would cut it to a wide rectangle.
    $logo = media_find((int) setting('site.logo_media_id', 0) ?: null);
    if ($logo !== null && $logo['kind'] === 'image' && $logo['visibility'] === 'public') {
        $logo = media_url($logo, 800);
        $out[$type === 'Person' ? 'image' : 'logo'] = ['@type' => 'ImageObject', 'url' => base_url($logo)];
    }
    return $out;
}

/** J3: one event, or null when it is not public. The online link itself is never published. */
function event_jsonld(array $event, ?string $image = null): ?array
{
    if (!item_is_public($event)) {
        return null;
    }
    $tz = in_array((string) ($event['timezone'] ?? ''), DateTimeZone::listIdentifiers(), true) ? new DateTimeZone((string) $event['timezone']) : site_tz();
    $url = base_url(event_url($event));
    $out = ['@context' => 'https://schema.org', '@type' => 'Event', 'name' => (string) $event['title'], 'url' => $url,
        'startDate' => utc_to_local((string) $event['start_at'], $tz)?->format(DATE_ATOM)];
    if (!empty($event['end_at'])) {
        $out['endDate'] = utc_to_local((string) $event['end_at'], $tz)?->format(DATE_ATOM);
    }
    $description = excerpt((string) ($event['summary'] ?: $event['body']), 500);
    if ($description !== '') {
        $out['description'] = $description;
    }
    if ($image !== null) {
        $out['image'] = [base_url($image)];
    }
    $name = trim((string) $event['venue_name']);
    $address = trim((string) preg_replace('/\s*\n\s*/', ', ', (string) $event['venue_address']));
    $places = [];
    if ($name !== '' || $address !== '') {
        $places[] = ['@type' => 'Place', 'name' => $name !== '' ? $name : $address] + ($address !== '' ? ['address' => $address] : []);
    }
    $online = trim((string) $event['online_url']) !== '';
    if ($online) {
        $places[] = ['@type' => 'VirtualLocation', 'url' => $url]; // the event's page, where people register
    }
    if ($places !== []) {
        $out['location'] = count($places) === 1 ? $places[0] : $places;
        $out['eventAttendanceMode'] = 'https://schema.org/' . (count($places) === 2 ? 'Mixed' : ($online ? 'Online' : 'Offline')) . 'EventAttendanceMode';
    }
    $out['organizer'] = array_intersect_key(seo_organization(), ['@type' => 1, '@id' => 1, 'name' => 1, 'url' => 1]);
    return $out;
}

/** When a post was published and last changed, with offset. @return array{published:string, modified:string} */
function post_seo_dates(array $post): array
{
    $published = (string) ($post['publish_at'] ?: $post['created_at']);
    return ['published' => iso_date($published), 'modified' => iso_date(max($published, (string) $post['updated_at']))];
}

/** J3: one post (with its category's base), or null when it is not public. */
function post_jsonld(array $post, array $authors = [], ?string $image = null): ?array
{
    if (!item_is_public($post)) {
        return null;
    }
    $url = base_url(post_url($post));
    $org = seo_organization();
    $dates = post_seo_dates($post);
    $out = ['@context' => 'https://schema.org', '@type' => ['news' => 'NewsArticle', 'blog' => 'BlogPosting'][$post['base']] ?? 'Article',
        'headline' => (string) $post['title'], 'url' => $url, 'mainEntityOfPage' => $url, 'datePublished' => $dates['published'], 'dateModified' => $dates['modified']];
    $description = excerpt((string) ($post['summary'] ?: $post['body']), 300);
    if ($description !== '') {
        $out['description'] = $description;
    }
    if ($image !== null) {
        $out['image'] = [base_url($image)];
    }
    $people = array_map(static fn (array $a): array => ['@type' => 'Person', 'name' => (string) $a['name'], 'url' => base_url(author_url($a))], array_values($authors));
    $out['author'] = $people !== [] ? $people : ['@type' => $org['@type'], '@id' => $org['@id'], 'name' => $org['name'], 'url' => $org['url']];
    $out['publisher'] = $org;
    return $out;
}
