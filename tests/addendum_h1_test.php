<?php
declare(strict_types=1);

// Addendum H stage 1: volunteering (H1), membership type requests (H5) and the
// Officer flag (DH1). Uses helpers of addendum_g5_test.php (g5_world, g5_status,
// g5_post), addendum_g_test.php (g_page), addendum_e_test.php (e_reset, e_flat)
// and profile_test.php (capture_mail, captured).

use Core\HttpException;

/** Switch both H features on (e_reset() switches them off again). */
function h1_on(): void
{
    setting_set('features', ['volunteering' => true, 'tier_changes' => true] + kind_default_features('charity'));
}

/** An active member in a chapter (or none); returns [user id, member id]. */
function h1_member(?int $chapter = null, string $type = 'Standard'): array
{
    $uid = fixture_member();
    $mid = db_insert('members', ['user_id' => $uid, 'first_name' => 'Vol', 'last_name' => 'Unteer' . $uid, 'membership_type' => $type, 'chapter_id' => $chapter, 'chapter_override' => $chapter !== null ? 1 : 0]);
    return [$uid, $mid];
}

function h1_area(string $name, bool $open = true): int
{
    return db_insert('volunteer_areas', ['name' => $name . ' ' . bin2hex(random_bytes(3)), 'description' => 'Help with ' . $name, 'is_open' => $open ? 1 : 0]);
}

/** POST an account handler as the current user; returns [status, location]. */
function h1_post(string $class, string $method, array $post, string $uri, array $params = []): array
{
    return g5_post($class, $method, $params, $post, $uri);
}

function h1_clean(): void
{
    q('DELETE FROM volunteer_applications');
    q('DELETE FROM volunteer_areas');
    q('DELETE FROM tier_requests');
    q("DELETE FROM record_history WHERE record_type IN ('volunteer_application','tier_request')");
}

test('H1 migration 040: history, areas, applications, type requests and the officer column', function (): void {
    foreach (['record_history', 'volunteer_areas', 'volunteer_applications', 'tier_requests'] as $t) {
        ok(q_val('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]) !== null, $t);
    }
    ok(q_val("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'members' AND COLUMN_NAME = 'officer'") !== null);
});

test('H1 features: volunteering and tier changes are off for every kind, need membership, own their paths and emails', function (): void {
    foreach (array_keys(site_kinds()) as $kind) {
        $d = kind_default_features($kind);
        ok(!$d['volunteering'] && !$d['tier_changes'], "off for $kind");
    }
    e_reset();
    foreach (['/account/volunteering', '/admin/volunteers', '/admin/volunteers/areas', '/account/membership', '/admin/members/tier-requests', '/admin/members/tier-requests.csv'] as $p) {
        same(404, throws(HttpException::class, static fn () => feature_guard($p))->status, $p);
    }
    feature_guard('/admin/members'); // still membership
    ok(!email_template_available('volunteer_approved') && !email_template_available('tier_change_declined'));
    ok(!permission_available('volunteers') && !isset(admin_permissions_visible()['volunteers']), 'the permission hides with the feature');
    h1_on();
    feature_guard('/account/volunteering');
    feature_guard('/admin/members/tier-requests');
    ok(email_template_available('volunteer_approved') && email_template_available('tier_change_approved') && permission_available('volunteers'));
    setting_set('features', ['membership' => false, 'volunteering' => true, 'tier_changes' => true] + kind_default_features('charity'));
    ok(!feature_on('volunteering') && !feature_on('tier_changes'), 'both need membership');
    e_reset();
});

test('H1 workflow helper: moves, notes, history with the owner, badges in words', function (): void {
    ok(workflow_allows(VOLUNTEER_ADMIN_MOVES, 'pending', 'approved'));
    ok(!workflow_allows(VOLUNTEER_ADMIN_MOVES, 'withdrawn', 'approved'), 'withdrawn is final');
    ok(!workflow_allows(TIER_ADMIN_MOVES, 'approved', 'declined'), 'a decided type request stays decided');
    same(WORKFLOW_NOTE_MAX, mb_strlen(workflow_note(str_repeat('é', 1500))));
    same("a\nb", workflow_note(" a\r\nb "));
    [$uid] = h1_member();
    workflow_log('test_record', 7, $uid, null, 'pending', 'first', $uid);
    workflow_log('test_record', 7, $uid, 'pending', 'approved', 'second', null);
    $h = workflow_history('test_record', 7);
    same(['pending', 'approved'], array_column($h, 'status_to'));
    same('Test Member', $h[0]['actor_name']);
    same(null, $h[1]['actor_name'], 'the system');
    $badge = workflow_badge('declined', VOLUNTEER_STATUSES, workflow_badge_classes(true));
    contains('>Declined<', $badge);
    contains('badge bad', $badge);
    account_delete($uid);
    same(0, (int) q_val("SELECT COUNT(*) FROM record_history WHERE record_type = 'test_record'"), 'history goes with the account');
});

test('H1 areas: validation, admin screens, closing and delete only without applications', function (): void {
    h1_clean();
    h1_on();
    [, $errors] = volunteer_area_validate(['name' => '', 'sort' => 'x']);
    ok(isset($errors['name'], $errors['sort']));
    $admin = fixture_admin('admin', ['volunteers']);
    act_as($admin);
    [$s, $loc] = g5_post(Admin\Volunteers::class, 'storeArea', [], ['name' => 'Welfare', 'description' => 'Visit members', 'is_open' => '1', 'sort' => '10'], '/admin/volunteers/areas');
    same([303, '/admin/volunteers/areas'], [$s, $loc]);
    $id = (int) q_val("SELECT id FROM volunteer_areas WHERE name = 'Welfare'");
    ok($id > 0);
    [, $errors] = volunteer_area_validate(['name' => 'Welfare']);
    ok(isset($errors['name']), 'names are unique');
    same('Welfare', q_val("SELECT summary FROM audit_log WHERE action = 'create' AND item_type = 'volunteer_area' ORDER BY id DESC LIMIT 1"));
    $html = g_page(Admin\Volunteers::class, 'areas', '/admin/volunteers/areas');
    contains('Welfare', $html);
    contains('Open', $html);
    // Close it: members no longer see it.
    g5_post(Admin\Volunteers::class, 'updateArea', ['id' => (string) $id], ['name' => 'Welfare', 'description' => 'Visit members', 'sort' => '10'], '/admin/volunteers/areas/' . $id);
    same(0, (int) q_val('SELECT is_open FROM volunteer_areas WHERE id = ?', [$id]));
    same([], array_column(volunteer_areas(true), 'id'));
    contains('Welfare, closed', (string) q_val("SELECT summary FROM audit_log WHERE item_type = 'volunteer_area' ORDER BY id DESC LIMIT 1"));
    // Delete: refused with applications, fine without.
    [, $mid] = h1_member();
    db_insert('volunteer_applications', ['member_id' => $mid, 'area_id' => $id, 'skills' => 'x', 'availability' => 'y']);
    g5_post(Admin\Volunteers::class, 'deleteArea', ['id' => (string) $id], [], '/admin/volunteers/areas/' . $id . '/delete');
    ok(volunteer_area($id) !== null, 'kept while it has applications');
    q('DELETE FROM volunteer_applications WHERE area_id = ?', [$id]);
    g5_post(Admin\Volunteers::class, 'deleteArea', ['id' => (string) $id], [], '/admin/volunteers/areas/' . $id . '/delete');
    same(null, volunteer_area($id));
    same(3, volunteer_areas_seed([['Training'], ['Mobilisation', 'Bring people along'], ['Welfare']]) + volunteer_areas_seed([['Training']]), 'seeding skips names that exist');
    act_as(null);
    e_reset();
});

test('H1 applying: one application per area, one open per area, validation, withdraw and apply again', function (): void {
    h1_clean();
    h1_on();
    $a = h1_area('Events');
    $b = h1_area('Social media');
    $closed = h1_area('Archive', false);
    [$uid, $mid] = h1_member();
    act_as($uid);
    $html = g_page(Account\Volunteering::class, 'index', '/account/volunteering');
    contains('Apply to volunteer', $html);
    contains('Social media', $html);
    not_contains('Archive', $html, 'closed areas are not offered');
    contains('href="/account/volunteering" aria-current="page"', $html, 'the account menu links it');

    // Errors: no area, a closed area, missing texts.
    h1_post(Account\Volunteering::class, 'apply', ['skills' => 'x', 'availability' => 'y'], '/account/volunteering');
    same('Choose at least one area.', $_SESSION['old']['errors']['areas'] ?? null);
    h1_post(Account\Volunteering::class, 'apply', ['areas' => [(string) $closed], 'skills' => 'x', 'availability' => 'y'], '/account/volunteering');
    ok(isset($_SESSION['old']['errors']['areas']));
    h1_post(Account\Volunteering::class, 'apply', ['areas' => [(string) $a], 'skills' => '', 'availability' => ''], '/account/volunteering');
    ok(isset($_SESSION['old']['errors']['skills'], $_SESSION['old']['errors']['availability']));
    same(0, (int) q_val('SELECT COUNT(*) FROM volunteer_applications'));

    [$s, $loc] = h1_post(Account\Volunteering::class, 'apply', ['areas' => [(string) $a, (string) $b], 'skills' => 'First aid, driving', 'availability' => 'Saturdays'], '/account/volunteering');
    same([303, '/account/volunteering'], [$s, $loc]);
    $apps = volunteer_member_applications($mid);
    same(2, count($apps), 'one application per area');
    same(['pending', 'pending'], array_column($apps, 'status'));
    same(2, (int) q_val("SELECT COUNT(*) FROM audit_log WHERE action = 'apply' AND item_type = 'volunteer_application' AND user_id = ?", [$uid]));
    // The same area again is refused (pending counts as open), also through the model directly.
    h1_post(Account\Volunteering::class, 'apply', ['areas' => [(string) $a], 'skills' => 'x', 'availability' => 'y'], '/account/volunteering');
    same('You already have an application for one of these areas.', $_SESSION['old']['errors']['areas'] ?? null);
    same([], volunteer_apply(member_for_user($uid), ['areas' => [$a], 'skills' => 'x', 'availability' => 'y']));
    not_contains('name="areas[]" value="' . $a . '"', g_page(Account\Volunteering::class, 'index', '/account/volunteering'), 'an area with an open application is not offered again');

    // Withdraw: only their own, only while open; then they may apply again.
    $appA = (int) q_val('SELECT id FROM volunteer_applications WHERE member_id = ? AND area_id = ?', [$mid, $a]);
    [$otherUid] = h1_member();
    act_as($otherUid);
    same(404, h1_post(Account\Volunteering::class, 'withdraw', [], '/account/volunteering/' . $appA . '/withdraw', ['id' => (string) $appA])[0], 'not their application');
    act_as($uid);
    h1_post(Account\Volunteering::class, 'withdraw', [], '/account/volunteering/' . $appA . '/withdraw', ['id' => (string) $appA]);
    same('withdrawn', q_val('SELECT status FROM volunteer_applications WHERE id = ?', [$appA]));
    ok(!volunteer_withdraw($appA, member_for_user($uid)), 'withdrawn is final');
    same(['pending', 'withdrawn'], array_column(workflow_history('volunteer_application', $appA), 'status_to'));
    h1_post(Account\Volunteering::class, 'apply', ['areas' => [(string) $a], 'skills' => 'Again', 'availability' => 'Sundays'], '/account/volunteering');
    same(2, (int) q_val('SELECT COUNT(*) FROM volunteer_applications WHERE member_id = ? AND area_id = ?', [$mid, $a]), 'a new application after withdrawing');

    // Staff and group accounts have no volunteering page.
    act_as(fixture_admin());
    same(303, g5_status(static fn () => Account\Volunteering::index([])));
    act_as(create_user('grp-' . bin2hex(random_bytes(3)) . '@example.test', 'correct horse battery', 'group', 'Group', 'active'));
    same(404, g5_status(static fn () => Account\Volunteering::index([])));
    act_as(null);
    e_reset();
});

test('H1 decisions: approve and decline with a note the member sees, emails, history, audit; withdrawn cannot be decided', function (): void {
    h1_clean();
    h1_on();
    $area = h1_area('Training');
    [$uid, $mid] = h1_member();
    $member = member_for_user($uid);
    [$id] = volunteer_apply($member, ['areas' => [$area], 'skills' => 'Teaching', 'availability' => 'Evenings']);
    $admin = fixture_admin('admin', ['volunteers']);
    act_as($admin);
    same(1, volunteer_pending_count());
    $html = g_page(Admin\Volunteers::class, 'index', '/admin/volunteers');
    contains('Vol Unteer' . $uid, $html);
    contains('Waiting for a decision', $html, 'status in words');
    $show = g_page(Admin\Volunteers::class, 'show', '/admin/volunteers/' . $id, ['id' => (string) $id]);
    contains('Teaching', $show);
    contains('Evenings', $show);
    contains('name="decision" value="approved"', $show);

    $dir = capture_mail();
    try {
        [$s] = g5_post(Admin\Volunteers::class, 'decide', ['id' => (string) $id], ['decision' => 'maybe'], '/admin/volunteers/' . $id . '/decide');
        same('pending', q_val('SELECT status FROM volunteer_applications WHERE id = ?', [$id]), 'an unknown decision changes nothing');
        g5_post(Admin\Volunteers::class, 'decide', ['id' => (string) $id], ['decision' => 'approved', 'note' => 'Ade will call you about <the> schedule.'], '/admin/volunteers/' . $id . '/decide');
        $mails = captured($dir);
    } finally {
        mailer(null, true);
    }
    $row = q_one('SELECT * FROM volunteer_applications WHERE id = ?', [$id]);
    same('approved', $row['status']);
    same('Ade will call you about <the> schedule.', $row['admin_note']);
    same($admin, (int) $row['decided_by']);
    same(1, count($mails));
    contains('You are volunteering with us: Training', $mails[0]);
    contains('A note from us: Ade will call you', $mails[0]);
    contains('approve', (string) q_val("SELECT action FROM audit_log WHERE item_type = 'volunteer_application' AND item_id = ? ORDER BY id DESC LIMIT 1", [$id]));
    same(0, volunteer_pending_count());

    // The member sees status and note, escaped.
    act_as($uid);
    $mine = g_page(Account\Volunteering::class, 'index', '/account/volunteering');
    contains('Approved', $mine);
    contains('Ade will call you about &lt;the&gt; schedule.', $mine);

    // Same decision with a new note: note only, no email. Then decline: email again.
    act_as($admin);
    $dir = capture_mail();
    try {
        same(null, volunteer_decide($id, 'approved', 'New note', current_user()));
        same('Nothing changed.', volunteer_decide($id, 'approved', 'New note', current_user()));
        same(0, count(captured($dir)), 'a note change sends no email');
        same(null, volunteer_decide($id, 'declined', '', current_user()));
        $mails = captured($dir);
    } finally {
        mailer(null, true);
    }
    same(1, count($mails));
    contains('Your volunteering application: Training', $mails[0]);
    same(['pending', 'approved', 'approved', 'declined'], array_column(workflow_history('volunteer_application', $id), 'status_to'));

    // Withdrawn applications cannot be decided.
    [$id2] = volunteer_apply($member, ['areas' => [$area], 'skills' => 'x', 'availability' => 'y']);
    ok(volunteer_withdraw($id2, $member));
    ok(volunteer_decide($id2, 'approved', '', current_user()) !== null);
    contains('The member withdrew', g_page(Admin\Volunteers::class, 'show', '/admin/volunteers/' . $id2, ['id' => (string) $id2]));
    // A declined application cannot be re-approved while a newer one is open.
    [$id3] = volunteer_apply($member, ['areas' => [$area], 'skills' => 'x', 'availability' => 'y']);
    ok(volunteer_decide($id, 'approved', '', current_user()) !== null, 'decide the newer one instead');
    ok($id3 > 0);
    act_as(null);
    e_reset();
});

test('H1 admin list: filters by status and area, CSV with the same filters, bell and overview', function (): void {
    h1_clean();
    h1_on();
    $a = h1_area('Health');
    $b = h1_area('Safety');
    [$uid1] = h1_member();
    [$uid2] = h1_member();
    volunteer_apply(member_for_user($uid1), ['areas' => [$a, $b], 'skills' => '=cmd|calc', 'availability' => 'Any']);
    [$x] = volunteer_apply(member_for_user($uid2), ['areas' => [$a], 'skills' => 'Nursing', 'availability' => 'Weekends']);
    $admin = fixture_admin('admin', ['volunteers']);
    act_as($admin);
    volunteer_decide($x, 'approved', '', current_user());
    same(2, volunteer_admin_list(['status' => 'pending'])['total']);
    same(1, volunteer_admin_list(['status' => 'pending', 'area' => $b])['total']);
    same(1, volunteer_admin_list(['status' => 'approved'])['total']);
    same(3, volunteer_admin_list(['status' => ''])['total']);
    same(['pending' => 2, 'approved' => 1, 'declined' => 0, 'withdrawn' => 0], volunteer_status_counts());
    $html = g_page(Admin\Volunteers::class, 'index', '/admin/volunteers', [], ['status' => 'approved']);
    contains('Vol Unteer' . $uid2, $html);
    not_contains('Vol Unteer' . $uid1, $html);
    $csv = volunteer_csv_rows(['status' => '', 'area' => $a]);
    same(3, count($csv), 'header and two rows');
    same('application_id', $csv[0][0]);
    ok(in_array('=cmd|calc', array_merge(...$csv), true), 'rows hold the text as typed');
    ob_start();
    request('GET', '/admin/volunteers.csv', [], ['status' => 'all']);
    Admin\Volunteers::csv([]);
    $out = (string) ob_get_clean();
    contains('Nursing', $out);
    contains("'=cmd|calc", $out, 'workflow_csv_out() makes formula cells safe');
    same('3 rows', q_val("SELECT summary FROM audit_log WHERE action = 'export' AND item_type = 'volunteer_applications' ORDER BY id DESC LIMIT 1"));
    $chrome = admin_chrome();
    same(2, $chrome['notification_detail']['volunteers']);
    contains('2 volunteer applications to review', $chrome['notification_label']);
    contains('"/admin/volunteers","Volunteers","hand-heart",2', e_flat(admin_nav(current_user())), 'the sidebar badge');
    $over = g_page(Admin\Dashboard::class, 'overview', '/admin');
    contains('Volunteer applications', $over);
    // Without the permission: nothing.
    act_as(fixture_admin('admin', ['content']));
    same(0, admin_chrome()['notification_detail']['volunteers']);
    same(403, g5_status(static fn () => Admin\Volunteers::index([])));
    act_as(null);
    e_reset();
});

test('H1 chapters: a chapter admin sees and decides only their chapters’ applications; areas are closed to them', function (): void {
    h1_clean();
    $w = g5_world();
    h1_on();
    $area = h1_area('Mobilisation');
    [$uidIn, $midIn] = h1_member($w['ikeja']);
    [$uidOut] = h1_member($w['gh']);
    [$uidNone] = h1_member(null);
    [$in] = volunteer_apply(member_for_user($uidIn), ['areas' => [$area], 'skills' => 'Ikeja skills', 'availability' => 'x']);
    [$out] = volunteer_apply(member_for_user($uidOut), ['areas' => [$area], 'skills' => 'Accra skills', 'availability' => 'x']);
    [$none] = volunteer_apply(member_for_user($uidNone), ['areas' => [$area], 'skills' => 'No chapter skills', 'availability' => 'x']);
    act_as($w['admin']);
    ok(user_can(current_user(), 'volunteers'), 'a chapter admin keeps the volunteers key');
    same([$in], array_map('intval', array_column(volunteer_admin_list(['status' => ''])['rows'], 'id')));
    same(1, volunteer_pending_count());
    same(1, admin_chrome()['notification_detail']['volunteers'], 'the bell counts their chapters only');
    $html = g_page(Admin\Volunteers::class, 'index', '/admin/volunteers');
    contains('Vol Unteer' . $uidIn, $html);
    not_contains('Vol Unteer' . $uidOut, $html);
    not_contains('Vol Unteer' . $uidNone, $html);
    not_contains('href="/admin/volunteers/areas"', $html, 'no link to the global areas');
    $csv = json_encode(volunteer_csv_rows(['status' => '']));
    contains('Ikeja skills', $csv);
    not_contains('Accra skills', $csv);
    not_contains('No chapter skills', $csv);
    request('GET', '/admin/volunteers/' . $in);
    same(200, g5_status(static fn () => Admin\Volunteers::show(['id' => (string) $in])));
    foreach ([$out, $none] as $id) {
        request('GET', '/admin/volunteers/' . $id);
        same(404, g5_status(static fn () => Admin\Volunteers::show(['id' => (string) $id])), 'show');
        same(404, g5_post(Admin\Volunteers::class, 'decide', ['id' => (string) $id], ['decision' => 'approved'], '/admin/volunteers/' . $id . '/decide')[0], 'decide');
        same('pending', q_val('SELECT status FROM volunteer_applications WHERE id = ?', [$id]));
    }
    g5_post(Admin\Volunteers::class, 'decide', ['id' => (string) $in], ['decision' => 'approved', 'note' => 'Welcome'], '/admin/volunteers/' . $in . '/decide');
    same('approved', q_val('SELECT status FROM volunteer_applications WHERE id = ?', [$in]));
    contains('Ikeja', (string) q_val("SELECT chapter FROM audit_log WHERE item_type = 'volunteer_application' AND item_id = ? ORDER BY id DESC LIMIT 1", [$in]), 'the audit names the chapter');
    // Routes: applications open, areas closed (403).
    foreach (['/admin/volunteers', '/admin/volunteers.csv', '/admin/volunteers/4', '/admin/volunteers/4/decide'] as $p) {
        ok(scope_route_allowed($p), "allowed: $p");
    }
    foreach (['/admin/volunteers/areas', '/admin/volunteers/areas/3', '/admin/volunteers/areas/3/delete'] as $p) {
        ok(!scope_route_allowed($p), "global: $p");
        request('GET', $p);
        same(403, throws(HttpException::class, static fn () => require_staff())->status, $p);
    }
    $nav = e_flat(admin_nav(current_user()));
    contains('"/admin/volunteers"', $nav);
    not_contains('"/admin/volunteers/areas"', $nav);
    // The application follows the member to another chapter.
    q('UPDATE members SET chapter_id = ? WHERE id = ?', [$w['gh'], $midIn]);
    same(0, volunteer_admin_list(['status' => ''])['total']);
    act_as(null);
    e_reset();
});

// ---- H5: membership type requests --------------------------------------------------------------

test('H5 requests: choices, one waiting at a time, withdraw, history; staff and groups have no page', function (): void {
    h1_clean();
    h1_on();
    $GLOBALS['h1_members_before'] = setting('members', []);
    setting_set('members', ['types' => ['Silver', 'Gold', 'Platinum']] + member_settings());
    [$uid, $mid] = h1_member(null, 'Silver');
    act_as($uid);
    $html = g_page(Account\Membership::class, 'index', '/account/membership');
    contains('Silver', $html);
    contains('<option value="Gold">Gold</option>', $html);
    not_contains('<option value="Silver">', $html, 'not their own type');
    h1_post(Account\Membership::class, 'request', ['to_type' => 'Silver'], '/account/membership');
    ok(isset($_SESSION['old']['errors']['to_type']), 'their own type is refused');
    h1_post(Account\Membership::class, 'request', ['to_type' => 'Diamond'], '/account/membership');
    ok(isset($_SESSION['old']['errors']['to_type']), 'unknown types are refused');
    [$s] = h1_post(Account\Membership::class, 'request', ['to_type' => 'Gold', 'reason' => 'I can give more this year'], '/account/membership');
    same(303, $s);
    $r = tier_pending_for($mid);
    same(['Silver', 'Gold', 'pending', 'I can give more this year'], [$r['from_type'], $r['to_type'], $r['status'], $r['reason']]);
    same('Silver -> Gold', q_val("SELECT summary FROM audit_log WHERE item_type = 'tier_request' AND action = 'request' ORDER BY id DESC LIMIT 1"));
    h1_post(Account\Membership::class, 'request', ['to_type' => 'Platinum'], '/account/membership');
    same(1, (int) q_val('SELECT COUNT(*) FROM tier_requests WHERE member_id = ?', [$mid]), 'one waiting request at a time');
    same(null, tier_request_create(member_for_user($uid), ['to_type' => 'Platinum', 'reason' => '']));
    contains('Withdraw my request', g_page(Account\Membership::class, 'index', '/account/membership'));
    // Another member cannot withdraw it.
    [$other] = h1_member(null, 'Silver');
    act_as($other);
    same(404, h1_post(Account\Membership::class, 'withdraw', [], '/account/membership/' . $r['id'] . '/withdraw', ['id' => (string) $r['id']])[0]);
    act_as($uid);
    h1_post(Account\Membership::class, 'withdraw', [], '/account/membership/' . $r['id'] . '/withdraw', ['id' => (string) $r['id']]);
    same('withdrawn', q_val('SELECT status FROM tier_requests WHERE id = ?', [$r['id']]));
    same(['pending', 'withdrawn'], array_column(workflow_history('tier_request', (int) $r['id']), 'status_to'));
    same(null, tier_pending_for($mid));
    act_as(fixture_admin());
    same(303, g5_status(static fn () => Account\Membership::index([])));
    act_as(null);
    setting_set('members', $GLOBALS['h1_members_before']);
    e_reset();
});

test('H5 decisions: approving changes the type and leaves existing charges; declining needs a note; emails; CSV; bell', function (): void {
    h1_clean();
    h1_on();
    $GLOBALS['h1_members_before'] = setting('members', []);
    setting_set('members', ['types' => ['Silver', 'Gold']] + member_settings());
    [$uid, $mid] = h1_member(null, 'Silver');
    $item = db_insert('payment_items', ['name' => 'Silver dues 2027', 'amount_minor' => 500000, 'status' => 'open', 'applies_to' => 'membership_type', 'applies_value' => 'Silver']);
    $charge = payment_charge_create($item, $mid, 500000);
    $id = tier_request_create(member_for_user($uid), ['to_type' => 'Gold', 'reason' => '']);
    $admin = fixture_admin('admin', ['members']);
    act_as($admin);
    same(1, tier_pending_count());
    same(1, admin_chrome()['notification_detail']['tier_requests']);
    contains('1 membership type request to decide', admin_chrome()['notification_label']);
    contains('asked on', g_page(Admin\Members::class, 'edit', '/admin/members/' . $mid, ['id' => (string) $mid]), 'the member page says a request waits');
    $html = g_page(Admin\TierRequests::class, 'index', '/admin/members/tier-requests');
    contains('Silver to Gold', $html);
    contains('value="declined"', $html);

    $dir = capture_mail();
    try {
        same('Add a note for the member saying why the request is declined.', tier_request_decide($id, 'declined', '  ', current_user()));
        same('pending', q_val('SELECT status FROM tier_requests WHERE id = ?', [$id]));
        [$s, $loc] = g5_post(Admin\TierRequests::class, 'decide', ['id' => (string) $id], ['decision' => 'approved', 'note' => 'Welcome to Gold'], '/admin/members/tier-requests/' . $id . '/decide');
        same([303, '/admin/members/tier-requests'], [$s, $loc]);
        $mails = captured($dir);
    } finally {
        mailer(null, true);
    }
    same('Gold', q_val('SELECT membership_type FROM members WHERE id = ?', [$mid]), 'the type changed');
    same(500000, (int) q_val('SELECT amount_minor FROM payment_charges WHERE id = ?', [$charge]), 'the existing charge is untouched');
    same(1, (int) q_val('SELECT COUNT(*) FROM payment_charges WHERE member_id = ?', [$mid]), 'no charge added or removed');
    same(1, count($mails));
    contains('Your membership type is now Gold', $mails[0]);
    contains('A note from us: Welcome to Gold', $mails[0]);
    contains('Silver -> Gold (type changed)', (string) q_val("SELECT summary FROM audit_log WHERE item_type = 'tier_request' AND action = 'approve' ORDER BY id DESC LIMIT 1"));
    ok(tier_request_decide($id, 'declined', 'Too late', current_user()) !== null, 'a decided request stays decided');
    same(0, tier_pending_count());

    // Decline with a note: the type stays.
    $id2 = tier_request_create(member_for_user($uid), ['to_type' => 'Silver', 'reason' => 'Back please']);
    $dir = capture_mail();
    try {
        same(null, tier_request_decide($id2, 'declined', 'Not this year', current_user()));
        $mails = captured($dir);
    } finally {
        mailer(null, true);
    }
    same('Gold', q_val('SELECT membership_type FROM members WHERE id = ?', [$mid]));
    contains('Your request to change membership type', $mails[0]);
    act_as($uid);
    contains('Not this year', g_page(Account\Membership::class, 'index', '/account/membership'));
    act_as($admin);
    $csv = tier_csv_rows([]);
    same(3, count($csv));
    same('Back please', $csv[1][9]);
    same('Declined', $csv[1][10]);
    // Without the members permission: 403.
    act_as(fixture_admin('admin', ['volunteers']));
    same(403, g5_status(static fn () => Admin\TierRequests::index([])));
    same(0, tier_pending_count());
    act_as(null);
    setting_set('members', $GLOBALS['h1_members_before']);
    e_reset();
});

test('H5 chapters: a chapter admin sees and decides only their chapters’ type requests', function (): void {
    h1_clean();
    $w = g5_world();
    h1_on();
    $GLOBALS['h1_members_before'] = setting('members', []);
    setting_set('members', ['types' => ['Silver', 'Gold']] + member_settings());
    [$uidIn, $midIn] = h1_member($w['lagos'], 'Silver');
    [$uidOut, $midOut] = h1_member($w['gh'], 'Silver');
    $in = tier_request_create(member_for_user($uidIn), ['to_type' => 'Gold', 'reason' => 'Lagos reason']);
    $out = tier_request_create(member_for_user($uidOut), ['to_type' => 'Gold', 'reason' => 'Accra reason']);
    act_as($w['admin']);
    same([$in], array_map('intval', array_column(tier_admin_list([])['rows'], 'id')));
    same(1, tier_pending_count());
    $html = g_page(Admin\TierRequests::class, 'index', '/admin/members/tier-requests');
    contains('Lagos reason', $html);
    not_contains('Accra reason', $html);
    not_contains('Accra reason', json_encode(tier_csv_rows([])));
    same(404, g5_post(Admin\TierRequests::class, 'decide', ['id' => (string) $out], ['decision' => 'approved'], '/admin/members/tier-requests/' . $out . '/decide')[0]);
    same('Silver', q_val('SELECT membership_type FROM members WHERE id = ?', [$midOut]));
    g5_post(Admin\TierRequests::class, 'decide', ['id' => (string) $in], ['decision' => 'approved'], '/admin/members/tier-requests/' . $in . '/decide');
    same('Gold', q_val('SELECT membership_type FROM members WHERE id = ?', [$midIn]));
    foreach (['/admin/members/tier-requests', '/admin/members/tier-requests.csv', '/admin/members/tier-requests/3/decide', '/admin/members/3/officer'] as $p) {
        ok(scope_route_allowed($p), "allowed: $p");
    }
    contains('"/admin/members/tier-requests"', e_flat(admin_nav(current_user())));
    act_as(null);
    setting_set('members', $GLOBALS['h1_members_before']);
    e_reset();
});

// ---- DH1: officers ------------------------------------------------------------------------------

test('DH1 officers: marked on the member page, audited, filtered, exported; chapter admins only for their members', function (): void {
    $w = g5_world();
    [$uid, $mid] = h1_member($w['ikeja']);
    [, $midOut] = h1_member($w['gh']);
    ok(!member_is_officer($mid));
    act_as($w['super']);
    contains('Mark as Officer', g_page(Admin\Members::class, 'edit', '/admin/members/' . $mid, ['id' => (string) $mid]));
    [$s, $loc] = g5_post(Admin\Members::class, 'officer', ['id' => (string) $mid], ['officer' => '1'], '/admin/members/' . $mid . '/officer');
    same([303, '/admin/members/' . $mid . '#officer'], [$s, $loc]);
    ok(member_is_officer($mid) && member_is_officer(member_for_user($uid)));
    act_as($uid);
    ok(user_is_officer(current_user()));
    act_as($w['super']);
    same('officer_on', q_val("SELECT action FROM audit_log WHERE item_type = 'member' AND item_id = ? ORDER BY id DESC LIMIT 1", [$mid]));
    g5_post(Admin\Members::class, 'officer', ['id' => (string) $mid], ['officer' => '1'], '/admin/members/' . $mid . '/officer');
    same(1, (int) q_val("SELECT COUNT(*) FROM audit_log WHERE action = 'officer_on' AND item_id = ?", [$mid]), 'no change, no entry');
    // Filter and export.
    [$where, $params] = members_filter_sql(['officer' => '1']);
    same([$mid], array_map('intval', array_column(q_all("SELECT m.id FROM members m JOIN users u ON u.id = m.user_id WHERE $where", $params), 'id')));
    $csv = members_csv_rows(['officer' => '1']);
    $col = array_search('officer', $csv[0], true);
    ok($col !== false);
    same('yes', $csv[1][$col]);
    contains('Officer</span>', g_page(Admin\Members::class, 'index', '/admin/members', [], ['officer' => '1']));
    // A suspended officer is not an officer for the tools.
    q("UPDATE users SET status = 'suspended' WHERE id = ?", [$uid]);
    ok(!member_is_officer($mid));
    q("UPDATE users SET status = 'active' WHERE id = ?", [$uid]);
    // Chapter admin: their members only.
    act_as($w['admin']);
    same(404, g5_post(Admin\Members::class, 'officer', ['id' => (string) $midOut], ['officer' => '1'], '/admin/members/' . $midOut . '/officer')[0]);
    ok(!member_is_officer($midOut));
    g5_post(Admin\Members::class, 'officer', ['id' => (string) $mid], ['officer' => '0'], '/admin/members/' . $mid . '/officer');
    ok(!member_is_officer($mid));
    contains('Ikeja', (string) q_val("SELECT chapter FROM audit_log WHERE action = 'officer_off' AND item_id = ? ORDER BY id DESC LIMIT 1", [$mid]));
    act_as(null);
});

test('H1/H5 privacy: the data export lists applications and requests; deleting the account removes them and their history', function (): void {
    h1_clean();
    h1_on();
    $GLOBALS['h1_members_before'] = setting('members', []);
    setting_set('members', ['types' => ['Silver', 'Gold']] + member_settings());
    $area = h1_area('Welfare');
    [$uid, $mid] = h1_member(null, 'Silver');
    [$x] = volunteer_apply(member_for_user($uid), ['areas' => [$area], 'skills' => 'Listening', 'availability' => 'Fridays']);
    $t = tier_request_create(member_for_user($uid), ['to_type' => 'Gold', 'reason' => 'Why not']);
    $export = member_export($uid);
    same('Listening', $export['volunteering'][0]['skills']);
    same('Gold', $export['membership_type_requests'][0]['to_type']);
    account_delete($uid);
    same(0, (int) q_val('SELECT COUNT(*) FROM volunteer_applications WHERE member_id = ?', [$mid]));
    same(0, (int) q_val('SELECT COUNT(*) FROM tier_requests WHERE member_id = ?', [$mid]));
    same(0, (int) q_val("SELECT COUNT(*) FROM record_history WHERE (record_type = 'volunteer_application' AND record_id = ?) OR (record_type = 'tier_request' AND record_id = ?)", [$x, $t]));
    setting_set('members', $GLOBALS['h1_members_before']);
    e_reset();
});
