<?php
declare(strict_types=1);

// Addendum H stage 2 smoke checks through php -S: project proposals (H2),
// reports (H3) and private attachments, for members, an Officer, a super admin
// and the chapter admin of smoke_addendum_g5.php (uses its $g5, $g5Token,
// $g5Local, $g5Other, and Browser, check(), status_is(), login_as(),
// meta_csrf(), $admin, $base).

$h2Features = setting_fresh('features');
$h2Reports = setting_fresh('reports.members_see');

// Off by default: every page answers 404.
status_is($admin, '/admin/proposals', 404);
status_is($admin, '/admin/reports', 404);

setting_set('features', ['proposals' => true, 'reports' => true] + (is_array($h2Features) ? $h2Features : []));

$h2Member = static function (string $email, int $chapter, bool $officer = false): array {
    $uid = create_user($email, 'h2-member-password', 'member', 'H2 Member', 'active');
    $mid = db_insert('members', ['user_id' => $uid, 'first_name' => 'H2', 'last_name' => $email, 'chapter_id' => $chapter, 'chapter_override' => 1, 'officer' => $officer ? 1 : 0]);
    return [$uid, $mid];
};
[$h2UidIn] = $h2Member('h2-in@example.test', $g5Local, true);
[$h2UidOut] = $h2Member('h2-out@example.test', $g5Other, true);
[$h2UidReader] = $h2Member('h2-reader@example.test', $g5Local);

// Test files: a real PDF and PNG, a PHP script named .pdf, and a file over 5 MB.
$h2Dir = sys_get_temp_dir() . '/gather-h2-smoke-' . bin2hex(random_bytes(4));
mkdir($h2Dir);
file_put_contents("$h2Dir/plan.pdf", "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
$h2Img = imagecreatetruecolor(30, 20);
imagepng($h2Img, "$h2Dir/photo.png");
file_put_contents("$h2Dir/shell.pdf", "<?php echo 'owned'; ?>\n");
file_put_contents("$h2Dir/huge.pdf", "%PDF-1.4\n" . str_repeat('0', 5 * 1024 * 1024 + 10) . "\n%%EOF\n");

$h2Form = static fn (string $title): array => ['title' => $title, 'problem' => 'The borehole broke.', 'pl_country' => 'GH', 'people_affected' => 'About 300 families', 'outcomes' => 'Clean water again.', 'cost' => '2500'];

// ---- H2: a member proposes with files -----------------------------------------------------------
$h2In = login_as($base, 'h2-in@example.test', 'h2-member-password');
status_is($h2In, '/account/proposals/new', 200, 'name="files[]"');
$r = $h2In->post('/account/proposals', $h2Form('H2 Local water') + ['_csrf' => $h2In->csrf('/account/proposals/new'), 'files[0]' => new CURLFile("$h2Dir/shell.pdf", 'application/pdf', 'shell.pdf')]);
check('H2: a PHP file named .pdf is refused by its content (nothing saved)', $r['status'] === 303 && str_contains($r['location'], '/account/proposals/new') && (int) q_val("SELECT COUNT(*) FROM proposals WHERE title = 'H2 Local water'") === 0);
$r = $h2In->post('/account/proposals', $h2Form('H2 Local water') + ['_csrf' => $h2In->csrf('/account/proposals/new'), 'files[0]' => new CURLFile("$h2Dir/huge.pdf", 'application/pdf', 'huge.pdf')]);
check('H2: a file over 5 MB is refused', $r['status'] === 303 && (int) q_val("SELECT COUNT(*) FROM proposals WHERE title = 'H2 Local water'") === 0);
$r = $h2In->post('/account/proposals', $h2Form('H2 Local water') + ['_csrf' => $h2In->csrf('/account/proposals/new'), 'files[0]' => new CURLFile("$h2Dir/plan.pdf", 'application/pdf', 'plan.pdf'), 'files[1]' => new CURLFile("$h2Dir/photo.png", 'image/png', 'photo.png')]);
$h2PropIn = (int) q_val("SELECT id FROM proposals WHERE title = 'H2 Local water'");
check('H2: a member sends a proposal with a PDF and an image (303)', $r['status'] === 303 && $h2PropIn > 0 && attachments_count('proposal', $h2PropIn) === 2);
check('H2: … its chapter is the member’s', (int) q_val('SELECT chapter_id FROM proposals WHERE id = ?', [$h2PropIn]) === $g5Local);
$r = $h2In->post('/account/proposals', $h2Form('H2 No token'));
check('H2: sending without the CSRF token is refused (419)', $r['status'] === 419);
$h2FileIn = attachments_for('proposal', $h2PropIn)[0];
$h2Url = attachment_url($h2FileIn);
$r = $h2In->get($h2Url);
check('H2: the owner downloads their file', $r['status'] === 200 && str_starts_with($r['body'], '%PDF') && str_contains($r['headers'], 'no-store'));
check('H2: … the media URL never serves it', $h2In->get('/media/' . $h2FileIn['media_id'])['status'] === 404 && $admin->get('/media/' . $h2FileIn['media_id'])['status'] === 404);
$visitorH2 = new Browser($base);
check('H2: visitors get 404 for the file', $visitorH2->get($h2Url)['status'] === 404);
check('H2: a made-up token answers 404', $h2In->get('/attachments/' . str_repeat('a', 32))['status'] === 404);

$h2Out = login_as($base, 'h2-out@example.test', 'h2-member-password');
$h2Out->post('/account/proposals', $h2Form('H2 Other water') + ['_csrf' => $h2Out->csrf('/account/proposals/new'), 'files[0]' => new CURLFile("$h2Dir/plan.pdf", 'application/pdf', 'other-plan.pdf')]);
$h2PropOut = (int) q_val("SELECT id FROM proposals WHERE title = 'H2 Other water'");
$h2FileOut = attachments_for('proposal', $h2PropOut)[0];
check('H2: another member cannot open the proposal or its file (404)', $h2Out->get('/account/proposals/' . $h2PropIn)['status'] === 404 && $h2Out->get($h2Url)['status'] === 404);

// ---- H2: the chapter admin and the super admin -------------------------------------------------
$r = $g5->get('/admin/proposals');
check('H2: the chapter admin lists only their chapters’ proposals', $r['status'] === 200 && str_contains($r['body'], 'H2 Local water') && !str_contains($r['body'], 'H2 Other water'));
status_is($g5, '/admin/proposals/' . $h2PropIn, 200, 'plan.pdf');
status_is($g5, '/admin/proposals/' . $h2PropOut, 404);
check('H2: the chapter admin downloads their chapter’s file but not another’s', $g5->get($h2Url)['status'] === 200 && $g5->get(attachment_url($h2FileOut))['status'] === 404);
$r = $g5->get('/admin/proposals.csv?status=all');
check('H2: the chapter admin’s CSV holds only their chapters’ proposals', $r['status'] === 200 && str_contains($r['body'], 'H2 Local water') && !str_contains($r['body'], 'H2 Other water'));
check('H2: deciding another chapter’s proposal answers 404', $g5->post('/admin/proposals/' . $h2PropOut . '/decide', ['_csrf' => $g5Token, 'status' => 'approved'])['status'] === 404
    && q_val('SELECT status FROM proposals WHERE id = ?', [$h2PropOut]) === 'submitted');
$r = $g5->post('/admin/proposals/' . $h2PropIn . '/decide', ['_csrf' => $g5Token, 'status' => 'more_info', 'note' => '']);
check('H2: asking for more information without a note is refused', $r['status'] === 303 && q_val('SELECT status FROM proposals WHERE id = ?', [$h2PropIn]) === 'submitted');
$r = $g5->post('/admin/proposals/' . $h2PropIn . '/decide', ['_csrf' => $g5Token, 'status' => 'more_info', 'note' => 'Please add a quote']);
check('H2: the chapter admin asks for more information (303)', $r['status'] === 303 && q_val('SELECT status FROM proposals WHERE id = ?', [$h2PropIn]) === 'more_info');
$g5->post('/admin/proposals/' . $h2PropIn . '/note', ['_csrf' => $g5Token, 'internal_note' => 'H2 internal only']);
$r = $h2In->get('/account/proposals/' . $h2PropIn);
check('H2: the member sees the note, not the internal note, and can edit again', str_contains($r['body'], 'Please add a quote') && !str_contains($r['body'], 'H2 internal only') && str_contains($r['body'], 'Save and send back'));
check('H2: GET never decides', $g5->get('/admin/proposals/' . $h2PropIn . '/decide')['status'] !== 200 && q_val('SELECT status FROM proposals WHERE id = ?', [$h2PropIn]) === 'more_info');
$admin->post('/admin/proposals/' . $h2PropIn . '/decide', ['_csrf' => meta_csrf($admin), 'status' => 'approved', 'note' => '']);
$r = $admin->post('/admin/proposals/' . $h2PropIn . '/project', ['_csrf' => meta_csrf($admin)]);
$h2Post = (int) q_val('SELECT project_post_id FROM proposals WHERE id = ?', [$h2PropIn]);
check('H2: an approved proposal becomes a draft project (303 to the editor)', $r['status'] === 303 && $h2Post > 0 && $r['location'] === '/admin/posts/' . $h2Post . '/edit'
    && q_val('SELECT status FROM posts WHERE id = ?', [$h2Post]) === 'draft');
status_is($admin, '/admin/posts/' . $h2Post . '/edit', 200, '/admin/proposals/' . $h2PropIn);

// ---- H3: reports -----------------------------------------------------------------------------
status_is($h2In, '/account/reports/new', 200, 'Minutes of a meeting');
$r = $h2In->post('/account/reports', ['_csrf' => $h2In->csrf('/account/reports/new'), 'type_id' => '1', 'title' => 'H2 Local minutes', 'activity_date' => '2026-03-01', 'body' => '<p>We met.</p>', 'link' => 'proposal:' . $h2PropIn, 'files[0]' => new CURLFile("$h2Dir/photo.png", 'image/png', 'room.png')]);
$h2RepIn = (int) q_val("SELECT id FROM reports WHERE title = 'H2 Local minutes'");
check('H3: an Officer sends a report with a file, linked to a proposal (303)', $r['status'] === 303 && $h2RepIn > 0 && attachments_count('report', $h2RepIn) === 1
    && (int) q_val('SELECT proposal_id FROM reports WHERE id = ?', [$h2RepIn]) === $h2PropIn && (int) q_val('SELECT chapter_id FROM reports WHERE id = ?', [$h2RepIn]) === $g5Local);
$h2Out->post('/account/reports', ['_csrf' => $h2Out->csrf('/account/reports/new'), 'type_id' => '2', 'title' => 'H2 Other activity', 'activity_date' => '2026-03-01', 'body' => '<p>Done.</p>', 'files[0]' => new CURLFile("$h2Dir/plan.pdf", 'application/pdf', 'other.pdf')]);
$h2RepOut = (int) q_val("SELECT id FROM reports WHERE title = 'H2 Other activity'");
$h2RepFileOut = attachment_url(attachments_for('report', $h2RepOut)[0]);
$h2Reader = login_as($base, 'h2-reader@example.test', 'h2-member-password');
status_is($h2Reader, '/account/reports', 404);
$r = $g5->get('/admin/reports?status=all');
check('H3: the chapter admin lists only their chapters’ reports', $r['status'] === 200 && str_contains($r['body'], 'H2 Local minutes') && !str_contains($r['body'], 'H2 Other activity'));
status_is($g5, '/admin/reports/' . $h2RepOut, 404);
check('H3: … and cannot download another chapter’s report file', $g5->get($h2RepFileOut)['status'] === 404);
status_is($g5, '/admin/reports/types', 403);
status_is($g5, '/admin/reports/new', 200, 'G5 Local');
$r = $g5->post('/admin/reports/' . $h2RepIn . '/decide', ['_csrf' => $g5Token, 'status' => 'returned', 'note' => '']);
check('H3: returning without a note is refused', $r['status'] === 303 && q_val('SELECT status FROM reports WHERE id = ?', [$h2RepIn]) === 'submitted');
$r = $g5->post('/admin/reports/' . $h2RepIn . '/decide', ['_csrf' => $g5Token, 'status' => 'acknowledged']);
check('H3: the chapter admin acknowledges their chapter’s report', $r['status'] === 303 && q_val('SELECT status FROM reports WHERE id = ?', [$h2RepIn]) === 'acknowledged');
$h2RepFileIn = attachment_url(attachments_for('report', $h2RepIn)[0]);
check('H3: with the switch off, other members cannot read it', $h2Reader->get('/account/reports/' . $h2RepIn)['status'] === 404 && $h2Reader->get($h2RepFileIn)['status'] === 404);
$r = $admin->post('/admin/settings/reports', ['_csrf' => meta_csrf($admin), 'members_see' => '1']);
check('H3: the owner lets members read acknowledged reports', $r['status'] === 303 && setting_fresh('reports.members_see') === true);
check('H3: … then a member of the chapter reads it and its file', $h2Reader->get('/account/reports/' . $h2RepIn)['status'] === 200 && $h2Reader->get($h2RepFileIn)['status'] === 200);
check('H3: … but not another chapter’s report', $h2Reader->get('/account/reports/' . $h2RepOut)['status'] === 404 && $h2Reader->get($h2RepFileOut)['status'] === 404);
check('H3: … and visitors never', $visitorH2->get($h2RepFileIn)['status'] === 404);
check('H3: the chapter admin cannot change the switch (403)', $g5->post('/admin/settings/reports', ['_csrf' => $g5Token, 'members_see' => ''])['status'] === 403 && setting_fresh('reports.members_see') === true);

// ---- Clean up --------------------------------------------------------------------------------
$h2Media = array_map('intval', array_column(q_all("SELECT media_id FROM record_attachments WHERE (record_type = 'proposal' AND record_id IN (?, ?)) OR (record_type = 'report' AND record_id IN (?, ?))", [$h2PropIn, $h2PropOut, $h2RepIn, $h2RepOut]), 'media_id'));
foreach ([$h2UidIn, $h2UidOut, $h2UidReader] as $u) {
    account_delete($u);
}
q('DELETE FROM posts WHERE id = ?', [$h2Post]);
check('H2/H3: deleting the accounts removed their proposals, reports and files', count($h2Media) === 5 && (int) q_val('SELECT COUNT(*) FROM media WHERE id IN (' . implode(',', $h2Media) . ')') === 0
    && (int) q_val('SELECT COUNT(*) FROM proposals WHERE id IN (?, ?)', [$h2PropIn, $h2PropOut]) === 0);
array_map('unlink', glob("$h2Dir/*") ?: []);
rmdir($h2Dir);
setting_set('features', $h2Features);
setting_set('reports.members_see', $h2Reports);
