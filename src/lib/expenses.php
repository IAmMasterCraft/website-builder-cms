<?php
declare(strict_types=1);

/*
 * Addendum H6: expense claims (feature `expenses`, permission `expenses`).
 *
 * Who claims (DH1): Officers from their member account (their own chapter),
 * any admin from the admin area (a chapter admin for one of their
 * chapters; an unscoped admin for any chapter or none), and group accounts
 * when the owner switches "Partners can claim expenses" on (any chapter or
 * none). A claim holds what the work was, line items (description, unit
 * cost, quantity), up to three receipts (private attachments, as H2) and
 * the bank details to pay into. Totals are computed here in minor units of
 * the claim's currency (the chapter's, G9; the site's for no chapter);
 * totals the browser might send are never read.
 *
 * Statuses: submitted, queried (the admin's question, which the claimant
 * answers: that sends it back to submitted), approved, paid (date and
 * payment reference), declined (note required), withdrawn (by the claimant
 * before approval). The claimant edits while submitted or queried. Nobody
 * decides their own claim (approve and pay included).
 *
 * Bank details are sealed (secret_seal()) on the claim only and opened for
 * the claimant and for admins with the expenses permission whose chapters
 * include the claim. They never go into history notes, emails, CSV, the
 * audit log or old form input. They are blanked at once when a claim is
 * declined or withdrawn, and by the daily cron a set number of days after
 * it is paid (Expense settings, default 90).
 *
 * Records: paid claims are the organisation's accounts. Deleting the
 * claimant's account keeps them (user_id NULL, claimant name kept, bank
 * details blanked, history kept with the claimant's own words removed)
 * and deletes every other claim of theirs. Receipts of kept claims go when
 * the accounting-records period of Payment settings (retention_years) has
 * passed, as payment receipts do.
 */

const EXPENSE_STATUSES = ['submitted' => 'Submitted', 'queried' => 'Question asked', 'approved' => 'Approved', 'paid' => 'Paid', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn'];
const EXPENSE_ADMIN_MOVES = ['submitted' => ['queried', 'approved', 'declined'], 'queried' => ['approved', 'declined'], 'approved' => ['paid', 'declined']];
const EXPENSE_EDITABLE = ['submitted', 'queried'];
/** Waiting to be paid (the outstanding total). */
const EXPENSE_OUTSTANDING = ['submitted', 'queried', 'approved'];
/** Waiting for an admin (bell, sidebar, overview). */
const EXPENSE_WAITING = ['submitted', 'approved'];
const EXPENSE_MAX_LINES = 30;
/** Largest unit cost in minor units (keeps every product inside 64 bits). */
const EXPENSE_UNIT_MAX = 1_000_000_000_000;
/** Largest quantity, in hundredths (10,000). */
const EXPENSE_QTY_MAX = 1_000_000;
const EXPENSE_BANK_FIELDS = ['bank_account_name', 'bank_name', 'bank_account_number', 'bank_other'];

/** Expense settings (super admin), with defaults. */
function expense_settings(): array
{
    $s = setting('expenses');
    $s = is_array($s) ? $s : [];
    return [
        'partners' => ($s['partners'] ?? false) === true,
        'blank_days' => max(0, min(365, (int) ($s['blank_days'] ?? 90))),
    ];
}

function expense_badge_classes(bool $admin): array
{
    return $admin
        ? ['submitted' => 'warn', 'queried' => 'draft', 'approved' => 'brand', 'paid' => 'ok', 'declined' => 'bad', 'withdrawn' => 'draft']
        : ['submitted' => 'warn', 'queried' => 'warn', 'approved' => 'brand', 'paid' => 'brand', 'declined' => 'muted', 'withdrawn' => 'muted'];
}

// ---- Who claims ------------------------------------------------------------------------------------

/**
 * May this user make a new claim? 'staff' (any active admin), 'officer'
 * (an active member marked Officer) or 'group' (an active group account,
 * with the owner's switch on); null otherwise.
 */
function expense_claimant_kind(?array $user): ?string
{
    if ($user === null || ($user['status'] ?? '') !== 'active') {
        return null;
    }
    if (is_staff($user)) {
        return 'staff';
    }
    if ($user['role'] === 'member') {
        return user_is_officer($user) ? 'officer' : null;
    }
    if ($user['role'] === 'group' && expense_settings()['partners']) {
        return q_val('SELECT id FROM groups_orgs WHERE user_id = ?', [(int) $user['id']]) !== null ? 'group' : null;
    }
    return null;
}

/** The name kept on the claim: the member's full name, the group's name or the admin's display name. */
function expense_claimant_name(array $user): string
{
    if ($user['role'] === 'member' && ($m = member_for_user((int) $user['id'])) !== null) {
        return mb_substr(member_full_name($m), 0, 160);
    }
    if ($user['role'] === 'group' && ($g = q_val('SELECT name FROM groups_orgs WHERE user_id = ?', [(int) $user['id']])) !== null) {
        return mb_substr((string) $g, 0, 160);
    }
    return mb_substr((string) $user['display_name'], 0, 160);
}

/**
 * The chapters a claimant may choose: [options id => label, required, fixed].
 * Officers: their own chapter (fixed); chapter admins: one of theirs;
 * unscoped admins and groups: any chapter or none.
 * @return array{0:array<string,string>,1:bool,2:?int}
 */
function expense_chapter_choices(array $user): array
{
    $kind = $user['role'] === 'member' ? 'officer' : ($user['role'] === 'group' ? 'group' : 'staff');
    if ($kind === 'officer') {
        $m = member_for_user((int) $user['id']);
        $cid = $m !== null && $m['chapter_id'] !== null ? (int) $m['chapter_id'] : null;
        $c = $cid !== null ? chapter_find($cid) : null;
        return [$c !== null ? [(string) $cid => (string) $c['name']] : [], false, $c !== null ? $cid : null];
    }
    if ($kind === 'staff' && admin_scope($user) !== null) {
        return [scope_chapter_options($user), true, null];
    }
    if (!feature_on('branches')) {
        return [[], false, null];
    }
    return [['' => 'None (the whole organisation)'] + chapter_tree_options(), false, null];
}

// ---- Amounts ---------------------------------------------------------------------------------------

/**
 * A quantity ("3", "2.5", "0.25", "1,500") in hundredths, or null. A comma is
 * read only as a thousands separator ("1,500"); "2,5" is refused (review of
 * stage 4: it used to become 25), see expense_quantity_comma_decimal().
 */
function expense_quantity_parse(string $in): ?int
{
    $s = str_replace(' ', '', trim($in));
    if (str_contains($s, ',')) {
        if (!preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $s)) {
            return null;
        }
        $s = str_replace(',', '', $s);
    }
    if (!preg_match('/^(\d{1,6})(?:\.(\d{1,2}))?$/', $s, $m)) {
        return null;
    }
    $h = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    return $h > 0 && $h <= EXPENSE_QTY_MAX ? $h : null;
}

/** Was a quantity typed with a decimal comma ("2,5")? Then the form says to use a full stop. */
function expense_quantity_comma_decimal(string $in): bool
{
    $s = str_replace(' ', '', trim($in));
    return str_contains($s, ',') && !preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $s);
}

/** Hundredths as a quantity for forms and lists ("3", "2.5"). */
function expense_quantity_text(int|string $hundredths): string
{
    if (is_string($hundredths)) { // a DECIMAL(10,2) from the database
        $hundredths = (int) round((float) $hundredths * 100);
    }
    $whole = intdiv($hundredths, 100);
    $frac = $hundredths % 100;
    return $frac === 0 ? (string) $whole : $whole . '.' . rtrim(str_pad((string) $frac, 2, '0', STR_PAD_LEFT), '0');
}

/** A line total: unit cost × quantity, rounded half up to a minor unit (integers only). */
function expense_line_total(int $unitMinor, int $qtyHundredths): int
{
    return intdiv($unitMinor * $qtyHundredths + 50, 100);
}

/**
 * Read the line rows of the form in the claim's currency. Empty rows are
 * skipped; anything typed as a total is ignored (only description, unit
 * and quantity are read). Returns [lines, error, row values for the form].
 * @return array{0:list<array{description:string,unit_minor:int,qty:int,total_minor:int}>, 1:?string, 2:list<array<string,string>>}
 */
function expense_lines_validate(mixed $rows, string $currency): array
{
    $lines = [];
    $bad = [];
    $values = [];
    $n = 0;
    $comma = false;
    foreach (is_array($rows) ? $rows : [] as $row) {
        if (!is_array($row)) {
            continue;
        }
        $desc = trim((string) preg_replace('/\s+/u', ' ', is_string($row['description'] ?? null) ? $row['description'] : ''));
        $unitRaw = trim(is_string($row['unit'] ?? null) ? $row['unit'] : '');
        $qtyRaw = trim(is_string($row['qty'] ?? null) ? $row['qty'] : '');
        if ($desc === '' && $unitRaw === '' && $qtyRaw === '') {
            continue;
        }
        $n++;
        $values[] = ['description' => $desc, 'unit' => $unitRaw, 'qty' => $qtyRaw];
        $unit = money_parse($unitRaw, $currency);
        $qty = expense_quantity_parse($qtyRaw === '' ? '1' : $qtyRaw);
        $comma = $comma || ($qty === null && expense_quantity_comma_decimal($qtyRaw));
        if ($desc === '' || mb_strlen($desc) > 300 || $unit === null || $unit <= 0 || $unit > EXPENSE_UNIT_MAX || $qty === null) {
            $bad[] = $n;
            continue;
        }
        $lines[] = ['description' => $desc, 'unit_minor' => $unit, 'qty' => $qty, 'total_minor' => expense_line_total($unit, $qty)];
    }
    if ($n === 0) {
        return [[], 'Add at least one line: what you paid for, the cost and how many.', $values];
    }
    if ($n > EXPENSE_MAX_LINES) {
        return [[], 'A claim can have up to ' . EXPENSE_MAX_LINES . ' lines. Make a second claim for the rest.', $values];
    }
    if ($bad !== []) {
        return [[], 'Check line' . (count($bad) > 1 ? 's ' : ' ') . implode(', ', $bad) . ': each line needs a description (up to 300 characters), a cost in ' . $currency
            . ' above zero (up to ' . currency_decimals($currency) . ' decimal places) and a quantity above zero (up to two decimal places).'
            . ($comma ? ' Use a full stop for decimals in the quantity (2.5, not 2,5).' : ''), $values];
    }
    return [$lines, null, $values];
}

/** The claim total: the sum of its line totals. @param list<array{total_minor:int}> $lines */
function expense_total(array $lines): int
{
    $t = 0;
    foreach ($lines as $l) {
        $t += (int) $l['total_minor'];
    }
    return $t;
}

// ---- Bank details ----------------------------------------------------------------------------------

/**
 * The bank details of the form: account name, and either the bank and
 * account number or other payment details (sort code, IBAN, mobile money).
 * @return array{0:array<string,string>,1:array<string,string>}
 */
function expense_bank_validate(array $in): array
{
    $one = static fn (string $k, int $max): string => mb_substr(trim((string) preg_replace('/\s+/u', ' ', is_string($in[$k] ?? null) ? $in[$k] : '')), 0, $max + 1);
    $bank = [
        'account_name' => $one('bank_account_name', 120),
        'bank_name' => $one('bank_name', 120),
        'account_number' => $one('bank_account_number', 40),
        'other' => mb_substr(trim(str_replace(["\r\n", "\r"], "\n", is_string($in['bank_other'] ?? null) ? $in['bank_other'] : '')), 0, 501),
    ];
    $errors = [];
    if ($bank['account_name'] === '' || mb_strlen($bank['account_name']) > 120) {
        $errors['bank_account_name'] = 'Enter the name on the account (up to 120 characters).';
    }
    if (mb_strlen($bank['bank_name']) > 120) {
        $errors['bank_name'] = 'Keep the bank’s name under 120 characters.';
    }
    if (mb_strlen($bank['account_number']) > 40) {
        $errors['bank_account_number'] = 'Keep the account number under 40 characters.';
    } elseif ($bank['account_number'] !== '' && !preg_match('/^[A-Za-z0-9 -]+$/', $bank['account_number'])) {
        $errors['bank_account_number'] = 'Use letters, numbers, spaces and dashes only.';
    }
    if (mb_strlen($bank['other']) > 500) {
        $errors['bank_other'] = 'Keep the other payment details under 500 characters.';
    }
    $hasAccount = $bank['bank_name'] !== '' && $bank['account_number'] !== '';
    if (!$hasAccount && trim($bank['other']) === '' && !isset($errors['bank_account_number'])) {
        $errors['bank_account_number'] = 'Enter the bank and account number, or other payment details below.';
    } elseif (!$hasAccount && trim($bank['other']) === '' && ($bank['bank_name'] !== '' || $bank['account_number'] !== '')) {
        $errors['bank_name'] = 'Enter both the bank and the account number.';
    }
    return [$bank, $errors];
}

function expense_bank_seal(array $bank): string
{
    return secret_seal(json_encode($bank, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}

/** The claim's bank details, opened (null once blanked). @return array{account_name:string,bank_name:string,account_number:string,other:string}|null */
function expense_bank(array $claim): ?array
{
    $sealed = (string) ($claim['bank_sealed'] ?? '');
    if ($sealed === '') {
        return null;
    }
    $b = json_decode(secret_open($sealed), true);
    if (!is_array($b)) {
        return null;
    }
    return ['account_name' => (string) ($b['account_name'] ?? ''), 'bank_name' => (string) ($b['bank_name'] ?? ''), 'account_number' => (string) ($b['account_number'] ?? ''), 'other' => (string) ($b['other'] ?? '')];
}

/**
 * Does a note repeat the claim's bank details (the account number, or a
 * long token of the other payment details such as an IBAN)? Notes are
 * history: bank details stay on the claim only.
 */
function expense_note_has_bank(string $note, ?array $bank): bool
{
    if ($bank === null || trim($note) === '') {
        return false;
    }
    $flat = static fn (string $s): string => strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', $s));
    $hay = $flat($note);
    $needles = [$flat($bank['account_number'])];
    foreach (preg_split('/[\s,;:\/]+/', $bank['other']) ?: [] as $tok) {
        $needles[] = $flat($tok);
    }
    foreach ($needles as $n) {
        if (strlen($n) >= 6 && preg_match('/\d/', $n) && str_contains($hay, $n)) {
            return true;
        }
    }
    return false;
}

const EXPENSE_NOTE_BANK_ERROR = 'Leave the bank details out of the note: they stay on the claim only.';

// ---- The claim form --------------------------------------------------------------------------------

/**
 * Validate the claim form for this claimant (new claim, or an edit of
 * $existing). $user: the claimant.
 * @return array{0:array<string,mixed>,1:array<string,string>}
 */
function expense_validate(array $in, array $user, ?array $existing = null): array
{
    $errors = [];
    $str = static fn (string $k): string => trim(is_string($in[$k] ?? null) ? $in[$k] : '');
    $title = trim((string) preg_replace('/\s+/u', ' ', $str('title')));
    if ($title === '' || mb_strlen($title) > 200) {
        $errors['title'] = 'Say in a line what the work was (up to 200 characters).';
    }
    $details = str_replace(["\r\n", "\r"], "\n", $str('details'));
    if (mb_strlen($details) > 2000) {
        $errors['details'] = 'Keep the details under 2,000 characters.';
    }
    [$options, $required, $fixed] = expense_chapter_choices($user);
    if ($user['role'] === 'member') {
        $chapterId = $existing !== null ? ($existing['chapter_id'] !== null ? (int) $existing['chapter_id'] : null) : $fixed;
    } else {
        $choice = $str('chapter_id');
        $chapterId = $choice !== '' && ctype_digit($choice) ? (int) $choice : null;
        $keep = $existing !== null && $chapterId !== null && $existing['chapter_id'] !== null && (int) $existing['chapter_id'] === $chapterId;
        if (!$keep && ($chapterId === null ? $required : !isset($options[(string) $chapterId]))) {
            $errors['chapter_id'] = 'Choose ' . ($required ? 'one of your ' . chapter_word(true, true) : 'a ' . chapter_word(false, true) . ' from the list') . '.';
        }
    }
    // G9: the chapter's currency (kept while an edit leaves the chapter unchanged).
    $sameChapter = $existing !== null && ($existing['chapter_id'] !== null ? (int) $existing['chapter_id'] : null) === $chapterId;
    $currency = $sameChapter ? (string) $existing['currency'] : chapter_currency($chapterId);
    [$lines, $lineError] = expense_lines_validate($in['items'] ?? [], $currency);
    if ($lineError !== null) {
        $errors['items'] = $lineError;
    }
    [$bank, $bankErrors] = expense_bank_validate($in);
    $errors += $bankErrors;
    return [[
        'title' => $title, 'details' => $details, 'chapter_id' => $chapterId, 'currency' => $currency,
        'lines' => $lines, 'total_minor' => expense_total($lines), 'bank' => $bank,
    ], $errors];
}

/** Form input as kept for the next page after an error: never the bank details (they are typed again or come from the claim). */
function expense_input_to_remember(array $post, ?string $error = null): array
{
    foreach (EXPENSE_BANK_FIELDS as $k) {
        unset($post[$k]);
    }
    // Review of stage 4: a note, reference or answer refused for holding bank details is not kept in the session either.
    if ($error !== null && str_starts_with($error, EXPENSE_NOTE_BANK_ERROR)) {
        unset($post['note'], $post['reference'], $post['answer']);
    }
    return $post;
}

/** Form values of a saved claim (bank details for the claimant's own form only). */
function expense_form_values(array $c, bool $withBank): array
{
    $items = [];
    foreach (expense_items((int) $c['id']) as $i) {
        $items[] = ['description' => (string) $i['description'], 'unit' => money_input((int) $i['unit_minor'], (string) $c['currency']), 'qty' => expense_quantity_text((string) $i['quantity'])];
    }
    $v = ['title' => (string) $c['title'], 'details' => (string) $c['details'], 'chapter_id' => $c['chapter_id'] !== null ? (string) $c['chapter_id'] : '', 'items' => $items];
    $b = $withBank ? expense_bank($c) : null;
    if ($b !== null) {
        $v += ['bank_account_name' => $b['account_name'], 'bank_name' => $b['bank_name'], 'bank_account_number' => $b['account_number'], 'bank_other' => $b['other']];
    }
    return $v;
}

/** @param list<array{description:string,unit_minor:int,qty:int,total_minor:int}> $lines */
function expense_lines_save(int $claimId, array $lines): void
{
    q('DELETE FROM expense_claim_items WHERE claim_id = ?', [$claimId]);
    foreach ($lines as $i => $l) {
        db_insert('expense_claim_items', [
            'claim_id' => $claimId, 'description' => $l['description'], 'unit_minor' => $l['unit_minor'],
            'quantity' => intdiv($l['qty'], 100) . '.' . str_pad((string) ($l['qty'] % 100), 2, '0', STR_PAD_LEFT), 'total_minor' => $l['total_minor'], 'sort' => $i,
        ]);
    }
}

/** Make a claim (files already stored as media). Emails the handlers. @param list<int> $mediaIds */
function expense_create(array $user, array $data, array $mediaIds): int
{
    $kind = expense_claimant_kind($user);
    if ($kind === null) {
        throw new LogicException('This account cannot make expense claims.');
    }
    $id = db_tx(static function () use ($user, $kind, $data, $mediaIds): int {
        $id = db_insert('expense_claims', [
            'user_id' => (int) $user['id'], 'claimant_name' => expense_claimant_name($user), 'claimant_kind' => $kind, 'chapter_id' => $data['chapter_id'],
            'title' => $data['title'], 'details' => $data['details'], 'currency' => $data['currency'], 'total_minor' => $data['total_minor'],
            'bank_sealed' => expense_bank_seal($data['bank']), 'status' => 'submitted', 'submitted_at' => utc_now(),
        ]);
        expense_lines_save($id, $data['lines']);
        attachments_link('expense_claim', $id, $mediaIds, (int) $user['id']);
        workflow_log('expense_claim', $id, (int) $user['id'], null, 'submitted', '', (int) $user['id']);
        return $id;
    });
    expense_notify_handlers($id);
    return $id;
}

/**
 * The claimant changes their claim while it is submitted or queried. A
 * queried claim needs their answer, which goes into the history and sends
 * the claim back as submitted (handlers are emailed). Returns an error or null.
 * @param list<int> $mediaIds
 */
function expense_update(int $id, array $user, array $data, array $mediaIds, mixed $remove, string $answer = ''): ?string
{
    $purge = [];
    $answered = false;
    $error = db_tx(static function () use ($id, $user, $data, $mediaIds, $remove, $answer, &$purge, &$answered): ?string {
        $c = q_one('SELECT * FROM expense_claims WHERE id = ? AND user_id = ? FOR UPDATE', [$id, (int) $user['id']]);
        if ($c === null) {
            return 'This claim no longer exists.';
        }
        if (!in_array($c['status'], EXPENSE_EDITABLE, true)) {
            return 'This claim is ' . strtolower(EXPENSE_STATUSES[$c['status']] ?? $c['status']) . ', so it can no longer be changed.';
        }
        if ($c['status'] === 'queried') {
            if (($err = workflow_note_error($answer, 'your answer')) !== null) {
                return $err;
            }
            if (workflow_note($answer) === '') {
                return 'Answer the question before sending the claim back.';
            }
            if (expense_note_has_bank($answer, $data['bank']) || expense_note_has_bank($answer, expense_bank($c))) {
                return EXPENSE_NOTE_BANK_ERROR . ' Change them in the bank details fields instead.';
            }
        }
        if (attachments_count('expense_claim', $id) - count(attachments_chosen('expense_claim', $id, $remove)) + count($mediaIds) > ATTACHMENT_MAX_FILES) {
            return 'You can attach up to ' . ATTACHMENT_MAX_FILES . ' receipts.';
        }
        $purge = attachments_remove_chosen('expense_claim', $id, $remove);
        db_update('expense_claims', $id, [
            'title' => $data['title'], 'details' => $data['details'], 'chapter_id' => $data['chapter_id'], 'currency' => $data['currency'], 'total_minor' => $data['total_minor'],
            'bank_sealed' => expense_bank_seal($data['bank']), 'status' => 'submitted',
        ] + ($c['status'] === 'queried' ? ['admin_note' => '', 'submitted_at' => utc_now()] : []));
        expense_lines_save($id, $data['lines']);
        attachments_link('expense_claim', $id, $mediaIds, (int) $user['id']);
        if ($c['status'] === 'queried') {
            workflow_log('expense_claim', $id, (int) $user['id'], 'queried', 'submitted', $answer, (int) $user['id']);
            $answered = true;
        } else {
            workflow_log('expense_claim', $id, (int) $user['id'], 'submitted', 'submitted', 'The claim was updated.', (int) $user['id']);
        }
        return null;
    });
    if ($error === null) {
        attachments_purge_media($purge); // after the commit: a rollback keeps the files
        if ($answered) {
            expense_notify_handlers($id, true);
        }
    }
    return $error;
}

/** The claimant withdraws a claim before it is approved; the bank details go at once. Returns an error or null. */
function expense_withdraw(int $id, array $user): ?string
{
    return db_tx(static function () use ($id, $user): ?string {
        $c = q_one('SELECT * FROM expense_claims WHERE id = ? AND user_id = ? FOR UPDATE', [$id, (int) $user['id']]);
        if ($c === null) {
            return 'This claim no longer exists.';
        }
        if (!in_array($c['status'], EXPENSE_EDITABLE, true)) {
            return 'This claim is ' . strtolower(EXPENSE_STATUSES[$c['status']] ?? $c['status']) . ', so it can no longer be withdrawn.';
        }
        q("UPDATE expense_claims SET status = 'withdrawn', bank_sealed = NULL, bank_blanked_at = UTC_TIMESTAMP() WHERE id = ?", [$id]);
        workflow_log('expense_claim', $id, (int) $user['id'], (string) $c['status'], 'withdrawn', '', (int) $user['id']);
        return null;
    });
}

// ---- Access ----------------------------------------------------------------------------------------

/** May this admin handle the claim: the expenses permission, inside their chapters (never their own claim's decisions: see expense_decide()). */
function expense_can_handle(array $c, ?array $user): bool
{
    return $user !== null && ($user['status'] ?? '') === 'active' && is_staff($user) && user_can($user, 'expenses')
        && scope_allows_chapter($c['chapter_id'] !== null ? (int) $c['chapter_id'] : null, $user);
}

/** May this user see the claim (its receipts and bank details): the claimant, or an admin who handles it. */
function expense_can_view(array $c, ?array $user): bool
{
    if ($user === null || ($user['status'] ?? '') !== 'active') {
        return false;
    }
    if ($c['user_id'] !== null && (int) $c['user_id'] === (int) $user['id']) {
        return true;
    }
    return expense_can_handle($c, $user);
}

function expense_can_view_id(int $id, ?array $user): bool
{
    $c = q_one('SELECT id, user_id, chapter_id FROM expense_claims WHERE id = ?', [$id]);
    return $c !== null && expense_can_view($c, $user);
}

const EXPENSE_SELECT = "SELECT c.*, b.name AS chapter_name, u.email AS claimant_email, u.role AS claimant_role, u.status AS claimant_status,
        d.display_name AS decided_by_name, ap.display_name AS approved_by_name, pb.display_name AS paid_by_name,
        (SELECT COUNT(*) FROM record_attachments a WHERE a.record_type = 'expense_claim' AND a.record_id = c.id) AS files
   FROM expense_claims c
   LEFT JOIN branches b ON b.id = c.chapter_id
   LEFT JOIN users u ON u.id = c.user_id
   LEFT JOIN users d ON d.id = c.decided_by
   LEFT JOIN users ap ON ap.id = c.approved_by
   LEFT JOIN users pb ON pb.id = c.paid_by";

/** A claim's lines in order. @return list<array> */
function expense_items(int $claimId): array
{
    return q_all('SELECT * FROM expense_claim_items WHERE claim_id = ? ORDER BY sort, id', [$claimId]);
}

/** The claimant's own claims, newest first. @return list<array> */
function expenses_of_user(int $userId): array
{
    return q_all(EXPENSE_SELECT . ' WHERE c.user_id = ? ORDER BY c.created_at DESC, c.id DESC', [$userId]);
}

/** One of the claimant's own claims (null when it is not theirs). */
function expense_own(int $id, int $userId): ?array
{
    return q_one(EXPENSE_SELECT . ' WHERE c.id = ? AND c.user_id = ?', [$id, $userId]);
}

/** Where the claimant opens their claim: the admin area for staff, the account for Officers and groups. */
function expense_claimant_url(array $c): string
{
    return (($c['claimant_kind'] ?? '') === 'staff' ? '/admin/expenses/mine/' : '/account/expenses/') . (int) $c['id'];
}

// ---- Admin list ------------------------------------------------------------------------------------

/** UTC bounds of a local calendar day (site time zone). */
function expense_day_utc(string $ymd, bool $end): ?string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, site_tz());
    if ($d === false || $d->format('Y-m-d') !== $ymd) {
        return null;
    }
    return ($end ? $d->modify('+1 day') : $d)->setTimezone(utc())->format('Y-m-d H:i:s');
}

/**
 * WHERE for the admin list, totals and CSV: the admin's chapters, then
 * status, chapter (and below), claimant, the date the claim was made
 * (from/to, local days) and a search.
 * @return array{0:string,1:list<mixed>}
 */
function expense_filter_sql(array $f, ?array $user = null): array
{
    [$scope, $params] = scope_sql('c.chapter_id', $user);
    $where = [$scope];
    $status = (string) ($f['status'] ?? '');
    if ($status === 'open') {
        $where[] = "c.status IN ('submitted','queried','approved')";
    } elseif (isset(EXPENSE_STATUSES[$status])) {
        $where[] = 'c.status = ?';
        $params[] = $status;
    }
    if ((int) ($f['chapter'] ?? 0) > 0) {
        $ids = chapter_descendant_ids((int) $f['chapter']);
        $where[] = $ids !== [] ? 'c.chapter_id IN (' . db_placeholders(count($ids)) . ')' : '1 = 0';
        array_push($params, ...$ids);
    }
    if ((int) ($f['claimant'] ?? 0) > 0) {
        $where[] = 'c.user_id = ?';
        $params[] = (int) $f['claimant'];
    }
    foreach (['from' => '>=', 'to' => '<'] as $k => $op) {
        $v = (string) ($f[$k] ?? '');
        if ($v !== '' && ($at = expense_day_utc($v, $k === 'to')) !== null) {
            $where[] = "c.created_at $op ?";
            $params[] = $at;
        }
    }
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(c.title LIKE ? OR c.claimant_name LIKE ? OR c.payment_reference LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    return [implode(' AND ', $where), $params];
}

/** @return array{rows:list<array>, total:int} */
function expense_admin_list(array $f, int $limit = 50, int $offset = 0): array
{
    [$where, $params] = expense_filter_sql($f);
    return [
        'rows' => q_all(EXPENSE_SELECT . " WHERE $where ORDER BY c.created_at DESC, c.id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset), $params),
        'total' => (int) q_val("SELECT COUNT(*) FROM expense_claims c WHERE $where", $params),
    ];
}

/** @return array<string,int> claims per status under the filters (status ignored) */
function expense_status_counts(array $f = [], ?array $user = null): array
{
    [$where, $params] = expense_filter_sql(['status' => ''] + $f, $user);
    $out = array_fill_keys(array_keys(EXPENSE_STATUSES), 0);
    foreach (q_all("SELECT c.status, COUNT(*) AS n FROM expense_claims c WHERE $where GROUP BY c.status", $params) as $row) {
        $out[(string) $row['status']] = (int) $row['n'];
    }
    return $out;
}

/**
 * Paid and outstanding totals per currency under the filters (status
 * ignored). G9: amounts in different currencies are never added together.
 * @return array{paid:array<string,int>, outstanding:array<string,int>}
 */
function expense_totals(array $f = [], ?array $user = null): array
{
    [$where, $params] = expense_filter_sql(['status' => ''] + $f, $user);
    $out = ['paid' => [], 'outstanding' => []];
    foreach (q_all("SELECT c.currency, c.status, SUM(c.total_minor) AS t FROM expense_claims c WHERE $where AND c.status IN ('submitted','queried','approved','paid') GROUP BY c.currency, c.status", $params) as $r) {
        money_add($out[$r['status'] === 'paid' ? 'paid' : 'outstanding'], (string) $r['currency'], (int) $r['t']);
    }
    return ['paid' => money_sorted($out['paid']), 'outstanding' => money_sorted($out['outstanding'])];
}

/** Claims waiting for this admin (new or approved and waiting to be paid; their own claims left out). */
function expense_waiting_count(?array $user = null): int
{
    $user ??= current_user();
    if ($user === null || !feature_on('expenses') || !user_can($user, 'expenses')) {
        return 0;
    }
    [$where, $params] = expense_filter_sql([], $user);
    return (int) q_val("SELECT COUNT(*) FROM expense_claims c WHERE $where AND c.status IN ('submitted','approved') AND (c.user_id IS NULL OR c.user_id <> ?)", [...$params, (int) $user['id']]);
}

/** Claimants with claims inside the admin's chapters, for the filter. @return array<string,string> user id => name */
function expense_claimant_options(?array $user = null): array
{
    [$where, $params] = expense_filter_sql([], $user);
    $out = [];
    foreach (q_all("SELECT c.user_id, MAX(c.claimant_name) AS name FROM expense_claims c WHERE $where AND c.user_id IS NOT NULL GROUP BY c.user_id ORDER BY name LIMIT 500", $params) as $r) {
        $out[(string) $r['user_id']] = (string) $r['name'];
    }
    return $out;
}

/** One claim for a handler: 404 when missing or outside their chapters. */
function expense_admin_find(int $id): array
{
    $c = q_one(EXPENSE_SELECT . ' WHERE c.id = ?', [$id]);
    if ($c === null) {
        abort(404);
    }
    scope_require_chapter($c['chapter_id'] !== null ? (int) $c['chapter_id'] : null);
    return $c;
}

/**
 * A handler's decision: query (a question, required), approve, mark paid
 * (date and payment reference required), or decline (a note, required).
 * Nobody decides their own claim. Declining blanks the bank details at
 * once. Emails the claimant. Returns an error or null.
 * @param array{paid_on?:string, reference?:string} $payment
 */
/**
 * What the admin saw of a claim (review of stage 4): its last change, total,
 * lines and receipts. The decision form sends it back; expense_decide()
 * refuses when the claim changed in between (the claimant edited it).
 */
const EXPENSE_CHANGED_ERROR = 'The claim changed while you were looking at it: check it again.';

function expense_fingerprint(int $claimId): string
{
    $c = q_one('SELECT updated_at, total_minor, currency, status FROM expense_claims WHERE id = ?', [$claimId]);
    if ($c === null) {
        return '';
    }
    $items = array_map(static fn (array $i): string => $i['description'] . '|' . $i['unit_minor'] . '|' . $i['quantity'], expense_items($claimId));
    $files = array_column(q_all("SELECT id FROM record_attachments WHERE record_type = 'expense_claim' AND record_id = ? ORDER BY id", [$claimId]), 'id');
    return hash('sha256', implode("\n", [(string) $c['updated_at'], (string) $c['total_minor'], (string) $c['currency'], (string) $c['status'], implode(',', $files), ...$items]));
}

/** $seen: the fingerprint the decision form showed (null only for callers outside the admin form, such as tests of the rules). */
function expense_decide(int $id, string $status, string $note, array $admin, array $payment = [], ?string $seen = null): ?string
{
    if (!isset(EXPENSE_STATUSES[$status]) || in_array($status, ['submitted', 'withdrawn'], true)) {
        return 'Choose what to do with the claim.';
    }
    if (($err = workflow_note_error($note)) !== null) {
        return $err;
    }
    $note = workflow_note($note);
    if ($status === 'queried' && $note === '') {
        return 'Write the question for the claimant.';
    }
    if ($status === 'declined' && $note === '') {
        return 'Add a note saying why the claim is declined.';
    }
    $paidOn = trim((string) ($payment['paid_on'] ?? ''));
    $reference = trim((string) preg_replace('/\s+/u', ' ', (string) ($payment['reference'] ?? '')));
    if ($status === 'paid') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $paidOn);
        $today = (new DateTimeImmutable('now', site_tz()))->format('Y-m-d');
        if ($d === false || $d->format('Y-m-d') !== $paidOn || $paidOn < '2000-01-01') {
            return 'Enter the date the claim was paid.';
        }
        if ($paidOn > $today) {
            return 'The payment date cannot be in the future.';
        }
        if ($reference === '' || mb_strlen($reference) > 120) {
            return 'Enter the payment reference (up to 120 characters), for example the bank transfer reference.';
        }
    }
    $err = db_tx(static function () use ($id, $status, $note, $admin, $paidOn, $reference, $seen): ?string {
        $c = q_one('SELECT * FROM expense_claims WHERE id = ? FOR UPDATE', [$id]);
        if ($c === null) {
            return 'This claim no longer exists.';
        }
        // Review of stage 4: the scope is checked again on the locked row, and the decision applies to what the admin saw.
        if (!scope_allows_chapter($c['chapter_id'] !== null ? (int) $c['chapter_id'] : null, $admin)) {
            return 'This claim is not in your ' . chapter_word(true, true) . '.';
        }
        if ($seen !== null && !hash_equals(expense_fingerprint($id), $seen)) {
            return EXPENSE_CHANGED_ERROR;
        }
        if ($c['user_id'] !== null && (int) $c['user_id'] === (int) $admin['id']) {
            return 'You made this claim, so another admin has to ' . ($status === 'paid' ? 'pay' : ($status === 'approved' ? 'approve' : 'handle')) . ' it.';
        }
        if (!workflow_allows(EXPENSE_ADMIN_MOVES, (string) $c['status'], $status)) {
            return 'The claim is already ' . strtolower(EXPENSE_STATUSES[$c['status']] ?? $c['status']) . '.';
        }
        $bank = expense_bank($c);
        if (expense_note_has_bank($note, $bank) || expense_note_has_bank($reference, $bank)) {
            return EXPENSE_NOTE_BANK_ERROR;
        }
        $set = ['status' => $status, 'admin_note' => $note, 'decided_by' => (int) $admin['id'], 'decided_at' => utc_now()];
        if ($status === 'approved') {
            $set += ['approved_by' => (int) $admin['id'], 'approved_at' => utc_now()];
        } elseif ($status === 'paid') {
            $set += ['paid_on' => $paidOn, 'payment_reference' => $reference, 'paid_by' => (int) $admin['id'], 'paid_at' => utc_now()];
        } elseif ($status === 'declined') {
            $set += ['bank_sealed' => null, 'bank_blanked_at' => utc_now()];
        }
        db_update('expense_claims', $id, $set);
        workflow_log('expense_claim', $id, $c['user_id'] !== null ? (int) $c['user_id'] : null, (string) $c['status'], $status, $note, (int) $admin['id']);
        return null;
    });
    if ($err !== null) {
        return $err;
    }
    expense_notify_claimant($id);
    return null;
}

// ---- Emails (never the bank details) ---------------------------------------------------------------

/** Email the admins who handle the claim (not the claimant) about a new or answered claim. Returns how many were sent. */
function expense_notify_handlers(int $id, bool $answered = false): int
{
    $c = q_one(EXPENSE_SELECT . ' WHERE c.id = ?', [$id]);
    if ($c === null || !email_template_available('expense_new')) {
        return 0;
    }
    $n = 0;
    foreach (workflow_reviewers('expenses', $c['chapter_id'] !== null ? (int) $c['chapter_id'] : null) as $r) {
        if ($c['user_id'] !== null && (int) $r['id'] === (int) $c['user_id']) {
            continue;
        }
        $n += send_template_mail((string) $r['email'], (string) $r['display_name'], 'expense_new', [
            'title' => (string) $c['title'], 'claimant' => (string) $c['claimant_name'], 'total' => money((int) $c['total_minor'], (string) $c['currency']),
            'chapter' => (string) ($c['chapter_name'] ?? 'no ' . chapter_word(false, true)),
            'what' => $answered ? 'was answered and sent back' : 'was sent',
            'admin_url' => base_url('/admin/expenses/' . $id),
        ]) ? 1 : 0;
    }
    return $n;
}

/** Email the claimant about the new status of their claim. */
function expense_notify_claimant(int $id): void
{
    $c = q_one(EXPENSE_SELECT . ' WHERE c.id = ?', [$id]);
    if ($c === null || $c['user_id'] === null || $c['claimant_status'] !== 'active') {
        return;
    }
    $first = (string) $c['claimant_name'];
    if ($c['claimant_role'] === 'member' && ($m = member_for_user((int) $c['user_id'])) !== null) {
        $first = (string) $m['first_name'];
    }
    send_template_mail((string) $c['claimant_email'], $first, 'expense_status', [
        'title' => (string) $c['title'], 'total' => money((int) $c['total_minor'], (string) $c['currency']),
        'status' => EXPENSE_STATUSES[$c['status']] ?? (string) $c['status'],
        'note' => (string) $c['admin_note'] !== '' ? ($c['status'] === 'queried' ? 'Our question: ' : 'A note from us: ') . $c['admin_note'] : '',
        'next' => match ((string) $c['status']) {
            'queried' => 'Please open your claim and answer the question: it then comes back to us.',
            'approved' => 'We will pay it into the account you gave and let you know when it is paid.',
            'paid' => 'It was paid on ' . report_date((string) $c['paid_on']) . ' with the reference ' . $c['payment_reference'] . '.',
            'declined' => 'The bank details you gave were removed from the claim.',
            default => 'We will email you again when it changes.',
        },
        'claim_url' => base_url(expense_claimant_url($c)),
    ]);
}

// ---- CSV, export, deletion, cron ---------------------------------------------------------------------

/** CSV rows (header first) for the admin's filters and chapters. No bank details. @return list<list<string>> */
function expense_csv_rows(array $f): array
{
    [$where, $params] = expense_filter_sql($f);
    $rows = [['claim_id', 'title', 'claimant', 'claimant_type', 'chapter', 'currency', 'total', 'status', 'lines', 'receipts', 'sent_at', 'approved_at', 'approved_by', 'paid_on', 'payment_reference', 'paid_by', 'note_to_claimant', 'decided_by']];
    $kinds = ['officer' => 'Officer', 'staff' => 'Admin', 'group' => 'Group'];
    foreach (q_all(EXPENSE_SELECT . " WHERE $where ORDER BY c.created_at DESC, c.id DESC", $params) as $c) {
        $lines = array_map(static fn (array $i): string => $i['description'] . ' x ' . expense_quantity_text((string) $i['quantity']) . ' @ ' . money_input((int) $i['unit_minor'], (string) $c['currency']) . ' = ' . money_input((int) $i['total_minor'], (string) $c['currency']), expense_items((int) $c['id']));
        $rows[] = [
            (string) $c['id'], (string) $c['title'], (string) $c['claimant_name'], $kinds[$c['claimant_kind']] ?? (string) $c['claimant_kind'], (string) ($c['chapter_name'] ?? ''),
            (string) $c['currency'], money_input((int) $c['total_minor'], (string) $c['currency']), EXPENSE_STATUSES[$c['status']] ?? (string) $c['status'], implode('; ', $lines), (string) $c['files'],
            (string) $c['created_at'], (string) ($c['approved_at'] ?? ''), (string) ($c['approved_by_name'] ?? ''), (string) ($c['paid_on'] ?? ''), (string) $c['payment_reference'], (string) ($c['paid_by_name'] ?? ''),
            (string) $c['admin_note'], (string) ($c['decided_by_name'] ?? ''),
        ];
    }
    return $rows;
}

/**
 * For the claimant's data export: their claims with lines, receipts' names,
 * their bank details (while held) and the status history with only their
 * own words (other people's notes are left out).
 * @return list<array>
 */
function expense_export(int $userId): array
{
    $out = [];
    foreach (expenses_of_user($userId) as $c) {
        $timeline = [];
        foreach (q_all("SELECT status_from, status_to, note, actor_id, created_at FROM record_history WHERE record_type = 'expense_claim' AND record_id = ? AND owner_visible = 1 ORDER BY id", [(int) $c['id']]) as $h) {
            $mine = $h['actor_id'] !== null && (int) $h['actor_id'] === $userId;
            $timeline[] = ['status' => $h['status_to'], 'at' => $h['created_at'], 'by' => $mine ? 'you' : 'the organisation', 'your_note' => $mine ? (string) $h['note'] : ''];
        }
        $out[] = [
            'title' => $c['title'], 'details' => $c['details'], 'chapter' => $c['chapter_name'], 'currency' => $c['currency'],
            'lines' => array_map(static fn (array $i): array => ['description' => $i['description'], 'unit_cost' => money_input((int) $i['unit_minor'], (string) $c['currency']), 'quantity' => expense_quantity_text((string) $i['quantity']), 'total' => money_input((int) $i['total_minor'], (string) $c['currency'])], expense_items((int) $c['id'])),
            'total' => money_input((int) $c['total_minor'], (string) $c['currency']), 'status' => $c['status'],
            'bank_details' => expense_bank($c), 'receipts' => array_column(attachments_for('expense_claim', (int) $c['id']), 'original_name'),
            'paid_on' => $c['paid_on'], 'payment_reference' => $c['payment_reference'], 'sent_at' => $c['created_at'], 'history' => $timeline,
        ];
    }
    return $out;
}

/** Why a claim may not be deleted (null = it may): paid claims stay for the accounting-records period. */
function expense_delete_problem(array $c): ?string
{
    if (in_array($c['status'], ['declined', 'withdrawn'], true)) {
        return null;
    }
    if ($c['status'] === 'paid') {
        $years = payment_settings()['retention_years'];
        $limit = (new DateTimeImmutable('now', site_tz()))->modify("-$years years")->format('Y-m-d');
        return $c['paid_on'] !== null && (string) $c['paid_on'] < $limit ? null
            : 'Paid claims are kept for the accounting-records period in Payment settings (' . pluralise($years, 'year') . ' after payment).';
    }
    return 'Only declined or withdrawn claims, and paid claims older than the accounting-records period, can be deleted. Decide this claim first.';
}

/** Delete claims with their lines, history and receipts: rows in one transaction, files after it. @param list<int> $ids */
function expense_delete(array $ids): void
{
    if ($ids === []) {
        return;
    }
    $media = db_tx(static fn (): array => expense_delete_rows($ids));
    attachments_purge_media($media);
}

/** The row part of expense_delete() (inside a transaction). @param list<int> $ids @return list<int> media ids to purge after the commit */
function expense_delete_rows(array $ids): array
{
    if ($ids === []) {
        return [];
    }
    $in = db_placeholders(count($ids));
    $media = attachments_media_of('expense_claim', $ids);
    q("DELETE FROM record_attachments WHERE record_type = 'expense_claim' AND record_id IN ($in)", $ids);
    q("DELETE FROM record_history WHERE record_type = 'expense_claim' AND record_id IN ($in)", $ids);
    q("DELETE FROM expense_claims WHERE id IN ($in)", $ids);
    return $media;
}

/**
 * Account deletion (inside account_delete()'s transaction). Paid claims are
 * kept as the organisation's records: the claimant's user id goes (the
 * claimant name stays), the bank details are blanked, and their history is
 * kept (owner_user_id NULL, so the FK cascade no longer removes it) with
 * the claimant's own words removed and their name taken out of the
 * admins' notes. Every other claim is deleted with its history.
 * @return list<int> receipt media ids to purge after the commit
 */
function expenses_account_purge(int $userId): array
{
    $claims = q_all('SELECT id, status, claimant_name FROM expense_claims WHERE user_id = ? FOR UPDATE', [$userId]);
    $keep = array_map('intval', array_column(array_filter($claims, static fn (array $c): bool => $c['status'] === 'paid'), 'id'));
    $drop = array_map('intval', array_column(array_filter($claims, static fn (array $c): bool => $c['status'] !== 'paid'), 'id'));
    $media = expense_delete_rows($drop);
    if ($keep !== []) {
        $in = db_placeholders(count($keep));
        q("UPDATE expense_claims SET user_id = NULL, bank_sealed = NULL, bank_blanked_at = COALESCE(bank_blanked_at, UTC_TIMESTAMP()) WHERE id IN ($in)", $keep);
        q("UPDATE record_history SET owner_user_id = NULL WHERE record_type = 'expense_claim' AND record_id IN ($in)", $keep);
        q("UPDATE record_history SET note = '' WHERE record_type = 'expense_claim' AND record_id IN ($in) AND actor_id = ?", [...$keep, $userId]);
        // Names of the claimant in the admins' notes ("Hi Ada, ...") become "the claimant".
        $names = [(string) q_val('SELECT display_name FROM users WHERE id = ?', [$userId])];
        if (($m = member_for_user($userId)) !== null) {
            array_push($names, member_full_name($m), (string) $m['first_name'], (string) $m['last_name']);
        }
        $names = array_merge($names, array_column($claims, 'claimant_name'));
        $names = array_values(array_unique(array_filter(array_map('trim', $names), static fn (string $n): bool => mb_strlen($n) >= 2)));
        usort($names, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a)); // full names first
        $anonymise = static function (string $note) use ($names): string {
            foreach ($names as $n) {
                $note = (string) preg_replace('/\b' . preg_quote($n, '/') . '\b/iu', 'the claimant', $note);
            }
            return mb_substr($note, 0, WORKFLOW_NOTE_MAX);
        };
        foreach (q_all("SELECT id, note FROM record_history WHERE record_type = 'expense_claim' AND record_id IN ($in) AND note <> ''", $keep) as $h) {
            if (($note = $anonymise((string) $h['note'])) !== $h['note']) {
                q('UPDATE record_history SET note = ? WHERE id = ?', [$note, (int) $h['id']]);
            }
        }
        // Review of stage 4: the last note kept on the claim itself too.
        foreach (q_all("SELECT id, admin_note FROM expense_claims WHERE id IN ($in) AND admin_note <> ''", $keep) as $c) {
            if (($note = $anonymise((string) $c['admin_note'])) !== $c['admin_note']) {
                q('UPDATE expense_claims SET admin_note = ? WHERE id = ?', [$note, (int) $c['id']]);
            }
        }
    }
    return $media;
}

/**
 * Daily privacy work (runs whether or not the feature is on): blank the
 * bank details of claims paid more than the set number of days ago (and of
 * any declined or withdrawn claim still holding them), and remove the
 * receipts of former claimants' paid claims once the accounting-records
 * period has passed. Returns [blanked, receipts removed].
 * @return array{0:int,1:int}
 */
function expenses_privacy_run(?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable('now', utc());
    $today = $now->setTimezone(site_tz());
    $days = expense_settings()['blank_days'];
    $cutoff = $today->modify("-$days days")->format('Y-m-d');
    $blanked = q("UPDATE expense_claims SET bank_sealed = NULL, bank_blanked_at = UTC_TIMESTAMP()
                   WHERE bank_sealed IS NOT NULL AND ((status = 'paid' AND paid_on <= ?) OR status IN ('declined','withdrawn'))", [$cutoff])->rowCount();
    $years = payment_settings()['retention_years'];
    $old = $today->modify("-$years years")->format('Y-m-d');
    $ids = array_map('intval', array_column(q_all("SELECT DISTINCT c.id FROM expense_claims c JOIN record_attachments a ON a.record_type = 'expense_claim' AND a.record_id = c.id
                                                     WHERE c.user_id IS NULL AND c.status = 'paid' AND c.paid_on < ? LIMIT 500", [$old]), 'id'));
    $removed = 0;
    if ($ids !== []) {
        $media = db_tx(static function () use ($ids): array {
            $media = attachments_media_of('expense_claim', $ids);
            q("DELETE FROM record_attachments WHERE record_type = 'expense_claim' AND record_id IN (" . db_placeholders(count($ids)) . ')', $ids);
            return $media;
        });
        attachments_purge_media($media);
        $removed = count($media);
    }
    return [$blanked, $removed];
}

function cron_expense_privacy(): string
{
    [$b, $r] = expenses_privacy_run();
    return "$b claim(s) had their bank details blanked, $r old receipt file(s) deleted";
}
