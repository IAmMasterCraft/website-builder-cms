<?php
declare(strict_types=1);

// Addendum G stage 2: chapter admins (G5). Uses the helpers of
// addendum_g_test.php (g_reset, g_chapter, g_member, g_page) and
// addendum_e_test.php (e_get, e_post).

use Core\HttpException;
use Core\Redirect;

/**
 * Nigeria > Lagos State > Ikeja, and Ghana; an admin limited to Lagos State
 * (so Lagos State and Ikeja) holding every permission key.
 * @return array<string,int>
 */
function g5_world(): array
{
    g_reset();
    $w = [];
    $w['ng'] = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    $w['lagos'] = g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['parent_id' => (string) $w['ng']]);
    $w['ikeja'] = g_chapter('Ikeja', 'local', ['country' => 'NG', 'state' => G_LAGOS, 'area' => G_IKEJA], ['parent_id' => (string) $w['lagos']]);
    $w['gh'] = g_chapter('Ghana', 'national', ['country' => 'GH']);
    $w['super'] = fixture_admin();
    $w['admin'] = fixture_admin('admin', array_keys(admin_permissions()));
    admin_chapters_set($w['admin'], [$w['lagos']]);
    return $w;
}

/** The HTTP status a handler call ends with (200 when it renders, 303 for a redirect). */
function g5_status(callable $fn): int
{
    ob_start();
    try {
        $fn();
        return 200;
    } catch (HttpException $e) {
        return $e->status;
    } catch (Redirect) {
        return 303;
    } finally {
        ob_end_clean();
    }
}

/** POST to a handler with a valid token; returns [status, html or redirect location]. */
function g5_post(string $class, string $method, array $params, array $post, string $uri): array
{
    request('POST', $uri, $post + ['_csrf' => csrf_token()]);
    ob_start();
    try {
        $class::$method($params);
        return [200, (string) ob_get_contents()]; // the form shown again (422 in a browser)
    } catch (Redirect $r) {
        return [303, $r->location];
    } catch (HttpException $e) {
        return [$e->status, ''];
    } finally {
        ob_end_clean();
    }
}

test('G5 migration 034: admin chapters, the audit chapter and the campaign chapter', function (): void {
    ok(q_val("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_chapters'") !== null);
    ok(q_val("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'audit_log' AND COLUMN_NAME = 'chapter'") !== null);
    ok(q_val("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'campaigns' AND COLUMN_NAME = 'chapter_id'") !== null);
});

test('G5 scope: chosen chapters and their local chapters; unscoped admins and super admins are unchanged', function (): void {
    $w = g5_world();
    act_as($w['admin']);
    $scope = admin_scope();
    sort($scope);
    same([$w['lagos'], $w['ikeja']], $scope, 'Lagos State and its local chapter');
    ok(scope_allows_chapter($w['ikeja']) && !scope_allows_chapter($w['ng']) && !scope_allows_chapter($w['gh']) && !scope_allows_chapter(null));
    // Only the keys that work inside a chapter.
    foreach (['content', 'events', 'gallery_media', 'members', 'communications', 'impersonate', 'essential_notices', 'payments'] as $k) {
        ok(user_can(current_user(), $k), "keeps $k");
    }
    foreach (['pages_menus', 'radio', 'jobs', 'messages', 'bookings', 'super_admin'] as $k) { // payments: scoped since G9
        ok(!user_can(current_user(), $k), "loses $k");
    }
    $plain = fixture_admin('admin', ['pages_menus', 'payments']);
    act_as($plain);
    same(null, admin_scope());
    ok(user_can(current_user(), 'pages_menus') && user_can(current_user(), 'payments'), 'an unscoped admin keeps every granted key');
    // Super admins are never scoped: making a scoped admin super clears the chapters.
    staff_apply_change($w['admin'], ['role' => 'super_admin']);
    same([], admin_chapter_ids($w['admin']));
    act_as($w['admin']);
    same(null, admin_scope());
});

test('G5 routes: a chapter admin reaches only chapter screens; every global screen answers 403', function (): void {
    $w = g5_world();
    act_as($w['admin']);
    foreach (['/admin', '/admin/search', '/admin/profile', '/admin/help/chapters', '/admin/posts', '/admin/posts/new', '/admin/events/3/edit', '/admin/branches/4/delete',
        '/admin/albums/2/photos/9/move', '/admin/events/2/registrations.csv', '/admin/members', '/admin/members.csv', '/admin/members/5/card-code', '/admin/impersonate/9',
        '/admin/campaigns', '/admin/campaigns/3/send', '/admin/inbox/2/reply', '/admin/media', '/admin/media/picker', '/admin/media/3/delete'] as $path) {
        ok(scope_route_allowed($path), "allowed: $path");
    }
    foreach (['/admin/settings', '/admin/settings/chapters', '/admin/design', '/admin/layout', '/admin/menus', '/admin/pages', '/admin/pages/1/builder', '/admin/settings/features',
        '/admin/users', '/admin/audit', '/admin/backups', '/admin/health', '/admin/settings/demo', '/admin/settings/email', '/admin/payments/preferences', '/admin/payments/items/2/message',
        '/admin/settings/payments', '/admin/templates', '/admin/faqs', '/admin/awards', '/admin/categories', '/admin/leader-groups', '/admin/groups', '/admin/members/import',
        '/admin/members/birthdays', '/admin/custom-fields', '/admin/locations', '/admin/notices', '/admin/subscribers', '/admin/email-templates', '/admin/email-log',
        '/admin/messages', '/admin/messages/team', '/admin/radio', '/admin/jobs', '/admin/comments', '/admin/newsletter-topics', '/admin/bookings', '/admin/services'] as $path) {
        ok(!scope_route_allowed($path), "global: $path");
        request('GET', $path);
        $e = throws(HttpException::class, static fn () => require_staff());
        same(403, $e->status, $path);
    }
    // The handlers say so too (not only the front controller).
    request('GET', '/admin/settings');
    same(403, g5_status(static fn () => \Admin\Settings::edit([])));
    // An unscoped admin with the same keys is not affected by the guard.
    act_as(fixture_admin('admin', ['pages_menus']));
    request('GET', '/admin/menus');
    ok(is_array(require_staff()));
    // Navigation shows only what they may use.
    act_as($w['admin']);
    $nav = e_flat(admin_nav(current_user()));
    foreach (['/admin/posts', '/admin/events', '/admin/branches', '/admin/members', '/admin/campaigns', '/admin/inbox', '/admin/media', '/admin/payments'] as $href) {
        contains('"' . $href . '"', $nav);
    }
    foreach (['/admin/settings', '/admin/pages', '/admin/menus', '/admin/settings/payments', '/admin/users', '/admin/faqs', '/admin/notices', '/admin/messages', '/admin/members/birthdays'] as $href) {
        not_contains('"' . $href . '"', $nav);
    }
});

test('G5 content: lists, edits, saves and deletes stay inside the admin’s chapters', function (): void {
    $w = g5_world();
    $cat = (string) q_val("SELECT id FROM categories WHERE slug = 'news'");
    $mine = fixture_content('posts', ['title' => 'Ikeja clean-up', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => (string) $w['ikeja']]);
    $global = fixture_content('posts', ['title' => 'Annual report', 'category_id' => $cat, 'status' => 'published']);
    $ghana = fixture_content('posts', ['title' => 'Accra fair', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => (string) $w['gh']]);
    act_as($w['admin']);
    same(['Ikeja clean-up'], array_column(content_admin_list(content_type('posts'), ['q' => ''])['rows'], 'title'));
    $p = ['type' => 'posts'];
    request('GET', '/admin/posts/' . $mine . '/edit');
    same(200, g5_status(static fn () => \Admin\Content::edit($p + ['id' => (string) $mine])));
    foreach ([$global, $ghana] as $id) {
        request('GET', '/admin/posts/' . $id . '/edit');
        same(404, g5_status(static fn () => \Admin\Content::edit($p + ['id' => (string) $id])), 'edit out of scope');
        same(404, g5_post(\Admin\Content::class, 'update', $p + ['id' => (string) $id], ['title' => 'Hijack', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => (string) $w['lagos']], '/admin/posts/' . $id)[0]);
        same(404, g5_post(\Admin\Content::class, 'delete', $p + ['id' => (string) $id], [], '/admin/posts/' . $id . '/delete')[0]);
    }
    same('Annual report', (string) q_val('SELECT title FROM posts WHERE id = ?', [$global]));
    // The chapter field offers only their chapters (no "whole site").
    same([(string) $w['lagos'], (string) $w['ikeja']], array_map('strval', array_keys(chapter_options())));
    // New content must be tagged to one of their chapters.
    $before = (int) q_val('SELECT COUNT(*) FROM posts');
    [$status] = g5_post(\Admin\Content::class, 'store', $p, ['title' => 'Untagged', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => ''], '/admin/posts');
    same(200, $status, 'no chapter');
    [$status] = g5_post(\Admin\Content::class, 'store', $p, ['title' => 'Elsewhere', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => (string) $w['gh']], '/admin/posts');
    same(200, $status, 'another chapter');
    same($before, (int) q_val('SELECT COUNT(*) FROM posts'));
    [$status, $loc] = g5_post(\Admin\Content::class, 'store', $p, ['title' => 'Lagos picnic', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => (string) $w['lagos']], '/admin/posts');
    same(303, $status);
    $new = (int) q_val("SELECT id FROM posts WHERE title = 'Lagos picnic'");
    same('/admin/posts/' . $new . '/edit', $loc);
    // The audit entry records the chapter.
    contains('Lagos State', (string) q_val("SELECT chapter FROM audit_log WHERE item_type = 'post' AND item_id = ? ORDER BY id DESC LIMIT 1", [$new]));
    // Editing cannot move it out (to global or to another chapter).
    [$status] = g5_post(\Admin\Content::class, 'update', $p + ['id' => (string) $mine], ['title' => 'Ikeja clean-up', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => ''], '/admin/posts/' . $mine);
    same(200, $status);
    same((string) $w['ikeja'], (string) q_val('SELECT chapter_id FROM posts WHERE id = ?', [$mine]));
    [$status] = g5_post(\Admin\Content::class, 'update', $p + ['id' => (string) $mine], ['title' => 'Ikeja clean-up (2)', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => (string) $w['lagos']], '/admin/posts/' . $mine);
    same(303, $status, 'moving between their own chapters is fine');
    same(303, g5_post(\Admin\Content::class, 'delete', $p + ['id' => (string) $mine], [], '/admin/posts/' . $mine . '/delete')[0]);
    same(null, q_val('SELECT id FROM posts WHERE id = ?', [$mine]));
    // Search finds only their items.
    request('GET', '/admin/search', [], ['q' => 'a']);
    ob_start();
    \Admin\Dashboard::search([]);
    $html = (string) ob_get_clean();
    contains('Lagos picnic', $html);
    not_contains('Annual report', $html);
    not_contains('Accra fair', $html);
    // Other tagged types follow the same rule: events, albums, downloads, leaders.
    foreach (['events' => ['title' => 'Ev', 'start_at' => local_in('+3 days'), 'timezone' => 'Europe/London', 'status' => 'published'], 'albums' => ['title' => 'Al', 'status' => 'published'],
        'downloads' => ['title' => 'Dl', 'status' => 'published'], 'leaders' => ['name' => 'Le', 'role_title' => 'Chair', 'status' => 'published']] as $key => $in) {
        [$data, $errors] = content_validate(content_type($key), $in + ['chapter_id' => (string) $w['gh']]);
        ok($errors !== [] || scope_content_errors(content_type($key), $data, null) !== [], "$key for another chapter refused");
        [$data] = content_validate(content_type($key), $in + ['chapter_id' => (string) $w['ikeja']]);
        same([], scope_content_errors(content_type($key), $data, null), "$key for their chapter");
    }
});

test('G5 chapters: edit their own, add local chapters under them, never escape the scope', function (): void {
    $w = g5_world();
    act_as($w['admin']);
    $type = content_type('branches');
    same([], array_diff(array_column(content_admin_list($type, ['q' => ''])['rows'], 'name'), ['Lagos State', 'Ikeja']), 'only their chapters listed');
    same(2, count(content_admin_list($type, ['q' => ''])['rows']));
    $b = ['type' => 'branches'];
    request('GET', '/admin/branches/' . $w['ng'] . '/edit');
    same(404, g5_status(static fn () => \Admin\Content::edit($b + ['id' => (string) $w['ng']])));
    $lagos = ['name' => 'Lagos State', 'slug' => 'lagos-state', 'level' => 'state', 'place_country' => 'NG', 'place_state' => G_LAGOS, 'status' => 'published'];
    // Their own top chapter: the page and the coordinator's desk can change, the parent cannot.
    [$status] = g5_post(\Admin\Content::class, 'update', $b + ['id' => (string) $w['lagos']], $lagos + ['parent_id' => (string) $w['ng'], 'desk_body' => '<p>Welcome from Lagos</p>'], '/admin/branches/' . $w['lagos']);
    same(303, $status);
    contains('Welcome from Lagos', (string) q_val('SELECT desk_body FROM branches WHERE id = ?', [$w['lagos']]));
    [$status] = g5_post(\Admin\Content::class, 'update', $b + ['id' => (string) $w['lagos']], $lagos + ['parent_id' => ''], '/admin/branches/' . $w['lagos']);
    same(200, $status, 'cannot become a top-level chapter');
    same((string) $w['ng'], (string) q_val('SELECT parent_id FROM branches WHERE id = ?', [$w['lagos']]));
    // A new local chapter under their own: yes; at the top level or under another: no.
    $new = ['name' => 'Epe', 'level' => 'local', 'status' => 'published'];
    same(200, g5_post(\Admin\Content::class, 'store', $b, $new + ['parent_id' => ''], '/admin/branches')[0]);
    same(200, g5_post(\Admin\Content::class, 'store', $b, $new + ['parent_id' => (string) $w['gh']], '/admin/branches')[0]);
    same(303, g5_post(\Admin\Content::class, 'store', $b, $new + ['parent_id' => (string) $w['lagos']], '/admin/branches')[0]);
    chapters_reset();
    $epe = (int) q_val("SELECT id FROM branches WHERE name = 'Epe'");
    ok(scope_allows_chapter($epe), 'the new local chapter is in scope at once');
    // A local chapter cannot be moved out of the scope.
    $ikeja = ['name' => 'Ikeja', 'slug' => 'ikeja', 'level' => 'local', 'status' => 'published'];
    same(200, g5_post(\Admin\Content::class, 'update', $b + ['id' => (string) $w['ikeja']], $ikeja + ['parent_id' => (string) $w['gh']], '/admin/branches/' . $w['ikeja'])[0]);
    same((string) $w['lagos'], (string) q_val('SELECT parent_id FROM branches WHERE id = ?', [$w['ikeja']]));
    // Deleting: a local chapter yes, their own top chapter or another one no.
    same(303, g5_post(\Admin\Content::class, 'delete', $b + ['id' => (string) $epe], [], '/admin/branches/' . $epe . '/delete')[0]);
    same(null, q_val('SELECT id FROM branches WHERE id = ?', [$epe]));
    [$status, $loc] = g5_post(\Admin\Content::class, 'delete', $b + ['id' => (string) $w['lagos']], [], '/admin/branches/' . $w['lagos'] . '/delete');
    same([303, '/admin/branches/' . $w['lagos'] . '/edit'], [$status, $loc], 'refused with a message');
    ok(q_val('SELECT id FROM branches WHERE id = ?', [$w['lagos']]) !== null);
    same(404, g5_post(\Admin\Content::class, 'delete', $b + ['id' => (string) $w['gh']], [], '/admin/branches/' . $w['gh'] . '/delete')[0]);
});

test('G5 members: lists, CSV, detail, edits, cards and impersonation only for their chapters', function (): void {
    $w = g5_world();
    $inLagos = g_member('NG', G_LAGOS);
    $inKano = g_member('NG', G_KANO); // Nigeria (out of scope)
    $inGhana = g_member('GH');
    $noChapter = g_member('FR');
    q("UPDATE members SET member_number = CONCAT('N-', id) WHERE id IN (?, ?, ?, ?)", [$inLagos, $inKano, $inGhana, $noChapter]);
    act_as($w['admin']);
    [$where, $params] = members_filter_sql(['q' => '']);
    same([$inLagos], array_map('intval', array_column(q_all("SELECT m.id FROM members m JOIN users u ON u.id = m.user_id WHERE $where ORDER BY m.id", $params), 'id')));
    // Even an explicit filter for another chapter finds nothing.
    [$where, $params] = members_filter_sql(['chapter' => (string) $w['ng']]);
    same([$inLagos], array_map('intval', array_column(q_all("SELECT m.id FROM members m JOIN users u ON u.id = m.user_id WHERE $where", $params), 'id')), 'Nigeria filtered down to their part');
    $csv = members_csv_rows([]);
    same(2, count($csv), 'header and their one member');
    $html = e_get(\Admin\Members::class, 'index', '/admin/members');
    contains('/admin/members/' . $inLagos, $html);
    not_contains('/admin/members/' . $inKano . '"', $html);
    foreach ([$inKano, $inGhana, $noChapter] as $mid) {
        request('GET', '/admin/members/' . $mid);
        same(404, g5_status(static fn () => \Admin\Members::edit(['id' => (string) $mid])), 'detail out of scope');
        same(404, g5_status(static fn () => \Admin\Members::card(['id' => (string) $mid])));
        foreach (['update', 'status', 'delete', 'resetLink', 'regenerateCode', 'addNote'] as $action) {
            same(404, g5_post(\Admin\Members::class, $action, ['id' => (string) $mid], ['action' => 'suspend', 'confirm' => 'DELETE', 'body' => 'x'], '/admin/members/' . $mid)[0], "$action out of scope");
        }
    }
    same('active', (string) q_val('SELECT u.status FROM users u JOIN members m ON m.user_id = u.id WHERE m.id = ?', [$inKano]));
    request('GET', '/admin/members/' . $inLagos);
    same(200, g5_status(static fn () => \Admin\Members::edit(['id' => (string) $inLagos])));
    same(303, g5_post(\Admin\Members::class, 'addNote', ['id' => (string) $inLagos], ['body' => 'Called them'], '/admin/members/' . $inLagos . '/notes')[0]);
    contains('Lagos State', (string) q_val("SELECT chapter FROM audit_log WHERE item_type = 'member_note' ORDER BY id DESC LIMIT 1"));
    // Bulk cards: ids of other chapters print nothing.
    q("UPDATE users u JOIN members m ON m.user_id = u.id SET u.status = 'active' WHERE m.id IN (?, ?)", [$inLagos, $inKano]);
    request('GET', '/admin/members/cards', [], ['ids' => [(string) $inKano]]);
    same(303, g5_status(static fn () => \Admin\Members::cards([])), 'nothing to print');
    // The chapter override offers and accepts only their chapters.
    $loc = g5_post(\Admin\Members::class, 'update', ['id' => (string) $inLagos], ['chapter_choice' => (string) $w['gh'], 'email' => (string) q_val('SELECT u.email FROM users u JOIN members m ON m.user_id = u.id WHERE m.id = ?', [$inLagos]), 'first_name' => 'Mem', 'last_name' => 'Ber'], '/admin/members/' . $inLagos);
    same(303, $loc[0]);
    same((string) $w['lagos'], (string) q_val('SELECT chapter_id FROM members WHERE id = ?', [$inLagos]), 'another chapter is refused');
    // Impersonation: only their members.
    $uid = static fn (int $mid): int => (int) q_val('SELECT user_id FROM members WHERE id = ?', [$mid]);
    same(null, impersonation_refusal(impersonation_target($uid($inLagos))));
    ok(impersonation_refusal(impersonation_target($uid($inKano))) !== null);
    $e = throws(DomainException::class, static fn () => impersonation_start(current_user(), $uid($inKano), '', false, true));
    contains('cannot be viewed', $e->getMessage());
});

test('G5 campaigns: chapter admins send only to their chapters and see only those campaigns', function (): void {
    $w = g5_world();
    g_member('NG', G_LAGOS);
    $other = db_insert('campaigns', ['subject' => 'Global news', 'blocks' => '[]', 'audience' => json_encode(audience_default()), 'created_by' => $w['super']]);
    $ghana = db_insert('campaigns', ['subject' => 'Ghana news', 'blocks' => '[]', 'audience' => json_encode(['type' => 'chapter', 'value' => (string) $w['gh'], 'field_id' => 0]), 'chapter_id' => $w['gh'], 'created_by' => $w['super']]);
    act_as($w['admin']);
    // H8: plus the coordinators, volunteers and Officers of their chapters (while those features are on).
    $types = array_keys(audience_choices()['types']);
    same('chapter', $types[0], 'the chapter audience first');
    same([], array_diff($types, ['chapter', 'coordinators', 'volunteers', 'officers']), 'only chapter audiences');
    same([(string) $w['lagos'], (string) $w['ikeja']], array_map('strval', array_keys(audience_choices()['chapters'])));
    [$status, $loc] = g5_post(\Admin\Campaigns::class, 'store', [], ['subject' => 'Lagos news'], '/admin/campaigns');
    same(303, $status);
    $id = (int) substr($loc, strlen('/admin/campaigns/'));
    $c = q_one('SELECT * FROM campaigns WHERE id = ?', [$id]);
    same($w['lagos'], (int) $c['chapter_id'], 'a new campaign goes to their chapter');
    same('chapter', audience_decode($c['audience'])['type']);
    // Saving with the whole list (or another chapter) keeps the saved audience and reports the error.
    foreach ([['audience_type' => 'all_members'], ['audience_type' => 'chapter', 'audience_chapter' => (string) $w['gh']], ['audience_type' => 'admins']] as $aud) {
        g5_post(\Admin\Campaigns::class, 'save', ['id' => (string) $id], $aud + ['subject' => 'Lagos news', 'blocks' => []], '/admin/campaigns/' . $id);
        same((string) $w['lagos'], audience_decode((string) q_val('SELECT audience FROM campaigns WHERE id = ?', [$id]))['value']);
    }
    g5_post(\Admin\Campaigns::class, 'save', ['id' => (string) $id], ['audience_type' => 'chapter', 'audience_chapter' => (string) $w['ikeja'], 'subject' => 'Ikeja news', 'blocks' => []], '/admin/campaigns/' . $id);
    same($w['ikeja'], (int) q_val('SELECT chapter_id FROM campaigns WHERE id = ?', [$id]));
    // Other campaigns are invisible and unreachable.
    $html = e_get(\Admin\Campaigns::class, 'index', '/admin/campaigns');
    contains('Ikeja news', $html);
    not_contains('Global news', $html);
    not_contains('Ghana news', $html);
    foreach ([$other, $ghana] as $cid) {
        request('GET', '/admin/campaigns/' . $cid);
        same(404, g5_status(static fn () => \Admin\Campaigns::edit(['id' => (string) $cid])));
        foreach (['send', 'delete', 'duplicate', 'test', 'save'] as $action) {
            same(404, g5_post(\Admin\Campaigns::class, $action, ['id' => (string) $cid], ['to' => 'x@example.test'], '/admin/campaigns/' . $cid . ($action === 'save' ? '' : '/' . $action))[0], "$action out of scope");
        }
    }
    // A campaign whose audience left the scope (the admin's chapters changed) cannot be sent.
    q('UPDATE campaigns SET audience = ? WHERE id = ?', [json_encode(audience_default()), $id]);
    [$status, $loc] = g5_post(\Admin\Campaigns::class, 'send', ['id' => (string) $id], ['mode' => 'now'], '/admin/campaigns/' . $id . '/send');
    same([303, '/admin/campaigns/' . $id], [$status, $loc]);
    same('draft', (string) q_val('SELECT status FROM campaigns WHERE id = ?', [$id]));
});

test('G5 inbox, registrations, albums and media follow the scope', function (): void {
    $w = g5_world();
    $mine = db_insert('contact_messages', ['name' => 'Ada', 'email' => 'ada@example.test', 'subject' => '[Lagos State] Hello', 'body' => 'Hi', 'chapter_id' => $w['lagos']]);
    $site = db_insert('contact_messages', ['name' => 'Bo', 'email' => 'bo@example.test', 'subject' => 'Site question', 'body' => 'Hi']);
    $ev = fixture_content('events', ['title' => 'Accra meetup', 'start_at' => local_in('+3 days'), 'timezone' => 'Europe/London', 'status' => 'published', 'chapter_id' => (string) $w['gh']]);
    $al = fixture_content('albums', ['title' => 'Accra album', 'status' => 'published']);
    act_as($w['admin']);
    $html = e_get(\Admin\Inbox::class, 'index', '/admin/inbox');
    contains('[Lagos State] Hello', $html);
    not_contains('Site question', $html);
    request('GET', '/admin/inbox/' . $site);
    same(404, g5_status(static fn () => \Admin\Inbox::show(['id' => (string) $site])));
    same(404, g5_post(\Admin\Inbox::class, 'delete', ['id' => (string) $site], [], '/admin/inbox/' . $site . '/delete')[0]);
    request('GET', '/admin/inbox/' . $mine);
    same(200, g5_status(static fn () => \Admin\Inbox::show(['id' => (string) $mine])));
    same(1, (int) admin_chrome()['notification_detail']['unread'], 'the bell counts their messages only');
    // Event registrations and album photos of other chapters.
    request('GET', '/admin/events/' . $ev . '/registrations');
    same(404, g5_status(static fn () => \Admin\Registrations::index(['id' => (string) $ev])));
    same(404, g5_status(static fn () => \Admin\Registrations::csv(['id' => (string) $ev])));
    request('GET', '/admin/albums/' . $al . '/photos');
    same(404, g5_status(static fn () => \Admin\Albums::photos(['id' => (string) $al])), 'a global album');
    // Media: their own uploads only in the library; others' files cannot be changed or deleted.
    $theirs = fixture_image_media($w['admin']);
    $others = fixture_image_media($w['super']);
    $html = e_get(\Admin\Media::class, 'index', '/admin/media');
    contains('/admin/media/' . $theirs . '"', $html);
    not_contains('/admin/media/' . $others . '"', $html);
    request('GET', '/admin/media/' . $others);
    same(404, g5_status(static fn () => \Admin\Media::edit(['id' => (string) $others])));
    same(404, g5_post(\Admin\Media::class, 'delete', ['id' => (string) $others], [], '/admin/media/' . $others . '/delete')[0]);
    same(404, g5_post(\Admin\Media::class, 'update', ['id' => (string) $others], ['title' => 'x'], '/admin/media/' . $others)[0]);
    ok(q_val('SELECT id FROM media WHERE id = ?', [$others]) !== null);
    same(303, g5_post(\Admin\Media::class, 'delete', ['id' => (string) $theirs], [], '/admin/media/' . $theirs . '/delete')[0]);
});

test('G5 overview, notices to staff and the users screen', function (): void {
    $w = g5_world();
    g_member('NG', G_LAGOS);
    g_member('GH');
    $cat = (string) q_val("SELECT id FROM categories WHERE slug = 'news'");
    fixture_content('posts', ['title' => 'Lagos post', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => (string) $w['lagos']]);
    fixture_content('posts', ['title' => 'Global post', 'category_id' => $cat, 'status' => 'published']);
    act_as($w['admin']);
    $counts = \Admin\Dashboard::counts(null, current_user());
    same(1, $counts['members_active'], 'their members only');
    same(1, $counts['posts_published'], 'their posts only');
    same(0, $counts['jobs_pending']);
    $html = e_get(\Admin\Dashboard::class, 'overview', '/admin');
    contains('in Lagos State', $html);
    not_contains('Jobs awaiting approval', $html);
    not_contains('/admin/notices/new', $html);
    // Staff notices (Team inbox, birthdays, payments, bookings, jobs) never go to chapter admins.
    ok(!in_array($w['admin'], msg_team_staff_ids(), true));
    $plain = fixture_admin('admin', ['messages']);
    ok(in_array($plain, msg_team_staff_ids(), true));
    // Users screen: the super admin limits an admin to chapters; audited; listed.
    act_as($w['super']);
    $target = fixture_admin('admin', ['content']);
    $email = (string) q_val('SELECT email FROM users WHERE id = ?', [$target]);
    $html = g_page(\Admin\Users::class, 'edit', '/admin/users/' . $target, ['id' => (string) $target]);
    contains('name="chapters[]"', $html);
    [$status] = g5_post(\Admin\Users::class, 'update', ['id' => (string) $target], ['display_name' => 'Gh Admin', 'email' => $email, 'role' => 'admin', 'status' => 'active', 'permissions' => ['content'], 'chapters' => [(string) $w['gh']], 'chapters_shown' => '1'], '/admin/users/' . $target);
    same(303, $status);
    same([$w['gh']], admin_chapter_ids($target));
    contains('chapters whole site -> Ghana', (string) q_val("SELECT summary FROM audit_log WHERE item_type = 'user' AND item_id = ? ORDER BY id DESC LIMIT 1", [$target]));
    $html = e_get(\Admin\Users::class, 'index', '/admin/users');
    contains('Only Ghana', $html);
    // A form without the chapter list (chapters switched off) keeps them.
    g5_post(\Admin\Users::class, 'update', ['id' => (string) $target], ['display_name' => 'Gh Admin', 'email' => $email, 'role' => 'admin', 'status' => 'active', 'permissions' => ['content']], '/admin/users/' . $target);
    same([$w['gh']], admin_chapter_ids($target));
    // Unknown chapters are refused; a new admin can be scoped at once.
    [$data, $errors] = staff_validate(['display_name' => 'X', 'email' => 'scoped-new@example.test', 'role' => 'admin', 'permissions' => ['members'], 'chapters' => ['999999']], null);
    ok(isset($errors['chapters']));
    [$data] = staff_validate(['display_name' => 'X', 'email' => 'scoped-new@example.test', 'role' => 'admin', 'permissions' => ['members'], 'chapters' => [(string) $w['ikeja']], 'password_mode' => 'set', 'password' => 'long-enough-password'], null);
    $id = staff_create($data, false);
    same([$w['ikeja']], admin_chapter_ids($id));
    // The super admin's own entries carry no chapter.
    same(null, q_val("SELECT chapter FROM audit_log WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$w['super']]));
});
