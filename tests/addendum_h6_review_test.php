<?php
declare(strict_types=1);

// Fixes from the review of Addendum H stage 4 (expense claims), made in
// stage 5. Uses helpers of addendum_h6_test.php (h6_on, h6_world, h6_officer,
// h6_claim, h6_user, h6_form, h6_row, H6_ACCOUNT), impersonation_test.php
// (imp_guard) and addendum_h2_test.php (h2_group).

use Core\HttpException;

test('H6 review 1: while an admin views the site as a claimant, expense claims and their receipts are closed', function (): void {
    $w = h6_world();
    h6_on();
    [$officer] = h6_officer($w['lagos']);
    $id = h6_claim($officer, [], ['pdf']);
    // An admin with only the impersonate key (no expenses).
    $admin = fixture_admin('admin', ['impersonate', 'members']);
    act_as($admin);
    impersonation_start(current_user(), $officer, '', false, false);
    ok(is_impersonating());
    foreach (['/account/expenses', '/account/expenses/new', '/account/expenses/' . $id] as $path) {
        same('403', imp_guard('GET', $path), $path . ' is closed while viewing as the member');
    }
    same('403', imp_guard('POST', '/account/expenses/' . $id), 'and so are its forms');
    // The receipt link answers 404 even for an admin who could see the claim in the admin.
    $a = attachments_for('expense_claim', $id)[0];
    $_SESSION['imp']['admin_id'] = $w['super'];
    $e = throws(HttpException::class, static fn () => \Site\Attachments::download(['token' => (string) $a['token']]));
    same(404, $e->status);
    $_SESSION = [];
    act_as(null);
});

test('H6 review 2: a decision is refused when the claim changed after the admin opened it, and the scope is checked on the locked row', function (): void {
    $w = h6_world();
    h6_on();
    [$officer] = h6_officer($w['lagos']);
    $id = h6_claim($officer);
    $seen = expense_fingerprint($id);
    same($seen, expense_fingerprint($id), 'stable while nothing changes');
    // The claimant edits the claim (a new line, a new total) while the treasurer reads it.
    $user = h6_user($officer);
    $form = h6_form(['items' => [['description' => 'Hall hire', 'unit' => '900', 'qty' => '2']]]);
    [$data, $errors] = expense_validate($form, $user, h6_row($id));
    same([], $errors);
    sleep(1); // updated_at has a one-second resolution; the lines differ anyway
    same(null, expense_update($id, $user, $data, [], []));
    ok($seen !== expense_fingerprint($id), 'the fingerprint follows the change');
    $t = h6_user($w['treasurer']);
    same(EXPENSE_CHANGED_ERROR, expense_decide($id, 'approved', '', $t, [], $seen));
    same('submitted', h6_row($id)['status'], 'nothing was approved');
    same(null, expense_decide($id, 'approved', '', $t, [], expense_fingerprint($id)), 'approved once checked again');
    // A chapter admin whose chapter no longer includes the claim (moved meanwhile) is refused inside the transaction.
    $id2 = h6_claim($officer);
    q('UPDATE expense_claims SET chapter_id = ? WHERE id = ?', [$w['gh'], $id2]);
    $chapterAdmin = h6_user($w['admin']);
    contains('not in your', (string) expense_decide($id2, 'queried', 'Which hall?', $chapterAdmin, [], expense_fingerprint($id2)));
    same('submitted', h6_row($id2)['status']);
    // The admin's claim page sends the fingerprint with the decision form.
    act_as($w['super']);
    $c = expense_admin_find($id2);
    $html = view('admin/expense_show', ['c' => $c, 'items' => expense_items($id2), 'files' => [], 'bank' => null, 'history' => [], 'moves' => EXPENSE_ADMIN_MOVES['submitted'],
        'values' => [], 'errors' => [], 'own' => false, 'delete_problem' => null, 'seen' => expense_fingerprint($id2)]);
    contains('name="seen" value="' . expense_fingerprint($id2) . '"', $html);
    act_as(null);
});

test('H6 review 3: a comma in a quantity is only a thousands separator; "2,5" is refused with a hint', function (): void {
    same(250, expense_quantity_parse('2.5'));
    same(150000, expense_quantity_parse('1,500'));
    same(150050, expense_quantity_parse('1,500.5'));
    same(null, expense_quantity_parse('2,5'), 'never 25');
    same(null, expense_quantity_parse('1,50'));
    ok(expense_quantity_comma_decimal('2,5') && !expense_quantity_comma_decimal('1,500') && !expense_quantity_comma_decimal('2.5'));
    [, $error] = expense_lines_validate([['description' => 'Hours', 'unit' => '10', 'qty' => '2,5']], 'GBP');
    contains('Use a full stop for decimals', (string) $error);
    [$lines, $error] = expense_lines_validate([['description' => 'Hours', 'unit' => '10', 'qty' => '2.5']], 'GBP');
    same(null, $error);
    same(2500, $lines[0]['total_minor']);
});

test('H6 review 4: a note, reference or answer refused for holding bank details is not remembered in the session', function (): void {
    $post = ['note' => 'Paid to ' . H6_ACCOUNT, 'reference' => 'Ref ' . H6_ACCOUNT, 'answer' => 'It is ' . H6_ACCOUNT, 'title' => 'Hall', 'bank_account_number' => H6_ACCOUNT];
    $kept = expense_input_to_remember($post, EXPENSE_NOTE_BANK_ERROR);
    same(['title' => 'Hall'], $kept);
    $kept = expense_input_to_remember($post, EXPENSE_NOTE_BANK_ERROR . ' Change them in the bank details fields instead.');
    ok(!isset($kept['answer']) && !isset($kept['note']));
    $kept = expense_input_to_remember($post, 'Enter the date the claim was paid.');
    ok(isset($kept['note'], $kept['reference']) && !isset($kept['bank_account_number']), 'other errors keep the note; bank fields are never kept');
});

test('H6 review 5: when a claimant’s account is deleted, their name in the note kept on a paid claim is replaced too', function (): void {
    $w = h6_world();
    h6_on();
    [$officer] = h6_officer($w['lagos'], 'Chiamaka', 'Eze');
    $id = h6_claim($officer);
    $t = h6_user($w['treasurer']);
    same(null, expense_decide($id, 'approved', '', $t));
    same(null, expense_decide($id, 'paid', 'Thanks Chiamaka Eze, paid on Friday.', $t, ['paid_on' => '2026-02-01', 'reference' => 'TRF-9']));
    ok(account_delete($officer));
    $row = h6_row($id);
    same('paid', $row['status']);
    same('Thanks the claimant, paid on Friday.', (string) $row['admin_note']);
});

test('H6 review 6: claims use the atomic rate limit (the hit is taken first and released when nothing is sent)', function (): void {
    $src = (string) file_get_contents(BASE . '/src/Account/Expenses.php');
    contains("rate_take('expense-send:'", $src);
    not_contains('rate_limited(', $src);
    contains('rate_release($hits)', $src);
});
