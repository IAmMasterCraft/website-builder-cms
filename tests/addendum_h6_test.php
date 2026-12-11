<?php
declare(strict_types=1);

// Addendum H stage 4: expense claims (H6). Uses helpers of addendum_h2_test.php
// (h2_file, h2_media, h2_group), addendum_h1_test.php (h1_member),
// addendum_g5_test.php (g5_status, g5_post), addendum_g_test.php (g_reset,
// g_chapter, G_LAGOS), addendum_e_test.php (e_reset) and profile_test.php
// (capture_mail, captured).

use Core\HttpException;

const H6_ACCOUNT = '30117722993';
const H6_IBAN = 'GB33BUKB20201555555555';

function h6_on(array $settings = []): void
{
    setting_set('features', ['expenses' => true] + kind_default_features('charity'));
    setting_set('expenses', $settings);
}

function h6_clean(): void
{
    foreach (q_all("SELECT * FROM record_attachments WHERE record_type = 'expense_claim'") as $a) {
        attachment_delete($a);
    }
    q('DELETE FROM expense_claims');
    q("DELETE FROM record_history WHERE record_type = 'expense_claim'");
    setting_set('expenses', []);
    q("DELETE FROM rate_hits WHERE bucket LIKE 'expense-send:%'");
}

/**
 * Chapters with currencies (site GBP): Nigeria (NGN) > Lagos State, Ghana
 * (GHS), and a chapter admin for Lagos State with every key.
 */
function h6_world(): array
{
    h6_clean();
    g_reset();
    setting_set('payments', ['currency' => 'GBP']);
    $w = ['super' => fixture_admin()];
    act_as($w['super']);
    $w['ng'] = g_chapter('Nigeria', 'national', ['country' => 'NG'], ['currency' => 'NGN']);
    $w['lagos'] = g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['parent_id' => (string) $w['ng']]);
    $w['gh'] = g_chapter('Ghana', 'national', ['country' => 'GH'], ['currency' => 'GHS']);
    $w['admin'] = fixture_admin('admin', array_keys(admin_permissions()));
    admin_chapters_set($w['admin'], [$w['lagos']]);
    $w['treasurer'] = fixture_admin('admin', ['expenses']);
    act_as(null);
    return $w;
}

/** An active Officer in a chapter: [user id, member id]. */
function h6_officer(?int $chapter, string $first = 'Ada', string $last = 'Okafor'): array
{
    [$uid, $mid] = h1_member($chapter);
    q('UPDATE members SET officer = 1, first_name = ?, last_name = ? WHERE id = ?', [$first, $last, $mid]);
    q('UPDATE users SET display_name = ? WHERE id = ?', [$first . ' ' . $last, $uid]);
    return [$uid, $mid];
}

function h6_user(int $uid): array
{
    act_as($uid);
    return current_user();
}

/** A valid claim form. */
function h6_form(array $over = []): array
{
    return $over + [
        'title' => 'Training day in Ikeja', 'details' => 'Venue and lunch for 20 volunteers.',
        'items' => [['description' => 'Hall hire', 'unit' => '150.50', 'qty' => '2'], ['description' => 'Lunch packs', 'unit' => '3.33', 'qty' => '2.5', 'total' => '999999']],
        'total_minor' => '1', 'total' => '1',
        'bank_account_name' => 'Ada Okafor', 'bank_name' => 'First Harbour Bank', 'bank_account_number' => H6_ACCOUNT, 'bank_other' => 'IBAN ' . H6_IBAN,
    ];
}

/** Make a claim through the model as this user. @return int id */
function h6_claim(int $uid, array $over = [], array $files = []): int
{
    $user = h6_user($uid);
    [$data, $errors] = expense_validate(h6_form($over), $user);
    same([], $errors, 'claim form');
    return expense_create($user, $data, $files !== [] ? h2_media($files, $uid) : []);
}

function h6_row(int $id): array
{
    return q_one('SELECT * FROM expense_claims WHERE id = ?', [$id]);
}

function h6_admin(int $uid): array
{
    return h6_user($uid);
}

test('H6 migration 043: expense claims and their lines', function (): void {
    foreach (['expense_claims', 'expense_claim_items'] as $t) {
        ok(q_val('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]) !== null, $t);
    }
    foreach (['user_id', 'claimant_name', 'claimant_kind', 'chapter_id', 'currency', 'total_minor', 'bank_sealed', 'bank_blanked_at', 'status', 'paid_on', 'payment_reference'] as $col) {
        ok(q_val("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_claims' AND COLUMN_NAME = ?", [$col]) !== null, $col);
    }
    same('SET NULL', (string) q_val("SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_expense_claims_user'"), 'paid claims outlive the account');
});

test('H6 feature: expenses is off for every kind, needs membership, owns its paths, permission and emails; the privacy cron always runs', function (): void {
    foreach (array_keys(site_kinds()) as $kind) {
        ok(!kind_default_features($kind)['expenses'], "off for $kind");
    }
    e_reset();
    foreach (['/account/expenses', '/account/expenses/new', '/admin/expenses', '/admin/expenses.csv', '/admin/expenses/mine', '/admin/expenses/new', '/admin/settings/expenses'] as $p) {
        same(404, throws(HttpException::class, static fn () => feature_guard($p))->status, $p);
    }
    ok(!permission_available('expenses') && !email_template_available('expense_new') && !email_template_available('expense_status'));
    ok(isset(cron_jobs()['expense_privacy']), 'bank details are blanked even while the feature is off');
    h6_on();
    feature_guard('/account/expenses');
    ok(permission_available('expenses') && email_template_available('expense_status'));
    ok(isset(admin_permissions()['expenses']) && in_array('expenses', SCOPED_PERMISSIONS, true), 'chapter admins keep the key');
    setting_set('features', ['membership' => false, 'expenses' => true] + kind_default_features('charity'));
    ok(!feature_on('expenses'), 'needs membership');
    e_reset();
});

test('H6 claimants: Officers and admins; groups only with the owner’s switch; nobody else', function (): void {
    $w = h6_world();
    h6_on();
    [$officer] = h6_officer($w['lagos']);
    [$plain] = h1_member($w['lagos']);
    $group = h2_group('Harbour Builders');
    same('officer', expense_claimant_kind(h6_user($officer)));
    same(null, expense_claimant_kind(h6_user($plain)));
    same('staff', expense_claimant_kind(h6_user($w['admin'])));
    same('staff', expense_claimant_kind(h6_user($w['super'])));
    same(null, expense_claimant_kind(h6_user($group)), 'groups: off by default');
    h6_on(['partners' => true]);
    same('group', expense_claimant_kind(h6_user($group)));
    q("UPDATE users SET status = 'suspended' WHERE id = ?", [$officer]);
    same(null, expense_claimant_kind(q_one('SELECT * FROM users WHERE id = ?', [$officer])));
    // Chapters offered: Officer fixed, chapter admin one of theirs, whole-site admins and groups any or none.
    q("UPDATE users SET status = 'active' WHERE id = ?", [$officer]);
    same([[(string) $w['lagos'] => 'Lagos State'], false, $w['lagos']], expense_chapter_choices(h6_user($officer)));
    [$opts, $req] = expense_chapter_choices(h6_user($w['admin']));
    ok($req && isset($opts[(string) $w['lagos']]) && !isset($opts[(string) $w['gh']]) && !isset($opts['']));
    [$opts, $req] = expense_chapter_choices(h6_user($w['super']));
    ok(!$req && isset($opts['']) && isset($opts[(string) $w['gh']]));
    [$opts] = expense_chapter_choices(h6_user($group));
    ok(isset($opts['']) && isset($opts[(string) $w['gh']]));
    h6_clean();
    e_reset();
});

test('H6 totals are computed on the server in minor units of the chapter’s currency; typed totals are ignored', function (): void {
    $w = h6_world();
    h6_on();
    [$officer] = h6_officer($w['lagos']);
    $id = h6_claim($officer);
    $c = h6_row($id);
    same('NGN', $c['currency'], 'Lagos State uses Nigeria’s currency (G9)');
    $items = expense_items($id);
    same([30100, 833], array_map(static fn (array $i): int => (int) $i['total_minor'], $items), '150.50 x 2 and 3.33 x 2.5 = 8.325, rounded half up');
    same(30933, (int) $c['total_minor'], 'the posted total (1) and a line “total” (999999) are ignored');
    same('2.5', expense_quantity_text((string) $items[1]['quantity']));
    // The site's currency for no chapter, the chapter's for Ghana; a zero-decimal currency refuses decimals.
    $none = h6_claim($w['super'], ['chapter_id' => '']);
    same(['GBP', null], [h6_row($none)['currency'], h6_row($none)['chapter_id']]);
    $gh = h6_claim($w['super'], ['chapter_id' => (string) $w['gh']]);
    same('GHS', h6_row($gh)['currency']);
    $user = h6_user($w['super']);
    [, $errors] = expense_validate(h6_form(['items' => [['description' => 'Bus', 'unit' => '-5', 'qty' => '1'], ['description' => '', 'unit' => '3', 'qty' => '1'], ['description' => 'Tea', 'unit' => '2', 'qty' => '0']]]), $user);
    contains('Check lines 1, 2, 3', $errors['items']);
    [, $errors] = expense_validate(h6_form(['items' => [['description' => '', 'unit' => '', 'qty' => '']]]), $user);
    contains('at least one line', $errors['items']);
    [, $errors] = expense_validate(h6_form(['items' => array_fill(0, 31, ['description' => 'x', 'unit' => '1', 'qty' => '1'])]), $user);
    contains('up to 30 lines', $errors['items']);
    [$d, $errors] = expense_validate(h6_form(['items' => [['description' => 'Bus fare', 'unit' => '7', 'qty' => '']]]), $user);
    same([], $errors);
    same([700], array_column($d['lines'], 'total_minor'), 'an empty quantity means one');
    same(null, expense_quantity_parse('0'));
    same(null, expense_quantity_parse('1.234'));
    same(1_000_000, expense_quantity_parse('10000'));
    same(null, expense_quantity_parse('10000.01'));
    // The largest unit times the largest quantity still fits in 64 bits.
    same(intdiv(EXPENSE_UNIT_MAX * EXPENSE_QTY_MAX + 50, 100), expense_line_total(EXPENSE_UNIT_MAX, EXPENSE_QTY_MAX));
    // Bank details: account name and either bank + number or other details.
    [, $errors] = expense_validate(h6_form(['bank_account_name' => '', 'bank_name' => '', 'bank_account_number' => '', 'bank_other' => '']), $user);
    ok(isset($errors['bank_account_name'], $errors['bank_account_number']));
    [, $errors] = expense_validate(h6_form(['bank_name' => '', 'bank_account_number' => '']), $user);
    ok(!isset($errors['bank_account_number']), 'other details alone are enough');
    [, $errors] = expense_validate(h6_form(['bank_account_number' => '12<script>']), $user);
    ok(isset($errors['bank_account_number']));
    h6_clean();
    e_reset();
});

test('H6 statuses: question and answer, approve, pay with date and reference, decline with a note; edits and withdrawal before approval only', function (): void {
    $w = h6_world();
    h6_on();
    [$officer] = h6_officer($w['lagos']);
    $id = h6_claim($officer);
    $t = h6_admin($w['treasurer']);
    same('Write the question for the claimant.', expense_decide($id, 'queried', '  ', $t));
    same(null, expense_decide($id, 'queried', 'Which venue was it?', $t));
    same('queried', h6_row($id)['status']);
    same('The claim is already question asked.', expense_decide($id, 'paid', '', $t, ['paid_on' => '2026-01-01', 'reference' => 'X']));
    // The claimant answers: required, then back to submitted with the answer in the owner's history.
    $user = h6_user($officer);
    [$data] = expense_validate(h6_form(), $user, h6_row($id));
    same('Answer the question before sending the claim back.', expense_update($id, $user, $data, [], [], ''));
    same(null, expense_update($id, $user, $data, [], [], 'The parish hall on Allen Avenue.'));
    $c = h6_row($id);
    same(['submitted', ''], [$c['status'], $c['admin_note']]);
    $own = workflow_history_for_owner('expense_claim', $id, $officer);
    same(['submitted', 'queried', 'submitted'], array_column($own, 'status_to'));
    same(['Which venue was it?', 'The parish hall on Allen Avenue.'], [$own[1]['note'], $own[2]['note']]);
    same('You', $own[2]['by']);
    // Approve, then pay: the date and the reference are required.
    same(null, expense_decide($id, 'approved', '', $t));
    [$data] = expense_validate(h6_form(), $user, h6_row($id));
    contains('can no longer be changed', (string) expense_update($id, $user, $data, [], []));
    contains('can no longer be withdrawn', (string) expense_withdraw($id, $user));
    same('Enter the date the claim was paid.', expense_decide($id, 'paid', '', $t, ['paid_on' => '', 'reference' => 'TRF-1']));
    same('The payment date cannot be in the future.', expense_decide($id, 'paid', '', $t, ['paid_on' => '2999-01-01', 'reference' => 'TRF-1']));
    contains('Enter the payment reference', (string) expense_decide($id, 'paid', '', $t, ['paid_on' => '2026-02-01', 'reference' => ' ']));
    same(null, expense_decide($id, 'paid', '', $t, ['paid_on' => '2026-02-01', 'reference' => 'TRF-1']));
    $c = h6_row($id);
    same(['paid', '2026-02-01', 'TRF-1', $w['treasurer']], [$c['status'], $c['paid_on'], $c['payment_reference'], (int) $c['paid_by']]);
    ok($c['bank_sealed'] !== null, 'kept until the blanking period ends');
    same('The claim is already paid.', expense_decide($id, 'declined', 'No', $t));
    // Decline needs a note; the bank details go at once.
    $id2 = h6_claim($officer);
    same('Add a note saying why the claim is declined.', expense_decide($id2, 'declined', '', $t));
    same(null, expense_decide($id2, 'declined', 'Not agreed in advance.', $t));
    $c2 = h6_row($id2);
    ok($c2['bank_sealed'] === null && $c2['bank_blanked_at'] !== null && expense_bank($c2) === null);
    // Withdraw before approval: bank details go at once; withdrawn is final.
    $id3 = h6_claim($officer);
    same(null, expense_withdraw($id3, h6_user($officer)));
    ok(h6_row($id3)['bank_sealed'] === null);
    same('The claim is already withdrawn.', expense_decide($id3, 'approved', '', h6_admin($w['treasurer'])));
    // Someone else's claim is not theirs to change.
    [$other] = h6_officer($w['lagos'], 'Bola', 'Ade');
    $id4 = h6_claim($officer);
    same('This claim no longer exists.', expense_withdraw($id4, h6_user($other)));
    same(null, expense_own($id4, $other));
    h6_clean();
    e_reset();
});

test('H6 an admin cannot approve, pay or otherwise decide their own claim', function (): void {
    $w = h6_world();
    h6_on();
    $id = h6_claim($w['treasurer'], ['chapter_id' => '']);
    $self = h6_admin($w['treasurer']);
    contains('another admin has to approve it', (string) expense_decide($id, 'approved', '', $self));
    contains('another admin has to handle it', (string) expense_decide($id, 'queried', 'Hmm?', $self));
    same('submitted', h6_row($id)['status']);
    same(null, expense_decide($id, 'approved', '', h6_admin($w['super'])));
    contains('another admin has to pay it', (string) expense_decide($id, 'paid', '', $self, ['paid_on' => '2026-01-02', 'reference' => 'R1']));
    same(null, expense_decide($id, 'paid', '', h6_admin($w['super']), ['paid_on' => '2026-01-02', 'reference' => 'R1']));
    // Their own claim does not count in their bell; it counts for the others.
    $id2 = h6_claim($w['treasurer'], ['chapter_id' => '']);
    same(0, expense_waiting_count(h6_admin($w['treasurer'])));
    same(1, expense_waiting_count(h6_admin($w['super'])));
    // The handler screen shows the refusal instead of the decision form.
    act_as($w['treasurer']);
    [$status, $html] = [200, g_page(\Admin\Expenses::class, 'show', '/admin/expenses/' . $id2, ['id' => (string) $id2])];
    contains('You made this claim, so another admin', $html);
    not_contains('action="/admin/expenses/' . $id2 . '/decide"', $html);
    [$s] = g5_post(\Admin\Expenses::class, 'decide', ['id' => (string) $id2], ['seen' => expense_fingerprint($id2), 'status' => 'approved'], '/admin/expenses/' . $id2 . '/decide');
    same([303, 'submitted'], [$s, h6_row($id2)['status']]);
    h6_clean();
    e_reset();
});

test('H6 paid and outstanding totals per currency are never added across currencies; the CSV matches', function (): void {
    $w = h6_world();
    h6_on();
    $one = static fn (string $unit): array => ['items' => [['description' => 'Item', 'unit' => $unit, 'qty' => '1']]];
    $ng = h6_claim($w['super'], ['chapter_id' => (string) $w['lagos']] + $one('5000'));
    $ng2 = h6_claim($w['super'], ['chapter_id' => (string) $w['ng']] + $one('2500.50'));
    $gh = h6_claim($w['super'], ['chapter_id' => (string) $w['gh']] + $one('40'));
    $gb = h6_claim($w['super'], ['chapter_id' => ''] + $one('12.25'));
    $gbDeclined = h6_claim($w['super'], ['chapter_id' => ''] + $one('99'));
    $t = h6_admin($w['treasurer']);
    expense_decide($ng, 'approved', '', $t);
    expense_decide($ng, 'paid', '', $t, ['paid_on' => '2026-03-01', 'reference' => 'N1']);
    expense_decide($gh, 'approved', '', $t);
    expense_decide($gbDeclined, 'declined', 'Duplicate', $t);
    act_as($w['treasurer']);
    $tot = expense_totals();
    same(['NGN' => 500000], $tot['paid']);
    same(['GBP' => 1225, 'GHS' => 4000, 'NGN' => 250050], $tot['outstanding'], 'site currency first, then by code; declined left out; nothing summed across currencies');
    contains('£12.25', money_totals_html($tot['outstanding']));
    contains('₦2,500.50', money_totals_html($tot['outstanding']));
    // A chapter filter narrows the totals (Nigeria and the chapters below it).
    same(['paid' => ['NGN' => 500000], 'outstanding' => ['NGN' => 250050]], expense_totals(['chapter' => (string) $w['ng']]));
    // The chapter admin's totals hold only Lagos State.
    act_as($w['admin']);
    same(['paid' => ['NGN' => 500000], 'outstanding' => []], expense_totals());
    // The CSV: one row per claim with its own currency, amounts as typed in that currency.
    act_as($w['treasurer']);
    $rows = expense_csv_rows(['status' => '']);
    same(6, count($rows));
    $byId = [];
    foreach (array_slice($rows, 1) as $r) {
        $byId[(int) $r[0]] = $r;
    }
    same(['NGN', '5000.00', 'Paid'], [$byId[$ng][5], $byId[$ng][6], $byId[$ng][7]]);
    same(['GHS', '40.00'], [$byId[$gh][5], $byId[$gh][6]]);
    $sum = [];
    foreach (array_slice($rows, 1) as $r) {
        if (in_array($r[7], ['Submitted', 'Question asked', 'Approved'], true)) {
            money_add($sum, $r[5], (int) money_parse($r[6], $r[5]));
        }
    }
    same(money_sorted($sum), $tot['outstanding'] ?? expense_totals()['outstanding']);
    h6_clean();
    e_reset();
});

test('H6 chapter scope: a chapter admin sees, counts, decides and downloads only their chapters’ claims', function (): void {
    $w = h6_world();
    h6_on();
    [$officerIn] = h6_officer($w['lagos']);
    [$officerOut] = h6_officer($w['gh'], 'Kofi', 'Mensah');
    $in = h6_claim($officerIn, [], ['pdf']);
    $out = h6_claim($officerOut, [], ['pdf']);
    $whole = h6_claim($w['super'], ['chapter_id' => '']);
    act_as($w['admin']);
    $list = expense_admin_list([]);
    same([$in], array_map(static fn (array $r): int => (int) $r['id'], $list['rows']));
    same(1, expense_waiting_count());
    same([(string) $officerIn => 'Ada Okafor'], expense_claimant_options());
    same(404, throws(HttpException::class, static fn () => expense_admin_find($out))->status);
    same(404, throws(HttpException::class, static fn () => expense_admin_find($whole))->status, 'whole-organisation claims are for unscoped admins');
    $admin = current_user();
    ok(attachment_can_view(attachments_for('expense_claim', $in)[0], $admin));
    ok(!attachment_can_view(attachments_for('expense_claim', $out)[0], $admin), 'another chapter’s receipt');
    same(404, g5_status(static fn () => \Admin\Expenses::show(['id' => (string) $out])));
    [$s] = g5_post(\Admin\Expenses::class, 'decide', ['id' => (string) $out], ['seen' => expense_fingerprint($out), 'status' => 'approved'], '/admin/expenses/' . $out . '/decide');
    same([404, 'submitted'], [$s, h6_row($out)['status']]);
    [$s] = g5_post(\Admin\Expenses::class, 'decide', ['id' => (string) $in], ['seen' => expense_fingerprint($in), 'status' => 'approved'], '/admin/expenses/' . $in . '/decide');
    same([303, 'approved'], [$s, h6_row($in)['status']]);
    // CSV in scope only.
    $csv = implode("\n", array_map(static fn (array $r): string => implode(',', $r), expense_csv_rows(['status' => ''])));
    contains('Ada Okafor', $csv);
    not_contains('Kofi Mensah', $csv);
    // Route allow-list: the list, CSV, a claim, decide, delete, their own claims; never the settings.
    foreach (['/admin/expenses', '/admin/expenses.csv', '/admin/expenses/5', '/admin/expenses/5/decide', '/admin/expenses/5/delete', '/admin/expenses/new', '/admin/expenses/mine', '/admin/expenses/mine/5', '/admin/expenses/mine/5/withdraw'] as $p) {
        ok(scope_route_allowed($p), $p);
    }
    ok(!scope_route_allowed('/admin/settings/expenses'));
    // Claimants never see other people's claims; members without the key never see the admin screens.
    ok(!expense_can_view(h6_row($out), h6_user($officerIn)));
    ok(expense_can_view(h6_row($in), h6_user($officerIn)));
    $noKey = fixture_admin('admin', ['content']);
    ok(!expense_can_view(h6_row($in), h6_user($noKey)));
    h6_clean();
    e_reset();
});

test('H6 bank details never leak into history, emails, CSV, audit or remembered form input; notes repeating them are refused', function (): void {
    $w = h6_world();
    h6_on();
    [$officer] = h6_officer($w['lagos']);
    $dir = capture_mail();
    try {
        act_as($officer);
        request('POST', '/account/expenses', h6_form() + ['_csrf' => csrf_token()]);
        [$s, $loc] = g5_post(\Account\Expenses::class, 'store', [], h6_form(), '/account/expenses');
        same(303, $s);
        $id = (int) q_val('SELECT MAX(id) FROM expense_claims');
        $c = h6_row($id);
        not_contains(H6_ACCOUNT, (string) $c['bank_sealed'], 'sealed at rest');
        same(H6_ACCOUNT, expense_bank($c)['account_number']);
        $t = h6_admin($w['treasurer']);
        same(EXPENSE_NOTE_BANK_ERROR, expense_decide($id, 'queried', 'Is 3011-7722-993 right?', $t));
        same(EXPENSE_NOTE_BANK_ERROR, expense_decide($id, 'queried', 'Check ' . strtolower(H6_IBAN), $t));
        same(null, expense_decide($id, 'queried', 'Is the account still open?', $t));
        $user = h6_user($officer);
        [$data] = expense_validate(h6_form(), $user, h6_row($id));
        contains('Leave the bank details out', (string) expense_update($id, $user, $data, [], [], 'Yes, ' . H6_ACCOUNT));
        same(null, expense_update($id, $user, $data, [], [], 'Yes, it is open.'));
        expense_decide($id, 'approved', '', h6_admin($w['super']));
        same(EXPENSE_NOTE_BANK_ERROR, expense_decide($id, 'paid', '', $t, ['paid_on' => '2026-02-01', 'reference' => 'to ' . H6_ACCOUNT]));
        expense_decide($id, 'paid', '', $t, ['paid_on' => '2026-02-01', 'reference' => 'TRF-77']);
        // A failed form keeps no bank details in the session.
        act_as($officer);
        [$s] = g5_post(\Account\Expenses::class, 'store', [], h6_form(['title' => '']), '/account/expenses');
        same(303, $s);
        $old = $_SESSION['old']['values'] ?? [];
        ok(isset($old['title']) && !isset($old['bank_account_number']) && !isset($old['bank_other']) && !isset($old['bank_account_name']));
        not_contains(H6_ACCOUNT, (string) json_encode($_SESSION));
        unset($_SESSION['old']);
        $mail = implode("\n", captured($dir));
        contains('Training day in Ikeja', $mail);
        foreach ([H6_ACCOUNT, H6_IBAN, 'First Harbour Bank'] as $secret) {
            not_contains($secret, $mail, 'emails');
            not_contains($secret, (string) json_encode(q_all("SELECT note FROM record_history WHERE record_type = 'expense_claim'")), 'history');
            not_contains($secret, (string) json_encode(expense_csv_rows(['status' => ''])), 'CSV');
            not_contains($secret, (string) json_encode(q_all('SELECT summary FROM audit_log')), 'audit');
        }
        // The claimant's own export holds them while they are kept.
        same(H6_ACCOUNT, expense_export($officer)[0]['bank_details']['account_number']);
        // The admin page shows them only to handlers in scope; the claimant's page shows theirs.
        act_as($w['treasurer']);
        contains(H6_ACCOUNT, g_page(\Admin\Expenses::class, 'show', '/admin/expenses/' . $id, ['id' => (string) $id]));
        act_as($officer);
        contains(H6_ACCOUNT, g_page(\Account\Expenses::class, 'show', '/account/expenses/' . $id, ['id' => (string) $id]));
    } finally {
        mailer(null, true);
    }
    h6_clean();
    e_reset();
});

test('H6 the cron blanks bank details a set number of days after payment (default 90), and those of declined or withdrawn claims at once', function (): void {
    $w = h6_world();
    h6_on();
    same(90, expense_settings()['blank_days']);
    [$officer] = h6_officer($w['lagos']);
    $t = h6_admin($w['treasurer']);
    $old = h6_claim($officer);
    $recent = h6_claim($officer);
    foreach ([$old => '2026-01-01', $recent => '2026-03-25'] as $id => $date) {
        expense_decide($id, 'approved', '', $t);
        expense_decide($id, 'paid', '', $t, ['paid_on' => $date, 'reference' => 'R' . $id]);
    }
    $open = h6_claim($officer);
    $now = new DateTimeImmutable('2026-04-15 12:00:00', utc());
    same([1, 0], expenses_privacy_run($now));
    ok(h6_row($old)['bank_sealed'] === null && h6_row($old)['bank_blanked_at'] !== null, 'paid 104 days ago: blanked');
    ok(h6_row($recent)['bank_sealed'] !== null, 'paid 21 days ago: kept');
    ok(h6_row($open)['bank_sealed'] !== null, 'not paid yet: kept');
    setting_set('expenses', ['blank_days' => 10]);
    same([1, 0], expenses_privacy_run($now));
    ok(h6_row($recent)['bank_sealed'] === null);
    // A declined claim that somehow still held them is cleaned too (a safety net).
    q('UPDATE expense_claims SET status = ? , bank_sealed = ? WHERE id = ?', ['declined', expense_bank_seal(['account_name' => 'x', 'bank_name' => 'y', 'account_number' => '1', 'other' => '']), $open]);
    same([1, 0], expenses_privacy_run($now));
    ok(h6_row($open)['bank_sealed'] === null);
    // The cron job is registered and reports what it did.
    contains('bank details blanked', cron_expense_privacy());
    // The claimant's page says they were removed.
    act_as($officer);
    contains('The bank details were removed', g_page(\Account\Expenses::class, 'show', '/account/expenses/' . $old, ['id' => (string) $old]));
    h6_clean();
    e_reset();
});

test('H6 deleting the claimant’s account keeps paid claims (with history, anonymised) and deletes the others with their receipts', function (): void {
    $w = h6_world();
    h6_on();
    [$officer, $mid] = h6_officer($w['lagos']);
    $t = h6_admin($w['treasurer']);
    $paid = h6_claim($officer, [], ['pdf']);
    expense_decide($paid, 'queried', 'Hi Ada Okafor, was lunch for 20?', $t);
    $user = h6_user($officer);
    [$data] = expense_validate(h6_form(), $user, h6_row($paid));
    expense_update($paid, $user, $data, [], [], 'Yes, I live at 4 Allen Avenue.');
    expense_decide($paid, 'approved', 'Thanks Ada', $t);
    expense_decide($paid, 'paid', '', $t, ['paid_on' => '2026-02-01', 'reference' => 'TRF-9']);
    $unpaid = h6_claim($officer, [], ['png']);
    $declined = h6_claim($officer);
    expense_decide($declined, 'declined', 'No', $t);
    $paidMedia = (int) attachments_for('expense_claim', $paid)[0]['media_id'];
    $unpaidMedia = (int) attachments_for('expense_claim', $unpaid)[0]['media_id'];
    $historyBefore = (int) q_val("SELECT COUNT(*) FROM record_history WHERE record_type = 'expense_claim' AND record_id = ?", [$paid]);
    act_as($w['super']);
    ok(account_delete($officer));
    $c = h6_row($paid);
    same([null, 'Ada Okafor', null, 'paid', 'TRF-9'], [$c['user_id'], $c['claimant_name'], $c['bank_sealed'], $c['status'], $c['payment_reference']], 'kept, name kept, bank details gone');
    same($historyBefore, (int) q_val("SELECT COUNT(*) FROM record_history WHERE record_type = 'expense_claim' AND record_id = ?", [$paid]), 'the decision history is kept');
    same(0, (int) q_val("SELECT COUNT(*) FROM record_history WHERE record_type = 'expense_claim' AND record_id = ? AND owner_user_id IS NOT NULL", [$paid]));
    $notes = array_column(q_all("SELECT note FROM record_history WHERE record_type = 'expense_claim' AND record_id = ? ORDER BY id", [$paid]), 'note');
    not_contains('Allen Avenue', implode('|', $notes), 'the claimant’s own words are removed');
    contains('Hi the claimant, was lunch for 20?', implode('|', $notes));
    contains('Thanks the claimant', implode('|', $notes));
    same(2, count(expense_items($paid)));
    media_forget($paidMedia);
    media_forget($unpaidMedia);
    ok(media_find($paidMedia) !== null, 'receipts of a kept claim stay (records period)');
    same(null, media_find($unpaidMedia), 'receipts of a deleted claim are gone');
    same(0, (int) q_val('SELECT COUNT(*) FROM expense_claims WHERE id IN (?, ?)', [$unpaid, $declined]));
    same(0, (int) q_val("SELECT COUNT(*) FROM record_history WHERE record_type = 'expense_claim' AND record_id IN (?, ?)", [$unpaid, $declined]));
    same(0, (int) q_val('SELECT COUNT(*) FROM expense_claim_items WHERE claim_id IN (?, ?)', [$unpaid, $declined]));
    // Other record types still go with the account (the FK cascade): volunteering history is gone.
    same(0, (int) q_val('SELECT COUNT(*) FROM record_history WHERE owner_user_id = ?', [$officer]));
    // Kept claims stay visible to handlers as a former account; after the records period their receipts go.
    same([0, 0], expenses_privacy_run(new DateTimeImmutable('2030-01-01', utc())), 'within the period: kept');
    same([0, 1], expenses_privacy_run(new DateTimeImmutable('2033-03-01', utc())), 'after 7 years: the receipt goes');
    same(0, attachments_count('expense_claim', $paid));
    ok(h6_row($paid) !== null, 'the claim itself stays');
    h6_clean();
    e_reset();
});

test('H6 data export, admin deletion rules, settings, bell, emails and the audit trail', function (): void {
    $w = h6_world();
    h6_on();
    [$officer] = h6_officer($w['lagos']);
    $dir = capture_mail();
    try {
        $id = h6_claim($officer);
        $mail = implode("\n", captured($dir));
        $email = static fn (int $uid): string => (string) q_val('SELECT email FROM users WHERE id = ?', [$uid]);
        // Handlers of Lagos State: super admins, unscoped admins with the key, and the chapter admin of Lagos.
        foreach ([$w['super'], $w['treasurer'], $w['admin']] as $uid) {
            contains($email($uid), $mail);
        }
        not_contains($email($officer), $mail, 'not the claimant');
        contains('Expense claim: Training day in Ikeja', $mail);
        contains('/admin/expenses/' . $id, $mail);
    } finally {
        mailer(null, true);
    }
    $t = h6_admin($w['treasurer']);
    $dir = capture_mail();
    try {
        expense_decide($id, 'queried', 'Which hall?', $t);
        $m = captured($dir);
        same(1, count($m));
        contains('Our question: Which hall?', $m[0]);
        contains('/account/expenses/' . $id, $m[0]);
    } finally {
        mailer(null, true);
    }
    // Export: their claims, their own words only.
    $user = h6_user($officer);
    [$data] = expense_validate(h6_form(), $user, h6_row($id));
    expense_update($id, $user, $data, [], [], 'The parish hall.');
    $ex = expense_export($officer);
    same(1, count($ex));
    same(['submitted', 'queried', 'submitted'], array_column($ex[0]['history'], 'status'));
    same(['', '', 'The parish hall.'], array_column($ex[0]['history'], 'your_note'));
    not_contains('Which hall?', (string) json_encode($ex), 'other people’s notes are left out');
    ok(isset(member_export($officer)['expense_claims']));
    // Deletion rules: only declined/withdrawn, or paid past the records period.
    contains('Decide this claim first', (string) expense_delete_problem(h6_row($id)));
    expense_decide($id, 'approved', '', $t);
    expense_decide($id, 'paid', '', $t, ['paid_on' => (new DateTimeImmutable('now', site_tz()))->format('Y-m-d'), 'reference' => 'R']);
    contains('accounting-records period', (string) expense_delete_problem(h6_row($id)));
    q('UPDATE expense_claims SET paid_on = ? WHERE id = ?', [(new DateTimeImmutable('now', site_tz()))->modify('-8 years')->format('Y-m-d'), $id]);
    same(null, expense_delete_problem(h6_row($id)));
    // Settings: super admin only; validated.
    act_as($w['super']);
    [$s] = g5_post(\Admin\Expenses::class, 'saveSettings', [], ['partners' => '1', 'blank_days' => '400'], '/admin/settings/expenses');
    same([303, 90], [$s, expense_settings()['blank_days']]);
    [$s] = g5_post(\Admin\Expenses::class, 'saveSettings', [], ['partners' => '1', 'blank_days' => '30'], '/admin/settings/expenses');
    same([true, 30], [expense_settings()['partners'], expense_settings()['blank_days']]);
    act_as($w['treasurer']);
    same(403, g5_status(static fn () => \Admin\Expenses::settings([])));
    // Bell and sidebar for a handler.
    $id2 = h6_claim($officer);
    act_as($w['treasurer']);
    same(1, (int) admin_chrome()['notification_detail']['expenses']);
    contains('1 expense claim to handle', admin_chrome()['notification_label']);
    contains('/admin/expenses', (string) json_encode(admin_nav(current_user()), JSON_UNESCAPED_SLASHES));
    // Audit: decisions are logged without bank details.
    [$s] = g5_post(\Admin\Expenses::class, 'decide', ['id' => (string) $id2], ['seen' => expense_fingerprint($id2), 'status' => 'declined', 'note' => 'Not agreed'], '/admin/expenses/' . $id2 . '/decide');
    same(303, $s);
    ok(q_val("SELECT id FROM audit_log WHERE action = 'decline' AND item_type = 'expense_claim' AND item_id = ?", [$id2]) !== null);
    h6_clean();
    e_reset();
});

test('H6 claimant screens: Officers, groups with the switch, staff from the admin; others get 404', function (): void {
    $w = h6_world();
    h6_on();
    [$officer] = h6_officer($w['lagos']);
    [$plain] = h1_member($w['lagos']);
    $group = h2_group('Harbour Builders');
    act_as($plain);
    same(404, g5_status(static fn () => \Account\Expenses::index([])));
    act_as($group);
    same(404, g5_status(static fn () => \Account\Expenses::index([])));
    h6_on(['partners' => true]);
    same(200, g5_status(static fn () => \Account\Expenses::create([])));
    [$s] = g5_post(\Account\Expenses::class, 'store', [], h6_form(['chapter_id' => (string) $w['gh']]), '/account/expenses');
    same(303, $s);
    $gid = (int) q_val('SELECT id FROM expense_claims WHERE user_id = ?', [$group]);
    same(['group', 'GHS', 'Harbour Builders'], [h6_row($gid)['claimant_kind'], h6_row($gid)['currency'], h6_row($gid)['claimant_name']]);
    // Switch off: the group still sees and answers its claim, but makes no new one.
    h6_on();
    act_as($group);
    same(200, g5_status(static fn () => \Account\Expenses::index([])));
    same(404, g5_status(static fn () => \Account\Expenses::create([])));
    act_as($officer);
    $html = g_page(\Account\Expenses::class, 'create', '/account/expenses/new');
    contains('Lagos State', $html);
    contains('(your own', $html);
    contains('name="items[0][unit]"', $html);
    same(3, substr_count($html, '[description]"'), 'three empty lines to start; "Add a line" adds more');
    same(404, g5_status(static fn () => \Account\Expenses::show(['id' => (string) $gid])), 'another claimant’s claim');
    // Staff: the account page sends them to the admin area; any admin may claim there without the key.
    $noKey = fixture_admin('admin', ['content']);
    act_as($noKey);
    same(303, g5_status(static fn () => \Account\Expenses::index([])));
    same(200, g5_status(static fn () => \Admin\Expenses::create([])));
    same(403, g5_status(static fn () => \Admin\Expenses::index([])));
    [$s, $loc] = g5_post(\Admin\Expenses::class, 'store', [], h6_form(['chapter_id' => '']), '/admin/expenses/new');
    same(303, $s);
    contains('/admin/expenses/mine/', $loc);
    h6_clean();
    e_reset();
});
