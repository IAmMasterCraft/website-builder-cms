<?php
declare(strict_types=1);

/*
 * Addendum E3: the portfolio. Projects (title, client, year, role,
 * disciplines, cover, gallery of images and video embeds, case study,
 * external link, featured, order), a grid with discipline filters that work
 * as plain links, project pages and the Portfolio section.
 */

/** Disciplines in order. @return list<array{id:int|string, name:string, slug:string}> */
function portfolio_disciplines(bool $usedOnly = false): array
{
    if ($usedOnly) {
        return q_all("SELECT d.* FROM portfolio_disciplines d
                       WHERE EXISTS (SELECT 1 FROM portfolio_project_disciplines pd JOIN portfolio_projects p ON p.id = pd.project_id
                                      WHERE pd.discipline_id = d.id AND p.status = 'published')
                       ORDER BY d.sort, d.name");
    }
    return q_all('SELECT * FROM portfolio_disciplines ORDER BY sort, name');
}

/** Checklist options for the project form. @return array<string,string> */
function discipline_options(): array
{
    $out = [];
    foreach (portfolio_disciplines() as $d) {
        $out[(string) $d['id']] = (string) $d['name'];
    }
    return $out;
}

/** Section option: every discipline, or one. @return array<string,string> */
function discipline_any_options(): array
{
    $out = ['' => 'All disciplines'];
    foreach (portfolio_disciplines() as $d) {
        $out[(string) $d['slug']] = (string) $d['name'];
    }
    return $out;
}

/**
 * Published projects, featured first, then by order. $discipline is a slug ('' = all).
 * @return list<array>
 */
function portfolio_published(string $discipline = '', int $limit = 0, bool $featuredOnly = false): array
{
    $where = ["p.status = 'published'"];
    $params = [];
    if ($discipline !== '') {
        $where[] = 'EXISTS (SELECT 1 FROM portfolio_project_disciplines pd JOIN portfolio_disciplines d ON d.id = pd.discipline_id WHERE pd.project_id = p.id AND d.slug = ?)';
        $params[] = $discipline;
    }
    if ($featuredOnly) {
        $where[] = 'p.featured = 1';
    }
    $rows = q_all('SELECT p.* FROM portfolio_projects p WHERE ' . implode(' AND ', $where)
        . ' ORDER BY p.featured DESC, p.sort, p.year DESC, p.id DESC' . ($limit > 0 ? ' LIMIT ' . $limit : ''), $params);
    media_preload(array_column($rows, 'cover_media_id'));
    return portfolio_attach_disciplines($rows);
}

/** Adds 'disciplines' (list of name/slug) to each project row. */
function portfolio_attach_disciplines(array $rows): array
{
    $ids = array_map('intval', array_column($rows, 'id'));
    $map = [];
    if ($ids) {
        foreach (q_all('SELECT pd.project_id, d.name, d.slug FROM portfolio_project_disciplines pd JOIN portfolio_disciplines d ON d.id = pd.discipline_id
                         WHERE pd.project_id IN (' . db_placeholders(count($ids)) . ') ORDER BY d.sort, d.name', $ids) as $r) {
            $map[(int) $r['project_id']][] = ['name' => (string) $r['name'], 'slug' => (string) $r['slug']];
        }
    }
    foreach ($rows as &$r) {
        $r['disciplines'] = $map[(int) $r['id']] ?? [];
    }
    unset($r);
    return $rows;
}

function portfolio_url(array $project): string
{
    return '/portfolio/' . rawurlencode((string) $project['slug']);
}

/** The gallery of a project, in order. Video items carry their resolved embed. @return list<array> */
function portfolio_items(int $projectId): array
{
    $rows = q_all('SELECT * FROM portfolio_items WHERE project_id = ? ORDER BY sort, id', [$projectId]);
    media_preload(array_filter(array_map(static fn (array $r): int => (int) ($r['media_id'] ?? 0), $rows)));
    foreach ($rows as &$r) {
        $r['embed'] = $r['kind'] === 'video' ? embed_resolve((string) $r['video_url']) : null;
        $r['media'] = $r['kind'] === 'image' && $r['media_id'] !== null ? media_find((int) $r['media_id']) : null;
    }
    unset($r);
    return $rows;
}

/** Content-type hook: the disciplines a project belongs to (form checklist). */
function portfolio_load_extra(array $row): array
{
    $row['disciplines'] = array_map('strval', array_column(q_all('SELECT discipline_id FROM portfolio_project_disciplines WHERE project_id = ?', [(int) $row['id']]), 'discipline_id'));
    return $row;
}

/** Content-type hook: save the disciplines ticked on the form. */
function portfolio_save_disciplines(int $projectId, array $input): void
{
    if (!isset($input['disciplines_present'])) {
        return;
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', is_array($input['disciplines'] ?? null) ? $input['disciplines'] : []), static fn (int $i): bool => $i > 0)));
    q('DELETE FROM portfolio_project_disciplines WHERE project_id = ?', [$projectId]);
    if ($ids) {
        foreach (array_map('intval', array_column(q_all('SELECT id FROM portfolio_disciplines WHERE id IN (' . db_placeholders(count($ids)) . ')', $ids), 'id')) as $did) {
            q('INSERT INTO portfolio_project_disciplines (project_id, discipline_id) VALUES (?, ?)', [$projectId, $did]);
        }
    }
}

/** Add a video to a project's gallery. Returns an error message or null. */
function portfolio_add_video(int $projectId, string $url, string $caption): ?string
{
    $url = trim($url);
    $embed = embed_resolve($url);
    if ($embed === null || $embed['kind'] !== 'iframe' || !in_array($embed['provider'], ['YouTube', 'Vimeo'], true)) {
        return 'Paste a YouTube or Vimeo link (it starts with https://).';
    }
    $sort = (int) q_val('SELECT COALESCE(MAX(sort), -1) + 1 FROM portfolio_items WHERE project_id = ?', [$projectId]);
    db_insert('portfolio_items', ['project_id' => $projectId, 'kind' => 'video', 'video_url' => mb_substr($url, 0, 500), 'caption' => mb_substr(trim($caption), 0, 300), 'sort' => $sort]);
    return null;
}

/** Previous and next published projects in list order, for the project page. @return array{0:?array,1:?array} */
function portfolio_neighbours(array $project): array
{
    $all = q_all("SELECT id, title, slug FROM portfolio_projects WHERE status = 'published' ORDER BY featured DESC, sort, year DESC, id DESC");
    $ids = array_map('intval', array_column($all, 'id'));
    $pos = array_search((int) $project['id'], $ids, true);
    if ($pos === false) {
        return [null, null];
    }
    return [$all[$pos - 1] ?? null, $all[$pos + 1] ?? null];
}

// ---- Addendum K3: case studies ------------------------------------------------------

const CASE_TYPES = ['' => 'Not chosen', 'client' => 'Client delivery', 'product' => 'Product capability', 'programme' => 'Programme model'];
const CASE_PERMISSIONS = ['not_asked' => 'Not asked yet', 'asked' => 'Asked, no answer yet', 'given' => 'Given', 'anonymised' => 'Not needed: anonymised', 'refused' => 'Refused'];
/** What visitors can read, in reading order: column => heading. */
const CASE_TEXTS = ['challenge' => 'The challenge', 'scope' => 'Scope', 'intervention' => 'What was done', 'outcome' => 'Outcome'];
const CASE_PRIVATE = ['evidence', 'permission_status', 'approver', 'reviewed_on', 'image_consent'];

/** Content-type fields of a case study. Private ones are stored apart (portfolio_private) and never loaded with a project. @return list<array> */
function portfolio_case_fields(): array
{
    $on = ['feature' => 'case_studies'];
    $hidden = $on + ['virtual' => true, 'private' => true];
    return [
        $on + ['name' => 'case_type', 'type' => 'select', 'label' => 'Type of case study', 'options' => CASE_TYPES, 'default' => '', 'help' => 'Visitors see it, so that a product or a model is never taken for work done for a client.'],
        $on + ['name' => 'sector', 'type' => 'text', 'label' => 'Sector', 'max' => 120],
        $on + ['name' => 'location', 'type' => 'text', 'label' => 'Place', 'max' => 160],
        $on + ['name' => 'delivered', 'type' => 'text', 'label' => 'Delivered', 'max' => 80, 'help' => 'In words, e.g. March 2026, or 2024 to 2025.'],
        $on + ['name' => 'challenge', 'type' => 'textarea', 'label' => 'Challenge', 'max' => 5000],
        $on + ['name' => 'scope', 'type' => 'textarea', 'label' => 'Scope', 'max' => 5000],
        $on + ['name' => 'intervention', 'type' => 'textarea', 'label' => 'Intervention', 'max' => 5000, 'help' => 'What was done.'],
        $on + ['name' => 'outcome', 'type' => 'textarea', 'label' => 'Outcome', 'max' => 5000],
        $on + ['name' => 'baseline', 'type' => 'text', 'label' => 'Baseline', 'max' => 300, 'help' => 'What the outcome is compared with.'],
        $on + ['name' => 'measurement_period', 'type' => 'text', 'label' => 'Measurement period', 'max' => 160],
        $on + ['name' => 'author_name', 'type' => 'text', 'label' => 'Written by', 'max' => 160],
        $on + ['name' => 'related_name', 'type' => 'text', 'label' => 'Related service or product', 'max' => 160],
        $on + ['name' => 'related_label', 'type' => 'text', 'label' => 'Its button text', 'max' => 60],
        $on + ['name' => 'related_url', 'type' => 'text', 'label' => 'Its link', 'max' => 500, 'help' => 'A page such as /services/training, a business or product such as /go/its-name, or a full https:// address.'],
        $hidden + ['name' => 'permission_status', 'type' => 'select', 'label' => 'Permission of the client', 'options' => CASE_PERMISSIONS, 'default' => 'not_asked'],
        $hidden + ['name' => 'approver', 'type' => 'text', 'label' => 'Approved by', 'max' => 160],
        $hidden + ['name' => 'reviewed_on', 'type' => 'date', 'label' => 'Last reviewed on'],
        $hidden + ['name' => 'evidence', 'type' => 'textarea', 'label' => 'Where the evidence is', 'max' => 1000, 'help' => 'The place of the files, not the files themselves.'],
        $hidden + ['name' => 'image_consent', 'type' => 'textarea', 'label' => 'Consent for the images', 'max' => 500],
    ];
}

/** New projects start as drafts while case studies are on. */
function portfolio_default_status(): string
{
    return feature_on('case_studies') ? 'draft' : 'published';
}

/** The private notes of a project, for its form in the admin area only. @return array<string,string> */
function portfolio_private(int $projectId): array
{
    $row = q_one('SELECT * FROM portfolio_private WHERE project_id = ?', [$projectId]) ?? ['permission_status' => 'not_asked'];
    $out = [];
    foreach (CASE_PRIVATE as $k) {
        $out[$k] = (string) ($row[$k] ?? '');
    }
    return $out;
}

/** What a case study still needs before it may be published. @return array<string,string> field => message */
function portfolio_case_missing(string $caseType, array $private): array
{
    return array_filter([
        'case_type' => $caseType === '' ? 'Choose the type before you publish it.' : '',
        'permission_status' => !in_array($private['permission_status'], ['given', 'anonymised'], true) ? 'To publish it, permission must be given, or the case study anonymised.' : '',
        'approver' => $private['approver'] === '' ? 'Name who approved it before you publish it.' : '',
        'reviewed_on' => $private['reviewed_on'] === '' ? 'Enter when it was last reviewed before you publish it.' : '',
    ]);
}

/** The private fields of a form, trimmed; null when the form did not have them. */
function portfolio_private_input(array $input): ?array
{
    if (($input['case_private'] ?? '') !== '1') {
        return null;
    }
    $out = [];
    foreach (CASE_PRIVATE as $k) {
        $out[$k] = is_string($input[$k] ?? null) ? trim($input[$k]) : '';
    }
    return $out;
}

/** Content-type hook. Nothing is checked while case studies are off. */
function portfolio_validate(array $data, array $input, array &$errors, ?array $existing): array
{
    if (!feature_on('case_studies')) {
        return $data;
    }
    if ((string) ($data['related_url'] ?? '') !== '' && safe_url((string) $data['related_url']) === '') {
        $errors['related_url'] = 'Use a page address such as /about, or a full link starting with https://.';
    }
    $stored = portfolio_private((int) ($existing['id'] ?? 0));
    $private = portfolio_private_input($input) ?? $stored;
    foreach (['evidence' => 1000, 'approver' => 160, 'image_consent' => 500] as $k => $max) {
        if (mb_strlen($private[$k]) > $max) {
            $errors[$k] = 'Keep this under ' . number_format($max) . ' characters.';
        }
    }
    if (!isset(CASE_PERMISSIONS[$private['permission_status']])) {
        $errors['permission_status'] = 'Choose one from the list.';
    }
    if ($private['reviewed_on'] !== '') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $private['reviewed_on']);
        if ($d === false || $d->format('Y-m-d') !== $private['reviewed_on']) {
            $errors['reviewed_on'] = 'Enter a valid date.';
        } elseif ($private['reviewed_on'] > enquiry_today()) {
            $errors['reviewed_on'] = 'This date is still to come.';
        }
    }
    if (($data['status'] ?? '') === 'published') {
        // A project that was public before case studies were switched on stays public until its permission is refused.
        $older = ($existing['status'] ?? '') === 'published' && portfolio_case_missing((string) ($existing['case_type'] ?? ''), $stored) !== [];
        if (!$older) {
            $errors += portfolio_case_missing((string) ($data['case_type'] ?? ''), $private);
        } elseif ($private['permission_status'] === 'refused') {
            $errors['permission_status'] = 'Permission was refused, so set the status to Draft.';
        }
    }
    return $data;
}

/** Content-type hook: disciplines, and the private notes in their own table. */
function portfolio_after_save(int $projectId, array $input): void
{
    portfolio_save_disciplines($projectId, $input);
    $private = feature_on('case_studies') ? portfolio_private_input($input) : null;
    if ($private !== null) {
        $private['reviewed_on'] = $private['reviewed_on'] === '' ? null : $private['reviewed_on'];
        $cols = array_keys($private);
        q('INSERT INTO portfolio_private (project_id, ' . implode(', ', array_map(db_ident(...), $cols)) . ') VALUES (?, ' . db_placeholders(count($cols)) . ')
            ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn (string $c): string => db_ident($c) . ' = VALUES(' . db_ident($c) . ')', $cols)), [$projectId, ...array_values($private)]);
    }
}

/**
 * What a project's page shows of its case study; nothing while the feature is off.
 * @return array{type:string, facts:array<string,string>, texts:array<string,string>, related:?array{name:string,label:string,href:string}}
 */
function portfolio_case(array $p): array
{
    $out = ['type' => '', 'facts' => [], 'texts' => [], 'related' => null];
    if (!feature_on('case_studies')) {
        return $out;
    }
    $filled = static fn (string $v): bool => trim($v) !== '';
    $out['type'] = (string) $p['case_type'] !== '' ? (CASE_TYPES[$p['case_type']] ?? '') : '';
    $out['facts'] = array_filter(['Sector' => (string) $p['sector'], 'Place' => (string) $p['location'], 'Delivered' => (string) $p['delivered'],
        'Baseline' => (string) $p['baseline'], 'Measured over' => (string) $p['measurement_period'], 'Written by' => (string) $p['author_name']], $filled);
    foreach (CASE_TEXTS as $col => $heading) {
        if ($filled((string) $p[$col])) {
            $out['texts'][$heading] = (string) $p[$col];
        }
    }
    $href = safe_url(listing_resolve_link((string) $p['related_url']));
    if ($filled((string) $p['related_name']) || ($href !== '' && $filled((string) $p['related_label']))) {
        $out['related'] = ['name' => (string) $p['related_name'], 'label' => trim((string) $p['related_label']) ?: 'Find out more', 'href' => link_available($href) ? $href : ''];
    }
    return $out;
}
