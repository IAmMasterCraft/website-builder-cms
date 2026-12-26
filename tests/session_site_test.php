<?php
declare(strict_types=1);

// A login session is valid only on the installation that made it, even when
// several sites of one hosting account share PHP's session folder.

/** One request with the given cookies. Cookies the answer sets are merged into $cookies. */
function sst_http(string $url, array &$cookies = [], ?array $post = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIE => implode('; ', array_map(static fn ($k, $v): string => "$k=$v", array_keys($cookies), $cookies)),
    ] + ($post === null ? [] : [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]));
    $raw = (string) curl_exec($ch);
    $size = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    preg_match_all('/^Set-Cookie:\s*([^=]+)=([^;\r\n]*)/mi', substr($raw, 0, $size), $m, PREG_SET_ORDER);
    foreach ($m as [, $name, $value]) {
        if ($value === '' || $value === 'deleted') {
            unset($cookies[$name]);
        } else {
            $cookies[$name] = $value;
        }
    }
    $body = substr($raw, $size);
    return [
        'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
        'body' => $body,
        'csrf' => preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $body, $c) ? $c[1] : '',
    ];
}

function sst_login(string $base, array &$cookies, string $email): void
{
    $form = sst_http("$base/login", $cookies);
    $r = sst_http("$base/login", $cookies, ['_csrf' => $form['csrf'], 'email' => $email, 'password' => 'correct horse battery']);
    same(303, $r['status'], "login on $base");
    same(200, sst_http("$base/admin", $cookies)['status'], "logged in on $base");
}

/**
 * Run $fn with the addresses of two sites: same accounts (one database, so
 * user ids and session versions match), own app_key each, one session folder.
 */
function sst_two_sites(callable $fn): void
{
    $dir = sys_get_temp_dir() . '/gather-two-sites-' . bin2hex(random_bytes(4));
    mkdir("$dir/sessions", 0700, true);
    $procs = $bases = [];
    try {
        foreach (['a', 'b'] as $site) {
            $probe = stream_socket_server('tcp://127.0.0.1:0');
            $address = stream_socket_get_name($probe, false);
            fclose($probe);
            $bases[] = $base = "http://$address";
            $config = ['app_key' => bin2hex(random_bytes(32)), 'base_url' => $base] + config_all();
            file_put_contents("$dir/$site.php", '<?php return ' . var_export($config, true) . ';');
            $log = ['file', "$dir/$site.log", 'a'];
            $procs[] = proc_open(
                [PHP_BINARY, '-d', "session.save_path=$dir/sessions", '-S', $address, '-t', BASE . '/public', BASE . '/public/index.php'],
                [['file', '/dev/null', 'r'], $log, $log],
                $pipes,
                BASE,
                ['GATHER_CONFIG' => "$dir/$site.php", 'GATHER_DNS' => 'off'] + getenv()
            );
            for ($i = 0; $i < 50 && !($up = @stream_socket_client("tcp://$address")); $i++) {
                usleep(100000);
            }
            ok((bool) ($up ?? false), "site $site started");
            fclose($up);
        }
        $fn(...$bases);
    } finally {
        foreach ($procs as $p) {
            proc_terminate($p);
            proc_close($p);
        }
        array_map('unlink', array_merge(glob("$dir/sessions/*") ?: [], glob("$dir/*.*") ?: []));
        rmdir("$dir/sessions");
        rmdir($dir);
    }
}

test('sessions: a cookie copied to another site with the same session folder is not a login there', function (): void {
    $email = (string) q_val('SELECT email FROM users WHERE id = ?', [fixture_admin()]);
    sst_two_sites(static function (string $a, string $b) use ($email): void {
        $mine = $other = [];
        sst_login($a, $mine, $email);
        $csrfA = sst_http("$a/login", $mine)['csrf'] ?: sst_http("$a/logout", $mine)['csrf'];
        ok($csrfA !== '', 'site A shows its CSRF token');

        sst_http("$b/login", $other); // learn the name of site B's cookie
        $copied = [array_key_first($other) => reset($mine)];
        $r = sst_http("$b/admin", $copied);
        ok($r['status'] !== 200, 'the admin area of site B stays closed (got ' . $r['status'] . ')');
        ok(reset($copied) !== reset($mine), 'site B gives the browser a session of its own');

        $again = [array_key_first($other) => reset($mine)];
        $csrfB = sst_http("$b/login", $again)['csrf'];
        ok($csrfB !== '' && $csrfB !== $csrfA, 'the CSRF token does not cross either');

        same(200, sst_http("$a/admin", $mine)['status'], 'the session on site A is left alone');
    });
});

test('sessions: one browser can be logged in to two copies on the same host name', function (): void {
    $email = (string) q_val('SELECT email FROM users WHERE id = ?', [fixture_admin()]);
    sst_two_sites(static function (string $a, string $b) use ($email): void {
        $cookies = []; // cookies ignore the port, so both sites get all of them
        sst_login($a, $cookies, $email);
        ok(sst_http("$b/admin", $cookies)['status'] !== 200, 'not logged in to the second copy');
        same(200, sst_http("$a/admin", $cookies)['status'], 'still logged in to the first');
        sst_login($b, $cookies, $email);
        same(200, sst_http("$a/admin", $cookies)['status'], 'logged in to both');

        $form = sst_http("$b/logout", $cookies);
        same(303, sst_http("$b/logout", $cookies, ['_csrf' => $form['csrf']])['status']);
        contains('You have been logged out.', sst_http("$b/login", $cookies)['body'], 'the message after logging out still shows');
        ok(sst_http("$b/admin", $cookies)['status'] !== 200, 'logged out of the second');
        same(200, sst_http("$a/admin", $cookies)['status'], 'and still logged in to the first');
    });
});

/** Run $fn as another installation (its own config values), then come back. */
function sst_as_site(array $overrides, callable $fn): mixed
{
    $saved = config_all();
    config_all(array_replace_recursive($saved, $overrides));
    try {
        return $fn();
    } finally {
        config_all($saved);
    }
}

test('sessions: current_user() accepts only this installation\'s mark', function (): void {
    $id = fixture_admin();
    act_as($id);
    $mine = $_SESSION;
    foreach (['another key' => ['app_key' => str_repeat('k', 64)], 'the same key, another database' => ['db' => ['name' => 'other_site']]] as $case => $site) {
        $_SESSION = $mine;
        sst_as_site($site, function () use ($case, $id): void {
            session_keep_current($id);
            same(null, current_user(true), $case);
            ok(!isset($_SESSION['user_id']) && !isset($_SESSION['sv']), "$case: login removed");
        });
    }
    $_SESSION = $mine;
    same($id, current_user(true)['id'], 'still fine at home');
    unset($_SESSION['site']);
    same(null, current_user(true), 'a session from before the mark must log in again');
});

test('sessions: logging in takes nothing along from another site\'s session', function (): void {
    [$a, $b] = [fixture_admin(), fixture_admin()];
    sst_as_site(['app_key' => str_repeat('k', 64)], fn () => act_as($a));
    $_SESSION['imp'] = ['admin_id' => $a, 'admin_sv' => 0, 'member_id' => $b, 'expires' => time() + 600];
    login_user($b);
    same($b, current_user()['id']);
    ok(!is_impersonating(), 'no view as a member comes along');
});

test('sessions: the mark gives nothing away about the key and exists before the installer wrote one', function (): void {
    ok(!str_contains(session_site_mark(), (string) config('app_key')));
    $installed = session_site_mark();
    $fresh = sst_as_site(['app_key' => ''], fn (): string => session_site_mark());
    ok(strlen($fresh) === 64 && $fresh !== $installed);
});
