<?php
declare(strict_types=1);

// Addendum H stage 3 smoke checks through php -S: certificates (H4) for a
// member, the super admin and the chapter admin of smoke_addendum_g5.php
// (uses its $g5, $g5Token, $g5Local, $g5Other, and Browser, check(),
// status_is(), login_as(), meta_csrf(), $admin, $base).

$h4Features = setting_fresh('features');
$h4Settings = setting_fresh('certificates');

// Off by default: every page answers 404.
status_is($admin, '/admin/certificates', 404);
status_is($admin, '/admin/settings/certificates', 404);

setting_set('features', ['certificates' => true] + (is_array($h4Features) ? $h4Features : []));

// A member with a number; their name tries to inject markup.
$h4Uid = create_user('h4-member@example.test', 'h4-member-password', 'member', 'H4 Member', 'active');
$h4Mid = db_insert('members', ['user_id' => $h4Uid, 'first_name' => '<script>alert(1)</script>Ada', 'last_name' => 'Obi', 'member_number' => 'H4-26-0001', 'card_code' => card_code_new(),
    'card_valid_until' => '2099-12-31', 'verified_at' => '2026-01-05 09:00:00', 'chapter_id' => $g5Local, 'chapter_override' => 1]);
$h4 = login_as($base, 'h4-member@example.test', 'h4-member-password');

// ---- Membership certificate ----------------------------------------------------------------------
$r = $h4->get('/account/certificate');
check('H4: the member’s certificate page opens (200) with the preview and the print link', $r['status'] === 200 && str_contains($r['body'], 'class="cert ') && str_contains($r['body'], 'href="/account/certificate/print"'));
check('H4: … the member’s name is escaped (no markup from names)', !str_contains($r['body'], '<script>alert(1)') && str_contains($r['body'], '&lt;script&gt;alert(1)&lt;/script&gt;Ada'));
check('H4: … the account menu links it beside the card', str_contains($r['body'], 'href="/account/card"') && str_contains($r['body'], 'aria-current="page"'));
$r = $h4->get('/account/certificate/print');
check('H4: the print page is A4 landscape with a print button and the QR data', $r['status'] === 200 && str_contains($r['body'], 'class="cert-page"') && str_contains($r['body'], 'data-print') && str_contains($r['body'], 'data-qr="') && str_contains($r['body'], 'certificate.css') && str_contains($r['headers'], 'no-store'));
$h4Css = (string) file_get_contents(BASE . '/public/assets/css/certificate.css');
check('H4: … its stylesheet sets @page to A4 landscape', str_contains($h4Css, '@page certificate { size: A4 landscape;'));
$h4Cert = q_one("SELECT * FROM certificates WHERE kind = 'membership' AND member_id = ?", [$h4Mid]);
check('H4: the certificate has a number and a code', $h4Cert !== null && str_contains((string) $h4Cert['number'], '-MC-') && strlen((string) $h4Cert['code']) === 12);
$h4Verify = '/verify/certificate/' . rawurlencode((string) $h4Cert['number']) . '/' . $h4Cert['code'];
$visitorH4 = new Browser($base);
$r = $visitorH4->get($h4Verify);
check('H4: /verify confirms a valid membership certificate to anyone (no-store, noindex)', $r['status'] === 200 && str_contains($r['body'], 'Valid certificate') && str_contains($r['body'], 'H4-26-0001') && str_contains($r['headers'], 'no-store') && str_contains($r['body'], 'noindex'));
check('H4: … and shows no type, chapter or email', !str_contains($r['body'], 'G5 Local') && !str_contains($r['body'], 'h4-member@example.test'));
q("UPDATE members SET card_valid_until = '2020-01-31' WHERE id = ?", [$h4Mid]);
check('H4: an expired membership shows as expired', str_contains($visitorH4->get($h4Verify)['body'], 'Membership expired'));
check('H4: a wrong code answers 404', $visitorH4->get('/verify/certificate/' . rawurlencode((string) $h4Cert['number']) . '/wrongcode234')['status'] === 404);
q("UPDATE members SET card_valid_until = '2099-12-31' WHERE id = ?", [$h4Mid]);

// ---- Inauguration certificates -------------------------------------------------------------------
status_is($admin, '/admin/certificates/new', 200, 'Issue an inauguration certificate');
$r = $admin->post('/admin/certificates/new', ['_csrf' => meta_csrf($admin), 'chapter_id' => (string) $g5Local, 'level' => 'Cell or local', 'issued_on' => '2026-05-01', 'sig1_name' => 'Grace Ade', 'sig1_title' => 'President', 'sig2_name' => 'Tunde Bello', 'sig2_title' => 'Secretary']);
$h4In = (int) q_val("SELECT id FROM certificates WHERE kind = 'inauguration' AND chapter_id = ? AND status = 'current'", [$g5Local]);
check('H4: the super admin issues an inauguration certificate (303) and it is audited', $r['status'] === 303 && $h4In > 0 && q_val("SELECT id FROM audit_log WHERE action = 'issue' AND item_type = 'certificate' AND item_id = ?", [$h4In]) !== null);
$admin->post('/admin/certificates/new', ['_csrf' => meta_csrf($admin), 'chapter_id' => (string) $g5Other, 'level' => 'National', 'issued_on' => '2026-05-02', 'sig1_name' => 'Ola', 'sig1_title' => 'President']);
$h4Out = (int) q_val("SELECT id FROM certificates WHERE kind = 'inauguration' AND chapter_id = ? AND status = 'current'", [$g5Other]);
status_is($admin, '/admin/certificates/' . $h4In, 200, 'Grace Ade');
status_is($admin, '/admin/certificates/' . $h4In . '/print', 200, 'cert-page');
status_is($admin, '/admin/members/' . $h4Mid . '/certificate', 200, 'cert-page');
status_is($admin, '/admin/settings/certificates', 200, 'Certificate settings');
$r = $admin->get('/admin/branches/' . $g5Local . '/edit');
check('H4: the chapter’s admin page lists its certificate', $r['status'] === 200 && str_contains($r['body'], '/admin/certificates/' . $h4In . '/print'));

// Chapter admin: their chapters only, and no issuing.
$r = $g5->get('/admin/certificates');
check('H4: the chapter admin lists only their chapters’ certificates, with no issue button', $r['status'] === 200 && str_contains($r['body'], '/admin/certificates/' . $h4In . '"') && !str_contains($r['body'], '/admin/certificates/' . $h4Out . '"') && !str_contains($r['body'], 'href="/admin/certificates/new"'));
status_is($g5, '/admin/certificates/' . $h4In . '/print', 200, 'cert-page');
status_is($g5, '/admin/certificates/' . $h4Out, 404);
status_is($g5, '/admin/certificates/' . $h4Out . '/print', 404);
status_is($g5, '/admin/certificates/new', 403);
status_is($g5, '/admin/certificates/' . $h4In . '/reissue', 403);
status_is($g5, '/admin/settings/certificates', 403);
// Your own artwork: the settings screens through the front controller.
foreach (['certificates/artwork/membership', 'certificates/artwork/inauguration', 'membership/artwork/front', 'membership/artwork/back'] as $h4Art) {
    status_is($admin, '/admin/settings/' . $h4Art, 200, 'What is printed on it');
    status_is($g5, '/admin/settings/' . $h4Art, 403);
}
status_is($admin, '/admin/settings/certificates/artwork/front-door', 404);
$r = $g5->post('/admin/certificates/new', ['_csrf' => $g5Token, 'chapter_id' => (string) $g5Nation, 'level' => 'National', 'issued_on' => '2026-05-03', 'sig1_name' => 'X', 'sig1_title' => 'Y']);
check('H4: the chapter admin cannot issue (403)', $r['status'] === 403 && q_val("SELECT id FROM certificates WHERE chapter_id = ?", [$g5Nation]) === null);
$r = $g5->get('/admin/certificates.csv');
check('H4: the chapter admin’s CSV holds only their chapters', $r['status'] === 200 && str_contains($r['body'], 'G5 Local') && !str_contains($r['body'], 'G5 Other'));

// Reissue: the old one says "replaced".
$h4Old = q_one('SELECT * FROM certificates WHERE id = ?', [$h4In]);
$r = $admin->post('/admin/certificates/' . $h4In . '/reissue', ['_csrf' => meta_csrf($admin), 'level' => 'Zonal', 'issued_on' => '2026-06-01', 'sig1_name' => 'Grace Ade', 'sig1_title' => 'President']);
$h4New = (int) q_val("SELECT id FROM certificates WHERE chapter_id = ? AND status = 'current'", [$g5Local]);
check('H4: reissuing makes a new certificate and audits it', $r['status'] === 303 && $h4New > 0 && $h4New !== $h4In && q_val("SELECT id FROM audit_log WHERE action = 'reissue' AND item_type = 'certificate' AND item_id = ?", [$h4New]) !== null);
$r = $visitorH4->get('/verify/certificate/' . rawurlencode((string) $h4Old['number']) . '/' . $h4Old['code']);
check('H4: /verify says the old certificate was replaced', $r['status'] === 200 && str_contains($r['body'], 'Certificate replaced') && str_contains($r['body'], 'no longer valid'));

// Settings: wording with placeholders; a chapter name with markup stays text.
q('UPDATE branches SET name = ? WHERE id = ?', ['G5 Local <b>bold</b>', $g5Local]);
$r = $admin->post('/admin/settings/certificates', ['_csrf' => meta_csrf($admin), 'membership_title' => 'Membership Certificate', 'membership_wording' => "Presented to\n{name}\nof {chapter}", 'inauguration_title' => 'Charter', 'inauguration_wording' => "{chapter}\nopened as a {level} {chapter_word} on {date}",
    'levels' => "National\nZonal\nState or province\nCell or local", 'border' => 'guilloche', 'sig1_name' => '', 'sig1_title' => 'President', 'sig2_name' => '', 'sig2_title' => 'Secretary']);
check('H4: the super admin saves Certificate settings', $r['status'] === 303 && certificate_settings_fresh_border() === 'guilloche');
$r = $h4->get('/account/certificate/print');
check('H4: … the new wording and border show, the chapter name escaped', str_contains($r['body'], 'cert-border-guilloche') && str_contains($r['body'], 'Presented to') && str_contains($r['body'], 'G5 Local &lt;b&gt;bold&lt;/b&gt;') && !str_contains($r['body'], '<b>bold</b>'));
q('UPDATE branches SET name = ? WHERE id = ?', ['G5 Local', $g5Local]);

// ---- Clean up --------------------------------------------------------------------------------
account_delete($h4Uid);
check('H4: deleting the account deleted the membership certificate', q_val('SELECT id FROM certificates WHERE id = ?', [(int) $h4Cert['id']]) === null);
q('UPDATE certificates SET replaced_by = NULL');
q("DELETE FROM certificates WHERE kind = 'inauguration'");
setting_set('features', $h4Features);
setting_set('certificates', $h4Settings);

/** The saved border, read past the settings cache. */
function certificate_settings_fresh_border(): string
{
    $s = setting_fresh('certificates');
    return is_array($s) ? (string) ($s['border'] ?? '') : '';
}
