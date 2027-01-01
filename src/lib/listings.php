<?php
declare(strict_types=1);

/*
 * Addendum K2: businesses and products. A record has two addresses:
 * website_url, which an editor types, and approved_url, which only a super
 * admin sets by approving it. Everything visitors get comes from
 * listing_public() and listings_public(), which never read the first one.
 * Cards, menus, buttons and /go/<record> all end in listing_href().
 */

const LISTING_STATUSES = ['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'];
const LISTING_READINESS = ['' => 'Not shown', 'available' => 'Available', 'pilot' => 'Pilot', 'development' => 'In development', 'soon' => 'Coming soon'];
/** The only columns public code may load. website_url is left out on purpose. */
const LISTING_PUBLIC_SQL = 'id, name, slug, summary, category, logo_media_id, cover_media_id, image_alt, readiness, approved_url, button_label, without_url';
const LISTING_LINK = '#^/go/([a-z0-9][a-z0-9-]{0,189})$#';

/** A published record by its short name, as visitors may see it; null for anything else. */
function listing_public(string $slug): ?array
{
    if (!feature_on('listings') || !preg_match('/^[a-z0-9][a-z0-9-]{0,189}$/', $slug)) {
        return null;
    }
    return q_one('SELECT ' . LISTING_PUBLIC_SQL . " FROM listings WHERE slug = ? AND status = 'published'", [$slug]);
}

/** Published records in order, optionally of one category. @return list<array> */
function listings_public(string $category = '', int $limit = 0): array
{
    if (!feature_on('listings')) {
        return [];
    }
    return q_all('SELECT ' . LISTING_PUBLIC_SQL . " FROM listings WHERE status = 'published'" . ($category !== '' ? ' AND category = ?' : '') . ' ORDER BY sort, name, id' . ($limit > 0 ? ' LIMIT ' . $limit : ''), $category !== '' ? [$category] : []);
}

/** Where a record leads: its approved website, else the enquiry form with the record filled in, else nowhere (''). */
function listing_href(array $l): string
{
    $url = (string) ($l['approved_url'] ?? '');
    if (listing_url_problem($url) === null) {
        return $url;
    }
    return $l['without_url'] === 'enquiry' ? listing_enquiry_href($l) : '';
}

/** The enquiry form with this record filled in; '' when no page has a form. */
function listing_enquiry_href(array $l): string
{
    $form = enquiry_form_url();
    return $form === '' ? '' : $form . '?about=' . rawurlencode((string) $l['slug']) . '#cf-name';
}

function listing_button_label(array $l): string
{
    if (listing_url_problem((string) ($l['approved_url'] ?? '')) !== null) {
        return 'Make an enquiry'; // the button text is about the website, and this leads to the form
    }
    return trim((string) $l['button_label']) ?: 'Visit website';
}

/** What keeps an address from being approved, or null. An empty one is a problem too. */
function listing_url_problem(string $url): ?string
{
    if (!preg_match('#^https://[^\s"<>\\\\]+$#i', $url) || mb_strlen($url) > 500) {
        return 'Use a full address starting with https://';
    }
    $host = (string) parse_url($url, PHP_URL_HOST);
    if (!str_contains($host, '.') || parse_url($url, PHP_URL_USER) !== null) {
        return 'This is not the address of a website.';
    }
    return null;
}

/**
 * A link as it is printed: /go/<record> becomes what the record leads to now,
 * so one change reaches every button. Other links stay as they are.
 */
function listing_resolve_link(string $url): string
{
    if (!preg_match(LISTING_LINK, $url, $m)) {
        return $url;
    }
    $l = listing_public($m[1]);
    if ($l !== null) {
        return listing_href($l);
    }
    // Not a record: a site may have had an address of its own under /go/ before, such as a redirect. That link stays.
    $record = q_val('SELECT 1 FROM listings WHERE slug = ?', [$m[1]]) !== null;
    return !$record && (!feature_on('listings') || redirect_find('/go/' . $m[1]) !== null) ? $url : '';
}

/** Resolve every link field of a section, lists included, by its schema. */
function listing_resolve_settings(array $fields, array $settings): array
{
    foreach ($fields as $f) {
        $v = $settings[$f['key']] ?? null;
        if ($f['type'] === 'url' && is_string($v)) {
            $settings[$f['key']] = listing_resolve_link($v);
        } elseif ($f['type'] === 'repeater' && is_array($v)) {
            $settings[$f['key']] = array_map(static fn (mixed $item): mixed => is_array($item) ? listing_resolve_settings($f['fields'], $item) : $item, $v);
        }
    }
    return $settings;
}

/** What the page editor offers for link fields: the record's permanent link and its name. @return list<array{value:string,label:string}> */
function listing_link_choices(): array
{
    return array_map(static fn (array $l): array => ['value' => '/go/' . $l['slug'], 'label' => (string) $l['name']], listings_public());
}

// ---- The enquiry form ------------------------------------------------------------

/** Published pages everyone can open that have a contact form for messages. @return array<int,string> id => title */
function enquiry_form_pages(): array
{
    $out = [];
    foreach (q_all('SELECT id, title, sections FROM pages WHERE ' . published_sql() . " AND visibility = 'public' AND sections LIKE '%\"contact\"%' ORDER BY title, id") as $p) {
        foreach (builder_decode((string) $p['sections']) as $s) {
            $set = (array) ($s['settings'] ?? []) + \Sections\Contact::defaults();
            if (($s['type'] ?? '') === \Sections\Contact::KEY && empty($s['hidden']) && !empty($set['show_form']) && $set['purpose'] === 'message') {
                $out[(int) $p['id']] = (string) $p['title'];
                break;
            }
        }
    }
    return $out;
}

/**
 * The page enquiry buttons open: the one chosen in Enquiry settings, else the
 * first with a form; '' when there is none. Kept for the request, because a
 * page of cards asks once for each; $fresh looks again.
 */
function enquiry_form_url(bool $fresh = false): string
{
    static $known = null;
    if ($known !== null && !$fresh) {
        return $known;
    }
    $pages = enquiry_form_pages();
    $id = (int) setting('enquiries.page_id', 0);
    $id = isset($pages[$id]) ? $id : (int) (array_key_first($pages) ?? 0);
    $row = $id > 0 ? q_one('SELECT id, slug FROM pages WHERE id = ?', [$id]) : null;
    return $known = $row === null ? '' : content_public_url('page', $row);
}

// ---- Admin -------------------------------------------------------------------------

/** @return list<string> */
function listing_categories(): array
{
    return array_map('strval', array_column(q_all("SELECT DISTINCT category FROM listings WHERE category <> '' ORDER BY category"), 'category'));
}

/** Section option: all, or one category. @return array<string,string> */
function listing_category_any_options(): array
{
    $cats = listing_categories();
    return ['' => 'All categories'] + (array_combine($cats, $cats) ?: []);
}

/** Who can be responsible for enquiries about a record. @return array<string,string> */
function listing_owner_options(): array
{
    $out = ['' => 'Nobody in particular'];
    foreach (enquiry_staff(null) as $id => $u) {
        $out[(string) $id] = (string) $u['display_name'];
    }
    return $out;
}

/** Content-type hook. The short name is what links are made of, so it stays what it was. */
function listing_validate(array $data, array $input, array &$errors, ?array $existing): array
{
    if ($existing !== null) {
        $data['slug'] = $existing['slug'];
        // Somebody who no longer answers enquiries is simply not responsible any more.
        if (isset($errors['owner_id']) && (string) ($input['owner_id'] ?? '') === (string) $existing['owner_id']) {
            unset($errors['owner_id']);
            $data['owner_id'] = null;
        }
    }
    $url = (string) ($data['website_url'] ?? '');
    if ($url !== '' && !isset($errors['website_url']) && ($problem = listing_url_problem($url)) !== null) {
        $errors['website_url'] = $problem;
    }
    return $data;
}

/** Is the address somebody typed different from the one visitors get? */
function listing_waits(array $l): bool
{
    return (string) ($l['website_url'] ?? '') !== (string) ($l['approved_url'] ?? '');
}

/** The same in SQL, for records in use. Exact, like listing_waits(): /Shop and /shop are two addresses. */
const LISTING_WAITING_SQL = "BINARY COALESCE(website_url, '') <> BINARY COALESCE(approved_url, '') AND status <> 'archived'";

/** Records whose address waits for a super admin (0 for everybody else). */
function listings_waiting_count(?array $user): int
{
    return feature_on('listings') && user_can($user, 'super_admin') ? (int) q_val('SELECT COUNT(*) FROM listings WHERE ' . LISTING_WAITING_SQL) : 0;
}

/**
 * Make the typed address the one visitors get. $seen is the address the
 * super admin had on the screen: if it was changed since, nothing happens.
 * @return ?string what is wrong, or null when it is approved
 */
function listing_approve(array $l, string $seen, int $userId): ?string
{
    $url = (string) ($l['website_url'] ?? '');
    if (($problem = listing_url_problem($url)) !== null) {
        return $url === '' ? 'There is no address to approve.' : $problem;
    }
    $done = q('UPDATE listings SET approved_url = website_url, approved_at = UTC_TIMESTAMP(), approved_by = ? WHERE id = ? AND BINARY website_url = BINARY ?', [$userId, (int) $l['id'], $seen])->rowCount();
    return $done === 1 ? null : 'The address was changed while you were looking at it. Check it again.';
}

/** Visitors stop getting the website at once. What was typed stays for later. */
function listing_withdraw(int $id): void
{
    q('UPDATE listings SET approved_url = NULL, approved_at = NULL, approved_by = NULL WHERE id = ?', [$id]);
}
