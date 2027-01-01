<?php
declare(strict_types=1);

// Addendum I1 (two-step login) and I2 (redirects).

function i_admin(string $role = 'super_admin'): array
{
    $email = 'i-' . bin2hex(random_bytes(4)) . '@example.org';
    $id = create_user($email, 'correct horse battery', $role, 'Ida Admin');
    return ['id' => $id, 'email' => $email, 'display_name' => 'Ida Admin'];
}

/** Set up an authenticator the way the screen does; returns the raw secret. */
function i_enrol(array $u): string
{
    act_as($u['id']);
    $secret = two_step_setup_secret($u['id']);
    $codes = two_step_setup_finish($u, totp_code($secret, intdiv(time(), 30)));
    ok(is_array($codes) && count($codes) === 10, 'ten recovery codes');
    $GLOBALS['i_codes'] = $codes;
    return $secret;
}

/** @return string where the action redirected to */
function i_run(callable $fn): string
{
    try {
        ob_start();
        $fn();
        return '';
    } catch (Core\Redirect $r) {
        return $r->location;
    } finally {
        ob_end_clean();
    }
}

test('I1 codes match the RFC 6238 test values', function (): void {
    $secret = '12345678901234567890';
    foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037'] as $t => $code) {
        same($code, totp_code($secret, intdiv($t, 30)), "time $t");
    }
    same('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', base32_encode_bytes($secret));
    same(41152263, totp_match($secret, '005 924', 0, 1234567890), 'spaces are fine');
    same(null, totp_match($secret, '005924', 41152263, 1234567890), 'a used step does not match again');
    same(null, totp_match($secret, '005924', 0, 1234567890 + 90), 'too old');
});

test('I1 is off by default and then changes nothing', function (): void {
    same(false, two_step_on());
    $u = i_admin();
    act_as($u['id']);
    ok(current_user() !== null);
    same(null, two_step_pending());
});

test('I1 on: an admin without a code is logged out everywhere, members are not asked', function (): void {
    $u = i_admin();
    $secret = i_enrol($u);
    setting_set('security.two_step', true);
    try {
        act_as($u['id']);
        same(null, current_user(), 'no code yet');
        same($u['id'], (int) two_step_pending()['id']);
        request('GET', '/admin');
        contains('/login', i_run(static fn () => Admin\Dashboard::overview([])));
        // A right code logs in; the same code does not work twice.
        $code = totp_code($secret, intdiv(time(), 30) + 1);
        ok(two_step_check($u['id'], $code), 'right code');
        two_step_pass($u['id']);
        same($u['id'], (int) current_user()['id']);
        ok(!two_step_check($u['id'], $code), 'a code works once');
        // A new login in the same browser asks again.
        request('POST', '/login', ['csrf_token' => csrf_token(), '_csrf' => csrf_token(), 'csrf' => csrf_token(), 'email' => $u['email'], 'password' => 'correct horse battery', 'next' => '/admin/posts']);
        same('/login/code?next=%2Fadmin%2Fposts', i_run(static fn () => Site\Auth::login([])));
        same(null, current_user());
        // Members log in as before.
        $m = create_user('i-member-' . bin2hex(random_bytes(3)) . '@example.org', 'correct horse battery', 'member', 'Mem Ber');
        act_as($m);
        ok(current_user() !== null, 'members are not asked');
        same(null, two_step_pending());
        // An admin without an authenticator is sent to set one up.
        $n = i_admin('admin');
        act_as($n['id']);
        same(null, current_user());
        ok(!two_step_enrolled($n['id']));
    } finally {
        setting_set('security.two_step', false);
    }
});

test('I1 recovery codes work once; wrong codes lock; a reset forgets everything', function (): void {
    $u = i_admin();
    $secret = i_enrol($u);
    $codes = $GLOBALS['i_codes'];
    ok(two_step_check($u['id'], strtoupper($codes[0])), 'recovery code, any case');
    ok(!two_step_check($u['id'], $codes[0]), 'only once');
    same(9, two_step_recovery_left($u['id']));
    $other = i_admin();
    i_enrol($other);
    ok(!two_step_check($other['id'], $codes[1]), 'not for another account');
    for ($i = 0; $i < 10; $i++) {
        two_step_check($u['id'], '000000');
    }
    ok(two_step_locked($u['id']));
    ok(!two_step_check($u['id'], $codes[1]), 'locked, even with a right code');
    ok(!str_contains((string) q_val('SELECT secret FROM two_step WHERE user_id = ?', [$u['id']]), base32_encode_bytes($secret)), 'stored sealed');
    $sv = (int) q_val('SELECT session_version FROM users WHERE id = ?', [$u['id']]);
    ok(two_step_reset($u));
    ok(!two_step_enrolled($u['id']));
    same(0, two_step_recovery_left($u['id']));
    ok((int) q_val('SELECT session_version FROM users WHERE id = ?', [$u['id']]) > $sv, 'sessions ended');
});

test('I1 switching on needs the password and a code; switching off too', function (): void {
    $u = i_admin();
    act_as($u['id']);
    $secret = two_step_setup_secret($u['id']);
    $post = static fn (array $in): array => $in + ['csrf_token' => csrf_token(), '_csrf' => csrf_token(), 'csrf' => csrf_token()];
    request('POST', '/admin/two-step/switch', $post(['on' => '1', 'switch_password' => 'wrong wrong wrong', 'switch_code' => totp_code($secret, intdiv(time(), 30))]));
    i_run(static fn () => Admin\TwoStep::switch([]));
    same(false, two_step_on(), 'wrong password');
    request('POST', '/admin/two-step/switch', $post(['on' => '1', 'switch_password' => 'correct horse battery', 'switch_code' => '000000']));
    i_run(static fn () => Admin\TwoStep::switch([]));
    same(false, two_step_on(), 'wrong code');
    request('POST', '/admin/two-step/switch', $post(['on' => '1', 'switch_password' => 'correct horse battery', 'switch_code' => totp_code($secret, intdiv(time(), 30))]));
    i_run(static fn () => Admin\TwoStep::switch([]));
    try {
        same(true, two_step_on());
        ok(current_user(true) !== null, 'the admin who switched it on stays logged in');
        request('POST', '/admin/two-step/switch', $post(['on' => '0', 'switch_password' => 'correct horse battery', 'switch_code' => '']));
        i_run(static fn () => Admin\TwoStep::switch([]));
        same(true, two_step_on(), 'off needs a code');
        request('POST', '/admin/two-step/switch', $post(['on' => '0', 'switch_password' => 'correct horse battery', 'switch_code' => totp_code($secret, intdiv(time(), 30) + 1)]));
        i_run(static fn () => Admin\TwoStep::switch([]));
        same(false, two_step_on());
        ok(two_step_enrolled($u['id']), 'the authenticator is kept');
    } finally {
        setting_set('security.two_step', false);
    }
});

test('I2 addresses are checked before they are stored', function (): void {
    same('/old', redirect_from_normalise('/old/'));
    same('/singlen.php?id=3', redirect_from_normalise('/singlen.php?id=3'));
    same('/old', redirect_from_normalise(base_url('/old')));
    foreach (['', 'old', '/', '//evil.example', '/admin/x', '/login', '/account', "/a\nb", '/api/x'] as $bad) {
        same(null, redirect_from_normalise($bad), $bad);
    }
    same('https://example.org/x', redirect_to_normalise('https://example.org/x'));
    foreach (['http://example.org', '//evil.example', 'javascript:alert(1)', "/a\r\nX: 1", 'https://a:b@example.org/', '/\\evil'] as $bad) {
        same(null, redirect_to_normalise($bad), $bad);
    }
});

test('I2 no chains, no loops, query first', function (): void {
    q('DELETE FROM redirects');
    same(null, redirect_save('/a', '/b'));
    same(null, redirect_save('/b', '/c'));
    same('/c', redirect_for_request('/a')[0], 'straight to the end');
    ok(redirect_save('/c', '/a') !== null, 'would loop');
    same(null, redirect_for_request('/c'));
    same(null, redirect_save('/p.php', '/all'));
    same(null, redirect_save('/p.php?id=3', '/three', 302));
    same(['/three', 302], redirect_for_request('/p.php?id=3'));
    same(['/all', 301], redirect_for_request('/p.php?id=4'));
    ok(redirect_save('/q', '/q?ref=1') !== null, 'a query does not make it another page');
    same(null, redirect_save('/r', '/s?x=1'));
    ok(redirect_save('/s', '/r?x=1') !== null, 'nor in a round trip');
    $r = redirect_import("/x1 /y1\n/x2, /y2\n/x3 -> /y3\nnonsense\n\n/admin /y", 301, null);
    same(3, $r['saved']);
    same(2, count($r['problems']));
});

test('I2 a changed address redirects by itself; a draft does not; changing back is clean', function (): void {
    q('DELETE FROM redirects');
    $type = content_types()['events'];
    $base = ['title' => 'Harvest', 'start_at' => '2030-01-01 10:00:00', 'timezone' => 'Europe/London', 'publish_at' => '2020-01-01 00:00:00'];
    $id = content_save($type, $base + ['slug' => 'harvest-i2', 'status' => 'published'], []);
    content_save($type, ['slug' => 'harvest-new'], [], $id);
    same(['/events/harvest-new', 301], redirect_for_request('/events/harvest-i2'));
    content_save($type, ['slug' => 'harvest-third'], [], $id);
    same('/events/harvest-third', redirect_for_request('/events/harvest-i2')[0]);
    content_save($type, ['slug' => 'harvest-i2'], [], $id);
    same(null, redirect_for_request('/events/harvest-i2'), 'its own address again');
    same('/events/harvest-i2', redirect_for_request('/events/harvest-new')[0]);
    $d = content_save($type, $base + ['slug' => 'draft-i2', 'status' => 'draft'], []);
    content_save($type, ['slug' => 'draft-i2-b'], [], $d);
    same(null, redirect_for_request('/events/draft-i2'), 'nobody saw a draft');
    $p = content_save($type, $base + ['slug' => 'public-i2', 'status' => 'published'], []);
    content_save($type, ['slug' => 'secret-plan-i2', 'status' => 'draft'], [], $p);
    same(null, redirect_for_request('/events/public-i2'), 'the new address of a hidden item is not shown');
});

test('I1 tries are counted before the code is looked at, capped per day, and the owner is told', function (): void {
    $u = i_admin();
    $secret = i_enrol($u);
    $n = static fn (string $b): int => (int) q_val('SELECT COUNT(*) FROM rate_hits WHERE bucket = ?', [$b . ':' . $u['id']]);
    same(0, $n('two-step'), 'a right code costs nothing');
    $mails = static fn (): int => (int) q_val('SELECT COUNT(*) FROM audit_log WHERE action = ? AND item_id = ?', ['two_step_locked', $u['id']]);
    for ($i = 0; $i < 10; $i++) {
        ok(!two_step_check($u['id'], '000000'));
    }
    same([10, 1], [$n('two-step'), $mails()]);
    ok(!two_step_check($u['id'], '000000'));
    same([10, 1], [$n('two-step'), $mails()], 'told once');
    q('DELETE FROM rate_hits WHERE bucket = ?', ['two-step:' . $u['id']]);
    for ($i = 0; $i < 40; $i++) {
        rate_hit('two-step-day:' . $u['id']);
    }
    ok(!two_step_check($u['id'], totp_code($secret, intdiv(time(), 30) + 1)), 'the day\'s limit');
});

test('I1 a member view that was open before the switch ends', function (): void {
    $u = i_admin();
    i_enrol($u);
    $m = create_user('i-seen-' . bin2hex(random_bytes(3)) . '@example.org', 'correct horse battery', 'group', 'Seen Group');
    act_as($u['id']);
    unset($_SESSION['ts_ok']);
    impersonation_start((array) current_user(), $m, '', false, true);
    same('', i_run(static fn () => impersonation_guard('GET', '/account')));
    setting_set('security.two_step', true);
    try {
        ok(i_run(static fn () => impersonation_guard('GET', '/account')) !== '', 'sent away');
        ok(!is_impersonating());
        same(null, current_user());
    } finally {
        setting_set('security.two_step', false);
        $_SESSION = [];
        current_user(true);
    }
});

test('I1 a borrowed session cannot make itself an account or take one over', function (): void {
    $u = i_admin();
    $v = i_admin('admin');
    act_as($u['id']);
    $post = static function (callable $fn, array $in): void {
        request('POST', '/admin/users', $in + ['_csrf' => csrf_token()]);
        i_run($fn);
    };
    $new = ['display_name' => 'Mallory', 'email' => 'mallory-i1@example.org', 'role' => 'super_admin', 'status' => 'active', 'password_mode' => 'set', 'password' => 'correct horse battery'];
    $made = static fn (): int => (int) q_val("SELECT COUNT(*) FROM users WHERE email = 'mallory-i1@example.org'");
    $post(static fn () => Admin\Users::store([]), $new);
    same(0, $made());
    ok(!isset($_SESSION['old']['values']['confirm_password']));
    $post(static fn () => Admin\Users::store([]), $new + ['confirm_password' => 'correct horse battery']);
    same(1, $made());
    $edit = ['display_name' => 'Ida', 'role' => 'admin', 'status' => 'active', 'permissions' => ['content']];
    $email = static fn (): string => (string) q_val('SELECT email FROM users WHERE id = ?', [$v['id']]);
    $post(static fn () => Admin\Users::update(['id' => (string) $v['id']]), ['email' => 'taken-i1@example.org'] + $edit);
    same($v['email'], $email(), 'a new email needs the password');
    $post(static fn () => Admin\Users::update(['id' => (string) $v['id']]), ['email' => $v['email']] + $edit);
    same('Ida', q_val('SELECT display_name FROM users WHERE id = ?', [$v['id']]), 'other changes do not');
    $post(static fn () => Admin\Backups::offsite([]), ['endpoint' => 'https://8.8.8.8', 'region' => 'auto', 'bucket' => 'b-1', 'key_id' => 'KEY1', 'keep' => '30', 'secret' => 's3cret', 'passphrase' => 'long enough words', 'passphrase_confirm' => 'long enough words']);
    same('', offsite_settings()['endpoint'], 'nor where backups go');
});
test('I2 an address in use again forgets its redirect; group pages and calendar files move along', function (): void {
    q('DELETE FROM redirects');
    $type = content_types()['events'];
    $base = ['start_at' => '2030-01-01 10:00:00', 'timezone' => 'Europe/London', 'publish_at' => '2020-01-01 00:00:00', 'status' => 'published'];
    $a = content_save($type, $base + ['title' => 'A', 'slug' => 'addr-a'], []);
    content_save($type, ['slug' => 'addr-b'], [], $a);
    same('/events/addr-b.ics', redirect_for_request('/events/addr-a.ics')[0]);
    content_save($type, $base + ['title' => 'C', 'slug' => 'addr-a'], []);
    same(null, redirect_find('/events/addr-a'), 'C lives there now');
    same(null, redirect_save('/old-c', '/events/addr-a'));
    same('/events/addr-a', redirect_for_request('/old-c')[0], 'not sent on to A');
    redirect_moved('group', '/groups/one', '/groups/two', 1, null);
    same('/groups/two', redirect_for_request('/groups/one')[0]);
    same('/groups/x', redirect_item_url('group', ['slug' => 'x']));
});

test('I2 new files with the old database: saving still works and the screens explain', function (): void {
    $type = content_types()['events'];
    $id = content_save($type, ['title' => 'M', 'slug' => 'half-updated', 'start_at' => '2030-01-01 10:00:00', 'timezone' => 'Europe/London', 'publish_at' => '2020-01-01 00:00:00', 'status' => 'published'], []);
    $u = i_admin();
    act_as($u['id']);
    q('RENAME TABLE redirects TO redirects_away, offsite_copies TO offsite_copies_away');
    q("DELETE FROM schema_migrations WHERE version = '050_site_protection.sql'");
    try {
        content_save($type, ['slug' => 'half-updated-2'], [], $id);
        same('half-updated-2', q_val('SELECT slug FROM events WHERE id = ?', [$id]));
        same(null, redirect_for_request('/events/half-updated'));
        request('GET', '/admin/backups');
        same('', i_run(static fn () => Admin\Backups::index([])));
        contains('Finish the update', throws(Core\HttpException::class, static fn () => Admin\Redirects::index([]))->getMessage());
        throws(Core\HttpException::class, static fn () => Admin\TwoStep::index([]));
    } finally {
        q('RENAME TABLE redirects_away TO redirects, offsite_copies_away TO offsite_copies');
        q("INSERT INTO schema_migrations (version) VALUES ('050_site_protection.sql')");
    }
});