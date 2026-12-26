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
