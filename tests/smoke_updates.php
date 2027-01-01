<?php
declare(strict_types=1);

// Addendum I5, end to end: a whole copy of Gather is installed in a temporary
// folder, served by php -S, and updated through the admin screens: one good
// package, one whose migration fails (everything must come back), and refusals.
//   php tests/smoke_updates.php        (empties the test database)
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/bootstrap.php';
require_once BASE . '/src/updater/apply.php';
$fails = 0;
$checks = 0;
function check(string $what, bool $ok, string $why = ''): void
{
    global $fails, $checks;
    $checks++;
    $fails += $ok ? 0 : 1;
    echo $ok ? "ok    $what\n" : "FAIL  $what\n      $why\n";
}
function run(array $cmd): string
{
    $p = proc_open($cmd, [['file', '/dev/null', 'r'], ['pipe', 'w'], ['redirect', 1]], $pipes);
    $out = (string) stream_get_contents($pipes[1]);
    $code = proc_close($p);
    if ($code !== 0) {
        throw new RuntimeException(implode(' ', $cmd) . ": $out");
    }
    return $out;
}

$port = (int) (getenv('GATHER_UPDATE_TEST_PORT') ?: 8098);
$base = "http://127.0.0.1:$port";
$tmp = sys_get_temp_dir() . '/gather-update-site-' . bin2hex(random_bytes(4));
mkdir($tmp);
$tmp = (string) realpath($tmp);
$site = "$tmp/site";
$proc = null;
register_shutdown_function(static function () use ($tmp, &$proc): void {
    if (is_resource($proc)) {
        proc_terminate($proc);
    }
    upd_remove_tree($tmp);
});

// ---- The installed site: the files a package would hold ------------------------
$top = ['bin', 'docs', 'migrations', 'public/assets', 'src', 'templates', 'themes', 'vendor', 'demo-assets'];
mkdir("$site/public", 0755, true);
foreach ($top as $d) {
    if (is_dir(BASE . "/$d")) {
        run(['cp', '-R', BASE . "/$d", "$site/$d"]);
    }
}
foreach (['.htaccess', 'CREDITS.md', 'config.example.php', 'public/index.php', 'public/.htaccess'] as $f) {
    copy(BASE . "/$f", "$site/$f");
}
foreach (['backups', 'bin', 'cache', 'icons', 'logs', 'mail', 'originals', 'updates', 'variants'] as $d) {
    mkdir("$site/storage/$d", 0755, true);
}
mkdir("$site/public/uploads", 0755, true);
run(['find', $site, '-name', '.DS_Store', '-delete']);
$pair = sodium_crypto_sign_keypair();
file_put_contents("$tmp/key", base64_encode(sodium_crypto_sign_secretkey($pair)));
$manifest = static fn (string $dir, string $v, string $commit, string $date): string => run([PHP_BINARY, BASE . '/bin/release-manifest', $dir, $v, str_repeat($commit, 40), $date, "$tmp/key"]);

/** Build a package from the site's program files plus changes. */
$package = static function (string $name, string $commit, string $date, callable $change) use ($tmp, $site, $manifest): string {
    $dir = "$tmp/pkg-$name";
    mkdir("$dir/public", 0755, true);
    mkdir("$dir/storage/updates", 0755, true);
    touch("$dir/storage/updates/.gitkeep");
    foreach (['bin', 'docs', 'migrations', 'public/assets', 'src', 'templates', 'themes', 'vendor', 'demo-assets', '.htaccess', 'CREDITS.md', 'config.example.php', 'public/index.php', 'public/.htaccess'] as $p) {
        if (file_exists("$site/$p")) {
            run(['cp', '-R', "$site/$p", "$dir/$p"]);
        }
    }
    $change($dir);
    $manifest($dir, $name, $commit, $date);
    $zip = new ZipArchive();
    $zip->open("$tmp/gather-$name.zip", ZipArchive::CREATE);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        $n = 'gather/' . substr($f->getPathname(), strlen($dir) + 1);
        $zip->addFile($f->getPathname(), $n);
        $zip->setCompressionName($n, ZipArchive::CM_STORE);
    }
    $zip->close();
    return "$tmp/gather-$name.zip";
};
$good = $package('2.0.0', 'b', '2027-02-01', static function (string $d): void {
    file_put_contents("$d/migrations/998_update_test.sql", "CREATE TABLE update_test (id INT PRIMARY KEY);\nINSERT INTO update_test VALUES (7);\n");
    file_put_contents("$d/src/lib/update_test_marker.php", "<?php\n// new in 2.0.0\n");
    file_put_contents("$d/docs/README.md", "\nupdate test\n", FILE_APPEND);
    file_put_contents("$d/public/.htaccess", "\n# new rule in 2.0.0\n", FILE_APPEND);
    unlink("$d/CREDITS.md");
});
$manifest($site, '1.0.0', 'a', '2027-01-01');
file_put_contents("$site/public/.htaccess", "\n# the owner's own rule\n", FILE_APPEND);

// ---- Its database, config and server ------------------------------------------------
drop_all_tables(db());
migrate(db());
settings_all([]);
$uid = create_user('owner@example.test', 'owner-password-123', 'super_admin', 'Olu Owner');
$c = (array) require __DIR__ . '/config.test.php';
$c['base_url'] = $base;
$c['updates'] = ['keys' => [base64_encode(sodium_crypto_sign_publickey($pair))]];
file_put_contents("$site/config.php", '<?php return ' . var_export($c, true) . ';');
$configHash = hash_file('sha256', "$site/config.php");
$env = ['GATHER_CONFIG' => "$site/config.php", 'GATHER_DNS' => 'off'] + getenv();
$proc = proc_open([PHP_BINARY, '-d', 'upload_max_filesize=120M', '-d', 'post_max_size=130M', '-S', "127.0.0.1:$port", '-t', "$site/public", "$site/public/index.php"],
    [['file', '/dev/null', 'r'], ['file', "$tmp/server.log", 'a'], ['file', "$tmp/server.log", 'a']], $pipes, $site, $env);

/** @return array{status:int,body:string,location:string} */
$http = static function (string $path, ?array $post = null, bool $anon = false) use ($base, $tmp): array {
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_HEADER => true]);
    if (!$anon) {
        curl_setopt_array($ch, [CURLOPT_COOKIEFILE => "$tmp/jar", CURLOPT_COOKIEJAR => "$tmp/jar"]);
    }
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    }
    $r = (string) curl_exec($ch);
    $n = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    return ['status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'body' => substr($r, $n), 'location' => preg_match('/^location:\s*(\S+)/mi', substr($r, 0, $n), $m) ? $m[1] : ''];
};
for ($i = 0; $i < 100 && $http('/robots.txt')['status'] === 0; $i++) {
    usleep(100000);
}
$submit = static function (string $page, string $to, array $in) use ($http): array {
    $b = $http($page)['body'];
    preg_match('/name="_csrf" value="([0-9a-f]{64})"/', $b, $m);
    return $http($to, $in + ['_csrf' => $m[1] ?? '']);
};
/** Follow the admin's page until it goes back to the Updates screen. */
$follow = static function (string $url) use ($http): array {
    $seen = [];
    for ($i = 0; $i < 120; $i++) {
        $r = $http($url);
        if ($r['status'] !== 503) {
            return [$r, $seen];
        }
        preg_match('/role="status">([^<]+)</', $r['body'], $m);
        $seen[] = $m[1] ?? '?';
        if ($i === 0) {
            $v = $http('/', null, true);
            $seen['visitor'] = $v['status'] . (str_contains($v['body'], 'Back in a minute') ? ' page' : '');
        }
        usleep(300000);
    }
    return [$r, $seen];
};
$flash = static fn (): string => preg_match('/class="flash [a-z]+" role="status">.*?<span>(.*?)<\/span>/s', $http('/admin/updates')['body'], $m) ? html_entity_decode($m[1], ENT_QUOTES) : '';

$r = $submit('/login', '/login', ['email' => 'owner@example.test', 'password' => 'owner-password-123']);
check('the owner logs in', $r['status'] === 303 && $r['location'] === '/admin', $r['status'] . ' ' . $r['location']);
$r = $http('/admin/updates');
check('the Updates screen shows the installed version', $r['status'] === 200 && str_contains($r['body'], '1.0.0') && str_contains($r['body'], 'Upload a package'), $r['status'] . mb_substr(strip_tags($r['body']), 0, 300));

// ---- Refusals ------------------------------------------------------------------
$upload = static fn (string $zip): array => $submit('/admin/updates', '/admin/updates/upload', ['package' => new CURLFile($zip, 'application/zip', basename($zip))]);
copy($good, "$tmp/bad.zip");
$z = new ZipArchive();
$z->open("$tmp/bad.zip");
$z->addFromString('gather/src/load.php', '<?php // changed after signing');
$z->close();
$upload("$tmp/bad.zip");
$msg = $flash();
check('a package with a changed file is refused', str_contains($msg, 'damaged') && !is_file("$site/storage/updates/staged.json"), $msg);
file_put_contents("$tmp/plain.zip", 'not a zip');
$upload("$tmp/plain.zip");
check('something that is not a zip is refused', str_contains($msg = $flash(), 'not a .zip'), $msg);
check('refused packages leave nothing behind', (glob("$site/storage/updates/20*") ?: []) === []);

// ---- A good update ------------------------------------------------------------------
$upload($good);
$r = $http('/admin/updates');
check('a good package is checked and ready', str_contains($r['body'], 'Gather 2.0.0 is ready') && str_contains($r['body'], 'public/.htaccess'), mb_substr(strip_tags($r['body']), 0, 600));
$r = $submit('/admin/updates', '/admin/updates/install', ['up_password' => 'wrong-password']);
check('installing needs the password', !str_contains($r['location'], 'run=') && !is_file("$site/storage/updates/active.json"), $r['location']);
$r = $submit('/admin/updates', '/admin/updates/install', ['up_password' => 'owner-password-123']);
check('installing starts', str_starts_with($r['location'], '/admin/updates?run='), $r['status'] . ' ' . $r['location'] . ' ' . $flash());
$cli = proc_open([PHP_BINARY, "$site/bin/migrate", '--status'], [['file', '/dev/null', 'r'], ['pipe', 'w'], ['pipe', 'w']], $cp, $site, $env);
stream_get_contents($cp[1]);
$err = stream_get_contents($cp[2]);
check('commands wait while an update runs', proc_close($cli) === 75 && str_contains((string) $err, 'being installed'), (string) $err);
$wrong = $http('/admin/updates?run=' . str_repeat('0', 48), null, true);
check('the progress page needs its token', $wrong['status'] === 503 && !str_contains($wrong['body'], 'Updating Gather'));
[$end, $seen] = $follow($r['location']);
check('the admin page follows it to the end', $end['status'] === 303 && $end['location'] === '/admin/updates', json_encode([$end['status'], $seen]));
check('visitors see the short page with 503', ($seen['visitor'] ?? '') === '503 page', (string) ($seen['visitor'] ?? ''));
$r = $http('/admin/updates');
check('the screen says it is done, and the admin is still logged in', $r['status'] === 200 && str_contains($r['body'], 'Gather 2.0.0 was installed') && str_contains($r['body'], 'Kept as they are'), mb_substr(strip_tags($r['body']), 0, 500));
check('new files are there, dropped ones are gone', is_file("$site/src/lib/update_test_marker.php") && !is_file("$site/CREDITS.md") && str_contains((string) file_get_contents("$site/docs/README.md"), 'update test'));
check('the database change ran', (int) q_val('SELECT id FROM update_test') === 7);
check('the owner\'s .htaccess is kept', str_contains((string) file_get_contents("$site/public/.htaccess"), "the owner's own rule") && !str_contains((string) file_get_contents("$site/public/.htaccess"), 'new rule in 2.0.0'));
check('config.php is untouched', hash_file('sha256', "$site/config.php") === $configHash);
check('the site works again', $http('/', null, true)['status'] === 200);
check('a backup was made and the package is cleaned up', count(glob("$site/storage/backups/gather-*-db.sql*") ?: []) === 1 && (glob("$site/storage/updates/20*") ?: []) === [] && !is_dir("$site/storage/updates/active"));
check('it is in the audit log', (int) q_val("SELECT COUNT(*) FROM audit_log WHERE summary = 'Gather updated to 2.0.0' AND user_id = ?", [$uid]) === 1);
$upload($good);
check('the same version is not installed twice', str_contains($msg = $flash(), 'already installed'), $msg);

// ---- An update whose migration fails -----------------------------------------------
$broken = $package('3.0.0', 'c', '2027-03-01', static function (string $d): void {
    file_put_contents("$d/migrations/999_broken.sql", "CREATE TABLE half_done (id INT PRIMARY KEY);\nDELETE FROM update_test;\nTHIS IS NOT SQL;\n");
    file_put_contents("$d/src/lib/only_in_three.php", "<?php\n");
    file_put_contents("$d/docs/README.md", "\nversion three\n", FILE_APPEND);
    unlink("$d/src/lib/update_test_marker.php");
});
$upload($broken);
$r = $submit('/admin/updates', '/admin/updates/install', ['up_password' => 'owner-password-123']);
[$end, $seen] = $follow($r['location']);
check('the failed update ends by itself', $end['status'] === 303, json_encode([$r['location'], $end['status'], $seen]));
$r = $http('/admin/updates');
check('the screen says what happened', $r['status'] === 200 && str_contains($r['body'], 'The old version was put back') && str_contains($r['body'], 'Installed: <strong>2.0.0'), mb_substr(strip_tags($r['body']), 0, 500));
check('the old files are back', is_file("$site/src/lib/update_test_marker.php") && !is_file("$site/src/lib/only_in_three.php") && !is_file("$site/migrations/999_broken.sql") && !str_contains((string) file_get_contents("$site/docs/README.md"), 'version three'));
check('the database is back', (int) q_val('SELECT COUNT(*) FROM update_test') === 1 && q_val("SHOW TABLES LIKE 'half_done'") === null && q_val("SELECT version FROM schema_migrations WHERE version = '999_broken.sql'") === null);
check('the site works again after undoing', $http('/', null, true)['status'] === 200 && $http('/admin')['status'] === 200);

// ---- A closed browser: a visit carries on; and the database step on its own --------------
$submit('/admin/updates', '/admin/updates/discard', []);
file_put_contents("$site/migrations/999_late.sql", "CREATE TABLE late_table (id INT PRIMARY KEY);\n");
$r = $http('/admin');
check('unfinished updates show on the Overview', str_contains($r['body'], 'An update is not finished'));
$r = $submit('/admin/updates', '/admin/updates/install', ['database_only' => '1', 'up_password' => 'owner-password-123']);
check('the database step starts', str_starts_with($r['location'], '/admin/updates?run='), $r['location'] . $flash());
$visits = 0;
for ($i = 0; $i < 40 && is_file("$site/storage/updates/active.json"); $i++) {
    $s = json_decode((string) file_get_contents("$site/storage/updates/active.json"), true);
    $s['touched'] = time() - 60; // the admin's page has been closed for a minute
    file_put_contents("$site/storage/updates/active.json", json_encode($s));
    $http('/', null, true);
    $visits++;
    usleep(300000);
    clearstatcache(); // the server removes the file, which PHP 8.2 does not notice here by itself
}
check('visits alone finish it', !is_file("$site/storage/updates/active.json") && q_val("SHOW TABLES LIKE 'late_table'") !== null, "$visits visits");

$log = (string) file_get_contents("$tmp/server.log") . (is_file("$site/storage/logs/php-error.log") ? (string) file_get_contents("$site/storage/logs/php-error.log") : '');
$bad = array_filter(explode("\n", $log), static fn (string $l): bool => (bool) preg_match('/PHP (Warning|Notice|Deprecated|Fatal)|Uncaught/', $l));
check('no PHP warnings', $bad === [], implode("\n      ", array_slice($bad, 0, 5)));
drop_all_tables(db());
printf("\n%d checks, %d failed\n", $checks, $fails);
exit($fails > 0 ? 1 : 0);
