<?php
declare(strict_types=1);

// Addendum G stage 3: currency per national chapter (G9, decision DG8), chapter
// admins' payments, and draft previews limited to a chapter admin's scope.
// Uses helpers of payments_test.php (pay_reset, pay_member, pay_item,
// pay_report, pay_charge), addendum_g_test.php (g_reset, g_chapter, G_LAGOS,
// G_IKEJA) and addendum_g5_test.php (g5_status, g5_post).

use Core\HttpException;

/**
 * A GBP site with Nigeria (NGN) > Lagos State > Ikeja, the United Kingdom
 * (no currency of its own) and Ghana (GHS). Members in Ikeja and in the UK.
 * @return array<string,mixed>
 */
function g9_world(): array
{
    pay_reset();
    g_reset();
    $w = [];
    $w['super'] = fixture_admin();
    act_as($w['super']);
    $w['ng'] = g_chapter('Nigeria', 'national', ['country' => 'NG'], ['currency' => 'NGN']);
    $w['lagos'] = g_chapter('Lagos State', 'state', ['country' => 'NG', 'state' => G_LAGOS], ['parent_id' => (string) $w['ng']]);
    $w['ikeja'] = g_chapter('Ikeja', 'local', ['country' => 'NG', 'state' => G_LAGOS, 'area' => G_IKEJA], ['parent_id' => (string) $w['lagos']]);
    $w['uk'] = g_chapter('United Kingdom', 'national', ['country' => 'GB']);
    $w['gh'] = g_chapter('Ghana', 'national', ['country' => 'GH'], ['currency' => 'GHS']);
    $w['ada'] = pay_member('Ada');
    $w['tom'] = pay_member('Tom');
    member_chapter_set($w['ada']['member_id'], $w['ikeja']);
    member_chapter_set($w['tom']['member_id'], $w['uk']);
    $w['admin'] = dm_staff(['payments']);
    act_as($w['super']);
    return $w;
}

/** Save a chapter through the content model as an admin would; returns field errors. */
function g9_save_chapter(int $id, array $change): array
{
    $type = content_type('branches');
    $row = q_one('SELECT * FROM branches WHERE id = ?', [$id]);
    $input = $change + ['name' => $row['name'], 'slug' => $row['slug'], 'level' => $row['level'], 'parent_id' => (string) ($row['parent_id'] ?? ''), 'status' => $row['status'],
        'place_country' => (string) ($row['country_code'] ?? ''), 'place_state' => (string) ($row['admin1_code'] ?? ''), 'place_area' => (string) ($row['admin2_code'] ?? '')];
    if (!array_key_exists('currency', $change) && $row['currency'] !== null) {
        $input['currency'] = $row['currency'];
    }
    [$data, $errors] = content_validate($type, $input, $row);
    if ($errors === []) {
        content_save($type, $data, $input, $id);
        chapters_reset();
    }
    return $errors;
}

test('G9 migration 035: chapter currency, item chapter and currency, payment chapter', function (): void {
    foreach ([['branches', 'currency'], ['payment_items', 'chapter_id'], ['payment_items', 'currency'], ['payments', 'chapter_id']] as [$t, $c]) {
        ok(q_val('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$t, $c]) !== null, "$t.$c");
    }
});

test('G9 chapter currency: national sets it, state and local inherit, none = the site currency', function (): void {
    $w = g9_world();
    same('NGN', chapter_currency($w['ng']));
    same('NGN', chapter_currency($w['lagos']), 'a state chapter uses its national chapter’s');
    same('NGN', chapter_currency($w['ikeja']), 'a local chapter too');
    same('GBP', chapter_currency($w['uk']), 'no currency of its own: the site’s');
    same('GBP', chapter_currency(null));
    same('NGN', member_currency($w['ada']['member_id']));
    same('GBP', member_currency($w['tom']['member_id']));
    // Only national chapters keep a currency; a bad code is refused.
    same([], g9_save_chapter($w['lagos'], ['currency' => 'USD']));
    same(null, q_val('SELECT currency FROM branches WHERE id = ?', [$w['lagos']]), 'state chapters store none');
    same('NGN', chapter_currency($w['lagos']));
    ok(isset(g9_save_chapter($w['uk'], ['currency' => 'XYZ'])['currency']), 'unknown code refused');
    same([], g9_save_chapter($w['uk'], ['currency' => 'GBP']));
    same('GBP', chapter_currency($w['uk']));
    // The form shows the field for national chapters only, and not to chapter admins.
    ok(chapter_currency_field_shown(['level' => 'national']));
    ok(!chapter_currency_field_shown(['level' => 'state']) && !chapter_currency_field_shown(['level' => 'local']));
    request('GET', '/admin/branches/' . $w['ng'] . '/edit');
    $html = g_page(\Admin\Content::class, 'edit', '/admin/branches/' . $w['ng'] . '/edit', ['type' => 'branches', 'id' => (string) $w['ng']]);
    contains('name="currency"', $html);
    contains('<option value="NGN" selected', $html);
    $html = g_page(\Admin\Content::class, 'edit', '/admin/branches/' . $w['lagos'] . '/edit', ['type' => 'branches', 'id' => (string) $w['lagos']]);
    not_contains('name="currency"', $html);
    $scoped = fixture_admin('admin', ['content', 'payments']);
    admin_chapters_set($scoped, [$w['ng']]);
    act_as($scoped);
    $html = g_page(\Admin\Content::class, 'edit', '/admin/branches/' . $w['ng'] . '/edit', ['type' => 'branches', 'id' => (string) $w['ng']]);
    not_contains('name="currency"', $html, 'chapter admins do not change currencies');
    same([], g9_save_chapter($w['ng'], ['currency' => 'USD', 'desk_body' => '<p>Hi</p>']));
    same('NGN', chapter_currency($w['ng']), 'a chapter admin’s save keeps the stored currency');
});

test('G9 locking: a chapter currency is locked once an item, charge or payment uses it', function (): void {
    $w = g9_world();
    same([], g9_save_chapter($w['gh'], ['currency' => 'USD']), 'free while nothing uses it');
    same([], g9_save_chapter($w['gh'], ['currency' => 'GHS']));
    ok(!chapter_currency_locked($w['ng']));
    pay_item(['name' => 'Ikeja levy', 'chapter_id' => (string) $w['ikeja']]); // an item of a local chapter locks the national currency
    ok(chapter_currency_locked($w['ng']) && chapter_currency_locked($w['ikeja']) && !chapter_currency_locked($w['gh']));
    $errors = g9_save_chapter($w['ng'], ['currency' => 'USD']);
    ok(isset($errors['currency']), 'a locked chapter currency cannot be changed');
    contains('locked', $errors['currency']);
    same('NGN', chapter_currency($w['ng']));
    same([], g9_save_chapter($w['ng'], ['currency' => 'NGN', 'desk_body' => '<p>Welcome</p>']), 'other changes still save');
    // Moving Lagos State (with Ikeja's item) under Ghana, or making Nigeria a state chapter, would change the currency too.
    ok(isset(g9_save_chapter($w['lagos'], ['parent_id' => (string) $w['gh']])['parent_id']), 'move to another currency refused');
    // A chapter whose currency is in use cannot be deleted; one in the site currency can.
    $e = throws(DomainException::class, static fn () => content_delete(content_type('branches'), $w['ng']));
    contains('currency', $e->getMessage());
    content_delete(content_type('branches'), $w['uk']);
    // A payment ("Other") by a member of a chapter locks it too.
    $w2 = g9_world();
    pay_report($w2['tom'], 'other', '5.00', ['other_name' => 'Raffle']);
    ok(chapter_currency_locked($w2['uk']));
    ok(isset(g9_save_chapter($w2['uk'], ['currency' => 'EUR'])['currency']));
    same([], g9_save_chapter($w2['uk'], ['currency' => 'GBP']), 'setting the same currency it already uses is not a change');
});

test('G9 pricing: chapter items, charges and donations use the chapter currency; untagged stay in the site currency', function (): void {
    $w = g9_world();
    $dues = pay_item(['name' => 'Lagos dues', 'amount' => '5,000', 'chapter_id' => (string) $w['lagos']]);
    $global = pay_item(['name' => 'Global dues', 'amount' => '30.00']);
    $byChapter = pay_item(['name' => 'Nigeria dues', 'amount' => '2,500.50', 'applies_to' => 'chapter', 'chapter' => (string) $w['ng']]);
    $gift = pay_item(['name' => 'Nigeria gift', 'amount_mode' => 'any', 'amount' => '', 'applies_to' => 'nobody', 'chapter_id' => (string) $w['ng']]);
    same(['NGN', (string) $w['lagos'], 500000], [payment_item($dues)['currency'], (string) payment_item($dues)['chapter_id'], (int) payment_item($dues)['amount_minor']], 'parsed in kobo');
    same(['GBP', null, 3000], [payment_item($global)['currency'], payment_item($global)['chapter_id'], (int) payment_item($global)['amount_minor']]);
    same(['NGN', $w['ng']], [payment_item($byChapter)['currency'], (int) payment_item($byChapter)['chapter_id']], '“members of a chapter” belongs to it');
    same('NGN', payment_item($gift)['currency']);
    // A JPY chapter's items have no decimals.
    same([], g9_save_chapter($w['gh'], ['currency' => 'JPY']));
    [, $errors] = payment_item_validate(['name' => 'Yen', 'amount' => '15.50', 'applies_to' => 'everyone', 'chapter_id' => (string) $w['gh']]);
    ok(isset($errors['amount']), 'decimals of the chapter currency');
    foreach ([$dues, $global, $byChapter] as $id) {
        payment_item_set_status($id, 'open');
    }
    payment_item_set_status($gift, 'open');
    // The chapter's item reaches only its members; their charge is in naira.
    $has = static fn (int $item, int $mid): bool => q_val('SELECT 1 FROM payment_charges WHERE item_id = ? AND member_id = ?', [$item, $mid]) !== null;
    ok($has($dues, $w['ada']['member_id']) && !$has($dues, $w['tom']['member_id']));
    ok($has($global, $w['ada']['member_id']) && $has($global, $w['tom']['member_id']));
    $charges = array_column(payment_member_charges($w['ada']['member_id']), 'currency', 'item_name');
    same(['GBP', 'NGN', 'NGN'], [$charges['Global dues'], $charges['Lagos dues'], $charges['Nigeria dues']]);
    // Optional chapter items: only members of the chapter (or below it) see and choose them.
    same(['Nigeria gift'], array_column(payment_member_choices($w['ada']['member_id'])['optional'], 'name'));
    same([], payment_member_choices($w['tom']['member_id'])['optional']);
    [, $errors] = payment_validate(['target' => 'i' . $gift, 'amount' => '10', 'paid_on' => payment_today(), 'method' => 'cash'], $w['tom']['member_id'], false);
    ok(isset($errors['target']), 'another chapter’s donation cannot be chosen');
    // Every creation path stores the right currency and chapter.
    $p1 = pay_report($w['ada'], 'c' . pay_charge($dues, $w['ada']['member_id'])['id'], '5,000');
    $p2 = pay_report($w['ada'], 'c' . pay_charge($global, $w['ada']['member_id'])['id'], '30.00');
    $p3 = pay_report($w['ada'], 'i' . $gift, '1,000');
    $p4 = pay_report($w['ada'], 'other', '700', ['other_name' => 'Tea']);
    $p5 = pay_report($w['tom'], 'other', '7.00', ['other_name' => 'Tea']);
    $row = static fn (int $id): array => array_values(q_one('SELECT currency, chapter_id, amount_minor FROM payments WHERE id = ?', [$id]));
    same(['NGN', $w['lagos'], 500000], [$row($p1)[0], (int) $row($p1)[1], (int) $row($p1)[2]]);
    same(['GBP', null, 3000], [$row($p2)[0], $row($p2)[1], (int) $row($p2)[2]]);
    same(['NGN', $w['ng'], 100000], [$row($p3)[0], (int) $row($p3)[1], (int) $row($p3)[2]]);
    same(['NGN', $w['ikeja'], 70000], [$row($p4)[0], (int) $row($p4)[1], (int) $row($p4)[2]], '“Other” uses the member’s chapter currency');
    same(['GBP', $w['uk'], 700], [$row($p5)[0], (int) $row($p5)[1], (int) $row($p5)[2]]);
    [$rec] = payment_record($w['admin'], payment_validate(['target' => 'c' . pay_charge($byChapter, $w['ada']['member_id'])['id'], 'amount' => '2,500.50', 'paid_on' => payment_today(), 'method' => 'cash'], $w['ada']['member_id'], true)[0], null);
    same('NGN', q_val('SELECT currency FROM payments WHERE id = ?', [$rec]), 'admin-recorded payment');
    payment_approve($p1, $w['admin']);
    [$rev] = payment_reverse($p1, $w['admin'], 'Bounced');
    same(['NGN', $w['lagos']], [q_val('SELECT currency FROM payments WHERE id = ?', [$rev]), (int) q_val('SELECT chapter_id FROM payments WHERE id = ?', [$rev])], 'reversal copies both');
    // Item chapter and currency are fixed once it has charges; duplicates keep them.
    [$d] = payment_item_validate(['name' => 'Lagos dues', 'chapter_id' => (string) $w['gh'], 'applies_to' => 'everyone', 'amount' => '1'], payment_item($dues));
    same([$w['lagos'], 'NGN'], [$d['chapter_id'], $d['currency']]);
    $copy = payment_item_duplicate($dues, $w['super']);
    same([$w['lagos'], 'NGN'], [(int) payment_item($copy)['chapter_id'], payment_item($copy)['currency']]);
    // Charge amount changes are read in the item's currency.
    $c = pay_charge($global, $w['ada']['member_id']);
    same(null, payment_charge_set_amount((int) $c['id'], $w['admin'], '25.50', 'Concession'));
    same(2550, (int) pay_charge($global, $w['ada']['member_id'])['amount_minor']);
});

test('G9 totals: a two-currency site never adds kobo to pence; report, CSV, dashboard and checks are per currency', function (): void {
    $w = g9_world();
    $ng = pay_item(['name' => 'Naira dues', 'amount' => '5,000', 'chapter_id' => (string) $w['ng']]);
    $uk = pay_item(['name' => 'Pound dues', 'amount' => '30.00']);
    payment_item_set_status($ng, 'open');
    payment_item_set_status($uk, 'open');
    $admin = $w['admin'];
    $today = payment_today();
    foreach ([[$w['ada'], 'c' . pay_charge($ng, $w['ada']['member_id'])['id'], '5,000', 'cash'], [$w['ada'], 'c' . pay_charge($uk, $w['ada']['member_id'])['id'], '30.00', 'cash'],
        [$w['tom'], 'c' . pay_charge($uk, $w['tom']['member_id'])['id'], '12.50', 'bank_transfer'], [$w['ada'], 'other', '250.75', 'cash']] as [$m, $target, $amount, $method]) {
        payment_approve(pay_report($m, $target, $amount, ['method' => $method, 'other_name' => 'Hall']), $admin);
    }
    // The ledger itself: 500000 + 25075 kobo, 3000 + 1250 pence.
    $ledger = array_map('intval', array_column(q_all("SELECT currency, SUM(amount_minor) AS t FROM payments WHERE status = 'approved' GROUP BY currency ORDER BY currency"), 't', 'currency')); // MySQL 8 does not sort groups by itself
    same(['GBP' => 4250, 'NGN' => 525075], $ledger);
    $r = payment_report(substr($today, 0, 4) . '-01-01', $today);
    same(['GBP' => 4250, 'NGN' => 525075], $r['totals'], 'one total per currency, site currency first');
    foreach ($r['items'] as $i) {
        ok(in_array($i['currency'], ['GBP', 'NGN'], true));
    }
    same(['Pound dues|GBP' => 4250, 'Naira dues|NGN' => 500000, 'Other|NGN' => 25075], array_combine(array_map(static fn (array $i): string => $i['name'] . '|' . $i['currency'], $r['items']), array_map(static fn (array $i): int => (int) $i['total'], $r['items'])));
    $methods = [];
    foreach ($r['methods'] as $m) {
        $methods[$m['method'] . '|' . $m['currency']] = (int) $m['total'];
    }
    same(['cash|GBP' => 3000, 'bank_transfer|GBP' => 1250, 'cash|NGN' => 525075], $methods);
    same(2, count($r['months']), 'a month row per currency');
    // The CSV: rows per currency and one total row per currency, matching the payments.
    act_as($admin['id']);
    request('GET', '/admin/payments/reports.csv', [], ['from' => substr($today, 0, 4) . '-01-01', 'to' => $today]);
    ob_start();
    \Admin\Payments::reportsCsv([]);
    $csv = array_map(static fn (string $l): array => str_getcsv($l, ',', '"', ''), array_filter(explode("\n", ltrim((string) ob_get_clean(), "\xEF\xBB\xBF"))));
    $totals = [];
    foreach ($csv as $line) {
        if ($line[0] === 'total') {
            $totals[$line[4]] = $line[3];
        }
    }
    same(['GBP' => '42.50', 'NGN' => '5250.75'], $totals, 'CSV totals per currency');
    $items = array_values(array_filter($csv, static fn (array $l): bool => $l[0] === 'item'));
    same([['Pound dues', '42.50', 'GBP'], ['Naira dues', '5000.00', 'NGN'], ['Other', '250.75', 'NGN']], array_map(static fn (array $l): array => [$l[1], $l[3], $l[4]], $items));
    // Dashboard, member totals and the text shown on screen.
    same(['GBP' => 4250, 'NGN' => 525075], payment_dashboard()['month']);
    same('£42.50 and ₦5,250.75', money_totals(payment_dashboard()['month']));
    same('<span class="money-lines"><span>£42.50</span><span>₦5,250.75</span></span>', money_totals_html(payment_dashboard()['month']));
    $t = payment_member_totals($w['ada']['member_id']);
    same(['GBP' => 3000, 'NGN' => 525075], $t['paid_year']);
    same([], $t['outstanding'], 'nothing owed');
    same('£0.00', money_totals($t['outstanding']));
    $html = e_get(\Admin\Payments::class, 'reports', '/admin/payments/reports');
    contains('<span class="money-lines"><span>£42.50</span><span>₦5,250.75</span></span>', $html);
    contains('<th scope="col">Currency</th>', $html);
    // System health checks per currency: no drift; drift in one currency is named with its code.
    same(true, payments_totals_check()['ok']);
    same([], payments_reconcile());
    q('UPDATE payment_items SET collected_minor = collected_minor + 1 WHERE id = ?', [$ng]);
    $check = payments_totals_check();
    ok(!$check['ok']);
    contains('NGN', $check['detail']);
    not_contains('GBP', $check['detail']);
    payments_reconcile(true);
    // A record in another currency than its item would be reported by the reconcile.
    q("UPDATE payments SET currency = 'GBP' WHERE item_id = ? LIMIT 1", [$ng]);
    ok(array_filter(payments_reconcile(), static fn (string $l): bool => str_contains($l, 'differs from its item')) !== []);
});

test('G9 receipts and amounts in words use the payment’s own currency', function (): void {
    $w = g9_world();
    $ng = pay_item(['name' => 'Naira dues', 'amount' => '1,250', 'chapter_id' => (string) $w['ng']]);
    payment_item_set_status($ng, 'open');
    $id = pay_report($w['ada'], 'c' . pay_charge($ng, $w['ada']['member_id'])['id'], '1,250');
    payment_approve($id, $w['admin']);
    $data = receipt_view_data(payment_find($id));
    same('₦1,250.00', $data['amount']);
    same('One thousand two hundred and fifty naira', $data['amount_words']);
    $gb = pay_report($w['tom'], 'other', '30.50', ['other_name' => 'Hall']);
    payment_approve($gb, $w['admin']);
    same('Thirty pounds and fifty pence', receipt_view_data(payment_find($gb))['amount_words']);
    act_as($w['ada']['user_id']);
    request('GET', '/account/payments/' . $id . '/receipt');
    ob_start();
    try {
        \Account\Payments::receipt(['id' => (string) $id]);
    } finally {
        $html = (string) ob_get_clean();
    }
    contains('₦1,250.00', $html);
    contains('naira', $html);
    // The member's own pages show their totals per currency.
    $html = g_page(\Account\Payments::class, 'index', '/account/payments');
    contains('₦1,250.00', $html);
    // The report form for a member with charges in two currencies names the currency on each choice.
    $uk = pay_item(['name' => 'Pound dues', 'amount' => '30.00']);
    payment_item_set_status($uk, 'open');
    act_as($w['ada']['user_id']);
    $html = g_page(\Account\Payments::class, 'create', '/account/payments/new');
    contains('Amount (in the currency of what you paid for)', $html);
    contains('(NGN)', $html);
    contains('data-currency="GBP"', $html);
    act_as($w['tom']['user_id']);
    contains('Amount (GBP)', g_page(\Account\Payments::class, 'create', '/account/payments/new'), 'one currency: as before');
});

test('G9 chapter admins: their chapters’ payments, items and charges; other rows 404; settings stay global', function (): void {
    $w = g9_world();
    $ng = pay_item(['name' => 'Naira dues', 'amount' => '5,000', 'chapter_id' => (string) $w['ng']]);
    $uk = pay_item(['name' => 'Pound dues', 'amount' => '30.00']);
    $gh = pay_item(['name' => 'Cedi dues', 'amount' => '50', 'chapter_id' => (string) $w['gh']]);
    $lg = pay_item(['name' => 'Lagos levy', 'amount' => '500', 'chapter_id' => (string) $w['lagos']]);
    foreach ([$ng, $uk, $gh, $lg] as $i) {
        payment_item_set_status($i, 'open');
    }
    $in = pay_report($w['ada'], 'c' . pay_charge($ng, $w['ada']['member_id'])['id'], '5,000');
    $inGlobal = pay_report($w['ada'], 'c' . pay_charge($uk, $w['ada']['member_id'])['id'], '30.00'); // their member, a site-wide item
    $out = pay_report($w['tom'], 'c' . pay_charge($uk, $w['tom']['member_id'])['id'], '30.00');
    $scoped = fixture_admin('admin', array_keys(admin_permissions()));
    admin_chapters_set($scoped, [$w['lagos']]);
    act_as($scoped);
    ok(user_can(current_user(), 'payments'), 'chapter admins keep the payments key');
    foreach (['/admin/payments', '/admin/payments/all', '/admin/payments/all.csv', '/admin/payments/record', '/admin/payments/reports', '/admin/payments/reports.csv', '/admin/payments/bulk-approve',
        '/admin/payments/items', '/admin/payments/items/new', '/admin/payments/items/3', '/admin/payments/items/3.csv', '/admin/payments/items/3/edit', '/admin/payments/items/3/status',
        '/admin/payments/items/3/remind', '/admin/payments/items/3/members', '/admin/payments/member/4', '/admin/payments/member/4/charges', '/admin/payments/charges/5',
        '/admin/payments/6', '/admin/payments/6/approve', '/admin/payments/6/reverse', '/admin/payments/6/receipt'] as $path) {
        ok(scope_route_allowed($path), "allowed: $path");
    }
    foreach (['/admin/settings/payments', '/admin/payments/preferences', '/admin/payments/items/3/message'] as $path) {
        ok(!scope_route_allowed($path), "global: $path");
    }
    $show = static fn (int $id): int => g5_status(static function () use ($id): void {
        request('GET', '/admin/payments/' . $id);
        \Admin\Payments::show(['id' => (string) $id]);
    });
    same(200, $show($in));
    same(200, $show($inGlobal), 'their member’s payment of a site-wide item');
    same(404, $show($out));
    same(404, g5_post(\Admin\Payments::class, 'approve', ['id' => (string) $out], [], '/admin/payments/' . $out . '/approve')[0]);
    same('pending', q_val('SELECT status FROM payments WHERE id = ?', [$out]));
    same(303, g5_post(\Admin\Payments::class, 'approve', ['id' => (string) $in], ['version' => payment_version(q_one('SELECT * FROM payments WHERE id = ?', [$in]))], '/admin/payments/' . $in . '/approve')[0]);
    same('approved', q_val('SELECT status FROM payments WHERE id = ?', [$in]));
    same('Ikeja (#' . $w['ikeja'] . ')', q_val("SELECT chapter FROM audit_log WHERE item_type = 'payment' AND item_id = ? ORDER BY id DESC LIMIT 1", [$in]), 'the audit names the chapter in scope (the member’s; the item is Nigeria’s)');
    act_as($w['super']);
    payment_approve($out, $w['admin']);
    act_as($scoped);
    same(404, g5_post(\Admin\Payments::class, 'reverse', ['id' => (string) $out], ['reason' => 'x'], '/admin/payments/' . $out . '/reverse')[0]);
    same(null, q_val('SELECT id FROM payments WHERE reverses_id = ?', [$out]));
    same(404, g5_status(static function () use ($out): void {
        request('GET', '/admin/payments/' . $out . '/receipt');
        \Admin\Payments::receipt(['id' => (string) $out]);
    }));
    // Receipt files: only of payments in their scope.
    $media = fixture_pdf_media(null, 'private');
    q('UPDATE payments SET receipt_media_id = ? WHERE id = ?', [$media, $out]);
    ok(!payment_receipt_can_view($media, current_user()), 'another chapter’s receipt file');
    q('UPDATE payments SET receipt_media_id = ? WHERE id = ?', [$media, $in]);
    ok(payment_receipt_can_view($media, current_user()), 'their own chapter’s receipt file');
    q('UPDATE payments SET receipt_media_id = NULL WHERE id IN (?, ?)', [$in, $out]);
    // Lists, counts and exports hold only their scope.
    same(1, payment_pending_count(true), 'their pending report only');
    $html = e_get(\Admin\Payments::class, 'all', '/admin/payments/all');
    contains('/admin/payments/' . $in . '"', $html);
    not_contains('/admin/payments/' . $out . '"', $html);
    request('GET', '/admin/payments/all.csv');
    ob_start();
    \Admin\Payments::allCsv([]);
    $csv = (string) ob_get_clean();
    ok(str_contains($csv, ',' . $in . ',payment') && !str_contains($csv, ',' . $out . ',payment'), 'CSV in scope');
    same(['NGN' => 500000], payment_report('2000-01-01', payment_today())['totals'], 'their report: their approved payment only');
    // Items: their chapters' only; out-of-scope item routes answer 404.
    $html = e_get(\Admin\Payments::class, 'items', '/admin/payments/items');
    contains('Lagos levy', $html);
    not_contains('Naira dues', $html, 'Nigeria is above their scope');
    not_contains('Pound dues', $html);
    not_contains('Cedi dues', $html);
    foreach ([$uk, $gh, $ng] as $item) {
        same(404, g5_status(static function () use ($item): void {
            request('GET', '/admin/payments/items/' . $item);
            \Admin\Payments::item(['id' => (string) $item]);
        }));
        same(404, g5_post(\Admin\Payments::class, 'itemStatus', ['id' => (string) $item], ['status' => 'closed'], '/admin/payments/items/' . $item . '/status')[0]);
        same(404, g5_post(\Admin\Payments::class, 'updateItem', ['id' => (string) $item], ['name' => 'Hacked'], '/admin/payments/items/' . $item)[0]);
    }
    same('open', payment_item($uk)['status']);
    same(200, g5_status(static function () use ($lg): void {
        request('GET', '/admin/payments/items/' . $lg);
        \Admin\Payments::item(['id' => (string) $lg]);
    }));
    // New items must belong to one of their chapters.
    [$status] = g5_post(\Admin\Payments::class, 'storeItem', [], ['name' => 'Sneaky', 'item_kind' => 'dues', 'amount' => '10', 'applies_to' => 'everyone', 'chapter_id' => ''], '/admin/payments/items');
    ok(q_val("SELECT id FROM payment_items WHERE name = 'Sneaky'") === null, 'whole-site item refused (' . $status . ')');
    g5_post(\Admin\Payments::class, 'storeItem', [], ['name' => 'Sneaky', 'item_kind' => 'dues', 'amount' => '10', 'applies_to' => 'everyone', 'chapter_id' => (string) $w['gh']], '/admin/payments/items');
    ok(q_val("SELECT id FROM payment_items WHERE name = 'Sneaky'") === null, 'another chapter refused');
    same(303, g5_post(\Admin\Payments::class, 'storeItem', [], ['name' => 'Ikeja levy', 'item_kind' => 'levy', 'amount' => '1,000', 'applies_to' => 'everyone', 'chapter_id' => (string) $w['ikeja']], '/admin/payments/items')[0]);
    same('NGN', q_val("SELECT currency FROM payment_items WHERE name = 'Ikeja levy'"));
    // Members and charges.
    same(404, g5_status(static function () use ($w): void {
        request('GET', '/admin/payments/member/' . $w['tom']['member_id']);
        \Admin\Payments::member(['id' => (string) $w['tom']['member_id']]);
    }));
    same(200, g5_status(static function () use ($w): void {
        request('GET', '/admin/payments/member/' . $w['ada']['member_id']);
        \Admin\Payments::member(['id' => (string) $w['ada']['member_id']]);
    }));
    $tomCharge = (int) pay_charge($uk, $w['tom']['member_id'])['id'];
    same(404, g5_post(\Admin\Payments::class, 'charge', ['id' => (string) $tomCharge], ['action' => 'waive', 'reason' => 'x'], '/admin/payments/charges/' . $tomCharge)[0]);
    same(0, (int) pay_charge($uk, $w['tom']['member_id'])['waived']);
    same(404, g5_post(\Admin\Payments::class, 'addCharge', ['id' => (string) $w['tom']['member_id']], ['item_id' => (string) $lg], '/admin/payments/member/' . $w['tom']['member_id'] . '/charges')[0]);
    [$st, $loc] = g5_post(\Admin\Payments::class, 'record', [], ['member_id' => (string) $w['tom']['member_id'], 'target' => 'other', 'other_name' => 'x', 'amount' => '1', 'paid_on' => payment_today(), 'method' => 'cash'], '/admin/payments/record');
    same([303, '/admin/payments/record'], [$st, $loc], 'cannot record for another chapter’s member');
    [$st] = g5_post(\Admin\Payments::class, 'record', [], ['member_id' => (string) $w['ada']['member_id'], 'target' => 'i' . $gh, 'amount' => '50', 'paid_on' => payment_today(), 'method' => 'cash'], '/admin/payments/record');
    same(null, q_val('SELECT id FROM payments WHERE item_id = ?', [$gh]), 'nor against another chapter’s item');
    // Settings, report emails and "message unpaid" stay global.
    request('GET', '/admin/settings/payments');
    same(403, throws(HttpException::class, static fn () => require_staff())->status);
    request('POST', '/admin/payments/preferences');
    same(403, throws(HttpException::class, static fn () => require_staff())->status);
    // Unscoped payment admins are unchanged.
    pay_report($w['tom'], 'other', '3.00', ['other_name' => 'Raffle']);
    act_as($scoped);
    same(1, payment_pending_count(true), 'still their one');
    act_as($w['admin']['id']);
    same(200, $show($out));
    same(2, payment_pending_count(true), 'an unscoped payments admin counts every chapter');
});

test('G5 fix: a chapter admin previews only their chapters’ drafts on the public site', function (): void {
    $w = g9_world();
    $cat = (string) q_val("SELECT id FROM categories WHERE slug = 'news'");
    $mine = fixture_content('posts', ['title' => 'Lagos draft', 'category_id' => $cat, 'status' => 'draft', 'chapter_id' => (string) $w['lagos']]);
    $other = fixture_content('posts', ['title' => 'Ghana draft', 'category_id' => $cat, 'status' => 'draft', 'chapter_id' => (string) $w['gh']]);
    $global = fixture_content('posts', ['title' => 'Site draft', 'category_id' => $cat, 'status' => 'draft']);
    $ghEvent = fixture_content('events', ['title' => 'Accra draft event', 'start_at' => local_in('+5 days'), 'status' => 'draft', 'chapter_id' => (string) $w['gh']]);
    $page = fixture_content('pages', ['title' => 'Draft page', 'body' => '<p>x</p>', 'status' => 'draft']);
    $slug = static fn (string $t, int $id): string => (string) q_val('SELECT slug FROM ' . db_ident($t) . ' WHERE id = ?', [$id]);
    $view = static function (int $postId) use ($slug): int {
        return g5_status(static function () use ($postId, $slug): void {
            request('GET', '/news/' . $slug('posts', $postId));
            \Site\Posts::show_news(['slug' => $slug('posts', $postId)]);
        });
    };
    $scoped = fixture_admin('admin', ['content', 'events']);
    admin_chapters_set($scoped, [$w['lagos']]);
    act_as($scoped);
    same(200, $view($mine), 'their own chapter’s draft');
    same(404, $view($other), 'another chapter’s draft: as for a visitor');
    same(404, $view($global), 'a global draft: as for a visitor');
    same(404, g5_status(static function () use ($ghEvent, $slug): void {
        request('GET', '/events/' . $slug('events', $ghEvent));
        \Site\Events::show(['slug' => $slug('events', $ghEvent)]);
    }));
    same(null, \Site\Pages::findVisible('id', (string) $page, current_user()), 'draft pages are global');
    act_as($w['super']);
    same(200, $view($other), 'unscoped staff preview everything as before');
    ok(\Site\Pages::findVisible('id', (string) $page, current_user()) !== null);
});
