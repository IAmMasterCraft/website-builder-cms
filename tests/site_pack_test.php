<?php
declare(strict_types=1);

// Site packs: an organisation's content applied from its own folder; Gather ships none of it.

test('site pack: a folder without pack.php is refused', function (): void {
    $threw = false;
    try {
        site_pack_load(__DIR__ . '/fixtures/bounces');
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    ok($threw);
});

test('site pack: a non-empty site is refused unless told otherwise', function (): void {
    if (demo_site_empty()) {
        demo_save('pages', ['title' => 'Existing', 'slug' => 'existing-' . bin2hex(random_bytes(3)), 'status' => 'published', 'visibility' => 'public'], fixture_admin());
    }
    $threw = false;
    try {
        site_pack_apply(__DIR__ . '/fixtures/site_pack', fixture_admin(), true);
    } catch (DomainException) {
        $threw = true;
    }
    ok($threw, 'refused on a site with content');
});

test('site pack: a preview is recorded and removed like demo content', function (): void {
    if (demo_present()) {
        demo_remove();
    }
    $tagline = setting('site.tagline');
    same('pack test applied', site_pack_apply(__DIR__ . '/fixtures/site_pack', fixture_admin(), true, false));
    ok(demo_present());
    same(SITE_PACK_KIND, demo_loaded_kind());
    same('Pack tagline from site_pack', setting('site.tagline'));
    same(1, (int) q_val("SELECT COUNT(*) FROM pages WHERE slug = 'pack-test-page'"));
    demo_remove();
    settings_all([]);
    same(0, (int) q_val("SELECT COUNT(*) FROM pages WHERE slug = 'pack-test-page'"), 'the page is gone');
    same($tagline, setting('site.tagline'), 'the setting is back');
});

test('site pack: without preview the content stays', function (): void {
    if (demo_present()) {
        demo_remove();
    }
    site_pack_apply(__DIR__ . '/fixtures/site_pack', fixture_admin(), false, false);
    ok(!demo_present(), 'nothing recorded as demo content');
    same(1, (int) q_val("SELECT COUNT(*) FROM pages WHERE slug = 'pack-test-page'"));
    q("DELETE FROM pages WHERE slug = 'pack-test-page'");
});
