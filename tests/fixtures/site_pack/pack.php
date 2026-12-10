<?php
declare(strict_types=1);

// A tiny site pack for tests/site_pack_test.php.
return static function (int $adminId, string $packDir): string {
    setting_set('site.tagline', 'Pack tagline from ' . basename($packDir));
    demo_save('pages', ['title' => 'Pack test page', 'slug' => 'pack-test-page', 'status' => 'published', 'visibility' => 'public', 'body' => demo_html('From the pack.')], $adminId);
    return 'pack test applied';
};
