<?php
declare(strict_types=1);

// The footer's Sitemap link can be hidden, and empty post lists stay out of the sitemap.

test('sitemap link: shown by default; hidden in both footer kinds when switched off; the sitemap still works', function (): void {
    e_reset();
    same(true, settings_defaults()['footer.sitemap_link'], 'existing sites keep the link');
    $page = static fn (): string => hb_page(Site\Directory::class, 'faq', '/faq');
    $layout = setting('layout');
    try {
        foreach (['columns', 'statement'] as $footer) {
            setting_set('layout', ($footer === 'columns' ? [] : ['footer' => $footer]) + LAYOUT_CLASSIC);
            hb_with(['footer.sitemap_link' => true], fn () => contains('href="/sitemap.xml"', $page(), $footer));
            hb_with(['footer.sitemap_link' => false], function () use ($page, $footer): void {
                $html = $page();
                not_contains('/sitemap.xml', $html, $footer);
                contains('href="/search"', $html, 'the other links stay');
                ok(sitemap_urls() !== [], 'the sitemap itself is still built');
            });
        }
    } finally {
        setting_set('layout', $layout);
        e_reset();
    }
});

test('sitemap: news, blog and projects are listed only while they have a published public post', function (): void {
    e_reset();
    db()->beginTransaction();
    try {
        q("UPDATE posts SET status = 'draft'");
        $lists = static fn (): array => array_values(array_intersect(['/news', '/blog', '/projects'], array_column(sitemap_urls(), 'loc')));
        same([], $lists(), 'no posts, no lists');
        q("INSERT INTO categories (name, slug, base) VALUES ('Sitemap blog', 'sitemap-blog', 'blog')");
        $cat = (int) db()->lastInsertId();
        q("INSERT INTO posts (category_id, title, slug, status, visibility) VALUES (?, 'A', 'sitemap-a', 'published', 'members')", [$cat]);
        same([], $lists(), 'a members-only post does not count');
        q("UPDATE posts SET visibility = 'public' WHERE slug = 'sitemap-a'");
        same(['/blog'], $lists());
        same(1, count(array_keys(array_column(sitemap_urls(), 'loc'), '/blog', true)), 'listed once');
        q("UPDATE posts SET status = 'published', publish_at = UTC_TIMESTAMP() + INTERVAL 1 DAY WHERE slug = 'sitemap-a'");
        same([], $lists(), 'a future post does not count yet');
    } finally {
        db()->rollBack();
    }
});

test('sitemap: every other list page is listed only while a visitor finds something on it; empty ones still open', function (): void {
    e_reset();
    $features = setting('features');
    setting_set('features', array_fill_keys(array_keys(feature_registry()), true));
    db()->beginTransaction();
    try {
        foreach (['events', 'albums', 'downloads', 'leaders', 'awards', 'faqs', 'branches'] as $t) {
            q("UPDATE $t SET status = 'draft'");
        }
        q("UPDATE groups_orgs SET status = 'hidden'");
        foreach (['services', 'portfolio_projects', 'authors', 'issues', 'podcast_shows'] as $t) {
            q("UPDATE $t SET status = 'draft'");
        }
        $locs = static fn (): array => array_column(sitemap_urls(), 'loc');
        $all = ['/events', '/events/calendar', '/gallery', '/downloads', '/leaders', '/awards', '/faq', '/chapters', '/groups', '/services', '/portfolio', '/authors', '/issues', '/podcast'];
        $lists = static fn (): array => array_values(array_intersect($all, $locs()));
        q("INSERT INTO leader_groups (name, slug) VALUES ('Sitemap group', 'sitemap-group')");
        $group = (int) db()->lastInsertId();
        same([], $lists(), 'all empty');
        ok(!in_array('/leaders/sitemap-group', $locs(), true), 'nor a group without people');
        ok(in_array('/book', $locs(), true) && in_array('/newsletter', $locs(), true), 'forms stay');
        contains('<h1', hb_page(Site\Directory::class, 'faq', '/faq'), 'an empty list opens');

        q("INSERT INTO faqs (question, answer, status, visibility) VALUES ('Q', 'A', 'published', 'members')");
        same([], $lists(), 'a members-only question does not count');
        q("UPDATE faqs SET visibility = 'public', publish_at = UTC_TIMESTAMP() + INTERVAL 1 DAY WHERE question = 'Q'");
        same([], $lists(), 'nor one still to come');
        q("UPDATE faqs SET publish_at = NULL WHERE question = 'Q'");
        same(['/faq'], $lists());

        q("INSERT INTO events (title, slug, start_at, status, visibility) VALUES ('E', 'sitemap-e', '2026-01-01 10:00:00', 'published', 'public')");
        q("INSERT INTO albums (title, slug, status, visibility) VALUES ('A', 'sitemap-al', 'published', 'public')");
        q("INSERT INTO media (kind, path, original_name, mime, size, title) VALUES ('document', 'sitemap.pdf', 'sitemap.pdf', 'application/pdf', 1, 'F')");
        q("INSERT INTO downloads (title, slug, file_media_id, status, visibility) VALUES ('D', 'sitemap-d', ?, 'published', 'members')", [(int) db()->lastInsertId()]);
        q("INSERT INTO leaders (group_id, name, slug, status) VALUES (?, 'L', 'sitemap-l', 'published')", [$group]);
        q("INSERT INTO awards (title, recipient, year, status) VALUES ('W', 'R', 2026, 'published')");
        q("INSERT INTO branches (name, slug, status) VALUES ('B', 'sitemap-b', 'published')");
        q("INSERT INTO groups_orgs (name, slug, status) VALUES ('G', 'sitemap-g', 'active')");
        q("INSERT INTO services (name, slug, status) VALUES ('S', 'sitemap-s', 'published')");
        q("INSERT INTO portfolio_projects (title, slug, status) VALUES ('P', 'sitemap-p', 'published')");
        q("INSERT INTO authors (name, slug, status) VALUES ('U', 'sitemap-u', 'published')");
        q("INSERT INTO issues (number, title, slug, status) VALUES (9901, 'I', 'sitemap-i', 'published')");
        q("INSERT INTO podcast_shows (title, slug, status) VALUES ('C', 'sitemap-c', 'published')");
        same($all, $lists(), 'each comes back with its first item');
        ok(in_array('/leaders/sitemap-group', $locs(), true));
        same(count($all), count(array_intersect($locs(), $all)), 'each listed once');
    } finally {
        db()->rollBack();
        setting_set('features', $features);
        chapters_all(true);
        e_reset();
    }
});

test('sitemap: the home page is listed once, with the date of its page', function (): void {
    e_reset();
    $home = setting('home.page_id');
    db()->beginTransaction();
    try {
        q("INSERT INTO pages (title, slug, status, visibility) VALUES ('Sitemap home', 'sitemap-home', 'published', 'public')");
        $id = (int) db()->lastInsertId();
        q("UPDATE pages SET updated_at = '2026-03-04 05:06:07' WHERE id = ?", [$id]);
        setting_set('home.page_id', $id);
        $roots = array_values(array_filter(sitemap_urls(), static fn (array $u): bool => in_array($u['loc'], ['/', '/sitemap-home'], true)));
        same([['loc' => '/', 'lastmod' => '2026-03-04 05:06:07']], $roots);
        q("UPDATE pages SET status = 'draft' WHERE id = ?", [$id]);
        same(['/'], array_values(array_intersect(array_column(sitemap_urls(), 'loc'), ['/', '/sitemap-home'])), 'still listed while no page is chosen');
    } finally {
        db()->rollBack();
        setting_set('home.page_id', $home);
        e_reset();
    }
});

test('error page: links only to lists that are switched on and have something to show; Home always', function (): void {
    e_reset();
    $features = setting('features');
    $links = static function (int $status = 404): array {
        preg_match_all('/class="chip" href="([^"]*)"/', view('site/error', ['status' => $status, 'message' => 'M']), $m);
        return array_values(array_diff($m[1], ['/login']));
    };
    $all = array_fill_keys(array_keys(feature_registry()), true);
    setting_set('features', $all);
    db()->beginTransaction();
    try {
        foreach (['posts', 'events', 'albums'] as $t) {
            q("UPDATE $t SET status = 'draft'");
        }
        same(['/'], $links(), 'nothing to show');
        q("INSERT INTO categories (name, slug, base) VALUES ('Error news', 'error-news', 'news'), ('Error blog', 'error-blog', 'blog')");
        $cat = static fn (string $slug): int => (int) q_val('SELECT id FROM categories WHERE slug = ?', [$slug]);
        q("INSERT INTO posts (category_id, title, slug, status, visibility) VALUES (?, 'B', 'error-b', 'published', 'public')", [$cat('error-blog')]);
        q("INSERT INTO events (title, slug, start_at, status, visibility) VALUES ('E', 'error-e', '2026-01-01 10:00:00', 'published', 'members')");
        same(['/'], $links(), 'a blog post is not news, and members-only events do not count');
        q("INSERT INTO posts (category_id, title, slug, status, visibility) VALUES (?, 'N', 'error-n', 'published', 'public')", [$cat('error-news')]);
        q("UPDATE events SET visibility = 'public' WHERE slug = 'error-e'");
        q("INSERT INTO albums (title, slug, status, visibility) VALUES ('A', 'error-a', 'published', 'public')");
        foreach ([404, 403, 500] as $status) {
            same(['/', '/news', '/events', '/gallery'], $links($status), (string) $status);
        }
        setting_set('features', ['events' => false] + $all);
        same(['/', '/news', '/gallery'], $links(), 'events switched off');
        setting_set('features', ['events' => false, (string) feature_for_path('/gallery') => false] + $all);
        same(['/', '/news'], $links(), 'gallery switched off too');
        setting_set('features', $all);
        q('CREATE TEMPORARY TABLE albums (broken INT)'); // hides the real table: the query for the links fails
        try {
            same(['/'], $links(500), 'the page still comes out, with Home');
        } finally {
            q('DROP TEMPORARY TABLE albums');
        }
    } finally {
        db()->rollBack();
        setting_set('features', $features);
        e_reset();
    }
});

test('buttons: on phones a long label wraps inside its column', function (): void {
    $css = (string) file_get_contents(BASE . '/public/assets/css/site.css');
    ok((bool) preg_match('/@media \(max-width: 47\.99rem\) \{\s*\.btn \{[^}]*max-width: 100%;[^}]*white-space: normal;/', $css));
    contains('.hero-grid > * { min-width: 0; }', $css);
});
