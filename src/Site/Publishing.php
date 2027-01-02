<?php
declare(strict_types=1);

namespace Site;

/** E3: author pages and feeds, series, magazine issues and per-category feeds. */
final class Publishing
{
    private static function findAuthor(string $slug): array
    {
        $a = q_one("SELECT * FROM authors WHERE slug = ? AND status = 'published'", [$slug]);
        if ($a === null) {
            abort(404);
        }
        return $a;
    }

    public static function authors(array $p): void
    {
        render('site/authors_index', ['title' => 'Authors', 'meta_description' => 'The people who write for ' . setting('site.name') . '.', 'authors' => authors_with_counts(), 'canonical' => '/authors']);
    }

    public static function author(array $p): void
    {
        $a = self::findAuthor((string) $p['slug']);
        $viewer = current_user();
        $pg = paging(9);
        $result = author_posts((int) $a['id'], $pg['per'], $pg['offset'], $viewer);
        $rows = posts_with_bylines($result['rows']);
        media_preload(array_merge(array_column($rows, 'cover_media_id'), [$a['photo_media_id']]));
        engagement_preload('post', array_map('intval', array_column($rows, 'id')));
        $photo = media_find($a['photo_media_id'] ? (int) $a['photo_media_id'] : null);
        render('site/author_show', [
            'title' => (string) $a['name'], 'meta_description' => excerpt((string) $a['bio'] !== '' ? (string) $a['bio'] : 'Posts by ' . $a['name'] . '.', 160),
            'author' => $a, 'photo' => $photo, 'social' => json_decode((string) ($a['social'] ?? ''), true) ?: [],
            'rows' => $rows, 'total' => $result['total'], 'page' => $pg['page'], 'per' => $pg['per'],
            'jsonld' => person_jsonld((string) $a['name'], author_url($a), (string) $a['role_title'], (string) $a['bio'], json_decode((string) ($a['social'] ?? ''), true) ?: [], $photo ? media_url($photo, 800) : null),
            'canonical' => author_url($a), 'og_image' => $photo ? media_url($photo, 800) : null,
            'feeds' => ['Posts by ' . $a['name'] => author_url($a) . '/feed.xml'],
        ]);
    }

    public static function authorFeed(array $p): void
    {
        $a = self::findAuthor((string) $p['slug']);
        $rows = posts_with_bylines(author_posts((int) $a['id'], 20, 0, null)['rows']);
        self::feed(rss_feed($rows, setting('site.name') . ': ' . $a['name'], 'Posts by ' . $a['name'], author_url($a) . '/feed.xml', author_url($a)));
    }

    public static function categoryFeed(array $p): void
    {
        $cat = q_one('SELECT name, slug, base FROM categories WHERE slug = ?', [(string) $p['slug']]);
        if ($cat === null || !feature_path_on('/' . $cat['base'])) {
            abort(404);
        }
        $rows = posts_with_bylines(category_feed_posts((string) $cat['slug']));
        self::feed(rss_feed($rows, setting('site.name') . ': ' . $cat['name'], (string) $cat['name'], '/feed/category/' . $cat['slug'] . '.xml', '/' . $cat['base'] . '?category=' . rawurlencode((string) $cat['slug'])));
    }

    private static function feed(string $xml): void
    {
        response_header('Content-Type: application/rss+xml; charset=utf-8');
        response_header('Cache-Control: public, max-age=600');
        echo $xml;
    }

    public static function series(array $p): void
    {
        $s = q_one('SELECT * FROM series WHERE slug = ?', [(string) $p['slug']]);
        if ($s === null) {
            abort(404);
        }
        $rows = posts_with_bylines(series_posts((int) $s['id'], current_user()));
        if ($rows === []) {
            abort(404);
        }
        media_preload(array_merge(array_column($rows, 'cover_media_id'), [$s['cover_media_id']]));
        render('site/series_show', [
            'title' => (string) $s['name'], 'meta_description' => excerpt((string) $s['description'] !== '' ? (string) $s['description'] : 'A series of ' . count($rows) . ' posts.', 160),
            'series' => $s, 'cover' => media_find($s['cover_media_id'] ? (int) $s['cover_media_id'] : null), 'rows' => $rows, 'canonical' => series_url($s),
        ]);
    }

    public static function issues(array $p): void
    {
        render('site/issues_index', ['title' => 'Issues', 'meta_description' => 'Every issue of ' . setting('site.name') . ', newest first.', 'issues' => issues_published(), 'canonical' => '/issues']);
    }

    public static function issue(array $p): void
    {
        $issue = q_one('SELECT * FROM issues WHERE slug = ?', [(string) $p['slug']]);
        $preview = false;
        if ($issue !== null && $issue['status'] !== 'published') {
            $preview = staff_can_preview(current_user(), null, false);
            if (!$preview) {
                $issue = null;
            }
        }
        if ($issue === null) {
            abort(404);
        }
        $rows = posts_with_bylines(issue_contents((int) $issue['id'], current_user()));
        media_preload(array_merge(array_column($rows, 'cover_media_id'), [$issue['cover_media_id']]));
        $cover = media_find($issue['cover_media_id'] ? (int) $issue['cover_media_id'] : null);
        $neighbours = [
            q_one("SELECT * FROM issues WHERE status = 'published' AND number < ? ORDER BY number DESC LIMIT 1", [$issue['number']]),
            q_one("SELECT * FROM issues WHERE status = 'published' AND number > ? ORDER BY number LIMIT 1", [$issue['number']]),
        ];
        render('site/issue_show', [
            'title' => 'Issue ' . $issue['number'] . ': ' . $issue['title'], 'meta_description' => excerpt(strip_tags((string) $issue['editor_note']), 160),
            'issue' => $issue, 'cover' => $cover, 'rows' => $rows, 'is_preview' => $preview, 'older' => $neighbours[0], 'newer' => $neighbours[1],
            'canonical' => issue_url($issue), 'og_image' => $cover ? media_url($cover, 1600) : null,
        ]);
    }
}
