<?php
declare(strict_types=1);

// Addendum H stage 5: partner tools for group accounts (H7) and the new email
// audiences (H8). Uses helpers of addendum_h1_test.php (h1_member, h1_area),
// addendum_h2_test.php (h2_file), addendum_g5_test.php (g5_status, g5_post),
// addendum_g_test.php (g_reset, g_chapter, g_page, G_LAGOS, G_KANO),
// addendum_e_test.php (e_reset) and profile_test.php (capture_mail, captured).

use Core\HttpException;

function h7_on(bool $on = true): void
{
    setting_set('features', ['partner_tools' => $on, 'volunteering' => true] + kind_default_features('charity'));
}

function h7_clean(): void
{
    q('DELETE FROM partner_offers');
    q('DELETE FROM partner_openings');
    q('DELETE FROM programmes');
    q("DELETE FROM record_history WHERE record_type = 'partner_offer'");
    q("DELETE FROM rate_hits WHERE bucket LIKE 'partner-%'");
    q('UPDATE groups_orgs SET referred_by_group_id = NULL');
}

/** An active, listed group account: [user id, group id]. */
function h7_group(string $name = 'Harbour Builders', string $status = 'active'): array
{
    $uid = create_user('h7g-' . bin2hex(random_bytes(3)) . '@example.test', 'correct horse battery', 'group', $name, 'active');
    $gid = db_insert('groups_orgs', ['user_id' => $uid, 'name' => $name, 'slug' => 'h7-' . bin2hex(random_bytes(4)), 'status' => $status, 'sort' => 0, 'verified_at' => utc_now(), 'contact_person' => 'Kemi Ade', 'email' => 'contact-' . $uid . '@example.test']);
    return [$uid, $gid];
}

function h7_group_row(int $gid): array
{
    return q_one('SELECT * FROM groups_orgs WHERE id = ?', [$gid]);
}

/** An offer through the model. @return int id */
function h7_offer(int $uid, int $gid, string $name = 'Solar lamps', array $over = []): int
{
    [$data, $errors] = partner_offer_validate($over + ['name' => $name, 'description' => 'Affordable lamps for homes.', 'link' => 'https://example.org/lamps']);
    same([], $errors, 'offer form');
    return (int) partner_offer_create(h7_group_row($gid), $data, null, $uid);
}

/** An opening through the model. @return int id */
function h7_opening(int $gid, string $title = 'Volunteer drivers', string $closes = '+10 days'): int
{
    $date = (new DateTimeImmutable(partner_today()))->modify($closes)->format('Y-m-d');
    return (int) partner_opening_create(h7_group_row($gid), ['title' => $title, 'description' => 'Drive our van on Saturdays.', 'closes_on' => $date, 'status' => 'open']);
}

function h7_member_row(int $mid): array
{
    return q_one('SELECT * FROM members WHERE id = ?', [$mid]);
}

test('H7 migration 044: partner tables, programmes and referral columns', function (): void {
    foreach (['partner_offers', 'partner_openings', 'partner_interests', 'programmes', 'programme_groups'] as $t) {
        ok(q_val('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]) !== null, $t);
    }
    foreach (['ref_code', 'referred_by_group_id'] as $col) {
        ok(q_val("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'groups_orgs' AND COLUMN_NAME = ?", [$col]) !== null, $col);
    }
    same('CASCADE', (string) q_val("SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_partner_interests_member'"), 'interest goes with the member');
    ok(q_val("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'partner_interests' AND INDEX_NAME = 'uq_partner_interests' AND NON_UNIQUE = 0") !== null, 'one interest per member and opening');
});

test('H7 feature: partner_tools is off for every kind, needs membership and groups, owns its paths and emails; no new permission', function (): void {
    foreach (array_keys(site_kinds()) as $kind) {
        ok(!kind_default_features($kind)['partner_tools'], "off for $kind");
    }
    e_reset();
    foreach (['/account/partner', '/account/partner/offers', '/account/offers', '/account/openings', '/programmes', '/programmes/x', '/admin/partners', '/admin/partners/openings', '/admin/programmes'] as $p) {
        same(404, throws(HttpException::class, static fn () => feature_guard($p))->status, $p);
    }
    ok(!email_template_available('partner_offer_status') && !email_template_available('partner_interest'));
    h7_on();
    feature_guard('/account/partner');
    feature_guard('/programmes');
    ok(email_template_available('partner_interest'));
    same(19, count(admin_permissions()), 'reuses the members permission; K1 added enquiries and enquiries_export');
    setting_set('features', ['partner_tools' => true, 'branches' => false] + kind_default_features('charity'));
    ok(!feature_on('partner_tools'), 'needs groups (Chapters and groups)');
    setting_set('features', ['partner_tools' => true, 'membership' => false] + kind_default_features('charity'));
    ok(!feature_on('partner_tools'), 'needs membership');
    // The group page belongs to groups (branches), not to partner tools.
    same('branches', feature_for_path('/groups/some-group'));
    e_reset();
});

test('H7 offers: validation (http/https links only), approval before showing, edits go back to approval', function (): void {
    h7_clean();
    h7_on();
    [, $errors] = partner_offer_validate(['name' => '', 'description' => '', 'link' => 'javascript:alert(1)']);
    ok(isset($errors['name'], $errors['description'], $errors['link']));
    foreach (['ftp://example.org', 'https://exa mple.org', 'https://', '//example.org', 'https://example.org/"x'] as $bad) {
        same(null, partner_link($bad), $bad);
    }
    same('https://example.org/a?b=1', partner_link('https://example.org/a?b=1'));
    same('', partner_link('  '));
    [$uid, $gid] = h7_group();
    $id = h7_offer($uid, $gid);
    same('pending', q_val('SELECT status FROM partner_offers WHERE id = ?', [$id]));
    same([], partner_offers_approved($gid), 'nothing shows before approval');
    $admin = fixture_admin('admin', ['members']);
    act_as($admin);
    $mail = capture_mail();
    contains('saying why', (string) partner_offer_decide($id, 'declined', '', current_user()), 'a decline needs a note');
    same(null, partner_offer_decide($id, 'approved', '', current_user()));
    same(1, count(partner_offers_approved($gid)));
    same(1, count(partner_offers_approved(null, 'lamps')), 'members can search');
    same(0, count(partner_offers_approved(null, 'tractor')));
    $sent = captured($mail);
    ok(count($sent) === 1 && str_contains($sent[0], 'Solar lamps') && str_contains($sent[0], 'approved'), 'the group is emailed');
    // The group edits the approved item: it goes back to waiting and is hidden.
    [$data] = partner_offer_validate(['name' => 'Solar lamps', 'description' => 'Now with a phone charger.', 'link' => '']);
    [$changed] = partner_offer_update($id, $gid, $data, null, false, $uid);
    ok($changed);
    $row = q_one('SELECT * FROM partner_offers WHERE id = ?', [$id]);
    same('pending', $row['status']);
    same([], partner_offers_approved($gid));
    same(['pending', 'approved', 'pending'], array_column(workflow_history('partner_offer', $id), 'status_to'), 'history');
    [$changed] = partner_offer_update($id, $gid, $data, null, false, $uid);
    ok(!$changed, 'saving the same values changes nothing');
    same(null, partner_offer_decide($id, 'declined', 'Please add a price.', current_user()));
    same('declined', q_val('SELECT status FROM partner_offers WHERE id = ?', [$id]));
    // A suspended group's approved items show nowhere.
    same(null, partner_offer_decide($id, 'approved', '', current_user()));
    q("UPDATE groups_orgs SET status = 'suspended' WHERE id = ?", [$gid]);
    same([], partner_offers_approved(null));
    act_as(null);
});

test('H7 offers: a group sees and changes only its own items; images are stored public and purged with the item', function (): void {
    h7_clean();
    h7_on();
    [$uidA, $gidA] = h7_group('Group A');
    [$uidB, $gidB] = h7_group('Group B');
    $idA = h7_offer($uidA, $gidA, 'A item');
    same(null, partner_offer_of_group($idA, $gidB));
    [$data] = partner_offer_validate(['name' => 'Hijacked', 'description' => 'x', 'link' => '']);
    [$changed] = partner_offer_update($idA, $gidB, $data, null, false, $uidB);
    ok(!$changed);
    same('A item', q_val('SELECT name FROM partner_offers WHERE id = ?', [$idA]));
    act_as($uidB);
    same(404, g5_status(static fn () => \Account\Partner::editOffer(['id' => (string) $idA])), 'edit page');
    [$s] = g5_post(\Account\Partner::class, 'updateOffer', ['id' => (string) $idA], ['name' => 'Hijacked', 'description' => 'x'], '/account/partner/offers/' . $idA);
    same(404, $s);
    [$s] = g5_post(\Account\Partner::class, 'deleteOffer', ['id' => (string) $idA], [], '/account/partner/offers/' . $idA . '/delete');
    same(404, $s);
    ok(q_val('SELECT id FROM partner_offers WHERE id = ?', [$idA]) !== null);
    // A member or a visitor has no partner tools.
    [$muid] = h1_member();
    act_as($muid);
    same(404, g5_status(static fn () => \Account\Partner::index([])));
    act_as(null);
    same(303, g5_status(static fn () => \Account\Partner::index([])), 'visitors log in first');
    // Image: stored public in folder "partners", replaced and purged after the commit.
    $f = h2_file('png');
    $img = partner_offer_image_store($f, $uidA, 'A item', false);
    $m = media_find($img);
    same('public', $m['visibility']);
    same('partners', $m['folder']);
    [$data] = partner_offer_validate(['name' => 'A item', 'description' => 'With a picture', 'link' => '']);
    [, $purge] = partner_offer_update($idA, $gidA, $data, $img, false, $uidA);
    same([], $purge);
    partner_offer_delete($idA);
    same(null, media_find($img), 'the image goes with the item');
    act_as(null);
});

test('H7 members-only Partner offers list and the group’s public page', function (): void {
    h7_clean();
    h7_on();
    [$uid, $gid] = h7_group('Kente Makers');
    $approved = h7_offer($uid, $gid, 'Woven bags');
    $waiting = h7_offer($uid, $gid, 'Secret project');
    q("UPDATE partner_offers SET status = 'approved' WHERE id = ?", [$approved]);
    [$muid] = h1_member();
    act_as($muid);
    $html = g_page(\Account\PartnerOffers::class, 'offers', '/account/offers');
    contains('Woven bags', $html);
    contains('Kente Makers', $html);
    not_contains('Secret project', $html);
    act_as($uid);
    same(404, g5_status(static fn () => \Account\PartnerOffers::offers([])), 'groups do not get the members’ list');
    act_as(null);
    same(303, g5_status(static fn () => \Account\PartnerOffers::offers([])), 'visitors are sent to log in');
    // Public page of the group.
    $slug = (string) q_val('SELECT slug FROM groups_orgs WHERE id = ?', [$gid]);
    $html = g_page(\Site\Directory::class, 'group', '/groups/' . $slug, ['slug' => $slug]);
    contains('Woven bags', $html);
    not_contains('Secret project', $html);
    contains('rel="noopener nofollow ugc"', $html);
    h7_on(false);
    $html = g_page(\Site\Directory::class, 'group', '/groups/' . $slug, ['slug' => $slug]);
    not_contains('Woven bags', $html, 'items need partner tools on');
    h7_on();
    q("UPDATE groups_orgs SET status = 'hidden' WHERE id = ?", [$gid]);
    same(404, g5_status(static fn () => \Site\Directory::group(['slug' => $slug])), 'hidden groups have no page');
    // The directory links to the page.
    q("UPDATE groups_orgs SET status = 'active' WHERE id = ?", [$gid]);
    contains('href="/groups/' . $slug . '"', g_page(\Site\Directory::class, 'groups', '/groups'));
    // Names are escaped.
    q('UPDATE partner_offers SET name = ? WHERE id = ?', ['<script>x</script>', $approved]);
    $html = g_page(\Site\Directory::class, 'group', '/groups/' . $slug, ['slug' => $slug]);
    not_contains('<script>x</script>', $html);
    contains('&lt;script&gt;x&lt;/script&gt;', $html);
});

test('H7 openings: express interest once, withdraw, closed and expired openings take none; the group sees names and emails', function (): void {
    h7_clean();
    h7_on();
    [$uid, $gid] = h7_group('River Clinic');
    $open = h7_opening($gid);
    $expired = h7_opening($gid, 'Old one', '-1 day');
    q("UPDATE partner_openings SET closes_on = ? WHERE id = ?", [(new DateTimeImmutable(partner_today()))->modify('-1 day')->format('Y-m-d'), $expired]);
    $closed = h7_opening($gid, 'Closed one');
    q("UPDATE partner_openings SET status = 'closed' WHERE id = ?", [$closed]);
    [$muid, $mid] = h1_member();
    q("UPDATE members SET first_name = 'Ngozi', last_name = 'Obi' WHERE id = ?", [$mid]);
    $member = h7_member_row($mid);
    contains('short message', (string) partner_interest_express($member, $open, '   '));
    $mail = capture_mail();
    same(null, partner_interest_express($member, $open, 'I drive a van.'));
    same('You have already expressed interest in this opening.', partner_interest_express($member, $open, 'Again'));
    contains('closed', (string) partner_interest_express($member, $expired, 'Hi'));
    contains('closed', (string) partner_interest_express($member, $closed, 'Hi'));
    $sent = captured($mail);
    ok(count($sent) === 1 && str_contains($sent[0], 'Volunteer drivers') && str_contains($sent[0], 'Ngozi Obi'), 'the group is emailed');
    // What the member sees: open openings, and the ones they are interested in.
    $list = partner_openings_for_member($mid);
    same([$open], array_map('intval', array_column($list, 'id')));
    same('I drive a van.', $list[0]['my_message']);
    // The group sees name, email and message on its own opening only.
    $interests = partner_interests_for_opening($open);
    same(1, count($interests));
    same('Ngozi', $interests[0]['first_name']);
    ok(str_contains((string) $interests[0]['email'], '@'));
    act_as($uid);
    $html = g_page(\Account\Partner::class, 'opening', '/account/partner/openings/' . $open, ['id' => (string) $open]);
    contains('Ngozi Obi', $html);
    contains('I drive a van.', $html);
    [$uid2] = h7_group('Other');
    act_as($uid2);
    same(404, g5_status(static fn () => \Account\Partner::opening(['id' => (string) $open])), 'another group cannot see the list');
    [$s] = g5_post(\Account\Partner::class, 'updateOpening', ['id' => (string) $open], ['title' => 'x', 'description' => 'x', 'closes_on' => partner_today(), 'status' => 'closed'], '/account/partner/openings/' . $open);
    same(404, $s);
    // A suspended member drops off the group's list.
    q("UPDATE users SET status = 'suspended' WHERE id = ?", [$muid]);
    same([], partner_interests_for_opening($open));
    q("UPDATE users SET status = 'active' WHERE id = ?", [$muid]);
    // Withdraw.
    ok(partner_interest_withdraw($member, $open));
    ok(!partner_interest_withdraw($member, $open));
    same([], partner_interests_for_opening($open));
    // Closing date rules on the form.
    [, $errors] = partner_opening_validate(['title' => 'T', 'description' => 'D', 'closes_on' => '2001-01-01']);
    contains('passed', $errors['closes_on'] ?? '');
    [$data, $errors] = partner_opening_validate(['title' => 'T', 'description' => 'D', 'closes_on' => '2001-01-01', 'status' => 'closed'], ['id' => 1]);
    same([], $errors, 'a closed opening may keep a past date');
    // Handler: the member's form, groups and staff cannot express interest.
    act_as($uid);
    [$s] = g5_post(\Account\PartnerOffers::class, 'interest', ['id' => (string) $open], ['message' => 'hi'], '/account/openings/' . $open . '/interest');
    same(404, $s);
    act_as($muid);
    [$s, $to] = g5_post(\Account\PartnerOffers::class, 'interest', ['id' => (string) $open], ['message' => 'Back again'], '/account/openings/' . $open . '/interest');
    same(303, $s);
    same(1, count(partner_interests_for_opening($open)));
    act_as(null);
});

test('H7 admin: offers and openings need the members permission and an admin limited to no chapter; bell and sidebar', function (): void {
    h7_clean();
    h7_on();
    g_reset();
    [$uid, $gid] = h7_group();
    $offer = h7_offer($uid, $gid);
    $opening = h7_opening($gid);
    act_as(fixture_admin('admin', ['content']));
    same(403, g5_status(static fn () => \Admin\Partners::index([])));
    $members = fixture_admin('admin', ['members']);
    act_as($members);
    same(1, partner_offer_pending_count());
    contains('/admin/partners', e_flat(admin_nav(current_user())));
    same(1, admin_chrome()['notification_detail']['partner_offers'] ?? null);
    $html = g_page(\Admin\Partners::class, 'index', '/admin/partners');
    contains('Solar lamps', $html);
    same(200, g5_status(static fn () => \Admin\Partners::show(['id' => (string) $offer])));
    [$s] = g5_post(\Admin\Partners::class, 'decide', ['id' => (string) $offer], ['decision' => 'approved', 'seen' => partner_offer_fingerprint(q_one('SELECT * FROM partner_offers WHERE id = ?', [$offer]))], '/admin/partners/' . $offer . '/decide');
    same(303, $s);
    same('approved', q_val('SELECT status FROM partner_offers WHERE id = ?', [$offer]));
    ok(q_val("SELECT id FROM audit_log WHERE item_type = 'partner_offer' AND item_id = ? AND action = 'approve'", [$offer]) !== null, 'audited');
    same(200, g5_status(static fn () => \Admin\Partners::opening(['id' => (string) $opening])));
    [$s] = g5_post(\Admin\Partners::class, 'deleteOpening', ['id' => (string) $opening], [], '/admin/partners/openings/' . $opening . '/delete');
    same(303, $s);
    same(null, q_val('SELECT id FROM partner_openings WHERE id = ?', [$opening]));
    // A chapter admin with members: closed (groups are site-wide).
    $lagos = g_chapter('Lagos', 'state', ['country' => 'NG', 'state' => G_LAGOS]);
    $scoped = fixture_admin('admin', ['members']);
    admin_chapters_set($scoped, [$lagos]);
    act_as($scoped);
    same(0, partner_offer_pending_count());
    not_contains('/admin/partners', e_flat(admin_nav(current_user())));
    same(403, throws(HttpException::class, static fn () => scope_route_guard('/admin/partners'))->status);
    same(403, throws(HttpException::class, static fn () => scope_route_guard('/admin/programmes/1'))->status);
    same(403, g5_status(static fn () => \Admin\Partners::index([])), 'the handler checks again');
    act_as(null);
    g_reset();
});

test('H7 programmes: admins keep the list; public pages list listed groups; groups see theirs', function (): void {
    h7_clean();
    h7_on();
    [$uidA, $gidA] = h7_group('Alpha Org');
    [, $gidHidden] = h7_group('Hidden Org', 'hidden');
    act_as(fixture_admin('admin', ['members']));
    [$data, $errors, $groups] = programme_validate(['name' => 'Leadership mentoring', 'description' => "First line.\n\nSecond paragraph.", 'published' => '1', 'groups' => [(string) $gidA, (string) $gidHidden, '999999']]);
    same([], $errors);
    same('leadership-mentoring', $data['slug']);
    same([$gidA, $gidHidden], $groups, 'unknown groups are ignored');
    $id = db_insert('programmes', $data);
    programme_groups_set($id, $groups);
    [, $errors] = programme_validate(['name' => 'Leadership mentoring', 'slug' => 'leadership-mentoring']);
    ok(isset($errors['name'], $errors['slug']), 'name and address are unique');
    $html = g_page(\Site\Directory::class, 'programme', '/programmes/leadership-mentoring', ['slug' => 'leadership-mentoring']);
    contains('Alpha Org', $html);
    not_contains('Hidden Org', $html, 'only listed groups');
    contains('Second paragraph.', $html);
    contains('Leadership mentoring', g_page(\Site\Directory::class, 'programmes', '/programmes'));
    same(['Leadership mentoring'], array_column(programmes_of_group($gidA), 'name'));
    same(['Leadership mentoring'], array_column(programmes_of_group($gidHidden), 'name'), 'a hidden group still sees it in its account');
    act_as($uidA);
    contains('Leadership mentoring', g_page(\Account\Partner::class, 'index', '/account/partner'));
    q('UPDATE programmes SET published = 0 WHERE id = ?', [$id]);
    same(404, g5_status(static fn () => \Site\Directory::programme(['slug' => 'leadership-mentoring'])));
    same([], programmes_of_group($gidA));
    // Seeding (site packs) keeps existing names.
    same(1, programmes_seed([['Leadership mentoring', 'x'], ['Wake-up Call Africa', 'A placeholder.', true]]));
    same('1', (string) q_val("SELECT published FROM programmes WHERE name = 'Wake-up Call Africa'"));
    act_as(null);
});

test('H7 referrals: a share link with a random code; a group registering through it is counted once verified', function (): void {
    h7_clean();
    h7_on();
    [, $gid] = h7_group('Referrer');
    $code = partner_ref_code($gid);
    ok((bool) preg_match('/^[a-z0-9]{12}$/', $code));
    same($code, partner_ref_code($gid), 'stable');
    contains('/join/group?ref=' . $code, partner_share_url($gid));
    same($gid, (int) partner_ref_group($code)['id']);
    same(null, partner_ref_group('nosuchcode12'));
    same(null, partner_ref_group('<script>'));
    // Through the join form.
    act_as(null);
    $html = g_page(\Site\Join::class, 'groupForm', '/join/group', [], ['ref' => $code]);
    contains('name="ref" value="' . $code . '"', $html);
    $r = group_signup('newgrp-' . bin2hex(random_bytes(3)) . '@example.test', 'correct horse battery', ['name' => 'New Org', 'contact_person' => 'A', 'phone' => null, 'address' => null, 'country' => 'NG'], [], null, $gid);
    same($gid, (int) q_val('SELECT referred_by_group_id FROM groups_orgs WHERE id = ?', [$r['group_id']]));
    same([], partner_referral_counts([$gid]), 'not counted before the new group confirms its email');
    ok(account_verify($r['token']) !== null);
    same([$gid => 1], partner_referral_counts([$gid]));
    // Feature off: the code is ignored.
    h7_on(false);
    same(null, partner_ref_group($code));
    h7_on();
    // A suspended referrer does not count new sign-ups.
    q("UPDATE groups_orgs SET status = 'suspended' WHERE id = ?", [$gid]);
    same(null, partner_ref_group($code));
    // Admin -> Groups shows the column.
    q("UPDATE groups_orgs SET status = 'active' WHERE id = ?", [$gid]);
    act_as(fixture_admin('admin', ['members']));
    $html = g_page(\Admin\Content::class, 'index', '/admin/groups', ['type' => 'groups']);
    contains('Referrals', $html);
    act_as(null);
    account_delete($r['user_id']);
});

test('H7 group account menu: partner tools, proposals and expense claims (when allowed)', function (): void {
    h7_clean();
    setting_set('features', ['partner_tools' => true, 'proposals' => true, 'expenses' => true] + kind_default_features('charity'));
    setting_set('expenses', ['partners' => true]);
    [$uid] = h7_group('Menu Org');
    act_as($uid);
    $html = g_page(\Account\Partner::class, 'index', '/account/partner');
    foreach (['/account/partner"', '/account/proposals"', '/account/expenses"'] as $href) {
        contains('href="' . $href, $html, $href);
    }
    not_contains('href="/account/offers"', $html, 'the members’ list is not in a group’s menu');
    [$muid] = h1_member();
    act_as($muid);
    $html = g_page(\Account\PartnerOffers::class, 'openings', '/account/openings');
    contains('href="/account/offers"', $html);
    contains('href="/account/openings"', $html);
    not_contains('href="/account/partner"', $html);
    setting_set('expenses', []);
    act_as(null);
});

test('H7 privacy: exports, deleting a member’s or a group’s account', function (): void {
    h7_clean();
    h7_on();
    [$uid, $gid] = h7_group('Privacy Org');
    $offer = h7_offer($uid, $gid);
    $opening = h7_opening($gid);
    [$muid, $mid] = h1_member();
    same(null, partner_interest_express(h7_member_row($mid), $opening, 'Count me in'));
    same('Count me in', partner_export($muid)['interest_in_partner_openings'][0]['message']);
    $g = partner_export($uid);
    same(1, count($g['partner_offers']));
    same(1, count($g['partner_openings']));
    ok(isset(member_export($muid)['partner_tools']), 'in the member data export');
    ok(account_delete($muid));
    same(0, (int) q_val('SELECT COUNT(*) FROM partner_interests WHERE opening_id = ?', [$opening]));
    ok(account_delete($uid));
    same(null, q_val('SELECT id FROM partner_openings WHERE id = ?', [$opening]), 'openings go with the group account');
    ok(q_val('SELECT id FROM partner_offers WHERE id = ?', [$offer]) !== null, 'a verified group stays listed with its items');
});

// ---- H8: email audiences ---------------------------------------------------------------------------

test('H8 audiences: Officers, approved volunteers (optionally one area) and chapter coordinators, with chapter limits and the usual exclusions', function (): void {
    h7_clean();
    g_reset();
    setting_set('features', ['volunteering' => true] + kind_default_features('charity'));
    q('DELETE FROM email_suppressions');
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    $lagos = g_chapter('Lagos', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['parent_id' => (string) $ng]);
    $kano = g_chapter('Kano', 'state', ['country' => 'NG', 'state' => G_KANO], ['parent_id' => (string) $ng]);
    $prefsOn = json_encode(['newsletters' => true]);
    $mk = static function (int $chapter, string $name) use ($prefsOn): array {
        [$uid, $mid] = h1_member($chapter);
        q('UPDATE members SET first_name = ?, prefs = ? WHERE id = ?', [$name, $prefsOn, $mid]);
        return [$uid, $mid, (string) q_val('SELECT email FROM users WHERE id = ?', [$uid])];
    };
    [, $offLagos, $offLagosEmail] = $mk($lagos, 'Olu');
    [, $offKano, $offKanoEmail] = $mk($kano, 'Bala');
    [, , $plainEmail] = $mk($lagos, 'Plain');
    q('UPDATE members SET officer = 1 WHERE id IN (?, ?)', [$offLagos, $offKano]);
    $emails = static fn (array $a): array => array_column(audience_resolve($a)['recipients'], 'email');
    [$a, $err] = audience_validate(['audience_type' => 'officers']);
    same([], $err);
    same([$offKanoEmail, $offLagosEmail], array_values(array_intersect([$offKanoEmail, $offLagosEmail], $emails($a))));
    ok(!in_array($plainEmail, $emails($a), true), 'not Officers');
    [$a] = audience_validate(['audience_type' => 'officers', 'audience_scope_chapter' => (string) $lagos]);
    same([$offLagosEmail], $emails($a));
    same('Officers of Lagos (and its local ' . chapter_word(true, true) . ')', audience_label($a));
    [$a] = audience_validate(['audience_type' => 'officers', 'audience_scope_chapter' => (string) $ng]);
    same(2, count($emails($a)), 'a national chapter includes its states');
    // Volunteers: approved only, optionally one area.
    $areaA = h1_area('Training');
    $areaB = h1_area('Welfare');
    [, $vol1, $vol1Email] = $mk($lagos, 'Ada');
    [, $vol2, $vol2Email] = $mk($kano, 'Musa');
    [, $vol3, $vol3Email] = $mk($lagos, 'Pending');
    db_insert('volunteer_applications', ['member_id' => $vol1, 'area_id' => $areaA, 'status' => 'approved']);
    db_insert('volunteer_applications', ['member_id' => $vol2, 'area_id' => $areaB, 'status' => 'approved']);
    db_insert('volunteer_applications', ['member_id' => $vol3, 'area_id' => $areaA, 'status' => 'pending']);
    [$a] = audience_validate(['audience_type' => 'volunteers']);
    same([$vol1Email, $vol2Email], array_values(array_intersect([$vol1Email, $vol2Email, $vol3Email], $emails($a))));
    [$a] = audience_validate(['audience_type' => 'volunteers', 'audience_area' => (string) $areaA]);
    same([$vol1Email], $emails($a));
    contains('Approved volunteers in Training', audience_label($a));
    [$a] = audience_validate(['audience_type' => 'volunteers', 'audience_scope_chapter' => (string) $kano]);
    same([$vol2Email], $emails($a));
    // Exclusions as for every audience: the newsletter preference and suppressed addresses.
    q('UPDATE members SET prefs = ? WHERE id = ?', [json_encode(['newsletters' => false]), $vol2]);
    $r = audience_resolve($a);
    same([], $r['recipients']);
    same(1, $r['excluded']);
    same(1, count(audience_resolve($a, true, null, true)['recipients']), 'an essential notice ignores the preference');
    q('INSERT INTO email_suppressions (email, reason) VALUES (?, ?)', [$vol2Email, 'hard_bounce']);
    same([], audience_resolve($a, true, null, true)['recipients'], 'suppressed addresses never');
    // Coordinators: a leader with an email, a typed name with the chapter's email (an account's address), and chapter admins.
    $kanoMail = 'kano-' . bin2hex(random_bytes(3)) . '@example.test';
    create_user($kanoMail, 'correct horse battery', 'member', 'Hauwa Kano', 'active');
    $gid = db_insert('leader_groups', ['name' => 'Coordinators H8', 'slug' => 'coord-h8-' . bin2hex(random_bytes(3))]);
    $leader = db_insert('leaders', ['group_id' => $gid, 'name' => 'Tunde Coord', 'slug' => 'tunde-' . bin2hex(random_bytes(3)), 'email' => 'tunde@example.test']);
    q('UPDATE branches SET coordinator_leader_id = ? WHERE id = ?', [$leader, $lagos]);
    q("UPDATE branches SET contact_person = 'Hauwa Kano', email = ? WHERE id = ?", [$kanoMail, $kano]);
    // Review of stage 5 (M2): a typed coordinator with a chapter email that is no account's address is left out.
    q("UPDATE branches SET contact_person = 'Typed Name', email = 'national@example.test' WHERE id = ?", [$ng]);
    $kanoAdmin = fixture_admin('admin', ['communications']);
    admin_chapters_set($kanoAdmin, [$kano]);
    $kanoAdminEmail = (string) q_val('SELECT email FROM users WHERE id = ?', [$kanoAdmin]);
    $unscoped = (string) q_val('SELECT email FROM users WHERE id = ?', [fixture_admin('admin', ['communications'])]);
    [$a, $err] = audience_validate(['audience_type' => 'coordinators']);
    same([], $err);
    $all = $emails($a);
    foreach (['tunde@example.test', $kanoMail, $kanoAdminEmail] as $e) {
        ok(in_array($e, $all, true), $e);
    }
    ok(!in_array('national@example.test', $all, true), 'a chapter email that is no account is never used (chapter admins can type any address)');
    ok(!in_array($unscoped, $all, true), 'admins of the whole site are not chapter admins');
    [$a] = audience_validate(['audience_type' => 'coordinators', 'audience_scope_chapter' => (string) $kano]);
    $kanoOnly = $emails($a);
    sort($kanoOnly);
    $want = [$kanoMail, $kanoAdminEmail];
    sort($want);
    same($want, $kanoOnly);
    // Campaign chapter for scope.
    same($kano, audience_chapter_id($a));
    // Invalid chapter or area.
    [, $err] = audience_validate(['audience_type' => 'volunteers', 'audience_area' => '999999']);
    ok(isset($err['audience']));
    [, $err] = audience_validate(['audience_type' => 'officers', 'audience_scope_chapter' => '999999']);
    ok(isset($err['audience']));
    setting_set('features', ['volunteering' => false] + kind_default_features('charity'));
    [, $err] = audience_validate(['audience_type' => 'volunteers']);
    ok(isset($err['audience']), 'volunteers need the feature');
    q('DELETE FROM email_suppressions');
    g_reset();
});

test('H8 scoped admins get only the in-scope versions of the new audiences', function (): void {
    g_reset();
    setting_set('features', ['volunteering' => true] + kind_default_features('charity'));
    $lagos = g_chapter('Lagos', 'state', ['country' => 'NG', 'state' => G_LAGOS]);
    $kano = g_chapter('Kano', 'state', ['country' => 'NG', 'state' => G_KANO]);
    $admin = fixture_admin('admin', ['communications']);
    admin_chapters_set($admin, [$lagos]);
    act_as($admin);
    $choices = audience_choices();
    same(['chapter', 'coordinators', 'volunteers', 'officers'], array_keys($choices['types']));
    same([(string) $lagos], array_map('strval', array_keys($choices['chapters'])));
    foreach (['coordinators', 'volunteers', 'officers'] as $t) {
        [$a] = audience_validate(['audience_type' => $t]);
        ok(scope_audience_error($a, current_user()) !== null, "$t for the whole site is refused");
        [$a] = audience_validate(['audience_type' => $t, 'audience_scope_chapter' => (string) $kano]);
        ok(scope_audience_error($a, current_user()) !== null, "$t of another chapter is refused");
        [$a] = audience_validate(['audience_type' => $t, 'audience_scope_chapter' => (string) $lagos]);
        same(null, scope_audience_error($a, current_user()), "$t of their chapter");
    }
    [$a] = audience_validate(['audience_type' => 'admins']);
    ok(scope_audience_error($a, current_user()) !== null, 'other audiences stay closed');
    $html = view('admin/_audience', ['audience' => audience_default(), 'choices' => $choices, 'error' => null, 'reach' => null]);
    contains('data-audience-for="coordinators volunteers officers"', $html);
    not_contains('The whole organisation', $html);
    act_as(fixture_admin());
    $html = view('admin/_audience', ['audience' => audience_default(), 'choices' => audience_choices(), 'error' => null, 'reach' => null]);
    contains('The whole organisation', $html);
    contains('name="audience_area"', $html);
    act_as(null);
    g_reset();
});

test('H7 impersonation: the members interested in an opening are closed while an admin views the site as the group', function (): void {
    h7_clean();
    h7_on();
    [$uid, $gid] = h7_group('Viewed Org');
    $opening = h7_opening($gid);
    act_as(fixture_admin('admin', ['impersonate', 'members']));
    impersonation_start(current_user(), $uid, '', false, false);
    ok(is_impersonating());
    same('403', imp_guard('GET', '/account/partner/openings/' . $opening), 'the list of interested members');
    same('403', imp_guard('POST', '/account/partner/openings/' . $opening), 'and its form');
    same('pass', imp_guard('GET', '/account/partner/openings'), 'the list of openings (no member details) stays open');
    same('pass', imp_guard('GET', '/account/partner/offers'));
    $_SESSION = [];
    act_as(null);
});

// ---- Fixes from the review of stage 5 ----------------------------------------------------------------

test('H7 review M1: an approval is refused when the group changed the item after the admin opened it', function (): void {
    h7_clean();
    h7_on();
    [$uid, $gid] = h7_group();
    $id = h7_offer($uid, $gid);
    $admin = fixture_admin('admin', ['members']);
    act_as($admin);
    $seen = partner_offer_fingerprint(q_one('SELECT * FROM partner_offers WHERE id = ?', [$id]));
    // The group swaps the link while the admin is reading.
    [$data] = partner_offer_validate(['name' => 'Solar lamps', 'description' => 'Affordable lamps for homes.', 'link' => 'https://example.net/elsewhere']);
    partner_offer_update($id, $gid, $data, null, false, $uid);
    same(PARTNER_OFFER_CHANGED_ERROR, partner_offer_decide($id, 'approved', '', current_user(), $seen));
    same('pending', q_val('SELECT status FROM partner_offers WHERE id = ?', [$id]), 'nothing published');
    // Through the handler: a stale or missing fingerprint is refused, the current one approves.
    [$s, $to] = g5_post(\Admin\Partners::class, 'decide', ['id' => (string) $id], ['decision' => 'approved', 'seen' => $seen], '/admin/partners/' . $id . '/decide');
    same(303, $s);
    same('/admin/partners/' . $id, $to);
    [$s] = g5_post(\Admin\Partners::class, 'decide', ['id' => (string) $id], ['decision' => 'approved'], '/admin/partners/' . $id . '/decide');
    same('pending', q_val('SELECT status FROM partner_offers WHERE id = ?', [$id]), 'no fingerprint, no approval');
    $now = partner_offer_fingerprint(q_one('SELECT * FROM partner_offers WHERE id = ?', [$id]));
    ok($now !== $seen);
    [$s] = g5_post(\Admin\Partners::class, 'decide', ['id' => (string) $id], ['decision' => 'approved', 'seen' => $now], '/admin/partners/' . $id . '/decide');
    same('approved', q_val('SELECT status FROM partner_offers WHERE id = ?', [$id]));
    // A new image changes the fingerprint too; the show page carries it.
    contains('name="seen" value="' . partner_offer_fingerprint(q_one('SELECT * FROM partner_offers WHERE id = ?', [$id])) . '"', g_page(\Admin\Partners::class, 'show', '/admin/partners/' . $id, ['id' => (string) $id]));
    $_SESSION = [];
    act_as(null);
});

test('H7 review M2: the coordinators audience skips unpublished chapters and leaders, and never a typed chapter email', function (): void {
    g_reset();
    $lagos = g_chapter('Lagos', 'state', ['country' => 'NG', 'state' => G_LAGOS]);
    $kano = g_chapter('Kano', 'state', ['country' => 'NG', 'state' => G_KANO]);
    $lg = db_insert('leader_groups', ['name' => 'Coord M2', 'slug' => 'coord-m2-' . bin2hex(random_bytes(3))]);
    $leader = db_insert('leaders', ['group_id' => $lg, 'name' => 'Draft Coord', 'slug' => 'draft-' . bin2hex(random_bytes(3)), 'email' => 'draft-leader@example.test']);
    q('UPDATE branches SET coordinator_leader_id = ? WHERE id = ?', [$leader, $lagos]);
    $acct = 'm2-coord-' . bin2hex(random_bytes(3)) . '@example.test';
    create_user($acct, 'correct horse battery', 'member', 'M2 Coord', 'active');
    q("UPDATE branches SET contact_person = 'Typed', email = ? WHERE id = ?", [$acct, $kano]);
    $emails = static fn (): array => array_column(audience_resolve(audience_validate(['audience_type' => 'coordinators'])[0])['recipients'], 'email');
    same(['draft-leader@example.test', $acct], array_values(array_intersect(['draft-leader@example.test', $acct], $emails())));
    q("UPDATE leaders SET status = 'draft' WHERE id = ?", [$leader]);
    ok(!in_array('draft-leader@example.test', $emails(), true), 'an unpublished leader is left out');
    q("UPDATE branches SET status = 'draft' WHERE id = ?", [$kano]);
    ok(!in_array($acct, $emails(), true), 'an unpublished chapter is left out');
    q("UPDATE branches SET status = 'published', email = 'anyone@elsewhere.test' WHERE id = ?", [$kano]);
    ok(!in_array('anyone@elsewhere.test', $emails(), true), 'a chapter email that is no account is never used');
    q("UPDATE users SET status = 'suspended' WHERE email = ?", [$acct]);
    q('UPDATE branches SET email = ? WHERE id = ?', [$acct, $kano]);
    ok(!in_array($acct, $emails(), true), 'nor a suspended account');
    g_reset();
});

test('H7 review M3 and L5: an offer image is in use (public once approved), and deleting a group purges its images', function (): void {
    h7_clean();
    h7_on();
    [$uid, $gid] = h7_group('Images Org');
    $img = partner_offer_image_store(h2_file('png'), $uid, 'Lamp', false);
    [$data] = partner_offer_validate(['name' => 'Lamp', 'description' => 'A lamp.', 'link' => '']);
    $id = (int) partner_offer_create(h7_group_row($gid), $data, $img, $uid);
    $refs = media_references($img);
    same(1, count($refs));
    same('pin', $refs[0]['needs'], 'waiting: visibility left alone');
    same('partner_offers', $refs[0]['table']);
    ok(media_usage($img) !== [], 'shown as in use in the media library');
    q("UPDATE partner_offers SET status = 'approved' WHERE id = ?", [$id]);
    same('public', media_references($img)[0]['needs']);
    // Admin -> Groups -> Delete removes the items with the group and purges their images and history.
    act_as(fixture_admin('admin', ['members']));
    content_delete(content_types()['groups'], $gid);
    same(null, q_val('SELECT id FROM partner_offers WHERE id = ?', [$id]));
    same(null, media_find($img), 'the image is purged');
    same(0, (int) q_val("SELECT COUNT(*) FROM record_history WHERE record_type = 'partner_offer' AND record_id = ?", [$id]));
    act_as(null);
});

test('H7 review L1: only listed groups refer; suspended referred groups are not counted', function (): void {
    h7_clean();
    h7_on();
    [, $gid] = h7_group('Hidden Referrer', 'hidden');
    $code = partner_ref_code($gid);
    same(null, partner_ref_group($code), 'a hidden group cannot refer');
    not_contains('Hidden Referrer', g_page(\Site\Join::class, 'groupForm', '/join/group', [], ['ref' => $code]), 'its name is not shown');
    q("UPDATE groups_orgs SET status = 'active' WHERE id = ?", [$gid]);
    ok(partner_ref_group($code) !== null);
    [, $ref1] = h7_group('Referred one');
    [, $ref2] = h7_group('Referred two', 'suspended');
    q('UPDATE groups_orgs SET referred_by_group_id = ? WHERE id IN (?, ?)', [$gid, $ref1, $ref2]);
    same([$gid => 1], partner_referral_counts([$gid]));
});
