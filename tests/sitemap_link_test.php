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

test('buttons: on phones a long label wraps inside its column', function (): void {
    $css = (string) file_get_contents(BASE . '/public/assets/css/site.css');
    ok((bool) preg_match('/@media \(max-width: 47\.99rem\) \{\s*\.btn \{[^}]*max-width: 100%;[^}]*white-space: normal;/', $css));
    contains('.hero-grid > * { min-width: 0; }', $css);
});
