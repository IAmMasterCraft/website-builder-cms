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
