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
});
