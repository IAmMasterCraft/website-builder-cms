<?php
declare(strict_types=1);

// Fixes from the review of Addendum H stage 2 (made in stage 3). Uses helpers
// of addendum_h2_test.php (h2_on, h2_clean, h2_proposal, h2_report, h2_media),
// addendum_h1_test.php (h1_member), addendum_g5_test.php (g5_world, g5_status,
// g5_post) and addendum_e_test.php (e_reset).

test('H2 review 1: the file hint says who else may open report files', function (): void {
    $proposal = view('partials/attachments_input', ['files' => [], 'error' => null, 'prefix' => 'p']);
    contains('only you and the administrators who handle this can open them', $proposal);
    $report = view('partials/attachments_input', ['files' => [], 'error' => null, 'prefix' => 'r', 'context' => 'report']);
    not_contains('only you and the administrators', $report);
    contains('Once the report is acknowledged, members of its', $report);
    contains('if your organisation allows members to read reports', $report);
    contains("'context' => 'report'", (string) file_get_contents(BASE . '/templates/account/_report_fields.php'), 'the report form (account and admin) passes it');
    contains('members of the chapter (and of the chapters below it) can', (string) file_get_contents(BASE . '/docs/member-guide.md'));
});

test('H2 review 2: removing files inside a transaction keeps them when it rolls back; they go after the commit', function (): void {
    h2_clean();
    h2_on();
    [$uid] = h1_member();
    $id = h2_proposal($uid, [], ['pdf', 'png']);
    $files = attachments_for('proposal', $id);
    $paths = array_map(static fn (array $a): string => (string) media_file_path(media_find((int) $a['media_id'])), $files);
    ok(is_file($paths[0]) && is_file($paths[1]));
    try {
        db_tx(static function () use ($id, $files): void {
            same([(int) $files[0]['media_id']], attachments_remove_chosen('proposal', $id, [(string) $files[0]['id']]));
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }
    clearstatcache();
    ok(is_file($paths[0]), 'the file survives the rollback');
    same(2, attachments_count('proposal', $id), 'and so does its row');
    // A real update: removed after the commit.
    $user = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    [$data] = proposal_validate(h2_form(), proposal_submitter($user));
    same(null, proposal_update($id, $user, $data, [], [(string) $files[0]['id']]));
    clearstatcache();
    ok(!is_file($paths[0]) && media_find((int) $files[0]['media_id']) === null, 'removed after the commit');
    ok(is_file($paths[1]));
    // Reports too.
    $officer = fixture_member();
    db_insert('members', ['user_id' => $officer, 'first_name' => 'Off', 'last_name' => 'Icer', 'officer' => 1]);
    $rid = h2_report($officer, [], ['pdf']);
    $rf = attachments_for('report', $rid)[0];
    $rpath = (string) media_file_path(media_find((int) $rf['media_id']));
    [$rdata] = report_validate(['type_id' => '1', 'title' => 'Minutes', 'activity_date' => '2026-03-04', 'body' => '<p>x</p>'], current_user());
    same(null, report_update($rid, current_user(), $rdata, [], [(string) $rf['id']]));
    clearstatcache();
    ok(!is_file($rpath) && attachments_count('report', $rid) === 0);
    act_as(null);
    h2_clean();
});

test('H2 review 3: the update handlers discard newly stored files when the update throws', function (): void {
    foreach (['src/Account/Proposals.php' => 'proposal_update', 'src/Account/Reports.php' => 'report_update', 'src/Admin/Reports.php' => 'report_update'] as $file => $fn) {
        $src = (string) file_get_contents(BASE . '/' . $file);
        ok((bool) preg_match('/try \{\s*\$error = ' . $fn . '\([^;]+;\s*\} catch \(\\\\Throwable \$e\) \{\s*attachments_discard_media\(\$mediaIds\);/', $src), $file);
    }
    // The behaviour itself is checked over HTTP in smoke_addendum_h2_review.php (a failing update).
});

test('H2 review 4: an admin cannot acknowledge or return their own report', function (): void {
    h2_clean();
    h2_on();
    $staff = fixture_admin('admin', ['reports']);
    $rid = h2_report($staff, ['chapter_id' => '']);
    same('You wrote this report, so another admin has to acknowledge or return it.', report_decide($rid, 'acknowledged', '', current_user()));
    same('submitted', q_val('SELECT status FROM reports WHERE id = ?', [$rid]));
    $html = g_page(Admin\Reports::class, 'show', '/admin/reports/' . $rid, ['id' => (string) $rid]);
    contains('another admin acknowledges or returns it', $html);
    not_contains('action="/admin/reports/' . $rid . '/decide"', $html);
    act_as(fixture_admin());
    same(null, report_decide($rid, 'acknowledged', '', current_user()), 'another admin can');
    act_as(null);
    h2_clean();
});

test('H2 review 5: while logged in as a member, the real admin must pass the record check to download', function (): void {
    h2_clean();
    h2_on();
    [$uid] = h1_member();
    $id = h2_proposal($uid, [], ['png']);
    $a = attachments_for('proposal', $id)[0];
    $weak = fixture_admin('admin', ['impersonate', 'members']);
    act_as($uid);
    $_SESSION['imp'] = ['admin_id' => $weak, 'member_id' => $uid, 'expires' => time() + 600];
    same(404, g5_status(static fn () => Site\Attachments::download(['token' => (string) $a['token']])), 'an admin without the proposals permission gets 404');
    act_as(null);
    contains("audit('attachment_access'", (string) file_get_contents(BASE . '/src/Site/Attachments.php'));
    h2_clean();
});

test('H2 review 6: the media library refuses the reserved folders', function (): void {
    foreach (['messages', 'receipts', 'attachments', 'certificates', 'Receipts '] as $f) {
        ok(media_folder_reserved($f), $f);
    }
    ok(!media_folder_reserved('photos'));
    $admin = fixture_admin('admin', ['gallery_media']);
    act_as($admin);
    [$status, $loc] = g5_post(Admin\Media::class, 'upload', [], ['folder' => 'receipts'], '/admin/media/upload');
    same([303, '/admin/media'], [$status, $loc]);
    contains('keeps for private files', (string) (flash()['message'] ?? ''));
    $mid = db_insert('media', ['kind' => 'image', 'path' => 'x/test.webp', 'original_name' => 'test.png', 'mime' => 'image/webp', 'size' => 1, 'title' => 'Test', 'folder' => 'photos', 'visibility' => 'public']);
    [, $html] = g5_post(Admin\Media::class, 'update', ['id' => (string) $mid], ['title' => 'Test', 'alt' => '', 'folder' => 'attachments'], '/admin/media/' . $mid);
    contains('keeps for private files', $html);
    same('photos', q_val('SELECT folder FROM media WHERE id = ?', [$mid]));
    q("UPDATE media SET folder = 'certificates' WHERE id = ?", [$mid]);
    media_forget($mid);
    act_as(fixture_admin());
    [, $html] = g5_post(Admin\Media::class, 'update', ['id' => (string) $mid], ['title' => 'Test', 'alt' => '', 'folder' => 'photos'], '/admin/media/' . $mid);
    contains('cannot be moved', $html, 'a certificate seal stays in its folder');
    same('certificates', q_val('SELECT folder FROM media WHERE id = ?', [$mid]));
    q("UPDATE media SET visibility = 'private' WHERE id = ?", [$mid]);
    media_forget($mid);
    same(404, g5_post(Admin\Media::class, 'update', ['id' => (string) $mid], ['title' => 'Test', 'alt' => '', 'folder' => 'photos'], '/admin/media/' . $mid)[0], 'a private signature image is not a library item');
    q('DELETE FROM media WHERE id = ?', [$mid]);
    act_as(null);
});

test('H2 review 7: PDFs download as attachments, images inline', function (): void {
    contains("(string) \$m['mime'] !== 'application/pdf'", (string) file_get_contents(BASE . '/src/Site/Attachments.php'));
    // Over HTTP in smoke_addendum_h2_review.php (Content-Disposition of both).
});

test('H2 review 8: proposal and report titles are one line (whitespace and newlines collapsed)', function (): void {
    h2_clean();
    h2_on();
    [$uid] = h1_member();
    $user = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    [$data, $errors] = proposal_validate(h2_form(['title' => "  Clean\n water\t\tfor   Ward 4 "]), proposal_submitter($user));
    same([], $errors);
    same('Clean water for Ward 4', $data['title']);
    $staff = fixture_admin('admin', ['reports']);
    act_as($staff);
    [$data, $errors] = report_validate(['type_id' => '1', 'title' => "March\r\n\r\ncommittee   minutes", 'activity_date' => '2026-03-04', 'body' => '<p>x</p>', 'chapter_id' => ''], current_user());
    same([], $errors);
    same('March committee minutes', $data['title']);
    act_as(null);
    h2_clean();
});
