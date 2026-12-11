<?php
declare(strict_types=1);

// Addendum H stage 4 smoke checks through php -S: expense claims (H6) for
// Officers, the super admin and the chapter admin of smoke_addendum_g5.php
// (uses its $g5, $g5Token, $g5Local, $g5Other, and Browser, check(),
// status_is(), login_as(), meta_csrf(), mail_files(), $admin, $base).

$h6Features = setting_fresh('features');
$h6Settings = setting_fresh('expenses');
$h6Account = '40552211887';

// Off by default: every page answers 404.
status_is($admin, '/admin/expenses', 404);
status_is($admin, '/admin/settings/expenses', 404);

setting_set('features', ['expenses' => true] + (is_array($h6Features) ? $h6Features : []));
$h6MailStart = count(mail_files());

$h6Officer = static function (string $email, int $chapter, bool $officer = true): int {
    $uid = create_user($email, 'h6-member-password', 'member', 'H6 ' . $email, 'active');
    db_insert('members', ['user_id' => $uid, 'first_name' => 'H6', 'last_name' => $email, 'chapter_id' => $chapter, 'chapter_override' => 1, 'officer' => $officer ? 1 : 0]);
    return $uid;
};
$h6UidIn = $h6Officer('h6-in@example.test', $g5Local);
$h6UidOut = $h6Officer('h6-out@example.test', $g5Other);
$h6UidPlain = $h6Officer('h6-plain@example.test', $g5Local, false);

$h6Dir = sys_get_temp_dir() . '/gather-h6-smoke-' . bin2hex(random_bytes(4));
mkdir($h6Dir);
file_put_contents("$h6Dir/receipt.pdf", "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
$h6Form = static fn (string $title, string $token): array => [
    '_csrf' => $token, 'title' => $title, 'details' => 'Hall for the training day.',
    'items[0][description]' => 'Hall hire', 'items[0][unit]' => '120.50', 'items[0][qty]' => '2', 'items[0][total]' => '1',
    'items[1][description]' => 'Water', 'items[1][unit]' => '1.10', 'items[1][qty]' => '3',
    'total_minor' => '5', 'bank_account_name' => 'H6 Claimant', 'bank_name' => 'Harbour Bank', 'bank_account_number' => $h6Account,
];

// ---- An Officer claims with a receipt -------------------------------------------------------------
$h6In = login_as($base, 'h6-in@example.test', 'h6-member-password');
status_is($h6In, '/account/expenses/new', 200, 'name="items[0][unit]"');
$r = $h6In->post('/account/expenses', $h6Form('H6 Local hall', 'nope'));
check('H6: a claim without the CSRF token is refused (419)', $r['status'] === 419);
$r = $h6In->post('/account/expenses', $h6Form('H6 Local hall', $h6In->csrf('/account/expenses/new')) + ['files[0]' => new CURLFile("$h6Dir/receipt.pdf", 'application/pdf', 'hall-receipt.pdf')]);
$h6In1 = (int) q_val("SELECT id FROM expense_claims WHERE title = 'H6 Local hall'");
check('H6: an Officer sends a claim with a receipt (303)', $r['status'] === 303 && $h6In1 > 0 && attachments_count('expense_claim', $h6In1) === 1);
check('H6: … the total is computed on the server (120.50 x 2 + 1.10 x 3), its chapter is the Officer’s',
    (int) q_val('SELECT total_minor FROM expense_claims WHERE id = ?', [$h6In1]) === 24430 && (int) q_val('SELECT chapter_id FROM expense_claims WHERE id = ?', [$h6In1]) === $g5Local);
check('H6: … the bank details are not stored in plain text', !str_contains((string) q_val('SELECT bank_sealed FROM expense_claims WHERE id = ?', [$h6In1]), $h6Account));
$r = $h6In->get('/account/expenses/' . $h6In1);
check('H6: the claimant sees the claim, its total and their bank details (no-store)', $r['status'] === 200 && str_contains($r['body'], '244.30') && str_contains($r['body'], $h6Account) && str_contains($r['headers'], 'no-store'));
$h6Receipt = attachment_url(attachments_for('expense_claim', $h6In1)[0]);
check('H6: the claimant downloads their receipt; visitors and other members get 404',
    $h6In->get($h6Receipt)['status'] === 200 && (new Browser($base))->get($h6Receipt)['status'] === 404);

$h6Out = login_as($base, 'h6-out@example.test', 'h6-member-password');
$h6Out->post('/account/expenses', $h6Form('H6 Other hall', $h6Out->csrf('/account/expenses/new')) + ['files[0]' => new CURLFile("$h6Dir/receipt.pdf", 'application/pdf', 'other-receipt.pdf')]);
$h6Out1 = (int) q_val("SELECT id FROM expense_claims WHERE title = 'H6 Other hall'");
$h6ReceiptOut = attachment_url(attachments_for('expense_claim', $h6Out1)[0]);
check('H6: another Officer cannot open the claim or its receipt (404)', $h6Out->get('/account/expenses/' . $h6In1)['status'] === 404 && $h6Out->get($h6Receipt)['status'] === 404);
$h6Plain = login_as($base, 'h6-plain@example.test', 'h6-member-password');
status_is($h6Plain, '/account/expenses', 404);

// ---- The chapter admin --------------------------------------------------------------------------
$r = $g5->get('/admin/expenses');
check('H6: the chapter admin lists only their chapters’ claims, with totals per currency', $r['status'] === 200 && str_contains($r['body'], 'H6 Local hall') && !str_contains($r['body'], 'H6 Other hall') && str_contains($r['body'], 'Outstanding'));
status_is($g5, '/admin/expenses/' . $h6Out1, 404);
check('H6: … downloads their chapter’s receipt but not another’s', $g5->get($h6Receipt)['status'] === 200 && $g5->get($h6ReceiptOut)['status'] === 404);
$r = $g5->get('/admin/expenses/' . $h6In1);
check('H6: … sees the bank details of their chapter’s claim', $r['status'] === 200 && str_contains($r['body'], $h6Account));
$r = $g5->get('/admin/expenses.csv?status=all');
check('H6: the chapter admin’s CSV holds only their claims and never bank details', $r['status'] === 200 && str_contains($r['body'], 'H6 Local hall') && !str_contains($r['body'], 'H6 Other hall') && !str_contains($r['body'], $h6Account));
check('H6: deciding another chapter’s claim answers 404', $g5->post('/admin/expenses/' . $h6Out1 . '/decide', ['seen' => expense_fingerprint($h6Out1), '_csrf' => $g5Token, 'status' => 'approved'])['status'] === 404
    && q_val('SELECT status FROM expense_claims WHERE id = ?', [$h6Out1]) === 'submitted');
$g5->post('/admin/expenses/' . $h6In1 . '/decide', ['seen' => expense_fingerprint($h6In1), '_csrf' => $g5Token, 'status' => 'queried', 'note' => 'Is account ' . $h6Account . ' yours?']);
check('H6: a question repeating the account number is refused', q_val('SELECT status FROM expense_claims WHERE id = ?', [$h6In1]) === 'submitted');
$r = $g5->post('/admin/expenses/' . $h6In1 . '/decide', ['seen' => expense_fingerprint($h6In1), '_csrf' => $g5Token, 'status' => 'queried', 'note' => 'Which hall was it?']);
check('H6: the chapter admin asks a question (303)', $r['status'] === 303 && q_val('SELECT status FROM expense_claims WHERE id = ?', [$h6In1]) === 'queried');
check('H6: GET never decides', $g5->get('/admin/expenses/' . $h6In1 . '/decide')['status'] !== 200 && q_val('SELECT status FROM expense_claims WHERE id = ?', [$h6In1]) === 'queried');
$r = $h6In->get('/account/expenses/' . $h6In1);
check('H6: the claimant sees the question and the answer field', str_contains($r['body'], 'Which hall was it?') && str_contains($r['body'], 'name="answer"'));
$r = $h6In->post('/account/expenses/' . $h6In1, $h6Form('H6 Local hall', $h6In->csrf('/account/expenses/' . $h6In1)) + ['answer' => 'The community hall.']);
check('H6: the claimant answers: the claim is submitted again', $r['status'] === 303 && q_val('SELECT status FROM expense_claims WHERE id = ?', [$h6In1]) === 'submitted');
$r = $g5->post('/admin/expenses/' . $h6In1 . '/decide', ['seen' => str_repeat('0', 64), '_csrf' => $g5Token, 'status' => 'approved']);
check('H6 review: a decision on a claim that changed since the page was opened is refused', $r['status'] === 303 && q_val('SELECT status FROM expense_claims WHERE id = ?', [$h6In1]) === 'submitted'
    && str_contains($g5->get('/admin/expenses/' . $h6In1)['body'], 'changed while you were looking'));
$g5->post('/admin/expenses/' . $h6In1 . '/decide', ['seen' => expense_fingerprint($h6In1), '_csrf' => $g5Token, 'status' => 'approved']);
$r = $g5->post('/admin/expenses/' . $h6In1 . '/decide', ['seen' => expense_fingerprint($h6In1), '_csrf' => $g5Token, 'status' => 'paid', 'paid_on' => '2026-01-15', 'reference' => '']);
check('H6: paying without a reference is refused', q_val('SELECT status FROM expense_claims WHERE id = ?', [$h6In1]) === 'approved');
$r = $g5->post('/admin/expenses/' . $h6In1 . '/decide', ['seen' => expense_fingerprint($h6In1), '_csrf' => $g5Token, 'status' => 'paid', 'paid_on' => '2026-01-15', 'reference' => 'TRF-H6']);
check('H6: the chapter admin marks it paid with the date and reference', $r['status'] === 303 && q_val('SELECT status FROM expense_claims WHERE id = ?', [$h6In1]) === 'paid'
    && q_val('SELECT payment_reference FROM expense_claims WHERE id = ?', [$h6In1]) === 'TRF-H6');

// ---- An admin's own claim ------------------------------------------------------------------------
$r = $g5->post('/admin/expenses/new', $h6Form('H6 Admin travel', $g5Token) + ['chapter_id' => (string) $g5Local]);
$h6Mine = (int) q_val("SELECT id FROM expense_claims WHERE title = 'H6 Admin travel'");
check('H6: the chapter admin makes their own claim (303 to My expense claims)', $r['status'] === 303 && $h6Mine > 0 && str_starts_with($r['location'], '/admin/expenses/mine/'));
$g5->post('/admin/expenses/' . $h6Mine . '/decide', ['seen' => expense_fingerprint($h6Mine), '_csrf' => $g5Token, 'status' => 'approved']);
check('H6: … and cannot approve it themselves', q_val('SELECT status FROM expense_claims WHERE id = ?', [$h6Mine]) === 'submitted');
$admin->post('/admin/expenses/' . $h6Mine . '/decide', ['seen' => expense_fingerprint($h6Mine), '_csrf' => meta_csrf($admin), 'status' => 'approved']);
check('H6: … another admin approves it', q_val('SELECT status FROM expense_claims WHERE id = ?', [$h6Mine]) === 'approved');
status_is($g5, '/admin/expenses/mine/' . $h6Mine, 200, 'Approved');

// ---- Settings, emails, deletion ------------------------------------------------------------------
check('H6: the chapter admin cannot open the expense settings (403)', $g5->get('/admin/settings/expenses')['status'] === 403);
$r = $admin->post('/admin/settings/expenses', ['_csrf' => meta_csrf($admin), 'partners' => '1', 'blank_days' => '30']);
check('H6: the super admin saves the expense settings', $r['status'] === 303 && setting_fresh('expenses') === ['partners' => true, 'blank_days' => 30]);
$h6Mail = '';
foreach (array_slice(mail_files(), $h6MailStart) as $f) {
    $h6Mail .= quoted_printable_decode((string) file_get_contents($f));
}
check('H6: emails went out (new claim, question, paid) and none holds the bank details', str_contains($h6Mail, 'H6 Local hall') && str_contains($h6Mail, 'Which hall was it?') && !str_contains($h6Mail, $h6Account));
check('H6: the audit log never holds the bank details', !str_contains((string) json_encode(q_all('SELECT summary FROM audit_log')), $h6Account));

$h6Media = array_map('intval', array_column(q_all("SELECT media_id FROM record_attachments WHERE record_type = 'expense_claim' AND record_id IN (?, ?)", [$h6In1, $h6Out1]), 'media_id'));
account_delete($h6UidIn);
account_delete($h6UidOut);
check('H6: deleting the claimants keeps the paid claim (no bank details) and deletes the unpaid one',
    q_val('SELECT user_id FROM expense_claims WHERE id = ?', [$h6In1]) === null && q_val('SELECT bank_sealed FROM expense_claims WHERE id = ?', [$h6In1]) === null
    && q_val('SELECT status FROM expense_claims WHERE id = ?', [$h6In1]) === 'paid' && q_val('SELECT id FROM expense_claims WHERE id = ?', [$h6Out1]) === null);
status_is($admin, '/admin/expenses/' . $h6In1, 200, 'account deleted');

// ---- Clean up --------------------------------------------------------------------------------------
expense_delete([$h6In1, $h6Mine]);
account_delete($h6UidPlain);
check('H6: clean-up removed the claims and their receipts', (int) q_val('SELECT COUNT(*) FROM expense_claims WHERE id IN (?, ?, ?)', [$h6In1, $h6Out1, $h6Mine]) === 0
    && ($h6Media === [] || (int) q_val('SELECT COUNT(*) FROM media WHERE id IN (' . implode(',', $h6Media) . ')') === 0));
array_map('unlink', glob("$h6Dir/*") ?: []);
rmdir($h6Dir);
setting_set('features', $h6Features);
setting_set('expenses', $h6Settings);
