<?php
declare(strict_types=1);

// Addendum H stage 3: certificates (H4). Uses helpers of addendum_h1_test.php
// (h1_member), addendum_g5_test.php (g5_world, g5_status, g5_post),
// addendum_g_test.php (g_page) and addendum_e_test.php (e_reset, e_flat).

use Core\HttpException;

function h4_on(): void
{
    setting_set('features', ['certificates' => true] + kind_default_features('charity'));
}

function h4_clean(): void
{
    q('DELETE FROM certificates WHERE replaced_by IS NOT NULL');
    q('DELETE FROM certificates');
    q("DELETE FROM number_sequences WHERE scope IN ('cert_m','cert_i')");
    setting_set('certificates', []);
}

/** An active member with a number (and a card valid until $until). @return array{0:int,1:int} [user id, member id] */
function h4_member(?int $chapter = null, string $first = 'Ada', string $last = 'Obi', ?string $until = '2099-12-31'): array
{
    [$uid, $mid] = h1_member($chapter);
    q("UPDATE members SET first_name = ?, last_name = ?, member_number = ?, card_code = ?, card_valid_until = ?, verified_at = '2025-03-14 10:00:00' WHERE id = ?",
        [$first, $last, 'ORG-25-' . str_pad((string) $mid, 5, '0', STR_PAD_LEFT), card_code_new(), $until, $mid]);
    return [$uid, $mid];
}

/** A date as printed on a certificate (non-breaking spaces). */
function h4_d(string $words): string
{
    return str_replace(' ', "\u{00A0}", $words);
}

function h4_member_row(int $mid): array
{
    return q_one('SELECT * FROM members WHERE id = ?', [$mid]);
}

/** Issue an inauguration certificate through the model. @return int id */
function h4_issue(int $chapter, int $issuer, array $over = [], ?int $replace = null): int
{
    $replacing = $replace !== null ? q_one('SELECT * FROM certificates WHERE id = ?', [$replace]) : null;
    [$data, $errors] = certificate_issue_validate($over + ['chapter_id' => (string) $chapter, 'level' => 'National', 'issued_on' => '2026-05-01',
        'sig1_name' => 'Grace Ade', 'sig1_title' => 'President', 'sig2_name' => '', 'sig2_title' => ''], $replacing);
    same([], $errors, 'issue form');
    return (int) certificate_issue($data, $issuer, $replace);
}

test('H4 migration 042: the certificates table with its keys', function (): void {
    ok(q_val("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificates'") !== null);
    foreach (['kind', 'number', 'code', 'member_id', 'chapter_id', 'chapter_name', 'level', 'issued_on', 'signatories', 'status', 'replaced_by', 'replaced_at', 'issued_by'] as $col) {
        ok(q_val("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificates' AND COLUMN_NAME = ?", [$col]) !== null, $col);
    }
});

test('H4 feature: certificates are off for every kind, need membership and own their paths', function (): void {
    foreach (array_keys(site_kinds()) as $kind) {
        ok(!kind_default_features($kind)['certificates'], "off for $kind");
    }
    e_reset();
    foreach (['/account/certificate', '/account/certificate/print', '/verify/certificate/ORG-MC-2026-00001/abcdefgh', '/admin/certificates', '/admin/certificates.csv', '/admin/certificates/new', '/admin/certificates/1/print', '/admin/settings/certificates'] as $p) {
        same(404, throws(HttpException::class, static fn () => feature_guard($p))->status, $p);
    }
    feature_guard('/verify/ORG-25-00001/abcdefgh'); // the card check stays with membership
    h4_on();
    feature_guard('/account/certificate');
    feature_guard('/verify/certificate/ORG-MC-2026-00001/abcdefgh');
    setting_set('features', ['membership' => false, 'certificates' => true] + kind_default_features('charity'));
    ok(!feature_on('certificates'), 'needs membership');
    e_reset();
    // The admin member print page checks the feature itself (its path belongs to membership).
    [$uid, $mid] = h4_member();
    act_as(fixture_admin());
    same(404, g5_status(static fn () => Admin\Certificates::member(['id' => (string) $mid])));
    act_as(null);
});

test('H4 membership certificate: created once with a number and code; shows name, number, type, chapter, join date, signatory, QR', function (): void {
    h4_clean();
    h4_on();
    $w = g5_world();
    [$uid, $mid] = h4_member($w['lagos']);
    $m = h4_member_row($mid);
    $c = certificate_for_member($m);
    ok($c !== null);
    same('membership', $c['kind']);
    ok((bool) preg_match('/^ORG-MC-\d{4}-00001$/', (string) $c['number']), (string) $c['number']);
    same(12, strlen((string) $c['code']));
    same((int) $c['id'], (int) certificate_for_member($m)['id'], 'the same certificate the next time');
    same(1, (int) q_val('SELECT COUNT(*) FROM certificates WHERE member_id = ?', [$mid]));
    [$uid2, $mid2] = h4_member();
    ok(str_ends_with((string) certificate_for_member(h4_member_row($mid2))['number'], '-00002'), 'numbers go up');
    // Not eligible: no number, suspended, staff.
    [, $mid3] = h1_member();
    same(null, certificate_for_member(h4_member_row($mid3)));
    q("UPDATE users SET status = 'suspended' WHERE id = ?", [$uid2]);
    q('DELETE FROM certificates WHERE member_id = ?', [$mid2]);
    same(null, certificate_for_member(h4_member_row($mid2)));
    // What is printed.
    $members = member_settings();
    setting_set('members', ['signatory' => 'General Secretary'] + $members);
    $d = certificate_member_data($m, $c);
    same('Ada Obi', $d['holder']);
    $html = view('partials/certificate', ['cert' => $d]);
    foreach (['Certificate of Membership', 'Ada Obi', (string) $m['member_number'], 'Standard', 'Lagos State', h4_d('14 March 2025'), 'General Secretary', (string) $c['number'], 'data-qr="' . e(certificate_verify_url($c)) . '"'] as $want) {
        contains($want, $html);
    }
    contains('/verify/certificate/' . $c['number'] . '/' . $c['code'], certificate_verify_url($c));
    setting_set('members', $members);
    // The account pages.
    act_as($uid);
    $page = g_page(Account\Account::class, 'certificate', '/account/certificate');
    contains('Ada Obi', $page);
    contains('href="/account/certificate/print"', $page);
    contains('assets/css/certificate.css', $page);
    $print = g_page(Account\Account::class, 'certificatePrint', '/account/certificate/print');
    contains('class="cert-page"', $print);
    contains('data-print', $print);
    contains('Print or save as PDF', $print);
    contains('href="/account/certificate"', g_page(Account\Account::class, 'card', '/account/card'), 'linked beside the card');
    act_as($uid2);
    same(303, g5_status(static fn () => Account\Account::certificate([])), 'a suspended member is logged out');
    act_as(q_val('SELECT user_id FROM members WHERE id = ?', [$mid3]) !== null ? (int) q_val('SELECT user_id FROM members WHERE id = ?', [$mid3]) : null);
    same(404, g5_status(static fn () => Account\Account::certificate([])), 'a member without a number has none');
    act_as(null);
    h4_clean();
});

test('H4 escaping: member and chapter names and the owner’s wording cannot add markup; unknown placeholders refused', function (): void {
    h4_clean();
    h4_on();
    $w = g5_world();
    [, $mid] = h4_member(null, '<script>alert(1)</script>', '"><img src=x onerror=alert(2)>');
    $m = h4_member_row($mid);
    $html = view('partials/certificate', ['cert' => certificate_member_data($m, certificate_for_member($m))]);
    not_contains('<script>alert(1)', $html);
    not_contains('<img src=x', $html);
    contains('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    $lines = certificate_wording_html("<b>Hello</b> {name} & {site}\n{name}", ['name' => '<i>x</i>', 'site' => 'A & B']);
    same('&lt;b&gt;Hello&lt;/b&gt; <span class="cert-fill">&lt;i&gt;x&lt;/i&gt;</span> &amp; <span class="cert-fill">A &amp; B</span>', $lines[0]['html']);
    same(['html' => '&lt;i&gt;x&lt;/i&gt;', 'feature' => true], $lines[1]);
    // Chapter names on an inauguration certificate.
    q('UPDATE branches SET name = ? WHERE id = ?', ['<b onmouseover=alert(3)>Ghana</b>', $w['gh']]);
    chapters_reset();
    $cid = h4_issue($w['gh'], $w['super'], ['sig1_name' => '<svg onload=alert(4)>']);
    $html = view('partials/certificate', ['cert' => certificate_inauguration_data(q_one('SELECT * FROM certificates WHERE id = ?', [$cid]))]);
    not_contains('<b onmouseover', $html);
    not_contains('<svg onload', $html);
    contains('&lt;b onmouseover=alert(3)&gt;Ghana&lt;/b&gt;', $html);
    // Settings validation.
    same(null, certificate_wording_problem('membership', 'This certifies {name} ({member_number}) of {chapter}, {join_date}.'));
    contains('Unknown placeholder {level}', (string) certificate_wording_problem('membership', 'A {level} member'));
    contains('Unknown placeholder {name}', (string) certificate_wording_problem('inauguration', '{name} opened {chapter}'));
    ok(certificate_wording_problem('inauguration', '') !== null && certificate_wording_problem('inauguration', str_repeat('a', CERT_WORDING_MAX + 1)) !== null);
    h4_clean();
});

test('H4 /verify for membership certificates: valid, expired, not valid; shows only what the card check shows', function (): void {
    h4_clean();
    h4_on();
    [$uid, $mid] = h4_member(null, 'Ada', 'Obi', '2099-12-31');
    q("UPDATE members SET phone = '+234 800 000 0000', address = '12 Hidden Street' WHERE id = ?", [$mid]);
    $c = certificate_for_member(h4_member_row($mid));
    $r = certificate_lookup((string) $c['number'], (string) $c['code']);
    same('valid', $r['state']);
    $html = g_page(Site\Verify::class, 'certificate', '/verify/certificate/x/y', ['number' => (string) $c['number'], 'code' => (string) $c['code']]);
    contains('Valid certificate', $html);
    contains('Ada Obi', $html);
    contains('valid until 31 December 2099', $html);
    foreach (['+234 800', 'Hidden Street', 'Standard', (string) q_val('SELECT email FROM users WHERE id = ?', [$uid])] as $secret) {
        not_contains($secret, $html, 'no extra personal data');
    }
    q("UPDATE members SET card_valid_until = '2020-01-31' WHERE id = ?", [$mid]);
    same('expired', certificate_lookup((string) $c['number'], (string) $c['code'])['state']);
    contains('Membership expired', g_page(Site\Verify::class, 'certificate', '/verify/certificate/x/y', ['number' => (string) $c['number'], 'code' => (string) $c['code']]));
    same('invalid', certificate_lookup((string) $c['number'], 'wrongcode123')['state']);
    same('invalid', certificate_lookup('ORG-MC-1999-99999', (string) $c['code'])['state']);
    q("UPDATE users SET status = 'suspended' WHERE id = ?", [$uid]);
    $r = certificate_lookup((string) $c['number'], (string) $c['code']);
    same('invalid', $r['state'], 'a suspended account answers as an unknown certificate');
    same(null, $r['cert']);
    q("UPDATE users SET status = 'active' WHERE id = ?", [$uid]);
    // Review of stage 3: regenerating the card code revokes the certificate's code too (a new, separate one).
    card_regenerate($mid);
    q("UPDATE members SET card_valid_until = NULL WHERE id = ?", [$mid]);
    same('invalid', certificate_lookup((string) $c['number'], (string) $c['code'])['state']);
    same('valid', certificate_lookup((string) $c['number'], (string) q_val('SELECT code FROM certificates WHERE id = ?', [(int) $c['id']]))['state']);
    h4_clean();
});

test('H4 inauguration: issue, one current per chapter, reissue replaces the old one; /verify says valid, replaced, withdrawn', function (): void {
    h4_clean();
    h4_on();
    $w = g5_world();
    $id = h4_issue($w['lagos'], $w['super'], ['sig2_name' => 'Tunde Bello', 'sig2_title' => 'Secretary']);
    $c = q_one('SELECT * FROM certificates WHERE id = ?', [$id]);
    ok((bool) preg_match('/^ORG-IC-\d{4}-00001$/', (string) $c['number']));
    same('Lagos State', $c['chapter_name']);
    same([['name' => 'Grace Ade', 'title' => 'President', 'media_id' => null], ['name' => 'Tunde Bello', 'title' => 'Secretary', 'media_id' => null]], certificate_signatories($c));
    $html = view('partials/certificate', ['cert' => certificate_inauguration_data($c)]);
    foreach (['Certificate of Inauguration', 'Lagos State', 'was inaugurated as a', 'National', h4_d('1 May 2026'), 'Grace Ade', 'Tunde Bello', 'Secretary'] as $want) {
        contains($want, $html);
    }
    same('valid', certificate_lookup((string) $c['number'], (string) $c['code'])['state']);
    // A second certificate for the same chapter is refused (reissue instead).
    [, $errors] = certificate_issue_validate(['chapter_id' => (string) $w['lagos'], 'level' => 'National', 'issued_on' => '2026-06-01', 'sig1_name' => 'A', 'sig1_title' => 'B']);
    contains('already has a certificate', $errors['chapter_id'] ?? '');
    // Validation: level from the list, a real date, signatories need name and title.
    [, $errors] = certificate_issue_validate(['chapter_id' => (string) $w['gh'], 'level' => 'Galactic', 'issued_on' => '2026-02-30', 'sig1_name' => 'Only name', 'sig1_title' => '']);
    same(['level', 'issued_on', 'sig1_title'], array_keys($errors));
    [, $errors] = certificate_issue_validate(['chapter_id' => (string) $w['gh'], 'level' => 'Zonal', 'issued_on' => '2026-02-03']);
    same(['sig1_name'], array_keys($errors), 'at least one signatory');
    // Reissue: a new number and code; the old one is replaced.
    $new = h4_issue($w['lagos'], $w['super'], ['level' => 'State or province', 'issued_on' => '2026-07-01'], $id);
    $old = q_one('SELECT * FROM certificates WHERE id = ?', [$id]);
    same('replaced', $old['status']);
    same($new, (int) $old['replaced_by']);
    same($new, (int) certificate_current_for_chapter($w['lagos'])['id']);
    $r = certificate_lookup((string) $old['number'], (string) $old['code']);
    same('replaced', $r['state']);
    $html = g_page(Site\Verify::class, 'certificate', '/verify/certificate/x/y', ['number' => (string) $old['number'], 'code' => (string) $old['code']]);
    contains('Certificate replaced', $html);
    contains('no longer valid', $html);
    $newRow = q_one('SELECT * FROM certificates WHERE id = ?', [$new]);
    same('valid', certificate_lookup((string) $newRow['number'], (string) $newRow['code'])['state']);
    contains('Replaced', view('partials/certificate', ['cert' => certificate_inauguration_data($old)]), 'the old one prints marked replaced');
    same(null, certificate_issue(certificate_issue_validate(['level' => 'National', 'issued_on' => '2026-07-02', 'sig1_name' => 'A', 'sig1_title' => 'B'], $old)[0], $w['super'], $id), 'a replaced certificate cannot be reissued');
    // The chapter is deleted: the certificate stays, and the check says it is no longer valid.
    $gh = h4_issue($w['gh'], $w['super']);
    $ghRow = q_one('SELECT * FROM certificates WHERE id = ?', [$gh]);
    q('DELETE FROM branches WHERE id = ?', [$w['gh']]);
    chapters_reset();
    same('withdrawn', certificate_lookup((string) $ghRow['number'], (string) $ghRow['code'])['state']);
    h4_clean();
});

test('H4 admin: issuing and reissuing need an unscoped admin with members; audited; settings for the super admin only', function (): void {
    h4_clean();
    h4_on();
    $w = g5_world();
    $membersAdmin = fixture_admin('admin', ['members']);
    $contentAdmin = fixture_admin('admin', ['content']);
    $form = ['chapter_id' => (string) $w['ng'], 'level' => 'National', 'issued_on' => '2026-04-01', 'sig1_name' => 'Grace Ade', 'sig1_title' => 'President'];
    act_as($contentAdmin);
    same(403, g5_post(Admin\Certificates::class, 'store', [], $form, '/admin/certificates/new')[0], 'without members');
    same(403, g5_status(static fn () => Admin\Certificates::index([])));
    act_as($w['admin']); // chapter admin with every key
    same(403, g5_post(Admin\Certificates::class, 'store', [], ['chapter_id' => (string) $w['lagos']] + $form, '/admin/certificates/new')[0], 'a chapter admin cannot issue');
    same(403, g5_status(static fn () => Admin\Certificates::create([])));
    same(0, (int) q_val('SELECT COUNT(*) FROM certificates'));
    act_as($membersAdmin);
    [$status, $loc] = g5_post(Admin\Certificates::class, 'store', [], $form, '/admin/certificates/new');
    same(303, $status);
    $id = (int) q_val("SELECT id FROM certificates WHERE chapter_id = ? AND status = 'current'", [$w['ng']]);
    same('/admin/certificates/' . $id, $loc);
    $audit = q_one("SELECT * FROM audit_log WHERE action = 'issue' AND item_type = 'certificate' ORDER BY id DESC LIMIT 1");
    same($id, (int) $audit['item_id']);
    contains('Nigeria (National, 2026-04-01)', (string) $audit['summary']);
    [$status, $html] = g5_post(Admin\Certificates::class, 'store', [], $form, '/admin/certificates/new');
    contains('already has a certificate', $html, 'shown again with the error');
    [$status, $loc] = g5_post(Admin\Certificates::class, 'reissue', ['id' => (string) $id], ['level' => 'Zonal', 'issued_on' => '2026-04-02', 'sig1_name' => 'Grace Ade', 'sig1_title' => 'President'], '/admin/certificates/' . $id . '/reissue');
    same(303, $status);
    $new = (int) q_val("SELECT id FROM certificates WHERE chapter_id = ? AND status = 'current'", [$w['ng']]);
    ok($new !== $id);
    contains('replaces', (string) q_val("SELECT summary FROM audit_log WHERE action = 'reissue' AND item_type = 'certificate' AND item_id = ?", [$new]));
    act_as($w['admin']);
    same(403, g5_post(Admin\Certificates::class, 'reissue', ['id' => (string) $new], ['level' => 'Zonal', 'issued_on' => '2026-04-02', 'sig1_name' => 'X', 'sig1_title' => 'Y'], '/admin/certificates/' . $new . '/reissue')[0]);
    // Settings: super admin only; unknown placeholders refused; saved values used.
    act_as($membersAdmin);
    same(403, g5_status(static fn () => Admin\Certificates::settings([])));
    act_as($w['super']);
    $post = ['membership_title' => 'Membership', 'membership_wording' => "We certify\n{name}\n{oops}", 'inauguration_title' => 'Inauguration', 'inauguration_wording' => '{chapter} at {level} on {date}',
        'levels' => "Federal\nRegional", 'border' => 'ribbon', 'sig1_name' => '', 'sig1_title' => 'Chair', 'sig2_name' => '', 'sig2_title' => ''];
    [$status, $html] = g5_post(Admin\Certificates::class, 'saveSettings', [], $post, '/admin/settings/certificates');
    same(200, $status);
    contains('Unknown placeholder {oops}', $html);
    $post['membership_wording'] = "We certify\n{name}";
    $post['border'] = 'neon';
    [, $html] = g5_post(Admin\Certificates::class, 'saveSettings', [], $post, '/admin/settings/certificates');
    contains('Choose a border style', $html);
    $post['border'] = 'ribbon';
    same(303, g5_post(Admin\Certificates::class, 'saveSettings', [], $post, '/admin/settings/certificates')[0]);
    $s = certificate_settings();
    same(['Federal', 'Regional'], $s['levels']);
    same('ribbon', $s['border']);
    contains('cert-border-ribbon', view('partials/certificate', ['cert' => certificate_inauguration_data(q_one('SELECT * FROM certificates WHERE id = ?', [$new]))]));
    act_as(null);
    h4_clean();
});

test('H4 scope: a chapter admin lists, opens and prints only their chapters’ certificates; the chapter page lists them', function (): void {
    h4_clean();
    h4_on();
    $w = g5_world();
    $in = h4_issue($w['ikeja'], $w['super']);
    $out = h4_issue($w['gh'], $w['super']);
    act_as($w['admin']); // limited to Lagos State (and Ikeja below it)
    $list = certificate_admin_list(['status' => ''], 50, 0);
    same([$in], array_map('intval', array_column($list['rows'], 'id')));
    $html = g_page(Admin\Certificates::class, 'index', '/admin/certificates');
    contains('/admin/certificates/' . $in . '"', $html);
    not_contains('/admin/certificates/' . $out . '"', $html);
    not_contains('Issue a certificate', $html, 'no issue button for a chapter admin');
    same(200, g5_status(static fn () => Admin\Certificates::show(['id' => (string) $in])));
    same(200, g5_status(static fn () => Admin\Certificates::printPage(['id' => (string) $in])));
    same(404, g5_status(static fn () => Admin\Certificates::show(['id' => (string) $out])), 'another chapter: 404');
    same(404, g5_status(static fn () => Admin\Certificates::printPage(['id' => (string) $out])));
    ob_start();
    try {
        Admin\Certificates::csv([]);
    } catch (Throwable) {
    }
    $csv = (string) ob_get_clean();
    contains('Ikeja', $csv);
    not_contains('Ghana', $csv);
    // Route guard: the issue screens are closed (403), the list and print pages open.
    ok(scope_route_allowed('/admin/certificates') && scope_route_allowed('/admin/certificates/5/print') && scope_route_allowed('/admin/members/5/certificate'));
    ok(!scope_route_allowed('/admin/certificates/new') && !scope_route_allowed('/admin/certificates/5/reissue') && !scope_route_allowed('/admin/settings/certificates'));
    // A member of another chapter: their certificate print page answers 404.
    [, $midOut] = h4_member($w['gh']);
    same(404, g5_status(static fn () => Admin\Certificates::member(['id' => (string) $midOut])));
    [, $midIn] = h4_member($w['ikeja']);
    same(200, g5_status(static fn () => Admin\Certificates::member(['id' => (string) $midIn])));
    // The chapter's admin page lists its certificate (print, no reissue for a chapter admin).
    $page = g_page(Admin\Content::class, 'edit', '/admin/branches/' . $w['ikeja'] . '/edit', ['type' => 'branches', 'id' => (string) $w['ikeja']]);
    contains('Inauguration certificate', $page);
    contains('/admin/certificates/' . $in . '/print', $page);
    not_contains('/reissue', $page);
    act_as($w['super']);
    $page = g_page(Admin\Content::class, 'edit', '/admin/branches/' . $w['ng'] . '/edit', ['type' => 'branches', 'id' => (string) $w['ng']]);
    contains('/admin/certificates/new?chapter=' . $w['ng'], $page, 'a chapter without one offers Issue');
    act_as($w['admin']);
    // Sidebar: Certificates for members admins; the settings for super admins only.
    $nav = e_flat(admin_nav(current_user()));
    contains('/admin/certificates', $nav);
    not_contains('/admin/settings/certificates', $nav);
    contains('/admin/settings/certificates', e_flat(admin_nav(q_one('SELECT * FROM users WHERE id = ?', [$w['super']]) + ['permissions' => [], 'chapters' => []])));
    act_as(null);
    h4_clean();
});

test('H4 privacy: the data export has the certificate number; deleting the account deletes the certificate', function (): void {
    h4_clean();
    h4_on();
    [$uid, $mid] = h4_member();
    same(null, member_export($uid)['membership_certificate'], 'none until it is opened');
    $c = certificate_for_member(h4_member_row($mid));
    same((string) $c['number'], member_export($uid)['membership_certificate']['number']);
    ok(account_delete($uid));
    same(null, q_one('SELECT id FROM certificates WHERE id = ?', [(int) $c['id']]));
    same('invalid', certificate_lookup((string) $c['number'], (string) $c['code'])['state']);
    h4_clean();
});

test('H4 media: signature images in the certificates folder are for admins with the members permission (chapter admins too)', function (): void {
    $w = g5_world();
    $m = ['id' => 0, 'folder' => 'certificates', 'visibility' => 'private', 'uploaded_by' => $w['super']];
    act_as($w['admin']);
    ok(media_can_view($m, current_user()));
    act_as(null);
    [$uid] = h4_member();
    ok(!media_can_view($m, q_one('SELECT * FROM users WHERE id = ?', [$uid])));
    ok(!media_can_view($m, null));
});
