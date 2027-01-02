<?php
declare(strict_types=1);

namespace Site;

final class Posts
{
    public const BASES = [
        'news' => ['News', 'Updates and announcements from across the organisation.'],
        'blog' => ['Blog', 'Stories, reflections and ideas from our members and volunteers.'],
        'projects' => ['Projects', 'The work we are doing together in the community.'],
    ];

    public static function index_news(array $p): void { self::index('news'); }
    public static function index_blog(array $p): void { self::index('blog'); }
    public static function index_projects(array $p): void { self::index('projects'); }
    public static function show_news(array $p): void { self::show('news', $p['slug']); }
    public static function show_blog(array $p): void { self::show('blog', $p['slug']); }
    public static function show_projects(array $p): void { self::show('projects', $p['slug']); }

    /** The list's name: its base category as named in the admin (e.g. "Shared articles"), else the built-in one. */
    public static function label(string $base): string
    {
        $name = trim((string) q_val('SELECT name FROM categories WHERE base = ? AND is_base = 1 LIMIT 1', [$base]));
        return $name !== '' ? $name : self::BASES[$base][0];
    }

    private static function index(string $base): void
    {
        $viewer = current_user();
        $when = query_param('when');
        $when = array_key_exists($when, ARCHIVE_FILTERS) ? $when : '';
        $category = slugify(query_param('category'));
        $tag = slugify(query_param('tag'));
        // G3: news of one chapter (and its local chapters); unknown chapters show everything.
        $chapterFilter = chapter_filter(slugify(query_param('chapter')));
        $chapter = $chapterFilter !== null ? (string) $chapterFilter[0]['slug'] : '';
        $pg = paging(9);
        // G6: the visitor's country first (not while one chapter is chosen: its list is all that chapter's).
        $firstIds = $chapterFilter === null ? visitor_country_chapter_ids() : [];
        $result = posts_public($base, ['when' => $when, 'category' => $category, 'tag' => $tag, 'first_ids' => $firstIds] + ($chapterFilter !== null ? ['chapter_ids' => $chapterFilter[1]] : []), $pg['per'], $pg['offset'], $viewer);
        $result['rows'] = posts_with_bylines($result['rows']);
        media_preload(array_column($result['rows'], 'cover_media_id'));
        engagement_preload('post', array_map('intval', array_column($result['rows'], 'id')));
        $categories = [];
        foreach (q_all('SELECT name, slug FROM categories WHERE base = ? AND is_base = 0 ORDER BY sort, name', [$base]) as $c) {
            $categories[$c['slug']] = $c['name'];
        }
        $tagName = $tag !== '' ? (string) q_val('SELECT name FROM tags WHERE slug = ?', [$tag]) : '';
        render('site/posts_index', [
            'title' => $category !== '' && isset($categories[$category]) ? $categories[$category] . ': ' . self::label($base) : self::label($base),
            'noindex' => $category !== '' && !isset($categories[$category]), // an address somebody made up
            'base' => $base,
            'heading' => self::label($base),
            // A renamed list drops the built-in intro, which may no longer fit.
            'intro' => self::label($base) === self::BASES[$base][0] ? self::BASES[$base][1] : '',
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $pg['page'],
            'per' => $pg['per'],
            'when' => $when,
            'category' => $category,
            'categories' => $categories,
            'tag' => $tag,
            'tag_name' => $tagName,
            'query' => array_filter(['when' => $when, 'category' => $category, 'tag' => $tag, 'chapter' => $chapter]),
            'chapter' => $chapter,
            'chapters' => chapter_filter_options('posts'),
            'country_first' => $firstIds !== [] ? country_chooser_view() : null,
            'canonical' => '/' . $base,
            'feeds' => $category !== '' && isset($categories[$category]) ? [$categories[$category] . ' feed' => '/feed/category/' . $category . '.xml'] : [],
        ]);
    }

    private static function show(string $base, string $slug): void
    {
        $viewer = current_user();
        $row = q_one(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug, c.base FROM posts p JOIN categories c ON c.id = p.category_id
             WHERE p.slug = ? AND ' . published_sql('p'),
            [$slug]
        );
        if ($row === null && is_staff($viewer)) {
            // Staff can preview drafts and scheduled posts.
            $row = q_one('SELECT p.*, c.name AS category_name, c.slug AS category_slug, c.base FROM posts p JOIN categories c ON c.id = p.category_id WHERE p.slug = ?', [$slug]);
            // G5: a chapter admin previews only their chapters' drafts (others behave as for a visitor).
            if ($row !== null && !staff_can_preview($viewer, $row['chapter_id'] !== null ? (int) $row['chapter_id'] : null)) {
                $row = null;
            }
        }
        if ($row === null) {
            abort(404);
        }
        if ($row['base'] !== $base) {
            redirect(post_url($row), 301);
        }
        $locked = $row['visibility'] === 'members' && !viewer_is_member($viewer);
        $post = post_load_extra($row);
        $publishing = feature_on('publishing');
        // E3: with publishing on, related posts are ranked (series, shared tags, category).
        $related = $publishing ? related_posts($row, $viewer, 3) : q_all(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug, c.base FROM posts p JOIN categories c ON c.id = p.category_id
             WHERE c.base = ? AND p.id <> ? AND ' . published_sql('p') . ' AND ' . visibility_sql('p', $viewer) . ' ORDER BY p.publish_at DESC LIMIT 4',
            [$base, $row['id']]
        );
        $authors = $publishing ? (post_authors_map([(int) $row['id']])[(int) $row['id']] ?? []) : [];
        $series = $publishing && $row['series_id'] !== null ? q_one('SELECT * FROM series WHERE id = ?', [(int) $row['series_id']]) : null;
        $seriesPosts = $series !== null ? series_posts((int) $series['id'], $viewer) : [];
        $issue = $publishing && $row['issue_id'] !== null ? q_one("SELECT * FROM issues WHERE id = ? AND status = 'published'", [(int) $row['issue_id']]) : null;
        $cover = media_find($row['cover_media_id'] ? (int) $row['cover_media_id'] : null);
        engagement_preload('post', array_merge([(int) $row['id']], array_map('intval', array_column($related, 'id'))));
        $commentError = $_SESSION['comment_error'] ?? null;
        unset($_SESSION['comment_error']);
        render('site/post_show', [
            'viewer' => $viewer,
            'thread' => !$locked && (int) $row['allow_comments'] && viewer_can_engage($viewer) ? comment_thread('post', (int) $row['id'], $viewer) : [],
            'comment_error' => is_array($commentError) ? $commentError : null,
            'title' => $row['seo_title'] ?: $row['title'],
            'meta_description' => $row['seo_description'] ?: excerpt($row['summary'] ?: ($row['visibility'] === 'public' ? $row['body'] : ''), 300),
            'post' => $post,
            'locked' => $locked,
            'cover' => $cover,
            'related' => posts_with_bylines($related),
            'related_ranked' => $publishing,
            'authors' => $authors,
            'series' => $series,
            'series_posts' => $seriesPosts,
            'issue' => $issue,
            'subscribe_box' => newsletter_on() && $row['status'] === 'published',
            'share_url' => base_url(post_url($row)),
            'canonical' => post_url($row),
            'noindex' => $row['visibility'] !== 'public' || !empty($row['noindex']),
            'og_image' => media_share_url($cover),
            'jsonld' => post_jsonld($row, $authors, media_share_url($cover)),
            'og_article' => item_is_public($row) ? post_seo_dates($row) : null,
            'is_preview' => $row['status'] !== 'published' && !($row['status'] === 'scheduled' && $row['publish_at'] <= utc_now()),
            'base_label' => self::label($base),
        ]);
    }
}
