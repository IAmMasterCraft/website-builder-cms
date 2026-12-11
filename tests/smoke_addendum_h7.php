<?php
declare(strict_types=1);

// Addendum H stage 5 smoke checks through php -S: partner tools for group
// accounts (H7) and the new email audiences (H8). Included by tests/smoke.php
// after smoke_addendum_h6.php (uses its Browser, check(), status_is(),
// login_as(), meta_csrf(), mail_files(), $admin, $base, and the chapter
// admin $g5 of smoke_addendum_g5.php).

$h7Features = setting_fresh('features');

// Off by default: every partner page answers 404 (the group page stays with groups).
status_is($admin, '/admin/partners', 404);
status_is($admin, '/admin/programmes', 404);
status_is(new Browser($base), '/programmes', 404);

setting_set('features', ['partner_tools' => true, 'volunteering' => true] + (is_array($h7Features) ? $h7Features : []));
$h7MailStart = count(mail_files());

// A listed group account and a member.
$h7GroupUid = create_user('h7-group@example.test', 'h7-group-password', 'group', 'H7 Riverside Co-op', 'active');
$h7Gid = (int) db_insert('groups_orgs', ['user_id' => $h7GroupUid, 'group_number' => 'H7-0001', 'name' => 'H7 Riverside Co-op', 'slug' => 'h7-riverside-co-op', 'status' => 'active', 'sort' => 0, 'verified_at' => utc_now(), 'contact_person' => 'Ama', 'email' => 'h7-group@example.test']);
$h7MemberUid = create_user('h7-member@example.test', 'h7-member-password', 'member', 'H7 Member', 'active');
$h7Mid = (int) db_insert('members', ['user_id' => $h7MemberUid, 'first_name' => 'Efua', 'last_name' => 'Mensah', 'member_number' => 'H7-M-1']);
$h7Group = login_as($base, 'h7-group@example.test', 'h7-group-password');
$h7Member = login_as($base, 'h7-member@example.test', 'h7-member-password');

status_is($h7Group, '/account/partner', 200, '/join/group?ref=');
status_is($h7Member, '/account/partner', 404);
status_is($h7Group, '/account/offers', 404);
status_is($h7Member, '/account/offers', 200, 'Partner offers');
status_is(new Browser($base), '/account/offers', 303);

// ---- Products and services ----------------------------------------------------------------------
$h7Dir = sys_get_temp_dir() . '/gather-h7-smoke-' . bin2hex(random_bytes(4));
mkdir($h7Dir);
$img = imagecreatetruecolor(60, 40);
imagefilledrectangle($img, 0, 0, 59, 39, (int) imagecolorallocate($img, 30, 110, 80));
imagepng($img, "$h7Dir/lamp.png");
$r = $h7Group->post('/account/partner/offers', ['_csrf' => 'nope', 'name' => 'H7 Solar lamps', 'description' => 'x']);
check('H7: an item without the CSRF token is refused (419)', $r['status'] === 419);
$r = $h7Group->post('/account/partner/offers', ['_csrf' => $h7Group->csrf('/account/partner/offers'), 'name' => 'H7 Solar lamps', 'description' => 'Lamps for homes without power.', 'link' => 'javascript:alert(1)']);
check('H7: a javascript: link is refused', $r['status'] === 303 && q_val("SELECT id FROM partner_offers WHERE name = 'H7 Solar lamps'") === null);
$r = $h7Group->post('/account/partner/offers', ['_csrf' => $h7Group->csrf('/account/partner/offers'), 'name' => 'H7 Solar lamps', 'description' => 'Lamps for homes without power.', 'link' => 'https://example.org/lamps', 'image' => new CURLFile("$h7Dir/lamp.png", 'image/png', 'lamp.png')]);
$h7Offer = (int) q_val("SELECT id FROM partner_offers WHERE name = 'H7 Solar lamps'");
check('H7: the group adds an item with an image; it waits for approval', $r['status'] === 303 && $h7Offer > 0
    && q_val('SELECT status FROM partner_offers WHERE id = ?', [$h7Offer]) === 'pending' && q_val('SELECT image_media_id FROM partner_offers WHERE id = ?', [$h7Offer]) !== null);
status_is(new Browser($base), '/groups/h7-riverside-co-op', 200, 'H7 Riverside Co-op');
check('H7: … not shown on the group page or to members before approval',
    !str_contains((new Browser($base))->get('/groups/h7-riverside-co-op')['body'], 'H7 Solar lamps') && !str_contains($h7Member->get('/account/offers')['body'], 'H7 Solar lamps'));
status_is($admin, '/admin/partners', 200, 'H7 Solar lamps');
status_is($admin, '/admin', 200, 'Partner offers to approve');
$h7Seen = static fn (): string => preg_match('/name="seen" value="([a-f0-9]{64})"/', $admin->get('/admin/partners/' . $h7Offer)['body'], $m) ? $m[1] : '';
$r = $admin->submit('/admin/partners/' . $h7Offer, '/admin/partners/' . $h7Offer . '/decide', ['decision' => 'declined', 'note' => '', 'seen' => $h7Seen()]);
check('H7: declining needs a note', q_val('SELECT status FROM partner_offers WHERE id = ?', [$h7Offer]) === 'pending');
// Review of stage 5 (M1): an approval made on an older version of the item is refused.
$h7Stale = $h7Seen();
$h7Group->submit('/account/partner/offers/' . $h7Offer, '/account/partner/offers/' . $h7Offer, ['name' => 'H7 Solar lamps', 'description' => 'Lamps for homes without power, now cheaper.', 'link' => 'https://example.org/lamps']);
$r = $admin->submit('/admin/partners/' . $h7Offer, '/admin/partners/' . $h7Offer . '/decide', ['decision' => 'approved', 'note' => '', 'seen' => $h7Stale]);
check('H7: approving a version the admin did not see is refused', $r['status'] === 303 && q_val('SELECT status FROM partner_offers WHERE id = ?', [$h7Offer]) === 'pending'
    && str_contains($admin->get('/admin/partners/' . $h7Offer)['body'], 'changed while you were looking'));
$r = $admin->submit('/admin/partners/' . $h7Offer, '/admin/partners/' . $h7Offer . '/decide', ['decision' => 'approved', 'note' => '', 'seen' => $h7Seen()]);
check('H7: the admin approves it (303)', $r['status'] === 303 && q_val('SELECT status FROM partner_offers WHERE id = ?', [$h7Offer]) === 'approved');
$r = (new Browser($base))->get('/groups/h7-riverside-co-op');
check('H7: approved: on the group page with its link (nofollow) and image', str_contains($r['body'], 'H7 Solar lamps') && str_contains($r['body'], 'href="https://example.org/lamps"') && str_contains($r['body'], 'nofollow'));
status_is($h7Member, '/account/offers?q=solar', 200, 'H7 Solar lamps');
status_is((new Browser($base)), '/groups', 200, 'href="/groups/h7-riverside-co-op"');
$r = $h7Group->submit('/account/partner/offers/' . $h7Offer, '/account/partner/offers/' . $h7Offer, ['name' => 'H7 Solar lamps', 'description' => 'Now with a phone charger.', 'link' => 'https://example.org/lamps']);
check('H7: editing an approved item sends it back for approval and hides it', $r['status'] === 303 && q_val('SELECT status FROM partner_offers WHERE id = ?', [$h7Offer]) === 'pending'
    && !str_contains((new Browser($base))->get('/groups/h7-riverside-co-op')['body'], 'H7 Solar lamps'));

// Another group cannot touch the item.
$h7OtherUid = create_user('h7-other@example.test', 'h7-other-password', 'group', 'H7 Other', 'active');
$h7OtherGid = (int) db_insert('groups_orgs', ['user_id' => $h7OtherUid, 'name' => 'H7 Other', 'slug' => 'h7-other', 'status' => 'active', 'sort' => 0, 'verified_at' => utc_now(), 'contact_person' => 'B', 'email' => 'h7-other@example.test']);
$h7Other = login_as($base, 'h7-other@example.test', 'h7-other-password');
status_is($h7Other, '/account/partner/offers/' . $h7Offer, 404);
$r = $h7Other->post('/account/partner/offers/' . $h7Offer . '/delete', ['_csrf' => meta_csrf($h7Other)]);
check('H7: another group cannot delete the item (404)', $r['status'] === 404 && q_val('SELECT id FROM partner_offers WHERE id = ?', [$h7Offer]) !== null);

// ---- Openings ------------------------------------------------------------------------------------
$closes = (new DateTimeImmutable(partner_today()))->modify('+14 days')->format('Y-m-d');
$r = $h7Group->submit('/account/partner/openings', '/account/partner/openings', ['title' => 'H7 Weekend drivers', 'description' => 'Drive our van on Saturdays.', 'closes_on' => $closes]);
$h7Opening = (int) q_val("SELECT id FROM partner_openings WHERE title = 'H7 Weekend drivers'");
check('H7: the group posts an opening', $r['status'] === 303 && $h7Opening > 0);
status_is($h7Member, '/account/openings', 200, 'H7 Weekend drivers');
$r = $h7Member->submit('/account/openings', '/account/openings/' . $h7Opening . '/interest', ['message' => 'I have a licence and Saturdays free.']);
check('H7: a member expresses interest (303)', $r['status'] === 303 && (int) q_val('SELECT COUNT(*) FROM partner_interests WHERE opening_id = ?', [$h7Opening]) === 1);
$h7Member->submit('/account/openings', '/account/openings/' . $h7Opening . '/interest', ['message' => 'Again']);
check('H7: … only once per opening', (int) q_val('SELECT COUNT(*) FROM partner_interests WHERE opening_id = ?', [$h7Opening]) === 1);
$r = $h7Group->get('/account/partner/openings/' . $h7Opening);
check('H7: the group sees the member’s name, email and message (no-store)', $r['status'] === 200 && str_contains($r['body'], 'Efua Mensah')
    && str_contains($r['body'], 'h7-member@example.test') && str_contains($r['body'], 'Saturdays free') && str_contains($r['headers'], 'no-store'));
status_is($h7Other, '/account/partner/openings/' . $h7Opening, 404);
$r = $h7Member->submit('/account/openings', '/account/openings/' . $h7Opening . '/withdraw', []);
check('H7: the member withdraws', $r['status'] === 303 && (int) q_val('SELECT COUNT(*) FROM partner_interests WHERE opening_id = ?', [$h7Opening]) === 0);
$h7Group->submit('/account/partner/openings/' . $h7Opening, '/account/partner/openings/' . $h7Opening, ['title' => 'H7 Weekend drivers', 'description' => 'Drive our van on Saturdays.', 'closes_on' => $closes, 'status' => 'closed']);
$h7Member->submit('/account/openings', '/account/openings/' . $h7Opening . '/interest', ['message' => 'Late']);
check('H7: a closed opening takes no new interest', q_val('SELECT status FROM partner_openings WHERE id = ?', [$h7Opening]) === 'closed'
    && (int) q_val('SELECT COUNT(*) FROM partner_interests WHERE opening_id = ?', [$h7Opening]) === 0);
status_is($admin, '/admin/partners/openings?state=all', 200, 'H7 Weekend drivers');

// ---- Programmes -----------------------------------------------------------------------------------
$r = $admin->submit('/admin/programmes', '/admin/programmes', ['name' => 'H7 Leadership mentoring', 'slug' => '', 'description' => 'Mentoring with partners.', 'sort' => '0', 'published' => '1', 'groups[0]' => (string) $h7Gid]);
$h7Prog = (int) q_val("SELECT id FROM programmes WHERE name = 'H7 Leadership mentoring'");
check('H7: the admin adds a programme with a group', $r['status'] === 303 && $h7Prog > 0 && (int) q_val('SELECT COUNT(*) FROM programme_groups WHERE programme_id = ?', [$h7Prog]) === 1);
status_is(new Browser($base), '/programmes', 200, 'H7 Leadership mentoring');
status_is(new Browser($base), '/programmes/h7-leadership-mentoring', 200, 'H7 Riverside Co-op');
status_is($h7Group, '/account/partner', 200, 'H7 Leadership mentoring');
$admin->submit('/admin/programmes/' . $h7Prog, '/admin/programmes/' . $h7Prog, ['name' => 'H7 Leadership mentoring', 'slug' => 'h7-leadership-mentoring', 'description' => 'x', 'sort' => '0', 'groups[0]' => (string) $h7Gid]);
status_is(new Browser($base), '/programmes/h7-leadership-mentoring', 404);

// ---- Referrals -----------------------------------------------------------------------------------
$h7Code = partner_ref_code($h7Gid);
status_is(new Browser($base), '/join/group?ref=' . $h7Code, 200, 'name="ref" value="' . $h7Code . '"');
status_is($admin, '/admin/groups', 200, 'Referrals');

// ---- Chapter admins: closed; H8 audiences in scope ----------------------------------------------
status_is($g5, '/admin/partners', 403);
status_is($g5, '/admin/programmes', 403);
$r = $admin->submit('/admin/campaigns', '/admin/campaigns', ['subject' => 'H8 audiences']);
$h7Camp = (int) q_val("SELECT MAX(id) FROM campaigns WHERE subject = 'H8 audiences'");
$r = $admin->get('/admin/campaigns/' . $h7Camp);
check('H8: the campaign audience offers Officers, approved volunteers (with an area) and chapter coordinators', $r['status'] === 200 && str_contains($r['body'], 'value="officers"')
    && str_contains($r['body'], 'value="volunteers"') && str_contains($r['body'], 'value="coordinators"') && str_contains($r['body'], 'name="audience_area"'));
q('DELETE FROM campaigns WHERE id = ?', [$h7Camp]);

// ---- Emails ------------------------------------------------------------------------------------
$h7Mail = '';
foreach (array_slice(mail_files(), $h7MailStart) as $f) {
    $h7Mail .= quoted_printable_decode((string) file_get_contents($f));
}
check('H7: emails went to the group (item approved, new interest) without the member’s email address', str_contains($h7Mail, 'H7 Solar lamps') && str_contains($h7Mail, 'H7 Weekend drivers') && !str_contains($h7Mail, 'h7-member@example.test'));

// ---- Clean up ------------------------------------------------------------------------------------
$h7Image = (int) q_val('SELECT image_media_id FROM partner_offers WHERE id = ?', [$h7Offer]);
partner_offer_delete($h7Offer);
q('DELETE FROM programmes WHERE id = ?', [$h7Prog]);
account_delete($h7MemberUid);
account_delete($h7GroupUid);
account_delete($h7OtherUid);
q('DELETE FROM groups_orgs WHERE id IN (?, ?)', [$h7Gid, $h7OtherGid]);
check('H7: clean-up removed the items, openings and the image', (int) q_val('SELECT COUNT(*) FROM partner_openings WHERE id = ?', [$h7Opening]) === 0 && ($h7Image === 0 || media_find($h7Image) === null));
array_map('unlink', glob("$h7Dir/*") ?: []);
rmdir($h7Dir);
setting_set('features', $h7Features);
