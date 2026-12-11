<?php
declare(strict_types=1);

// Addendum H stage 2: project proposals (H2), reports (H3), private
// attachments, and the fixes to the shared workflow helpers from the review
// of stage 1. Uses helpers of addendum_h1_test.php (h1_member), addendum_g5_test.php
// (g5_world, g5_status, g5_post), addendum_g_test.php (g_page, G_LAGOS),
// addendum_e_test.php (e_reset, e_flat) and profile_test.php (capture_mail, captured).

use Core\HttpException;

function h2_on(array $extra = []): void
{
    setting_set('features', $extra + ['proposals' => true, 'reports' => true] + kind_default_features('charity'));
}

function h2_clean(): void
{
    foreach (q_all('SELECT * FROM record_attachments') as $a) {
        attachment_delete($a);
    }
    q('DELETE FROM reports');
    q('DELETE FROM proposals');
    q("DELETE FROM record_history WHERE record_type IN ('proposal','report')");
    q('DELETE FROM report_types WHERE id > 4');
    q('UPDATE report_types SET is_active = 1');
    setting_set('reports.members_see', false);
}

/** A local test file shaped like one $_FILES entry. Kinds: png, pdf, big, php, mismatch. */
function h2_file(string $kind): array
{
    $dir = sys_get_temp_dir() . '/gather-h2-' . bin2hex(random_bytes(4));
    mkdir($dir);
    [$name, $data] = match ($kind) {
        'png' => ['Site photo.png', (static function (): string {
            $img = imagecreatetruecolor(40, 30);
            imagefilledrectangle($img, 0, 0, 39, 29, (int) imagecolorallocate($img, 20, 120, 90));
            ob_start();
            imagepng($img);
            return (string) ob_get_clean();
        })()],
        'pdf' => ['Budget plan.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n"],
        'big' => ['Huge.pdf', "%PDF-1.4\n" . str_repeat('0', 5 * 1024 * 1024 + 10) . "\n%%EOF\n"],
        'php' => ['innocent.pdf', "<?php echo 'owned'; ?>\n"],
        'mismatch' => ['photo.png', "%PDF-1.4\n%%EOF\n"],
        default => throw new InvalidArgumentException($kind),
    };
    $path = $dir . '/' . $kind;
    file_put_contents($path, $data);
    return ['name' => $name, 'tmp_name' => $path, 'size' => strlen($data), 'error' => UPLOAD_ERR_OK, 'type' => 'application/octet-stream'];
}

/** Store test files as attachments' media (as the controllers do after validating). @return list<int> */
function h2_media(array $kinds, int $userId): array
{
    [$uploads, $error] = attachments_validate(array_map('h2_file', $kinds), 0, false);
    same(null, $error);
    return attachments_store_media($uploads, $userId, false);
}

/** A valid proposal form (place in Lagos, Nigeria). */
function h2_form(array $over = []): array
{
    return $over + ['title' => 'Clean water for Ward 4', 'problem' => 'The only borehole broke last year.', 'pl_country' => 'NG', 'pl_state' => G_LAGOS,
        'people_affected' => 'About 300 families', 'outcomes' => 'A working borehole and a care rota.', 'cost' => '1,500,000'];
}

/** An active group account with its group row. @return int user id */
function h2_group(string $name = 'Harbour Builders'): int
{
    $uid = create_user('grp-' . bin2hex(random_bytes(3)) . '@example.test', 'correct horse battery', 'group', $name, 'active');
    db_insert('groups_orgs', ['user_id' => $uid, 'name' => $name, 'slug' => 'g-' . bin2hex(random_bytes(4)), 'status' => 'active', 'sort' => 0]);
    return $uid;
}

/** Create a proposal through the model as this user. @return int id */
function h2_proposal(int $uid, array $form = [], array $files = []): int
{
    $user = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    [$data, $errors] = proposal_validate(h2_form($form), proposal_submitter($user));
    same([], $errors);
    return proposal_create($user, $data, $files !== [] ? h2_media($files, $uid) : []);
}

/** A report through the model as this user. @return int id */
function h2_report(int $uid, array $form = [], array $files = []): int
{
    act_as($uid);
    $user = current_user();
    [$data, $errors] = report_validate($form + ['type_id' => '1', 'title' => 'March committee minutes', 'activity_date' => '2026-03-04', 'body' => '<p>We met and agreed the budget.</p>'], $user);
    same([], $errors, 'report form');
    return report_create($user, $data, $files !== [] ? h2_media($files, $uid) : []);
}

test('H2 migration 041: history visibility, attachments, proposals, report types (four defaults) and reports', function (): void {
    foreach (['record_attachments', 'proposals', 'report_types', 'reports'] as $t) {
        ok(q_val('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]) !== null, $t);
    }
    ok(q_val("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'record_history' AND COLUMN_NAME = 'owner_visible'") !== null);
    same(['Minutes of a meeting', 'Activity report', 'Project report', 'Financial report'], array_column(q_all('SELECT name FROM report_types WHERE id <= 4 ORDER BY sort'), 'name'));
});

test('H2/H3 features: proposals and reports are off for every kind, need membership, own their paths, permissions and emails', function (): void {
    foreach (array_keys(site_kinds()) as $kind) {
        $d = kind_default_features($kind);
        ok(!$d['proposals'] && !$d['reports'], "off for $kind");
    }
    e_reset();
    foreach (['/account/proposals', '/account/proposals/new', '/admin/proposals', '/admin/proposals.csv', '/account/reports', '/admin/reports', '/admin/reports/new', '/admin/reports/types', '/admin/settings/reports'] as $p) {
        same(404, throws(HttpException::class, static fn () => feature_guard($p))->status, $p);
    }
    ok(!permission_available('proposals') && !permission_available('reports'));
    ok(!email_template_available('proposal_new') && !email_template_available('report_status'));
    h2_on();
    feature_guard('/account/proposals');
    feature_guard('/admin/reports/mine');
    ok(permission_available('proposals') && permission_available('reports') && email_template_available('proposal_status'));
    ok(in_array('proposals', SCOPED_PERMISSIONS, true) && in_array('reports', SCOPED_PERMISSIONS, true), 'chapter admins keep both keys');
    setting_set('features', ['membership' => false, 'proposals' => true, 'reports' => true] + kind_default_features('charity'));
    ok(!feature_on('proposals') && !feature_on('reports'), 'both need membership');
    e_reset();
});

// ---- Review of stage 1: shared workflow helpers -------------------------------------------------

test('H2 review fixes: owner history hides internal notes and staff names; CSV cells made safe in the helper; long notes refused', function (): void {
    [$uid] = h1_member();
    $admin = fixture_admin('admin', ['proposals']);
    $siteName = setting('site.name');
    setting_set('site.name', 'Harbourside Association');
    workflow_log('test_h2', 9, $uid, null, 'submitted', '', $uid);
    workflow_log('test_h2', 9, $uid, 'submitted', 'submitted', 'Budget looks padded', $admin, false);
    workflow_log('test_h2', 9, $uid, 'submitted', 'more_info', 'Please add quotes', $admin);
    $full = workflow_history('test_h2', 9);
    same(3, count($full));
    same(0, (int) $full[1]['owner_visible']);
    ok($full[2]['actor_name'] !== null && $full[2]['actor_role'] === 'admin', 'reviewers see names and roles');
    $own = workflow_history_for_owner('test_h2', 9, $uid);
    same(['submitted', 'more_info'], array_column($own, 'status_to'), 'the internal note is left out');
    same(['You', 'Harbourside Association'], array_column($own, 'by'), 'no staff names');
    not_contains('Budget looks padded', json_encode($own));
    ok(!array_key_exists('actor_role', $own[0]) && !array_key_exists('actor_name', $own[0]));
    setting_set('site.name', $siteName);
    q("DELETE FROM record_history WHERE record_type = 'test_h2'");
    // CSV: every cell through csv_safe() inside workflow_csv_out().
    ob_start();
    workflow_csv_out('x.csv', [['title'], ['=HYPERLINK("http://evil")'], ['+1+1'], ['-12'], ['@sum']]);
    $out = (string) ob_get_clean();
    contains("'=HYPERLINK", $out);
    contains("'+1+1", $out);
    contains("\n-12\n", $out, 'plain negative numbers stay numbers');
    contains("'@sum", $out);
    // Notes: an error, not a silent cut.
    same(null, workflow_note_error(str_repeat('a', 1000)));
    same('Keep the note under 1,000 characters.', workflow_note_error(str_repeat('a', 1001)));
});

test('H5 review fixes: approval refused when the type no longer exists or the type was changed directly; filters only list members', function (): void {
    h1_clean();
    h1_on();
    $before = setting('members', []);
    setting_set('members', ['types' => ['Silver', 'Gold', 'Platinum']] + member_settings());
    [$uid, $mid] = h1_member(null, 'Silver');
    $id = tier_request_create(member_for_user($uid), ['to_type' => 'Platinum', 'reason' => '']);
    $admin = fixture_admin('admin', ['members']);
    act_as($admin);
    setting_set('members', ['types' => ['Silver', 'Gold']] + member_settings());
    same('This type no longer exists; decline the request.', tier_request_decide($id, 'approved', '', current_user()));
    same('Silver', q_val('SELECT membership_type FROM members WHERE id = ?', [$mid]));
    same(null, tier_request_decide($id, 'declined', 'Platinum is gone', current_user()), 'declining still works');
    // A direct change after the request: approval refused (the admin's change is kept).
    $id2 = tier_request_create(member_for_user($uid), ['to_type' => 'Gold', 'reason' => '']);
    q("UPDATE members SET membership_type = 'Platinum' WHERE id = ?", [$mid]);
    $err = (string) tier_request_decide($id2, 'approved', '', current_user());
    contains('changed to Platinum after they asked', $err);
    same('Platinum', q_val('SELECT membership_type FROM members WHERE id = ?', [$mid]));
    same('pending', q_val('SELECT status FROM tier_requests WHERE id = ?', [$id2]));
    // Only member accounts in the lists (a stray member row of a staff account is never listed).
    [$where, $params] = tier_filter_sql([]);
    contains("u.role = 'member'", $where);
    [$where] = volunteer_filter_sql([]);
    contains("u.role = 'member'", $where);
    act_as(null);
    setting_set('members', $before);
    e_reset();
});

// ---- Attachments ----------------------------------------------------------------------------------

test('H2 attachments: PDF or image by content, 5 MB, three at most; stored private, never served by the media URL', function (): void {
    h2_clean();
    h2_on();
    [, $e] = attachments_validate([h2_file('php')], 0, false);
    contains('“innocent.pdf” was not attached', (string) $e, 'a PHP file named .pdf is refused by its content');
    [, $e] = attachments_validate([h2_file('mismatch')], 0, false);
    contains('does not match its content', (string) $e);
    [, $e] = attachments_validate([h2_file('big')], 0, false);
    contains('larger than 5 MB', (string) $e);
    [, $e] = attachments_validate(array_map('h2_file', ['pdf', 'pdf', 'png', 'png']), 0, false);
    same('Choose up to 3 files.', $e);
    [, $e] = attachments_validate([h2_file('pdf')], 3, false);
    contains('remove one of the files already attached', (string) $e);
    [$ok, $e] = attachments_validate([h2_file('pdf'), h2_file('png')], 1, false);
    same(null, $e);
    same(2, count($ok));

    [$uid] = h1_member();
    $mids = attachments_store_media($ok, $uid, false);
    foreach ($mids as $mid) {
        $m = media_find($mid);
        same(['private', ATTACHMENT_FOLDER], [$m['visibility'], $m['folder']]);
        ok(!media_can_view($m, q_one('SELECT * FROM users WHERE id = ?', [$uid]) + ['permissions' => [], 'chapters' => []]), 'not even the uploader through /media');
        ok(!media_can_view($m, current_user(true) ?? ['id' => 0, 'role' => 'super_admin', 'status' => 'active']), 'not a super admin either');
        ok(is_file(BASE . '/storage/originals/' . $m['path']) && !str_starts_with((string) $m['path'], 'uploads/'), 'kept outside public/');
    }
    same('image/png', media_find($mids[1])['mime']);
    attachments_discard_media($mids);
    same(0, (int) q_val('SELECT COUNT(*) FROM media WHERE id IN (?, ?)', $mids));
    // The media library never opens them.
    $p = h2_proposal($uid, [], ['pdf']);
    $a = attachments_for('proposal', $p)[0];
    act_as(fixture_admin());
    same(404, g5_status(static fn () => Admin\Media::edit(['id' => (string) $a['media_id']])));
    ok(preg_match('/^[a-f0-9]{32}$/', (string) $a['token']) === 1, 'a random token per file');
    same('/attachments/' . $a['token'], attachment_url($a));
    same(null, attachment_by_token('../../etc/passwd'));
    act_as(null);
    e_reset();
});

// ---- H2: proposals ----------------------------------------------------------------------------------

test('H2 proposing: members send proposals with files, validation, ownership, edit only while submitted or more information needed', function (): void {
    h2_clean();
    $w = g5_world();
    h2_on();
    [$uid] = h1_member($w['ikeja']);
    act_as($uid);
    $html = g_page(Account\Proposals::class, 'index', '/account/proposals');
    contains('Send a proposal', $html);
    contains('href="/account/proposals" aria-current="page"', $html, 'the account menu links it');
    $form = g_page(Account\Proposals::class, 'create', '/account/proposals/new');
    contains('enctype="multipart/form-data"', $form);
    contains('name="files[]"', $form);
    contains('name="pl_country"', $form);
    // Validation through the handler (no files).
    [$s, $loc] = g5_post(Account\Proposals::class, 'store', [], ['title' => '', 'problem' => '', 'cost' => 'lots'], '/account/proposals');
    same([303, '/account/proposals/new#proposal-form'], [$s, $loc]);
    $err = $_SESSION['old']['errors'] ?? [];
    ok(isset($err['title'], $err['problem'], $err['people_affected'], $err['outcomes'], $err['pl_country'], $err['cost']), json_encode(array_keys($err)));
    same(0, (int) q_val('SELECT COUNT(*) FROM proposals'));
    [$s, $loc] = g5_post(Account\Proposals::class, 'store', [], h2_form(), '/account/proposals');
    $id = (int) q_val('SELECT id FROM proposals WHERE user_id = ?', [$uid]);
    same([303, '/account/proposals/' . $id], [$s, $loc]);
    $p = q_one('SELECT * FROM proposals WHERE id = ?', [$id]);
    same(['submitted', $w['ikeja'], 150000000, 'Lagos', 'Nigeria'], [$p['status'], (int) $p['chapter_id'], (int) $p['cost_minor'], (string) $p['admin1_name'], (string) $p['country_name']], 'the member’s chapter; cost in minor units');
    same(site_currency(), $p['currency'], 'the chapter’s currency (the site’s when the chapter has none)');
    same('create', q_val("SELECT action FROM audit_log WHERE item_type = 'proposal' AND item_id = ?", [$id]));
    $show = g_page(Account\Proposals::class, 'show', '/account/proposals/' . $id, ['id' => (string) $id]);
    contains('Change your proposal', $show, 'editable while submitted');
    contains('Submitted', $show);
    // Another member: 404 for show and update.
    [$other] = h1_member($w['ikeja']);
    act_as($other);
    same(404, g5_status(static fn () => Account\Proposals::show(['id' => (string) $id])));
    same(404, g5_post(Account\Proposals::class, 'update', ['id' => (string) $id], h2_form(['title' => 'Hijack']), '/account/proposals/' . $id)[0]);
    same('Clean water for Ward 4', q_val('SELECT title FROM proposals WHERE id = ?', [$id]));
    // Edit while submitted: saved, still submitted.
    act_as($uid);
    g5_post(Account\Proposals::class, 'update', ['id' => (string) $id], h2_form(['title' => 'Clean water for Ward 4 and 5']), '/account/proposals/' . $id);
    same(['Clean water for Ward 4 and 5', 'submitted'], array_values(q_one('SELECT title, status FROM proposals WHERE id = ?', [$id])));
    // Under review: no edits (handler and model).
    $admin = fixture_admin('admin', ['proposals']);
    act_as($admin);
    same(null, proposal_decide($id, 'under_review', '', current_user()));
    act_as($uid);
    not_contains('Change your proposal', g_page(Account\Proposals::class, 'show', '/account/proposals/' . $id, ['id' => (string) $id]));
    g5_post(Account\Proposals::class, 'update', ['id' => (string) $id], h2_form(['title' => 'Too late']), '/account/proposals/' . $id);
    same('Clean water for Ward 4 and 5', q_val('SELECT title FROM proposals WHERE id = ?', [$id]));
    ok(proposal_update($id, current_user(), ['title' => 'x'], [], []) !== null);
    // More information needed: editable again, and saving sends it back as submitted.
    act_as($admin);
    same('Add a note telling the proposer what more you need.', proposal_decide($id, 'more_info', '  ', current_user()));
    same(null, proposal_decide($id, 'more_info', 'Please attach a quote.', current_user()));
    act_as($uid);
    $show = g_page(Account\Proposals::class, 'show', '/account/proposals/' . $id, ['id' => (string) $id]);
    contains('Please attach a quote.', $show);
    contains('Save and send back', $show);
    $user = current_user();
    $mids = h2_media(['pdf'], $uid);
    [$data] = proposal_validate(h2_form(['title' => 'Clean water for Ward 4 and 5']), proposal_submitter($user), q_one('SELECT * FROM proposals WHERE id = ?', [$id]));
    same(null, proposal_update($id, $user, $data, $mids, []));
    same('submitted', q_val('SELECT status FROM proposals WHERE id = ?', [$id]));
    same(1, attachments_count('proposal', $id));
    // Removing a file: only files of this proposal.
    $foreign = h2_proposal($other, [], ['png']);
    $foreignFile = (int) attachments_for('proposal', $foreign)[0]['id'];
    $mine = (int) attachments_for('proposal', $id)[0]['id'];
    same(null, proposal_update($id, $user, $data, [], [(string) $foreignFile, (string) $mine]));
    same(0, attachments_count('proposal', $id));
    same(1, attachments_count('proposal', $foreign), 'another proposal’s file is never removed');
    // Staff get the admin list; group accounts can propose; readers never.
    act_as(fixture_admin());
    same(303, g5_status(static fn () => Account\Proposals::index([])));
    act_as(null);
    e_reset();
});

test('H2 statuses: the move map, notes required for more information and declined, emails to reviewers and proposer, history', function (): void {
    h2_clean();
    $w = g5_world();
    h2_on();
    [$uid] = h1_member($w['ikeja']);
    $dir = capture_mail();
    try {
        $id = h2_proposal($uid);
        $toReviewers = captured($dir);
    } finally {
        mailer(null, true);
    }
    // Reviewers of Ikeja: the super admin and the Lagos chapter admin (all keys); not an unscoped admin without the key.
    $emails = implode("\n", $toReviewers);
    contains((string) q_val('SELECT email FROM users WHERE id = ?', [$w['super']]), $emails);
    contains((string) q_val('SELECT email FROM users WHERE id = ?', [$w['admin']]), $emails);
    contains('Project proposal: Clean water for Ward 4', $emails);
    $ghAdmin = fixture_admin('admin', ['proposals']);
    admin_chapters_set($ghAdmin, [$w['gh']]);
    same([], array_values(array_filter(workflow_reviewers('proposals', $w['ikeja']), static fn (array $u): bool => (int) $u['id'] === $ghAdmin)), 'not another chapter’s admin');

    act_as($w['super']);
    same('Add a note telling the proposer why the proposal is declined.', proposal_decide($id, 'declined', '', current_user()));
    same('Choose a status.', proposal_decide($id, 'maybe', '', current_user()));
    same('Keep the note to the proposer under 1,000 characters.', proposal_decide($id, 'approved', str_repeat('x', 1001), current_user()));
    $dir = capture_mail();
    try {
        same(null, proposal_decide($id, 'under_review', '', current_user()));
        ok(proposal_decide($id, 'submitted', '', current_user()) !== null, 'never back to submitted');
        same(null, proposal_internal_note($id, 'Check the borehole quote with Ade', current_user()));
        same(null, proposal_decide($id, 'approved', 'Well argued <b>proposal</b>.', current_user()));
        $mails = captured($dir);
    } finally {
        mailer(null, true);
    }
    same(2, count($mails), 'one email per status change, none for the internal note');
    contains('is now: Under review', $mails[0]);
    contains("“Clean water for Ward 4” is now: Approved", $mails[1]);
    contains('A note from us: Well argued <b>proposal</b>.', $mails[1]);
    not_contains('borehole quote', implode('', $mails));
    same(['submitted', 'under_review', 'under_review', 'approved'], array_column(workflow_history('proposal', $id), 'status_to'));
    act_as($uid);
    $own = g_page(Account\Proposals::class, 'show', '/account/proposals/' . $id, ['id' => (string) $id]);
    contains('Well argued &lt;b&gt;proposal&lt;/b&gt;.', $own, 'escaped');
    not_contains('borehole quote', $own, 'internal notes stay internal');
    not_contains((string) q_val('SELECT display_name FROM users WHERE id = ?', [$w['super']]), $own, 'no reviewer names');
    // Declined and approved can be reopened; approved with a project cannot.
    act_as($w['super']);
    same(['under_review'], proposal_moves(q_one('SELECT * FROM proposals WHERE id = ?', [$id])));
    act_as(null);
    e_reset();
});

test('H2 group accounts: a group proposes; its proposal belongs to the chapter of the place it chose (or none)', function (): void {
    h2_clean();
    $w = g5_world();
    h2_on();
    $guid = h2_group();
    act_as($guid);
    contains('Send a proposal', g_page(Account\Proposals::class, 'index', '/account/proposals'));
    $inLagos = h2_proposal($guid);
    same($w['lagos'], (int) q_val('SELECT chapter_id FROM proposals WHERE id = ?', [$inLagos]), 'Lagos State chapter from the place');
    $nowhere = h2_proposal($guid, ['pl_country' => 'KE', 'pl_state' => '', 'title' => 'Kenya idea']);
    same(null, q_val('SELECT chapter_id FROM proposals WHERE id = ?', [$nowhere]), 'no chapter for Kenya');
    act_as($w['admin']); // the Lagos chapter admin
    same([$inLagos], array_map('intval', array_column(proposal_admin_list(['status' => ''])['rows'], 'id')));
    act_as($w['super']);
    same(2, proposal_admin_list(['status' => ''])['total'], 'unscoped admins see both');
    same(1, proposal_admin_list(['status' => '', 'from' => 'group', 'q' => 'Kenya'])['total']);
    same('Harbour Builders', proposal_proposer(proposal_admin_find($inLagos)));
    // Readers and unverified accounts cannot propose.
    ok(proposal_submitter(['id' => 1, 'role' => 'reader', 'status' => 'active']) === null);
    act_as(null);
    e_reset();
});

test('H2 admin: list tabs and filters, CSV with the same filters, bell, sidebar and overview, delete removes files', function (): void {
    h2_clean();
    h2_on();
    [$uid] = h1_member();
    $a = h2_proposal($uid, ['title' => '=cmd|calc proposal'], ['pdf', 'png']);
    $b = h2_proposal($uid, ['title' => 'Library corner']);
    $admin = fixture_admin('admin', ['proposals']);
    act_as($admin);
    proposal_decide($b, 'declined', 'Not this year', current_user());
    same(1, proposal_new_count());
    same(['submitted' => 1, 'under_review' => 0, 'more_info' => 0, 'approved' => 0, 'declined' => 1], proposal_status_counts());
    $html = g_page(Admin\Proposals::class, 'index', '/admin/proposals');
    contains('=cmd|calc proposal', $html);
    not_contains('Library corner', $html, 'the Open tab');
    contains('Library corner', g_page(Admin\Proposals::class, 'index', '/admin/proposals', [], ['status' => 'declined']));
    $show = g_page(Admin\Proposals::class, 'show', '/admin/proposals/' . $a, ['id' => (string) $a]);
    contains('Budget plan.pdf', $show);
    contains('/attachments/', $show);
    contains('name="status" value="more_info"', $show);
    ob_start();
    request('GET', '/admin/proposals.csv', [], ['status' => 'all']);
    Admin\Proposals::csv([]);
    $out = (string) ob_get_clean();
    contains("'=cmd|calc proposal", $out, 'titles are made safe');
    contains('Library corner', $out);
    same('2 rows', q_val("SELECT summary FROM audit_log WHERE action = 'export' AND item_type = 'proposals' ORDER BY id DESC LIMIT 1"));
    same(2, count(proposal_csv_rows(['status' => 'submitted'])));
    $chrome = admin_chrome();
    same(1, $chrome['notification_detail']['proposals']);
    contains('1 new project proposal to review', $chrome['notification_label']);
    contains('"/admin/proposals","Proposals","sprout",1', e_flat(admin_nav(current_user())));
    contains('New project proposals', g_page(Admin\Dashboard::class, 'overview', '/admin'));
    // Decide through the handler: a refused move keeps the note for the form.
    [$s] = g5_post(Admin\Proposals::class, 'decide', ['id' => (string) $a], ['status' => 'declined', 'note' => ''], '/admin/proposals/' . $a . '/decide');
    same(303, $s);
    same('submitted', q_val('SELECT status FROM proposals WHERE id = ?', [$a]));
    g5_post(Admin\Proposals::class, 'decide', ['id' => (string) $a], ['status' => 'under_review', 'note' => ''], '/admin/proposals/' . $a . '/decide');
    same('under_review', q_val('SELECT status FROM proposals WHERE id = ?', [$a]));
    same('status', q_val("SELECT action FROM audit_log WHERE item_type = 'proposal' AND item_id = ? ORDER BY id DESC LIMIT 1", [$a]));
    // Delete: the record, its history and its files.
    $paths = array_map(static fn (array $x): string => BASE . '/storage/originals/' . media_find((int) $x['media_id'])['path'], attachments_for('proposal', $a));
    ok(is_file($paths[0]) && is_file($paths[1]));
    g5_post(Admin\Proposals::class, 'delete', ['id' => (string) $a], [], '/admin/proposals/' . $a . '/delete');
    same(null, q_val('SELECT id FROM proposals WHERE id = ?', [$a]));
    ok(!is_file($paths[0]) && !is_file($paths[1]), 'files deleted');
    same(0, (int) q_val("SELECT COUNT(*) FROM record_history WHERE record_type = 'proposal' AND record_id = ?", [$a]));
    // Without the permission: 403 and no bell.
    act_as(fixture_admin('admin', ['content']));
    same(403, g5_status(static fn () => Admin\Proposals::index([])));
    same(0, admin_chrome()['notification_detail']['proposals']);
    act_as(null);
    e_reset();
});

test('H2 projects: an approved proposal becomes a draft post in Projects, tagged to its chapter, linked both ways, once', function (): void {
    h2_clean();
    $w = g5_world();
    h2_on();
    [$uid] = h1_member($w['ikeja']);
    $id = h2_proposal($uid, ['problem' => "Line one <script>x</script>\n\nSecond paragraph"]);
    act_as($w['admin']); // Lagos chapter admin, all keys (content included)
    same([null, 'Only an approved proposal can become a project.'], proposal_make_project($id, current_user()));
    proposal_decide($id, 'approved', '', current_user());
    [$s, $loc] = g5_post(Admin\Proposals::class, 'project', ['id' => (string) $id], [], '/admin/proposals/' . $id . '/project');
    $postId = (int) q_val('SELECT project_post_id FROM proposals WHERE id = ?', [$id]);
    same([303, '/admin/posts/' . $postId . '/edit'], [$s, $loc]);
    $post = q_one('SELECT p.*, c.base FROM posts p JOIN categories c ON c.id = p.category_id WHERE p.id = ?', [$postId]);
    same(['draft', 'projects', $w['ikeja'], 'Clean water for Ward 4'], [$post['status'], $post['base'], (int) $post['chapter_id'], $post['title']]);
    contains('<h2>The need</h2>', (string) $post['body']);
    not_contains('<script>', (string) $post['body']);
    contains('Second paragraph', (string) $post['body']);
    same(proposal_for_post($postId)['id'], $id);
    $edit = g_page(Admin\Content::class, 'edit', '/admin/posts/' . $postId . '/edit', ['type' => 'posts', 'id' => (string) $postId]);
    contains('href="/admin/proposals/' . $id . '"', $edit, 'the post links back');
    same([null, 'A project was already made from this proposal.'], proposal_make_project($id, current_user()));
    same([], proposal_moves(q_one('SELECT * FROM proposals WHERE id = ?', [$id])), 'approved for good once a project exists');
    // Without the content permission: refused.
    $noContent = fixture_admin('admin', ['proposals']);
    act_as($noContent);
    $id2 = h2_proposal($uid, ['title' => 'Second']);
    proposal_decide($id2, 'approved', '', current_user());
    same(403, g5_post(Admin\Proposals::class, 'project', ['id' => (string) $id2], [], '/admin/proposals/' . $id2 . '/project')[0]);
    same(null, q_val('SELECT project_post_id FROM proposals WHERE id = ?', [$id2]));
    // Deleting the post frees the proposal (FK set null).
    q('DELETE FROM posts WHERE id = ?', [$postId]);
    same(null, q_val('SELECT project_post_id FROM proposals WHERE id = ?', [$id]));
    act_as(null);
    e_reset();
});

test('H2 scope: a chapter admin sees, decides, exports and downloads only their chapters’ proposals', function (): void {
    h2_clean();
    $w = g5_world();
    h2_on();
    [$uidIn] = h1_member($w['ikeja']);
    [$uidOut] = h1_member($w['gh']);
    [$uidNone] = h1_member(null);
    $in = h2_proposal($uidIn, ['title' => 'Ikeja idea'], ['pdf']);
    $out = h2_proposal($uidOut, ['title' => 'Accra idea', 'pl_country' => 'GH', 'pl_state' => ''], ['pdf']);
    $none = h2_proposal($uidNone, ['title' => 'Nowhere idea'], ['png']);
    act_as($w['admin']);
    same([$in], array_map('intval', array_column(proposal_admin_list(['status' => ''])['rows'], 'id')));
    same(1, proposal_new_count());
    $csv = json_encode(proposal_csv_rows(['status' => '']));
    contains('Ikeja idea', $csv);
    not_contains('Accra idea', $csv);
    not_contains('Nowhere idea', $csv);
    foreach ([$out, $none] as $id) {
        same(404, g5_status(static fn () => Admin\Proposals::show(['id' => (string) $id])), 'show');
        foreach (['decide' => ['status' => 'approved'], 'note' => ['internal_note' => 'x'], 'project' => [], 'delete' => []] as $m => $post) {
            same(404, g5_post(Admin\Proposals::class, $m, ['id' => (string) $id], $post, "/admin/proposals/$id/$m")[0], $m);
        }
        same('submitted', q_val('SELECT status FROM proposals WHERE id = ?', [$id]));
        $file = attachments_for('proposal', $id)[0];
        ok(!attachment_can_view($file, current_user()), 'another chapter’s file');
    }
    ok(attachment_can_view(attachments_for('proposal', $in)[0], current_user()), 'their chapter’s file');
    // Owners: their own files only; other members never.
    act_as($uidOut);
    ok(attachment_can_view(attachments_for('proposal', $out)[0], current_user()));
    ok(!attachment_can_view(attachments_for('proposal', $in)[0], current_user()));
    act_as(null);
    ok(!attachment_can_view(attachments_for('proposal', $in)[0], null), 'visitors');
    // With the feature off nobody downloads.
    act_as($uidIn);
    e_reset();
    ok(!attachment_can_view(attachments_for('proposal', $in)[0], current_user()));
    h2_on();
    // Routes.
    foreach (['/admin/proposals', '/admin/proposals.csv', '/admin/proposals/3', '/admin/proposals/3/decide', '/admin/proposals/3/note', '/admin/proposals/3/project', '/admin/proposals/3/delete'] as $p) {
        ok(scope_route_allowed($p), "allowed: $p");
    }
    act_as($w['admin']);
    g5_post(Admin\Proposals::class, 'decide', ['id' => (string) $in], ['status' => 'under_review'], '/admin/proposals/' . $in . '/decide');
    contains('Ikeja', (string) q_val("SELECT chapter FROM audit_log WHERE item_type = 'proposal' AND item_id = ? ORDER BY id DESC LIMIT 1", [$in]), 'the audit names the chapter');
    act_as(null);
    e_reset();
});

// ---- H3: reports -------------------------------------------------------------------------------------

test('H3 writers: Officers from their account for their own chapter, any admin from the admin area; others get 404', function (): void {
    h2_clean();
    $w = g5_world();
    h2_on();
    [$uid, $mid] = h1_member($w['ikeja']);
    act_as($uid);
    same(404, g5_status(static fn () => Account\Reports::index([])), 'not an officer, switch off');
    same(404, g5_status(static fn () => Account\Reports::create([])));
    not_contains('href="/account/reports"', g_page(Account\Proposals::class, 'index', '/account/proposals'), 'no menu link');
    q('UPDATE members SET officer = 1 WHERE id = ?', [$mid]);
    act_as($uid);
    same('officer', report_writer_kind(current_user()));
    $form = g_page(Account\Reports::class, 'create', '/account/reports/new');
    contains('Minutes of a meeting', $form);
    contains('Ikeja', $form, 'their chapter, shown');
    not_contains('name="chapter_id"', $form, 'no choice of chapter');
    contains('account-rt.js', $form, 'the editor');
    // Validation: future date, empty body, a chapter they try to force is ignored.
    [$s] = g5_post(Account\Reports::class, 'store', [], ['type_id' => '1', 'title' => 'x', 'activity_date' => '2999-01-01', 'body' => '<p> </p>'], '/account/reports');
    same(303, $s);
    $err = $_SESSION['old']['errors'] ?? [];
    ok(isset($err['activity_date'], $err['body']), json_encode($err));
    g5_post(Account\Reports::class, 'store', [], ['type_id' => '2', 'title' => 'Clean-up day', 'activity_date' => '2026-03-01', 'body' => '<p>Forty people came.</p><script>alert(1)</script>', 'chapter_id' => (string) $w['gh']], '/account/reports');
    $r = q_one('SELECT * FROM reports WHERE user_id = ?', [$uid]);
    same([$w['ikeja'], 'submitted', 'Activity report'], [(int) $r['chapter_id'], $r['status'], q_val('SELECT name FROM report_types WHERE id = ?', [(int) $r['type_id']])]);
    not_contains('<script>', (string) $r['body'], 'the body is sanitised');
    contains('Clean-up day', g_page(Account\Reports::class, 'index', '/account/reports'));
    // Group accounts: none.
    act_as(h2_group());
    same(404, g5_status(static fn () => Account\Reports::index([])));
    // Admin writers: an admin with no permission keys writes; a chapter admin must choose one of their chapters.
    $plain = fixture_admin('admin', []);
    act_as($plain);
    same('staff', report_writer_kind(current_user()));
    contains('None (the whole organisation)', g_page(Admin\Reports::class, 'create', '/admin/reports/new'));
    [$s, $loc] = g5_post(Admin\Reports::class, 'store', [], ['type_id' => '1', 'title' => 'AGM minutes', 'activity_date' => '2026-02-01', 'body' => '<p>Agreed.</p>', 'chapter_id' => ''], '/admin/reports/new');
    $staffReport = (int) q_val('SELECT id FROM reports WHERE user_id = ?', [$plain]);
    same([303, '/admin/reports/mine/' . $staffReport], [$s, $loc]);
    same(null, q_val('SELECT chapter_id FROM reports WHERE id = ?', [$staffReport]));
    same(403, g5_status(static fn () => Admin\Reports::index([])), 'reviewing needs the permission');
    contains('AGM minutes', g_page(Admin\Reports::class, 'mine', '/admin/reports/mine'));
    contains('"/admin/reports/mine","My reports"', e_flat(admin_nav(current_user())));
    act_as($w['admin']);
    [, $errors] = report_validate(['type_id' => '1', 'title' => 'x', 'activity_date' => '2026-02-01', 'body' => '<p>y</p>', 'chapter_id' => ''], current_user());
    ok(isset($errors['chapter_id']), 'a chapter admin must choose a chapter');
    [, $errors] = report_validate(['type_id' => '1', 'title' => 'x', 'activity_date' => '2026-02-01', 'body' => '<p>y</p>', 'chapter_id' => (string) $w['gh']], current_user());
    ok(isset($errors['chapter_id']), 'not another chapter');
    [, $errors] = report_validate(['type_id' => '1', 'title' => 'x', 'activity_date' => '2026-02-01', 'body' => '<p>y</p>', 'chapter_id' => (string) $w['ikeja']], current_user());
    same([], $errors, 'a chapter below theirs is fine');
    // A retired type is not offered and refused for new reports.
    q('UPDATE report_types SET is_active = 0 WHERE id = 4');
    [, $errors] = report_validate(['type_id' => '4', 'title' => 'x', 'activity_date' => '2026-02-01', 'body' => '<p>y</p>', 'chapter_id' => (string) $w['ikeja']], current_user());
    ok(isset($errors['type_id']));
    act_as(null);
    e_reset();
});

test('H3 decisions: acknowledge or return with a note, edits only while submitted or returned, emails, history', function (): void {
    h2_clean();
    $w = g5_world();
    h2_on();
    [$uid, $mid] = h1_member($w['ikeja']);
    q('UPDATE members SET officer = 1 WHERE id = ?', [$mid]);
    $id = h2_report($uid, [], ['pdf']);
    act_as($w['super']);
    same(1, report_new_count());
    contains('1 report to acknowledge', admin_chrome()['notification_label']);
    $show = g_page(Admin\Reports::class, 'show', '/admin/reports/' . $id, ['id' => (string) $id]);
    contains('We met and agreed the budget.', $show);
    contains('Budget plan.pdf', $show);
    contains('Officer', $show);
    same('Add a note saying what should change.', report_decide($id, 'returned', '', current_user()));
    $dir = capture_mail();
    try {
        same(null, report_decide($id, 'returned', 'Please add who attended.', current_user()));
        $mails = captured($dir);
    } finally {
        mailer(null, true);
    }
    contains("“March committee minutes” is now: Returned for changes", $mails[0]);
    contains('/account/reports/' . $id, $mails[0]);
    act_as($uid);
    $mine = g_page(Account\Reports::class, 'show', '/account/reports/' . $id, ['id' => (string) $id]);
    contains('Please add who attended.', $mine);
    contains('Save and send again', $mine);
    g5_post(Account\Reports::class, 'update', ['id' => (string) $id], ['type_id' => '1', 'title' => 'March committee minutes', 'activity_date' => '2026-03-04', 'body' => '<p>Attended: 12.</p>', 'remove' => [(string) attachments_for('report', $id)[0]['id']]], '/account/reports/' . $id);
    same(['submitted', '<p>Attended: 12.</p>'], array_values(q_one('SELECT status, body FROM reports WHERE id = ?', [$id])));
    same(0, attachments_count('report', $id), 'the ticked file was removed');
    act_as($w['super']);
    same(null, report_decide($id, 'acknowledged', '', current_user()));
    ok(report_decide($id, 'acknowledged', '', current_user()) !== null, 'already acknowledged');
    act_as($uid);
    not_contains('Save changes', g_page(Account\Reports::class, 'show', '/account/reports/' . $id, ['id' => (string) $id]), 'no edits once acknowledged');
    same('This report was acknowledged, so it can no longer be changed.', report_update($id, current_user(), ['title' => 'x'], [], []));
    same(['submitted', 'returned', 'submitted', 'acknowledged'], array_column(workflow_history('report', $id), 'status_to'));
    // Another Officer cannot read or change it.
    [$other, $otherMid] = h1_member($w['ikeja']);
    q('UPDATE members SET officer = 1 WHERE id = ?', [$otherMid]);
    act_as($other);
    same(404, g5_status(static fn () => Account\Reports::show(['id' => (string) $id])));
    same(404, g5_post(Account\Reports::class, 'update', ['id' => (string) $id], ['title' => 'x'], '/account/reports/' . $id)[0]);
    act_as(null);
    e_reset();
});

test('H3 admin list: filters by type, chapter, status and date; CSV; types managed; chapter admins see and download their chapters’ only', function (): void {
    h2_clean();
    $w = g5_world();
    h2_on();
    [$uidIn, $midIn] = h1_member($w['ikeja']);
    [$uidOut, $midOut] = h1_member($w['gh']);
    q('UPDATE members SET officer = 1 WHERE id IN (?, ?)', [$midIn, $midOut]);
    $in = h2_report($uidIn, ['title' => 'Ikeja minutes', 'activity_date' => '2026-01-10'], ['pdf']);
    $in2 = h2_report($uidIn, ['title' => '=Ikeja money', 'type_id' => '4', 'activity_date' => '2026-02-10']);
    $out = h2_report($uidOut, ['title' => 'Accra minutes'], ['png']);
    act_as($w['super']);
    same(3, report_admin_list(['status' => ''])['total']);
    same(1, report_admin_list(['status' => '', 'type' => 4])['total']);
    same(2, report_admin_list(['status' => '', 'chapter' => $w['lagos']])['total']);
    same(1, report_admin_list(['status' => '', 'from' => '2026-02-01', 'to' => '2026-02-28'])['total']);
    ob_start();
    request('GET', '/admin/reports.csv', [], ['status' => 'all']);
    Admin\Reports::csv([]);
    $csv = (string) ob_get_clean();
    contains("'=Ikeja money", $csv);
    contains('Accra minutes', $csv);
    // Types: add, retire, delete only when unused.
    g5_post(Admin\Reports::class, 'storeType', [], ['name' => 'Audit report', 'is_active' => '1', 'sort' => '50'], '/admin/reports/types');
    $t = (int) q_val("SELECT id FROM report_types WHERE name = 'Audit report'");
    ok($t > 0);
    g5_post(Admin\Reports::class, 'deleteType', ['id' => '4'], [], '/admin/reports/types/4/delete');
    ok(report_type(4) !== null, 'used types stay');
    g5_post(Admin\Reports::class, 'deleteType', ['id' => (string) $t], [], "/admin/reports/types/$t/delete");
    same(null, report_type($t));
    // Chapter admin (Lagos): their chapters only, everywhere.
    act_as($w['admin']);
    same([$in2, $in], array_map('intval', array_column(report_admin_list(['status' => ''])['rows'], 'id')));
    same(2, report_new_count());
    not_contains('Accra minutes', json_encode(report_csv_rows(['status' => ''])));
    request('GET', '/admin/reports/' . $out);
    same(404, g5_status(static fn () => Admin\Reports::show(['id' => (string) $out])));
    same(404, g5_post(Admin\Reports::class, 'decide', ['id' => (string) $out], ['status' => 'acknowledged'], "/admin/reports/$out/decide")[0]);
    same(404, g5_post(Admin\Reports::class, 'delete', ['id' => (string) $out], [], "/admin/reports/$out/delete")[0]);
    same('submitted', q_val('SELECT status FROM reports WHERE id = ?', [$out]));
    ok(!attachment_can_view(attachments_for('report', $out)[0], current_user()), 'another chapter’s report file');
    ok(attachment_can_view(attachments_for('report', $in)[0], current_user()));
    foreach (['/admin/reports', '/admin/reports.csv', '/admin/reports/new', '/admin/reports/mine', '/admin/reports/mine/3', '/admin/reports/3', '/admin/reports/3/decide', '/admin/reports/3/delete'] as $p) {
        ok(scope_route_allowed($p), "allowed: $p");
    }
    foreach (['/admin/reports/types', '/admin/reports/types/3', '/admin/reports/types/3/delete', '/admin/settings/reports'] as $p) {
        ok(!scope_route_allowed($p), "global: $p");
    }
    not_contains('"/admin/reports/types"', e_flat(admin_nav(current_user())));
    act_as(null);
    e_reset();
});

test('H3 members’ switch: members of a chapter read its acknowledged reports (and files) only when the owner allows it; never visitors', function (): void {
    h2_clean();
    $w = g5_world();
    h2_on();
    [$officer, $officerMid] = h1_member($w['lagos']);
    q('UPDATE members SET officer = 1 WHERE id = ?', [$officerMid]);
    $id = h2_report($officer, ['title' => 'Lagos AGM'], ['pdf']);
    [$reader] = h1_member($w['ikeja']); // a local chapter below Lagos State
    [$outsider] = h1_member($w['gh']);
    $file = attachments_for('report', $id)[0];
    act_as($reader);
    ok(!report_can_view_id($id, current_user()), 'switch off');
    reports_set_ack($id, $w['super']);
    act_as($reader);
    ok(!report_can_view_id($id, current_user()), 'still off');
    setting_set('reports.members_see', true);
    ok(report_can_view_id($id, current_user()) && attachment_can_view($file, current_user()), 'a member of a chapter below');
    contains('Lagos AGM', g_page(Account\Reports::class, 'index', '/account/reports'));
    contains('Lagos AGM', g_page(Account\Reports::class, 'show', '/account/reports/' . $id, ['id' => (string) $id]));
    $page = g_page(Site\Chapters::class, 'show', '/chapters/' . q_val('SELECT slug FROM branches WHERE id = ?', [$w['lagos']]), ['slug' => (string) q_val('SELECT slug FROM branches WHERE id = ?', [$w['lagos']])]);
    contains('Lagos AGM', $page, 'the chapter page lists it for its members');
    act_as($outsider);
    ok(!report_can_view_id($id, current_user()) && !attachment_can_view($file, current_user()), 'another chapter’s member');
    act_as(null);
    $page = g_page(Site\Chapters::class, 'show', '/chapters/x', ['slug' => (string) q_val('SELECT slug FROM branches WHERE id = ?', [$w['lagos']])]);
    not_contains('Lagos AGM', $page, 'never public');
    // Returned reports are never shown to members.
    act_as($w['super']);
    report_decide($id, 'returned', 'Fix it', current_user());
    act_as($reader);
    ok(!report_can_view_id($id, current_user()));
    // Settings: super admins only.
    act_as($w['admin']);
    same(403, g5_status(static fn () => Admin\Reports::settings([])));
    act_as($w['super']);
    g5_post(Admin\Reports::class, 'saveSettings', [], [], '/admin/settings/reports');
    ok(!reports_members_see());
    act_as(null);
    e_reset();
});

function reports_set_ack(int $id, int $adminId): void
{
    act_as($adminId);
    same(null, report_decide($id, 'acknowledged', '', current_user()));
}

test('H2/H3 privacy: the data export lists proposals and reports; deleting the account deletes them, their history and their files', function (): void {
    h2_clean();
    $w = g5_world();
    h2_on();
    [$uid, $mid] = h1_member($w['ikeja']);
    q('UPDATE members SET officer = 1 WHERE id = ?', [$mid]);
    $p = h2_proposal($uid, [], ['pdf', 'png']);
    $r = h2_report($uid, [], ['pdf']);
    act_as($w['super']);
    proposal_internal_note($p, 'Secret reviewer note', current_user());
    $export = member_export($uid);
    same('Clean water for Ward 4', $export['project_proposals'][0]['title']);
    same(['Budget plan.pdf', 'Site photo.png'], $export['project_proposals'][0]['files']);
    not_contains('Secret reviewer note', json_encode($export), 'internal notes are not exported');
    same('March committee minutes', $export['reports'][0]['title']);
    $files = array_map(static fn (array $a): string => BASE . '/storage/originals/' . media_find((int) $a['media_id'])['path'], array_merge(attachments_for('proposal', $p), attachments_for('report', $r)));
    same(3, count(array_filter($files, 'is_file')));
    ok(account_delete($uid));
    same(0, (int) q_val('SELECT COUNT(*) FROM proposals WHERE id = ?', [$p]));
    same(0, (int) q_val('SELECT COUNT(*) FROM reports WHERE id = ?', [$r]));
    same(0, (int) q_val("SELECT COUNT(*) FROM record_history WHERE (record_type = 'proposal' AND record_id = ?) OR (record_type = 'report' AND record_id = ?)", [$p, $r]));
    same(0, (int) q_val("SELECT COUNT(*) FROM record_attachments WHERE (record_type = 'proposal' AND record_id = ?) OR (record_type = 'report' AND record_id = ?)", [$p, $r]));
    same(0, count(array_filter($files, 'is_file')), 'the files are gone');
    // A staff writer's reports stay when the account goes (the organisation's record).
    $staff = fixture_admin('admin', []);
    $sr = h2_report($staff, ['chapter_id' => '']);
    q('DELETE FROM users WHERE id = ?', [$staff]);
    same(null, q_val('SELECT user_id FROM reports WHERE id = ?', [$sr]));
    ok(q_val('SELECT author_name FROM reports WHERE id = ?', [$sr]) !== '');
    act_as(null);
    e_reset();
});
