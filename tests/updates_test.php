<?php
declare(strict_types=1);

// Addendum I5: packages are checked before anything is touched, and the updater
// replaces, resumes and undoes. The run on a whole site is tests/smoke_updates.php.

/** @return array{0:string,1:string,2:string} public key (raw), manifest, signature */
function u_manifest(array $over = [], ?string $secret = null): array
{
    $pair = sodium_crypto_sign_keypair();
    $files = array_fill_keys(['public/index.php', 'src/load.php', 'src/updater/apply.php'], str_repeat('a', 64));
    foreach (migration_files() as $f) {
        $files['migrations/' . $f] = str_repeat('b', 64);
    }
    $m = $over + ['format' => 1, 'version' => '9.9.9', 'commit' => str_repeat('c', 40), 'date' => '2099-01-01T00:00:00+00:00', 'needs' => ['php' => '8.2.0', 'extensions' => ['zlib']], 'files' => $files];
    $json = json_encode($m, JSON_THROW_ON_ERROR);
    return [sodium_crypto_sign_publickey($pair), $json, base64_encode(sodium_crypto_sign_detached($json, sodium_crypto_sign_secretkey($pair)))];
}

test('I5 a package is trusted only with a right signature by a known key', function (): void {
    [$pub, $json, $sig] = u_manifest();
    same('9.9.9', update_manifest_check($json, $sig, [$pub])['version']);
    [$other] = u_manifest();
    throws(DomainException::class, static fn () => update_manifest_check($json, $sig, [$other]));
    throws(DomainException::class, static fn () => update_manifest_check(str_replace('9.9.9', '9.9.8', $json), $sig, [$pub]));
    throws(DomainException::class, static fn () => update_manifest_check($json, '', [$pub]));
    throws(DomainException::class, static fn () => update_manifest_check($json, $sig, []));
});

test('I5 a signed package still cannot reach the site\'s own files', function (): void {
    foreach (['config.php', 'CONFIG.php', '../x.php', 'a/../../x', '/etc/passwd', 'storage/logs/x.php', 'public/uploads/x.php', 'Public/Uploads/x.php', 'public/.user.ini', 'php.ini', '.git/config', "a\nb", 'a//b', 'src/./x', 'MANIFEST.json', 'x\\y'] as $bad) {
        same(null, update_path_kind($bad), $bad);
    }
    same('create', update_path_kind('storage/updates/.gitkeep'));
    same('create', update_path_kind('public/uploads/.htaccess'));
    same('replace', update_path_kind('public/.htaccess'));
    $files = json_decode(u_manifest()[1], true)['files'];
    [$pub, $json, $sig] = u_manifest(['files' => $files + ['storage/logs/x.php' => str_repeat('a', 64)]]);
    contains('must not contain', throws(DomainException::class, static fn () => update_manifest_check($json, $sig, [$pub]))->getMessage());
});

test('I5 every file in this project can be packaged', function (): void {
    foreach (['src', 'templates', 'public/assets', 'migrations', 'docs', 'themes', 'vendor', 'bin'] as $d) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASE . '/' . $d, FilesystemIterator::SKIP_DOTS)) as $f) {
            $p = substr($f->getPathname(), strlen(BASE) + 1);
            ok(update_path_kind($p) === 'replace', $p);
        }
    }
});

test('I5 older, same and unsuitable versions are refused', function (): void {
    same(null, update_unsuitable(json_decode(u_manifest()[1], true)));
    contains('PHP 99', (string) update_unsuitable(json_decode(u_manifest(['needs' => ['php' => '99.0.0']])[1], true)));
    contains('no_such_ext', (string) update_unsuitable(json_decode(u_manifest(['needs' => ['php' => '8.2.0', 'extensions' => ['no_such_ext']]])[1], true)));
    $m = json_decode(u_manifest()[1], true);
    unset($m['files']['migrations/' . migration_files()[3]]);
    contains('older than the site', (string) update_unsuitable($m));
});

test('I5 the release package is picked from GitHub\'s answer', function (): void {
    $base = 'https://github.com/' . updates_repo() . '/releases/download/v1.1.0/';
    $asset = static fn (string $n, ?string $u = null): array => ['name' => $n, 'size' => 5, 'browser_download_url' => $u ?? $base . $n];
    $r = update_github_release(['tag_name' => 'v1.1.0', 'published_at' => '2027-01-01T00:00:00Z', 'assets' => [$asset('gather-1-flat.zip'), $asset('gather-1.tar.gz'), $asset('gather-1.zip'), $asset('notes.zip')]]);
    same($base . 'gather-1.zip', $r['zip']);
    same(null, update_github_release(['tag_name' => 'v1', 'assets' => []])['zip']);
    same(null, update_github_release(['tag_name' => 'v1', 'assets' => [$asset('gather-1.zip', 'https://evil.example/gather-1.zip')]])['zip']);
    throws(DomainException::class, static fn () => update_github_release('nonsense'));
});

/** A small pretend site with an update prepared. @return array{0:string,1:array} folder, state */
function u_site(array $files, array $new, array $remove = []): array
{
    require_once BASE . '/src/updater/apply.php';
    $b = sys_get_temp_dir() . '/gather-upd-' . bin2hex(random_bytes(4));
    mkdir("$b/storage/updates/active", 0755, true);
    mkdir("$b/storage/cache", 0755, true);
    $put = static function (string $root, array $set): void {
        foreach ($set as $p => $text) {
            if (!is_dir(dirname("$root/$p"))) {
                mkdir(dirname("$root/$p"), 0755, true);
            }
            file_put_contents("$root/$p", $text);
        }
    };
    $put($b, $files);
    $put("$b/storage/updates/20270101-000000-aaaaaaaa/new", $new);
    $plan = ['replace' => array_map(static fn (string $t): string => hash('sha256', $t), $new), 'remove' => $remove, 'kept' => [], 'modes' => [], 'from' => "$b/storage/updates/20270101-000000-aaaaaaaa/new"];
    file_put_contents("$b/storage/updates/active/plan.json", json_encode($plan));
    $s = ['token' => 't', 'phase' => 'save', 'i' => 0, 'started' => time() - 10, 'tries' => [], 'user_id' => 1, 'from' => '1', 'to' => '2'];
    upd_save_state($b, $s);
    return [$b, $s];
}

test('I5 files are saved, replaced and removed; the old ones are kept until the end', function (): void {
    [$b, $s] = u_site(['a.php' => 'old a', 'gone.php' => 'old gone', 'config.php' => 'mine'], ['a.php' => 'new a', 'dir/b.php' => 'new b'], ['gone.php']);
    try {
        $s = upd_slice($b, $s);
        same('migrate', $s['phase'], 'stops before the new version is loaded');
        same('new a', file_get_contents("$b/a.php"));
        same('new b', file_get_contents("$b/dir/b.php"));
        ok(!is_file("$b/gone.php"));
        same('mine', file_get_contents("$b/config.php"));
        same('old gone', file_get_contents("$b/storage/updates/active/old/gone.php"));
        // The next step fails: everything goes back.
        $s = upd_failed($s, 'test failure');
        same('undo', $s['phase']);
        $s = upd_slice($b, $s);
        same('finish', $s['phase']);
        same('old a', file_get_contents("$b/a.php"));
        same('old gone', file_get_contents("$b/gone.php"));
        ok(!is_file("$b/dir/b.php"), 'a file the update added is gone');
        same(null, upd_slice($b, $s));
        $last = json_decode((string) file_get_contents("$b/storage/updates/last.json"), true);
        same([false, true, 'test failure'], [$last['ok'], $last['undone'], $last['error']]);
        ok(upd_state($b) === null, 'visitors are let in again');
    } finally {
        upd_remove_tree($b);
    }
});

test('I5 a damaged file stops the update and undoes it; a killed step is retried, then given up', function (): void {
    [$b, $s] = u_site(['a.php' => 'old a'], ['a.php' => 'new a', 'b.php' => 'new b']);
    try {
        file_put_contents("$b/storage/updates/20270101-000000-aaaaaaaa/new/b.php", 'changed on disk');
        $s = upd_slice($b, $s);
        same('undo', $s['phase']);
        $s = upd_slice($b, $s);
        same('old a', file_get_contents("$b/a.php"));
        ok(!is_file("$b/b.php"));
        same([], array_filter(scandir($b) ?: [], static fn (string $f): bool => str_starts_with($f, '.gather-update')), 'no temporary files left');
    } finally {
        upd_remove_tree($b);
    }
    [$b, $s] = u_site([], ['a.php' => 'x']);
    try {
        $s['phase'] = 'migrate';
        $s['tries'] = ['migrate' => 1]; // the request that ran the migrations never came back
        $s['db_changed'] = true;
        $s['backup'] = 'x';
        $s = upd_slice($b, $s);
        same('undo_db', $s['phase'], 'a half-done migration is never run again: back to the backup');
        contains('time or memory limit', $s['error']);
        $f = upd_failed(['phase' => 'undo_db', 'i' => 0, 'error' => 'first'], 'second');
        same(['stuck', 'first', 'second'], [$f['phase'], $f['error'], $f['stuck_why']]);
        same('finish', upd_failed(['phase' => 'backup', 'i' => 0], 'x')['phase'], 'nothing was changed yet, so nothing to undo');
    } finally {
        upd_remove_tree($b);
    }
});

test('I5 undoing waits out a short problem; a stuck update is tried again later', function (): void {
    [$b, $s] = u_site(['d/a.php' => 'old a'], ['d/a.php' => 'new a']);
    try {
        $s = upd_slice($b, $s);
        $s = upd_failed($s, 'first problem');
        rename("$b/d", "$b/d-away"); // the folder cannot be used for a moment
        file_put_contents("$b/d", '');
        $s = upd_slice($b, $s);
        same('undo', $s['phase'], 'not given up at once');
        same('undo', upd_slice($b, $s)['phase'], 'and it waits before the next try');
        for ($i = 0; $i < 30 && $s['phase'] === 'undo'; $i++) {
            $s = upd_slice($b, ['not_before' => 0] + $s);
        }
        same(['stuck', 'undo', 'first problem'], [$s['phase'], $s['stuck_in'], $s['error']]);
        unlink("$b/d");
        rename("$b/d-away", "$b/d");
        same('stuck', upd_slice($b, ['touched' => time() - 60] + $s)['phase']);
        $s = upd_slice($b, ['touched' => time() - 700, 'not_before' => 0] + $s);
        same('old a', file_get_contents("$b/d/a.php"), 'put back once the cause was gone');
        same('finish', $s['phase']);
        upd_slice($b, $s);
        same(true, json_decode((string) file_get_contents("$b/storage/updates/last.json"), true)['undone']);
    } finally {
        upd_remove_tree($b);
    }
});

test('I5 the room set aside is used once; lost reports do not keep the site closed', function (): void {
    [$b, $s] = u_site([], ['a.php' => 'x']);
    try {
        file_put_contents("$b/storage/updates/active/reserve", 'room');
        ok(upd_use_reserve($b));
        ok(!upd_use_reserve($b));
        mkdir("$b/storage/updates/last.json"); // cannot be written
        same(null, upd_slice($b, ['phase' => 'finish', 'tries' => ['finish' => 99]] + $s));
        same(null, upd_state($b));
    } finally {
        upd_remove_tree($b);
    }
});

test('I5 a form larger than PHP accepts says so, not "session expired"', function (): void {
    request('POST', '/admin/updates/upload');
    $_SERVER['CONTENT_LENGTH'] = (string) (ini_bytes((string) ini_get('post_max_size')) + 1);
    try {
        same(413, throws(Core\HttpException::class, static fn () => csrf_check())->status);
        $_SERVER['CONTENT_LENGTH'] = '10';
        same(419, throws(Core\HttpException::class, static fn () => csrf_check())->status);
    } finally {
        unset($_SERVER['CONTENT_LENGTH']);
    }
});

test('I5 requests work on PHP 8.2 and with an old libcurl', function (): void {
    // CURLOPT_PROTOCOLS_STR is missing there, so only the one place that checks may name it.
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASE . '/src', FilesystemIterator::SKIP_DOTS)) as $f) {
        ok(basename((string) $f) === 'Outbound.php' || !str_contains((string) file_get_contents((string) $f), 'CURLOPT_PROTOCOLS_STR'), (string) $f);
    }
    $src = (string) file_get_contents(BASE . '/src/Core/Outbound.php');
    same(0, preg_match_all('/(?<![\'"])CURLOPT_PROTOCOLS_STR/', $src), 'never as a bare constant');
});