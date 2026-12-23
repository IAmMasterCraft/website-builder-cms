<?php
declare(strict_types=1);

// The introductions of the events, services and FAQ pages, changed by the
// owner on the admin list screens. Uses g_reset, g5_world, g5_post and hb_page.

test('list introductions: neutral text until changed; the owner can change or empty it', function (): void {
    e_reset();
    q("DELETE FROM settings WHERE `key` LIKE 'lists.%'");
    settings_all([]);
    $_SESSION = [];
    $pages = ['events' => [Site\Events::class, 'index', '/events'], 'services' => [Site\Services::class, 'index', '/services'], 'faqs' => [Site\Directory::class, 'faq', '/faq']];
    $admin = fixture_admin();
    foreach ($pages as $type => [$class, $method, $uri]) {
        $default = list_intro_defaults()[$type][1];
        contains('<p>' . e($default) . '</p>', hb_page($class, $method, $uri), $type);

        act_as($admin);
        [$status, $to] = g5_post(Admin\Content::class, 'saveIntro', ['type' => $type], ['introduction' => " Come <b>along</b>\n & bring a friend. "], "/admin/$type/introduction");
        same([303, "/admin/$type"], [$status, $to]);
        contains('<p>Come &lt;b&gt;along&lt;/b&gt; &amp; bring a friend.</p>', hb_page($class, $method, $uri), 'escaped, on one line');

        act_as($admin);
        g5_post(Admin\Content::class, 'saveIntro', ['type' => $type], ['introduction' => ''], "/admin/$type/introduction");
        $html = hb_page($class, $method, $uri);
        same(1, preg_match('#<h1[^>]*>.*?</h1>\s*</div>#s', $html), "$type: nothing under the heading once emptied");
        not_contains(e($default), $html);
    }
    q("DELETE FROM settings WHERE `key` LIKE 'lists.%'");
    settings_all([]);
});

test('list introductions: too long is refused with the text kept; other lists have none', function (): void {
    act_as(fixture_admin());
    $long = str_repeat('word ', 70);
    [$status, $html] = g5_post(Admin\Content::class, 'saveIntro', ['type' => 'faqs'], ['introduction' => $long], '/admin/faqs/introduction');
    same(200, $status);
    contains('Keep the introduction under 300 characters.', $html);
    contains(trim($long), $html);
    same(list_intro_defaults()['faqs'][1], list_intro('faqs'), 'nothing saved');
    same(404, g5_post(Admin\Content::class, 'saveIntro', ['type' => 'awards'], ['introduction' => 'x'], '/admin/awards/introduction')[0]);
});

test('list introductions: need the list’s permission, and chapter admins cannot change them', function (): void {
    $w = g5_world();
    act_as(fixture_admin('admin', ['radio']));
    same(403, g5_post(Admin\Content::class, 'saveIntro', ['type' => 'faqs'], ['introduction' => 'x'], '/admin/faqs/introduction')[0]);
    act_as($w['admin']);
    ok(!scope_route_allowed('/admin/events/introduction'));
    same(403, g5_post(Admin\Content::class, 'saveIntro', ['type' => 'events'], ['introduction' => 'x'], '/admin/events/introduction')[0]);
    request('GET', '/admin/events');
    ob_start();
    Admin\Content::index(['type' => 'events']);
    not_contains('id="introduction"', (string) ob_get_clean());
    $_SESSION = [];
    g_reset(); // later tests delete chapters
    e_reset();
});
