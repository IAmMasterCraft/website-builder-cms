<?php
declare(strict_types=1);

/*
 * Addendum E3: publishing. Author profiles with bylines (a post can have
 * several authors), author pages and feeds, series and magazine issues
 * (ordered contents), reading time, related posts and per-category feeds.
 * Series and issue placement are set on the post form; an issue's contents
 * are its posts in their issue order.
 */

const READING_WORDS_PER_MINUTE = 220;

/** Published authors in order (or every author for the admin). @return list<array> */
function authors_all(bool $publishedOnly = true): array
{
    return q_all('SELECT * FROM authors' . ($publishedOnly ? " WHERE status = 'published'" : '') . ' ORDER BY sort, name');
}

/** Checklist options for the post form. @return array<string,string> */
function author_options(): array
{
    $out = [];
    foreach (authors_all(false) as $a) {
        $out[(string) $a['id']] = (string) $a['name'] . ($a['status'] === 'published' ? '' : ' (draft)');
    }
    return $out;
}

/** Staff accounts an author profile can be linked to. @return array<string,string> */
function author_user_options(): array
{
    $out = ['' => 'Not linked'];
    foreach (q_all("SELECT id, display_name, email FROM users WHERE role IN ('super_admin','admin') AND status = 'active' ORDER BY display_name") as $u) {
        $out[(string) $u['id']] = $u['display_name'] . ' (' . $u['email'] . ')';
    }
    return $out;
}

/** @return array<string,string> */
function series_options(): array
{
    $out = ['' => 'Not in a series'];
    foreach (q_all('SELECT id, name FROM series ORDER BY sort, name') as $s) {
        $out[(string) $s['id']] = (string) $s['name'];
    }
    return $out;
}

/** @return array<string,string> */
function issue_options(): array
{
    $out = ['' => 'Not in an issue'];
    foreach (q_all('SELECT id, number, title, status FROM issues ORDER BY number DESC') as $i) {
        $out[(string) $i['id']] = 'No. ' . $i['number'] . ': ' . $i['title'] . ($i['status'] === 'published' ? '' : ' (draft)');
    }
    return $out;
}

function author_url(array $author): string
{
    return '/authors/' . rawurlencode((string) $author['slug']);
}

function issue_url(array $issue): string
{
    return '/issues/' . rawurlencode((string) $issue['slug']);
}

function series_url(array $series): string
{
    return '/series/' . rawurlencode((string) $series['slug']);
}

/** Minutes to read an HTML body (at least 1). */
function reading_minutes(?string $html): int
{
    $text = trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($text === '') {
        return 1;
    }
    $words = count(preg_split('/\s+/u', $text) ?: []);
    return max(1, (int) ceil($words / READING_WORDS_PER_MINUTE));
}

function reading_label(?string $html): string
{
    return reading_minutes($html) . ' min read';
}

/**
 * Bylines for a set of posts: post id => list of published authors in order.
 * @param list<int> $postIds
 * @return array<int, list<array>>
 */
function post_authors_map(array $postIds): array
{
    $postIds = array_values(array_unique(array_filter(array_map('intval', $postIds))));
    if ($postIds === [] || !feature_on('publishing')) {
        return [];
    }
    $out = [];
    foreach (q_all("SELECT pa.post_id, a.* FROM post_authors pa JOIN authors a ON a.id = pa.author_id
                     WHERE pa.post_id IN (" . db_placeholders(count($postIds)) . ") AND a.status = 'published' ORDER BY pa.sort, a.name", $postIds) as $r) {
        $out[(int) $r['post_id']][] = $r;
    }
    return $out;
}

/** "Ada Obi and Ben Lee", "A, B and C". */
function byline_names(array $authors): string
{
    $names = array_map(static fn (array $a): string => (string) $a['name'], $authors);
    if (count($names) <= 1) {
        return $names[0] ?? '';
    }
    $last = array_pop($names);
    return implode(', ', $names) . ' and ' . $last;
}

/** Content-type hook for posts: tags, then bylines, series and issue (only while publishing is on and the fields were on the form). */
function post_after_save(int $postId, array $input): void
{
    post_save_tags($postId, $input);
    if (!feature_on('publishing')) {
        return;
    }
    if (isset($input['authors_present'])) {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($input['authors'] ?? null) ? $input['authors'] : []), static fn (int $i): bool => $i > 0)));
        q('DELETE FROM post_authors WHERE post_id = ?', [$postId]);
        if ($ids) {
            $known = array_map('intval', array_column(q_all('SELECT id FROM authors WHERE id IN (' . db_placeholders(count($ids)) . ')', $ids), 'id'));
            foreach ($ids as $n => $aid) {
                if (in_array($aid, $known, true)) {
                    q('INSERT INTO post_authors (post_id, author_id, sort) VALUES (?, ?, ?)', [$postId, $aid, $n]);
                }
            }
        }
    }
    if (isset($input['series_id']) || isset($input['issue_id'])) {
        $series = (int) ($input['series_id'] ?? 0);
        $issue = (int) ($input['issue_id'] ?? 0);
        $series = $series > 0 && q_val('SELECT id FROM series WHERE id = ?', [$series]) !== null ? $series : null;
        $issue = $issue > 0 && q_val('SELECT id FROM issues WHERE id = ?', [$issue]) !== null ? $issue : null;
        $order = static function (mixed $v): ?int {
            $v = is_string($v) ? trim($v) : '';
            return preg_match('/^\d{1,4}$/', $v) ? (int) $v : null;
        };
        q('UPDATE posts SET series_id = ?, series_order = ?, issue_id = ?, issue_order = ? WHERE id = ?', [
            $series, $series !== null ? $order($input['series_order'] ?? '') : null,
            $issue, $issue !== null ? $order($input['issue_order'] ?? '') : null, $postId,
        ]);
    }
}

/** A new post written by a staff account linked to an author gets that byline. */
function post_default_author(int $postId, ?int $userId): void
{
    if ($userId === null || !feature_on('publishing') || q_val('SELECT 1 FROM post_authors WHERE post_id = ? LIMIT 1', [$postId]) !== null) {
        return;
    }
    $aid = q_val('SELECT id FROM authors WHERE user_id = ? ORDER BY id LIMIT 1', [$userId]);
    if ($aid !== null) {
        q('INSERT IGNORE INTO post_authors (post_id, author_id, sort) VALUES (?, ?, 0)', [$postId, (int) $aid]);
    }
}

/** For the post form: the ticked authors. */
function post_load_authors(array $row): array
{
    $row['authors'] = array_map('strval', array_column(q_all('SELECT author_id FROM post_authors WHERE post_id = ? ORDER BY sort', [(int) $row['id']]), 'author_id'));
    foreach (['series_order', 'issue_order'] as $k) {
        $row[$k] = isset($row[$k]) ? (string) $row[$k] : '';
    }
    return $row;
}

/** The SELECT list used for public post rows (category and base joined). */
const POST_ROW_SQL = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug, c.base FROM posts p JOIN categories c ON c.id = p.category_id';

/** Published posts by one author. @return array{rows:list<array>, total:int} */
function author_posts(int $authorId, int $limit, int $offset, ?array $viewer = null): array
{
    $where = ' WHERE EXISTS (SELECT 1 FROM post_authors pa WHERE pa.post_id = p.id AND pa.author_id = ?) AND ' . published_sql('p') . ' AND ' . visibility_sql('p', $viewer);
    $total = (int) q_val('SELECT COUNT(*) FROM posts p' . $where, [$authorId]);
    $rows = q_all(POST_ROW_SQL . $where . ' ORDER BY p.publish_at DESC, p.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, [$authorId]);
    return ['rows' => $rows, 'total' => $total];
}

/** Posts in a series, in series order. @return list<array> */
function series_posts(int $seriesId, ?array $viewer = null): array
{
    return q_all(POST_ROW_SQL . ' WHERE p.series_id = ? AND ' . published_sql('p') . ' AND ' . visibility_sql('p', $viewer)
        . ' ORDER BY p.series_order IS NULL, p.series_order, p.publish_at, p.id', [$seriesId]);
}

/** An issue's contents in issue order. @return list<array> */
function issue_contents(int $issueId, ?array $viewer = null): array
{
    return q_all(POST_ROW_SQL . ' WHERE p.issue_id = ? AND ' . published_sql('p') . ' AND ' . visibility_sql('p', $viewer)
        . ' ORDER BY p.issue_order IS NULL, p.issue_order, p.publish_at, p.id', [$issueId]);
}

/** Published issues, newest number first. @return list<array> */
function issues_published(int $limit = 0): array
{
    $rows = q_all("SELECT * FROM issues WHERE status = 'published' ORDER BY number DESC" . ($limit > 0 ? ' LIMIT ' . $limit : ''));
    media_preload(array_column($rows, 'cover_media_id'));
    return $rows;
}

/**
 * Related posts: the same series first, then shared tags, then the same
 * category, then the same list, newest first within each.
 * @return list<array>
 */
function related_posts(array $post, ?array $viewer = null, int $limit = 3): array
{
    $id = (int) $post['id'];
    $series = $post['series_id'] !== null && $post['series_id'] !== '' ? (int) $post['series_id'] : 0;
    return q_all(
        'SELECT p.*, c.name AS category_name, c.slug AS category_slug, c.base,
                (IF(? > 0 AND p.series_id = ?, 8, 0)
                 + 3 * (SELECT COUNT(*) FROM post_tags a JOIN post_tags b ON b.tag_id = a.tag_id WHERE a.post_id = p.id AND b.post_id = ?)
                 + IF(p.category_id = ?, 2, 0)
                 + IF(c.base = ?, 1, 0)) AS score
           FROM posts p JOIN categories c ON c.id = p.category_id
          WHERE p.id <> ? AND ' . published_sql('p') . ' AND ' . visibility_sql('p', $viewer) . '
          ORDER BY score DESC, p.publish_at DESC, p.id DESC LIMIT ' . (int) $limit,
        [$series, $series, $id, (int) $post['category_id'], (string) ($post['base'] ?? 'news'), $id]
    );
}

/** Posts of one category (by its slug) for its feed. @return list<array> */
function category_feed_posts(string $slug, int $limit = 20): array
{
    return q_all(POST_ROW_SQL . " WHERE c.slug = ? AND " . published_sql('p') . " AND p.visibility = 'public' ORDER BY p.publish_at DESC LIMIT " . (int) $limit, [$slug]);
}

/** Content-type hook: links as for team profiles; the staff account is optional. */
function author_validate(array $data, array $input, array &$errors, ?array $existing): array
{
    $data = leader_validate($data, $input, $errors, $existing);
    $uid = (string) ($data['user_id'] ?? '');
    $data['user_id'] = $uid !== '' && ctype_digit($uid) ? (int) $uid : null;
    return $data;
}

/** Content-type hook: issue numbers are unique. */
function issue_validate(array $data, array $input, array &$errors, ?array $existing): array
{
    if (isset($data['number']) && q_val('SELECT id FROM issues WHERE number = ? AND id <> ?', [$data['number'], (int) ($existing['id'] ?? 0)]) !== null) {
        $errors['number'] = 'Another issue already has this number.';
    }
    return $data;
}

/** Adds 'byline' (names) and 'authors' (rows) to post rows, for cards and feeds. */
function posts_with_bylines(array $posts): array
{
    $map = post_authors_map(array_map('intval', array_column($posts, 'id')));
    foreach ($posts as &$p) {
        $p['authors'] = $map[(int) $p['id']] ?? [];
        $p['byline'] = byline_names($p['authors']);
    }
    unset($p);
    return $posts;
}

/** Published authors who have at least one public, published post (for the authors page). @return list<array> */
function authors_with_counts(): array
{
    $rows = q_all("SELECT a.*, (SELECT COUNT(*) FROM post_authors pa JOIN posts p ON p.id = pa.post_id WHERE pa.author_id = a.id AND " . published_sql('p') . " AND p.visibility = 'public') AS post_count
                     FROM authors a WHERE a.status = 'published' ORDER BY a.sort, a.name");
    media_preload(array_column($rows, 'photo_media_id'));
    return $rows;
}

/** "December 2026" from an issue's date (a plain date, no time zone). */
function issue_date_label(?string $date): string
{
    $d = $date !== null && $date !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10)) : false;
    return $d !== false ? $d->format('F Y') : '';
}
