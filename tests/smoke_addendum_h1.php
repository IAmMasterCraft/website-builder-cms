<?php
declare(strict_types=1);

// Addendum H stage 1 smoke checks through php -S: volunteering (H1),
// membership type requests (H5) and the Officer flag (DH1), for a member,
// a super admin and the chapter admin of smoke_addendum_g5.php (uses its
// $g5, $g5Token, $g5Local, $g5Other, and Browser, check(), status_is(),
// login_as(), meta_csrf(), $admin, $base).

$h1Features = setting_fresh('features');
$h1Members = setting_fresh('members');

// Off by default: every page answers 404.
status_is($admin, '/admin/volunteers', 404);
status_is($admin, '/admin/members/tier-requests', 404);

setting_set('features', ['volunteering' => true, 'tier_changes' => true] + (is_array($h1Features) ? $h1Features : []));
setting_set('members', ['types' => ['Silver', 'Gold', 'Platinum']] + (is_array($h1Members) ? $h1Members : []));

$h1Member = static function (string $email, int $chapter): array {
    $uid = create_user($email, 'h1-member-password', 'member', 'H1 Member', 'active');
    $mid = db_insert('members', ['user_id' => $uid, 'first_name' => 'H1', 'last_name' => $email, 'membership_type' => 'Silver', 'chapter_id' => $chapter, 'chapter_override' => 1]);
    return [$uid, $mid];
};
[$h1UidIn, $h1MidIn] = $h1Member('h1-in@example.test', $g5Local);
[$h1UidOut, $h1MidOut] = $h1Member('h1-out@example.test', $g5Other);

// ---- Areas (super admin) ----------------------------------------------------------------------
status_is($admin, '/admin/volunteers/areas', 200, 'Add an area');
$r = $admin->submit('/admin/volunteers/areas', '/admin/volunteers/areas', ['name' => 'H1 Event management', 'description' => 'Run the day', 'is_open' => '1', 'sort' => '1']);
$h1Area = (int) q_val("SELECT id FROM volunteer_areas WHERE name = 'H1 Event management'");
check('H1: a super admin adds a volunteering area (303)', $r['status'] === 303 && $h1Area > 0);
status_is($admin, '/admin/volunteers/areas/' . $h1Area, 200, 'H1 Event management');
status_is($g5, '/admin/volunteers/areas', 403);

// ---- Member applies, sees the status --------------------------------------------------------
$h1In = login_as($base, 'h1-in@example.test', 'h1-member-password');
status_is($h1In, '/account/volunteering', 200, 'H1 Event management');
$r = $h1In->submit('/account/volunteering', '/account/volunteering', ['areas[0]' => (string) $h1Area, 'skills' => 'Stage managing', 'availability' => 'Weekends']);
$h1AppIn = (int) q_val('SELECT id FROM volunteer_applications WHERE member_id = ?', [$h1MidIn]);
check('H1: a member applies (303) and the application waits', $r['status'] === 303 && $h1AppIn > 0 && q_val('SELECT status FROM volunteer_applications WHERE id = ?', [$h1AppIn]) === 'pending');
check('H1: … the account page shows the status in words', str_contains($h1In->get('/account/volunteering')['body'], 'Waiting for a decision'));
$r = $h1In->post('/account/volunteering', ['_csrf' => $h1In->csrf('/account/volunteering'), 'areas[0]' => (string) $h1Area, 'skills' => 'x', 'availability' => 'y']);
check('H1: a second open application for the same area is refused', $r['status'] === 303 && (int) q_val('SELECT COUNT(*) FROM volunteer_applications WHERE member_id = ?', [$h1MidIn]) === 1);
$h1Out = login_as($base, 'h1-out@example.test', 'h1-member-password');
$h1Out->submit('/account/volunteering', '/account/volunteering', ['areas[0]' => (string) $h1Area, 'skills' => 'Accra skills', 'availability' => 'Any']);
$h1AppOut = (int) q_val('SELECT id FROM volunteer_applications WHERE member_id = ?', [$h1MidOut]);
check('H1: another member cannot withdraw someone else’s application (404)', $h1Out->post('/account/volunteering/' . $h1AppIn . '/withdraw', ['_csrf' => $h1Out->csrf('/account/volunteering')])['status'] === 404
    && q_val('SELECT status FROM volunteer_applications WHERE id = ?', [$h1AppIn]) === 'pending');
check('H1: GET never withdraws', $h1In->get('/account/volunteering/' . $h1AppIn . '/withdraw')['status'] !== 200 && q_val('SELECT status FROM volunteer_applications WHERE id = ?', [$h1AppIn]) === 'pending');

// ---- Chapter admin: their chapters' applications only ----------------------------------------
$r = $g5->get('/admin/volunteers');
check('H1: the chapter admin’s list shows only their chapters’ applications', $r['status'] === 200 && str_contains($r['body'], '/admin/volunteers/' . $h1AppIn . '"') && !str_contains($r['body'], '/admin/volunteers/' . $h1AppOut . '"'));
status_is($g5, '/admin/volunteers/' . $h1AppIn, 200, 'Stage managing');
status_is($g5, '/admin/volunteers/' . $h1AppOut, 404);
$r = $g5->get('/admin/volunteers.csv?status=all');
check('H1: the chapter admin’s CSV holds only their chapters’ applications', $r['status'] === 200 && str_contains($r['body'], 'Stage managing') && !str_contains($r['body'], 'Accra skills'));
check('H1: deciding another chapter’s application answers 404', $g5->post('/admin/volunteers/' . $h1AppOut . '/decide', ['_csrf' => $g5Token, 'decision' => 'approved'])['status'] === 404
    && q_val('SELECT status FROM volunteer_applications WHERE id = ?', [$h1AppOut]) === 'pending');
$r = $g5->post('/admin/volunteers/' . $h1AppIn . '/decide', ['_csrf' => $g5Token, 'decision' => 'approved', 'note' => 'See you on the day']);
check('H1: the chapter admin approves their member (303) with a note', $r['status'] === 303 && q_val('SELECT status FROM volunteer_applications WHERE id = ?', [$h1AppIn]) === 'approved');
check('H1: … the member sees the note', str_contains($h1In->get('/account/volunteering')['body'], 'See you on the day'));
status_is($admin, '/admin/volunteers?status=all', 200, '/admin/volunteers/' . $h1AppOut . '"');
check('H1: the bell counts waiting applications', str_contains($admin->get('/admin')['body'], 'volunteer application'));

// ---- H5: type requests ------------------------------------------------------------------------
status_is($h1In, '/account/membership', 200, 'Silver');
$r = $h1In->submit('/account/membership', '/account/membership', ['to_type' => 'Gold', 'reason' => 'Lagos reason']);
$h1TierIn = (int) q_val("SELECT id FROM tier_requests WHERE member_id = ? AND status = 'pending'", [$h1MidIn]);
check('H5: a member asks for another type (303)', $r['status'] === 303 && $h1TierIn > 0);
$h1Out->submit('/account/membership', '/account/membership', ['to_type' => 'Platinum', 'reason' => 'Accra reason']);
$h1TierOut = (int) q_val("SELECT id FROM tier_requests WHERE member_id = ? AND status = 'pending'", [$h1MidOut]);
$r = $g5->get('/admin/members/tier-requests');
check('H5: the chapter admin sees only their chapters’ requests', $r['status'] === 200 && str_contains($r['body'], 'Lagos reason') && !str_contains($r['body'], 'Accra reason'));
check('H5: deciding another chapter’s request answers 404', $g5->post('/admin/members/tier-requests/' . $h1TierOut . '/decide', ['_csrf' => $g5Token, 'decision' => 'approved'])['status'] === 404
    && q_val('SELECT membership_type FROM members WHERE id = ?', [$h1MidOut]) === 'Silver');
$r = $g5->get('/admin/members/tier-requests.csv?status=all');
check('H5: the chapter admin’s CSV holds only their chapters’ requests', $r['status'] === 200 && str_contains($r['body'], 'Lagos reason') && !str_contains($r['body'], 'Accra reason'));
$r = $g5->post('/admin/members/tier-requests/' . $h1TierIn . '/decide', ['_csrf' => $g5Token, 'decision' => 'approved']);
check('H5: approving changes the member’s type', $r['status'] === 303 && q_val('SELECT membership_type FROM members WHERE id = ?', [$h1MidIn]) === 'Gold');
$r = $admin->post('/admin/members/tier-requests/' . $h1TierOut . '/decide', ['_csrf' => meta_csrf($admin), 'decision' => 'declined', 'note' => '']);
check('H5: declining without a note is refused', $r['status'] === 303 && q_val('SELECT status FROM tier_requests WHERE id = ?', [$h1TierOut]) === 'pending');

// ---- DH1: officers ----------------------------------------------------------------------------
check('DH1: the chapter admin marks their member as Officer', $g5->post('/admin/members/' . $h1MidIn . '/officer', ['_csrf' => $g5Token, 'officer' => '1'])['status'] === 303 && member_is_officer($h1MidIn));
check('DH1: … but not another chapter’s member (404)', $g5->post('/admin/members/' . $h1MidOut . '/officer', ['_csrf' => $g5Token, 'officer' => '1'])['status'] === 404 && !member_is_officer($h1MidOut));
$r = $admin->get('/admin/members.csv?officer=1');
check('DH1: the members export filters officers and has the column', $r['status'] === 200 && str_contains($r['body'], ',officer') && str_contains($r['body'], 'h1-in@example.test') && !str_contains($r['body'], 'h1-out@example.test'));

setting_set('features', $h1Features);
setting_set('members', $h1Members);
