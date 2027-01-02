<?php
declare(strict_types=1);

/** The account shell for a user, with optional extra view data. */
function account_menu_html(array $user, bool $group, array $extra = []): string
{
    return view('account/_shell', $extra + ['user' => $user, 'active' => 'profile', 'is_group' => $group, 'inner' => '', 'title' => 'T', 'has_number' => true]);
}

test('Account menu: four shortcuts, every option in groups, one current page each', function (): void {
    $user = ['status' => 'active', 'display_name' => 'Ada', 'email' => 'a@example.test'];
    $html = account_menu_html($user, false, ['unread_notices' => 2, 'unread_messages' => 1]);
    [$quick, $menu] = explode('id="account-menu"', $html);
    same(4, substr_count($quick, '<li>'));
    foreach (['/account/profile', '/account/card'] as $href) {
        contains('href="' . $href . '"', $quick);
        contains('href="' . $href . '"', $menu);
    }
    same([1, 1], [substr_count($quick, 'aria-current="page"'), substr_count($menu, 'aria-current="page"')]);
    contains('3 unread', $quick);
    contains('aria-controls="account-menu"', $quick);
    foreach (['Your membership', 'Inbox', 'Take part', 'Settings'] as $name) {
        contains('>' . $name . '</h2>', $menu);
    }
    contains('action="/logout"', $menu);
    same(1, substr_count($html, 'data-dm-src='), 'one badge to refresh');
});

test('Account menu: an unverified account and a group see only what they can open', function (): void {
    $html = account_menu_html(['status' => 'pending', 'display_name' => 'Ada', 'email' => 'a@example.test'], false);
    foreach (['/account/card', '/account/payments', '/account/messages', '/account/events'] as $href) {
        not_contains('href="' . $href . '"', $html);
    }
    contains('href="/account/profile"', $html);
    not_contains('unread</span>', $html);
    not_contains('>Inbox</h2>', $html, 'no empty group');
    $group = account_menu_html(['status' => 'active', 'display_name' => 'G', 'email' => 'g@example.test'], true);
    contains('Your group', $group);
    not_contains('href="/account/card"', $group);
});
