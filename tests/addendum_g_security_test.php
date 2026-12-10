<?php
declare(strict_types=1);

// Addendum G security review fixes (2026-12-10): H1 chapter admins fail
// closed, H2 chapter places stay inside their parents (no capturing
// members), M1 migrations safe under strict SQL, M2 deleting a chapter keeps
// its records, M3 root chapter level, L1 reversals of members who moved away.
// Uses helpers of addendum_g_test.php, addendum_g5_test.php,
// addendum_g9_test.php and payments_test.php.

use Core\HttpException;

/** Delete a chapter as the admin screens do; returns the refusal message (null when deleted). */
function gs_delete(int $id): ?string
{
    try {
        content_delete(content_type('branches'), $id);
        chapters_reset();
        return null;
    } catch (DomainException $e) {
        return $e->getMessage();
    }
}

test('Gsec H1: a chapter an admin is limited to cannot be deleted; the key restricts it too', function (): void {
    $w = g5_world(); // admin limited to Lagos State (Lagos State + Ikeja)
    q('UPDATE users SET display_name = ? WHERE id = ?', ['Lola Lagos', $w['admin']]);
    $other = fixture_admin('admin', ['content']);
    admin_chapters_set($other, [$w['ng']]);
    act_as($other); // an admin of Nigeria deletes Lagos State, which Lola is limited to
    $msg = gs_delete($w['lagos']);
    ok($msg !== null && str_contains($msg, 'Lola Lagos'), 'refused, naming the admin: ' . (string) $msg);
    ok(q_val('SELECT id FROM branches WHERE id = ?', [$w['lagos']]) !== null);
    act_as($w['super']);
    $msg = gs_delete($w['ng']);
    ok($msg !== null && str_contains($msg, 'Lola Lagos'), 'a chapter above theirs too');
    // Through the screen: the message is shown, nothing changes.
    [$status, $loc] = g5_post(\Admin\Content::class, 'delete', ['type' => 'branches', 'id' => (string) $w['lagos']], [], '/admin/branches/' . $w['lagos'] . '/delete');
    same([303, '/admin/branches/' . $w['lagos'] . '/edit'], [$status, $loc]);
    same([$w['lagos']], admin_chapter_ids($w['admin']));
    // The database refuses it as well.
    $e = throws(PDOException::class, static fn () => q('DELETE FROM branches WHERE id = ?', [$w['lagos']]));
    same('23000', (string) $e->getCode());
    same('RESTRICT', (string) q_val("SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_admin_chapters_chapter'"));
});

test('Gsec H1: a chapter admin with no chapters left reaches nothing, never the whole site', function (): void {
    $w = g5_world();
    $cat = (string) q_val("SELECT id FROM categories WHERE slug = 'news'");
    fixture_content('posts', ['title' => 'Global news', 'category_id' => $cat, 'status' => 'published']);
    g_member('GH');
    same(1, (int) q_val('SELECT scoped FROM users WHERE id = ?', [$w['admin']]));
    q('DELETE FROM admin_chapters WHERE user_id = ?', [$w['admin']]); // however the rows went
    act_as($w['admin']);
    same([], admin_scope(), 'an empty scope');
    ok(admin_is_scoped());
    ok(!user_can(current_user(), 'pages_menus') && user_can(current_user(), 'content'), 'still only the chapter keys');
    same([], content_admin_list(content_type('posts'), ['q' => ''])['rows']);
    [$where, $params] = members_filter_sql([]);
    same(0, (int) q_val("SELECT COUNT(*) FROM members m JOIN users u ON u.id = m.user_id WHERE $where", $params));
    request('GET', '/admin/settings');
    same(403, throws(HttpException::class, static fn () => require_staff())->status);
    ok(!in_array($w['admin'], msg_team_staff_ids(), true), 'still left out of staff notices');
    scope_note_chapter(null); // a new request: nothing worked on yet
    contains('no ', (string) scope_audit_label(current_user()));
    // Only the super admin, on Users and roles, makes them an admin of the whole site.
    act_as($w['super']);
    $html = g_page(\Admin\Users::class, 'edit', '/admin/users/' . $w['admin'], ['id' => (string) $w['admin']]);
    contains('none are left', $html);
    $email = (string) q_val('SELECT email FROM users WHERE id = ?', [$w['admin']]);
    $base = ['display_name' => 'Lola', 'email' => $email, 'role' => 'admin', 'status' => 'active', 'permissions' => ['content'], 'chapters_shown' => '1'];
    g5_post(\Admin\Users::class, 'update', ['id' => (string) $w['admin']], $base + ['scope_mode' => 'chapters'], '/admin/users/' . $w['admin']);
    same(1, (int) q_val('SELECT scoped FROM users WHERE id = ?', [$w['admin']]), '“only these” with none ticked is refused');
    // A form without the chapter choice (chapters switched off) keeps the limit.
    g5_post(\Admin\Users::class, 'update', ['id' => (string) $w['admin']], array_diff_key($base, ['chapters_shown' => 1]), '/admin/users/' . $w['admin']);
    same(1, (int) q_val('SELECT scoped FROM users WHERE id = ?', [$w['admin']]));
    g5_post(\Admin\Users::class, 'update', ['id' => (string) $w['admin']], $base + ['scope_mode' => 'site', 'chapters' => [(string) $w['gh']]], '/admin/users/' . $w['admin']);
    same([0, []], [(int) q_val('SELECT scoped FROM users WHERE id = ?', [$w['admin']]), admin_chapter_ids($w['admin'])], 'the whole site, chapters cleared');
    contains('chapters none -> whole site', (string) q_val("SELECT summary FROM audit_log WHERE item_type = 'user' AND item_id = ? ORDER BY id DESC LIMIT 1", [$w['admin']]));
});

test('Gsec H2/M3: a chapter admin cannot reach beyond their chapters’ places or change their own chapters’ place, level or order', function (): void {
    $w = g5_world(); // Lagos State has a place (NG > Lagos); Lola is limited to it
    act_as($w['admin']);
    $type = content_type('branches');
    $check = static function (array $input, ?array $row = null) use ($type): array {
        [$data, $errors] = content_validate($type, $input, $row);
        return $errors + scope_content_errors($type, $data, $row);
    };
    $local = ['name' => 'Probe', 'level' => 'local', 'status' => 'published', 'parent_id' => (string) $w['lagos'], 'sort' => '0'];
    ok(isset($check($local + ['place_country' => 'NG', 'place_state' => G_KANO])['place_country']), 'another state of the country');
    ok(isset($check($local + ['place_country' => 'GH'])['place_country']), 'another country');
    ok(isset($check($local + ['place_country' => 'NG'])['place_country']), 'the whole country (wider than its parent)');
    // Another admin's chapter already covers Agege (it sits under Nigeria, outside Lola's scope).
    act_as($w['super']);
    g_chapter('Agege Youth', 'local', ['country' => 'NG', 'state' => G_LAGOS, 'area' => '25001'], ['parent_id' => (string) $w['ng']]);
    act_as($w['admin']);
    ok(isset($check($local + ['place_country' => 'NG', 'place_state' => G_LAGOS, 'place_area' => '25001'])['place_country']), 'a place another chapter already covers');
    same([], $check($local + ['place_country' => 'NG', 'place_state' => G_LAGOS, 'place_area' => '25003']), 'a new local area of Lagos State');
    // Their own (given) chapter: page and desk yes; place, level and order no.
    $row = q_one('SELECT * FROM branches WHERE id = ?', [$w['lagos']]);
    $same = ['name' => 'Lagos State', 'slug' => 'lagos-state', 'level' => 'state', 'status' => 'published', 'parent_id' => (string) $w['ng'], 'sort' => (string) $row['sort'],
        'place_country' => 'NG', 'place_state' => G_LAGOS];
    same([], $check($same + ['desk_body' => '<p>Hello</p>'], $row));
    ok(isset($check(['place_state' => G_KANO] + $same, $row)['place_country']), 'place');
    ok(isset($check(['level' => 'national', 'parent_id' => ''] + $same, $row)['parent_id']) || isset($check(['level' => 'national', 'parent_id' => ''] + $same, $row)['level']), 'level (M3)');
    ok(isset($check(['sort' => '-9999'] + $same, $row)['sort']), 'order');
    // A given chapter without a place: its local chapters cannot be given one by the chapter admin.
    q('UPDATE branches SET country_code = NULL, country_name = NULL, admin1_code = NULL, admin1_name = NULL WHERE id = ?', [$w['lagos']]);
    chapters_reset();
    ok(isset($check($local + ['place_country' => 'NG', 'place_state' => G_KANO])['place_country']), 'no place to stay inside of');
});

test('Gsec H2: every admin keeps places inside their parents; matching never uses a chapter outside its parent', function (): void {
    $w = g5_world();
    act_as($w['super']);
    $type = content_type('branches');
    [, $e] = content_validate($type, ['name' => 'Kano in Lagos', 'level' => 'local', 'status' => 'published', 'parent_id' => (string) $w['lagos'], 'place_country' => 'NG', 'place_state' => G_KANO]);
    ok(isset($e['place_country']), 'unscoped admins cannot build an inconsistent tree either');
    // Moving the parent's place away from its local chapter is refused, naming it.
    $errors = g9_save_chapter($w['lagos'], ['place_state' => G_KANO]);
    ok(isset($errors['place_country']) && str_contains($errors['place_country'], 'Ikeja'));
    // Older inconsistent data: the chapter takes no members.
    $bad = (int) db_insert('branches', ['name' => 'Kano (bad)', 'slug' => 'kano-bad', 'level' => 'local', 'parent_id' => $w['lagos'], 'status' => 'published',
        'country_code' => 'NG', 'country_name' => 'Nigeria', 'admin1_code' => G_KANO, 'admin1_name' => 'Kano', 'sort' => -9999]);
    chapters_reset();
    $kano = g_member('NG', G_KANO);
    same($w['ng'], g_chapter_of($kano), 'the Kano member stays with Nigeria');
    ok(!in_array($bad, array_column(chapter_match_index(), 'id'), true));
    // A consistent chapter that contains the member still matches.
    same($w['ikeja'], chapter_match(['country_code' => 'NG', 'admin1_code' => G_LAGOS, 'admin1_name' => 'Lagos', 'admin2_code' => G_IKEJA, 'admin2_name' => 'Ikeja']));
});

test('Gsec M2: deleting a chapter keeps payments with it and moves its content to the parent', function (): void {
    $w = g9_world();
    // The UK chapter is in the site currency: its item still keeps it from being deleted.
    $ukItem = pay_item(['name' => 'UK levy', 'amount' => '5.00', 'chapter_id' => (string) $w['uk']]);
    $msg = gs_delete($w['uk']);
    ok($msg !== null && str_contains($msg, '1 payment item'), 'refused with a payment item in the site currency: ' . (string) $msg);
    q('DELETE FROM payment_items WHERE id = ?', [$ukItem]);
    $lagosItem = pay_item(['name' => 'Lagos levy', 'amount' => '500', 'chapter_id' => (string) $w['lagos']]);
    $msg = gs_delete($w['lagos']);
    ok($msg !== null && str_contains($msg, 'payment'), 'and in its own currency: ' . (string) $msg);
    q('DELETE FROM payment_items WHERE id = ?', [$lagosItem]);
    // An "Other" payment priced for the chapter.
    $ada = $w['ada'];
    member_chapter_set($ada['member_id'], $w['lagos']);
    $p = pay_report($ada, 'other', '700', ['other_name' => 'Tea']);
    same($w['lagos'], (int) q_val('SELECT chapter_id FROM payments WHERE id = ?', [$p]));
    q("UPDATE payments SET currency = 'GBP' WHERE id = ?", [$p]); // so the currency lock does not answer first
    q('UPDATE branches SET currency = NULL WHERE id = ?', [$w['ng']]);
    chapters_reset();
    $msg = gs_delete($w['lagos']);
    ok($msg !== null && str_contains($msg, '1 payment record'), (string) $msg);
    q('DELETE FROM payments WHERE id = ?', [$p]);
    // Content of a chapter with a parent moves up; its local chapters too.
    $cat = (string) q_val("SELECT id FROM categories WHERE slug = 'news'");
    $post = fixture_content('posts', ['title' => 'Lagos post', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => (string) $w['lagos']]);
    $msgId = db_insert('contact_messages', ['name' => 'A', 'email' => 'a@example.test', 'subject' => 's', 'body' => 'b', 'chapter_id' => $w['lagos']]);
    $camp = db_insert('campaigns', ['subject' => 'Lagos news', 'blocks' => '[]', 'audience' => '{}', 'chapter_id' => $w['lagos']]);
    same(null, gs_delete($w['lagos']));
    same(null, q_val('SELECT id FROM branches WHERE id = ?', [$w['lagos']]));
    same([$w['ng'], $w['ng'], $w['ng']], [(int) q_val('SELECT chapter_id FROM posts WHERE id = ?', [$post]), (int) q_val('SELECT chapter_id FROM contact_messages WHERE id = ?', [$msgId]), (int) q_val('SELECT chapter_id FROM campaigns WHERE id = ?', [$camp])]);
    same($w['ng'], (int) q_val('SELECT parent_id FROM branches WHERE id = ?', [$w['ikeja']]), 'its local chapter now sits under Nigeria');
    // A top-level chapter with content is refused, naming what belongs to it.
    $ukPost = fixture_content('posts', ['title' => 'UK post', 'category_id' => $cat, 'status' => 'published', 'chapter_id' => (string) $w['uk']]);
    $msg = gs_delete($w['uk']);
    ok($msg !== null && str_contains($msg, '1 post'), (string) $msg);
    same((string) $w['uk'], (string) q_val('SELECT chapter_id FROM posts WHERE id = ?', [$ukPost]));
});

test('Gsec L1: a chapter admin reverses only payments of members still in their chapters', function (): void {
    $w = g9_world();
    $ng = pay_item(['name' => 'Naira dues', 'amount' => '5,000', 'chapter_id' => (string) $w['ng']]);
    payment_item_set_status($ng, 'open');
    $p = pay_report($w['ada'], 'c' . pay_charge($ng, $w['ada']['member_id'])['id'], '5,000');
    payment_approve($p, $w['admin']);
    $scoped = fixture_admin('admin', ['payments']);
    admin_chapters_set($scoped, [$w['ng']]);
    member_chapter_set($w['ada']['member_id'], $w['uk']); // Ada moved to the UK chapter
    act_as($scoped);
    same(200, g5_status(static function () use ($p): void {
        request('GET', '/admin/payments/' . $p);
        \Admin\Payments::show(['id' => (string) $p]);
    }), 'still visible (priced for Nigeria)');
    [$status, $loc] = g5_post(\Admin\Payments::class, 'reverse', ['id' => (string) $p], ['reason' => 'Bounced'], '/admin/payments/' . $p . '/reverse');
    same([303, '/admin/payments/' . $p], [$status, $loc]);
    same(null, q_val('SELECT id FROM payments WHERE reverses_id = ?', [$p]), 'not reversed');
    member_chapter_set($w['ada']['member_id'], $w['ikeja']);
    g5_post(\Admin\Payments::class, 'reverse', ['id' => (string) $p], ['reason' => 'Bounced'], '/admin/payments/' . $p . '/reverse');
    ok(q_val('SELECT id FROM payments WHERE reverses_id = ?', [$p]) !== null, 'reversed once the member is theirs');
});

test('Gsec M1: the 034 and 035 back-fills never cast text and run under strict SQL', function (): void {
    $statements = [];
    foreach (['034_chapter_admins.sql', '035_chapter_currency.sql'] as $f) {
        foreach (migration_statements((string) file_get_contents(BASE . '/migrations/' . $f)) as $st) {
            if (preg_match('/^UPDATE (campaigns c|payment_items i)\s+JOIN/', $st)) {
                $statements[] = $st;
                ok(preg_match_all('/CAST\(/', $st) === preg_match_all('/CAST\(IF\(/', $st), "every cast is guarded in $f");
            }
        }
    }
    same(2, count($statements));
    pay_reset();
    g_reset();
    $ng = g_chapter('Nigeria', 'national', ['country' => 'NG']);
    $gold = pay_item(['name' => 'Gold dues']);
    $loc = pay_item(['name' => 'Located dues']);
    $chap = pay_item(['name' => 'Chapter dues']);
    q("UPDATE payment_items SET applies_to = 'membership_type', applies_value = 'Gold' WHERE id = ?", [$gold]);
    q("UPDATE payment_items SET applies_to = 'location', applies_value = 'residence|NG|05|' WHERE id = ?", [$loc]);
    q("UPDATE payment_items SET applies_to = 'chapter', applies_value = ?, chapter_id = NULL WHERE id = ?", [(string) $ng, $chap]);
    $c1 = db_insert('campaigns', ['subject' => 'loc', 'blocks' => '[]', 'audience' => json_encode(['type' => 'location', 'value' => 'residence|NG||', 'field_id' => 0])]);
    $c2 = db_insert('campaigns', ['subject' => 'chap', 'blocks' => '[]', 'audience' => json_encode(['type' => 'chapter', 'value' => (string) $ng, 'field_id' => 0])]);
    $c3 = db_insert('campaigns', ['subject' => 'bad', 'blocks' => '[]', 'audience' => 'not json']);
    $mode = (string) q_val('SELECT @@SESSION.sql_mode');
    q("SET SESSION sql_mode = 'STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    try {
        foreach ($statements as $st) {
            db()->exec($st);
        }
    } finally {
        q('SET SESSION sql_mode = ?', [$mode]);
    }
    same([null, null, $ng], [q_val('SELECT chapter_id FROM payment_items WHERE id = ?', [$gold]), q_val('SELECT chapter_id FROM payment_items WHERE id = ?', [$loc]), (int) q_val('SELECT chapter_id FROM payment_items WHERE id = ?', [$chap])]);
    same([null, $ng, null], [q_val('SELECT chapter_id FROM campaigns WHERE id = ?', [$c1]), (int) q_val('SELECT chapter_id FROM campaigns WHERE id = ?', [$c2]), q_val('SELECT chapter_id FROM campaigns WHERE id = ?', [$c3])]);
    // 035's fallback is site_currency()'s own default; 037 puts unknown codes right.
    contains("'NGN'", (string) file_get_contents(BASE . '/migrations/035_chapter_currency.sql'));
    same('NGN', (static function (): string {
        $s = setting('payments');
        setting_set('payments', []);
        try {
            return site_currency();
        } finally {
            setting_set('payments', $s);
        }
    })());
    q("UPDATE payment_items SET currency = 'ZZZ' WHERE id = ?", [$gold]);
    q("UPDATE payment_items SET currency = 'GHS' WHERE id = ?", [$loc]);
    (require BASE . '/migrations/037_item_currency_codes.php')(db());
    same([site_currency(), 'GHS'], [(string) q_val('SELECT currency FROM payment_items WHERE id = ?', [$gold]), (string) q_val('SELECT currency FROM payment_items WHERE id = ?', [$loc])]);
    q('DELETE FROM campaigns WHERE id IN (?, ?, ?)', [$c1, $c2, $c3]);
});
