<?php
declare(strict_types=1);

/*
 * Addendum I5: checking and unpacking an update. Putting it in place is
 * src/updater/apply.php. A package is trusted only when MANIFEST.json, which
 * holds the SHA-256 of every file, carries a signature by a release key; files
 * it does not list are never unpacked.
 */

const UPDATE_MAX_BYTES = 104857600;      // the .zip
const UPDATE_MAX_UNPACKED = 314572800;
const UPDATE_MAX_FILES = 20000;
const UPDATE_MANIFEST_BYTES = 4194304;

function updates_dir(): string
{
    return BASE . '/storage/updates';
}

/** @return list<string> raw public keys */
function updates_keys(): array
{
    $out = [];
    foreach (array_merge((array) require BASE . '/src/release-keys.php', (array) config('updates.keys', [])) as $k) {
        $raw = is_string($k) ? base64_decode($k, true) : false;
        if ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            $out[] = $raw;
        }
    }
    return $out;
}

/** GitHub "owner/name" that releases come from. */
function updates_repo(): string
{
    $r = (string) config('updates.repo', 'IAmMasterCraft/website-builder-cms');
    return preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $r) ? $r : 'IAmMasterCraft/website-builder-cms';
}

/** What is installed. @return array{version:string,commit:string,date:string,files:array<string,string>} */
function updates_installed(): array
{
    $m = is_file(BASE . '/MANIFEST.json') ? json_decode((string) file_get_contents(BASE . '/MANIFEST.json'), true) : null;
    if (is_array($m) && is_array($m['files'] ?? null)) {
        return ['version' => (string) $m['version'], 'commit' => (string) $m['commit'], 'date' => (string) $m['date'], 'files' => $m['files']];
    }
    $v = is_file(BASE . '/VERSION') ? (string) file_get_contents(BASE . '/VERSION') : '';
    $commit = preg_match('/^commit=([0-9a-f]{40})$/m', $v, $c) ? $c[1] : '';
    return ['version' => $commit !== '' ? substr($commit, 0, 7) : '', 'commit' => $commit, 'date' => '', 'files' => []];
}

/**
 * How a path in a package is treated: 'replace'; 'create' (folder markers in
 * the site's own data, only when missing); null = must not be in a package.
 */
function update_path_kind(string $p): ?string
{
    if (strlen($p) > 250 || !preg_match('#^[A-Za-z0-9._@+-]+(/[A-Za-z0-9._@+-]+)*$#', $p) || preg_match('#(^|/)\.{1,2}(/|$)#', $p)) {
        return null;
    }
    $low = strtolower($p);
    if (preg_match('#^(storage|public/uploads)(/|$)#', $low)) {
        return preg_match('#^(storage|public/uploads)(/[a-z0-9_-]+)*/\.(gitkeep|htaccess)$#', $p) ? 'create' : null;
    }
    return in_array($low, ['config.php', 'manifest.json', 'manifest.sig'], true) || in_array(basename($low), ['.user.ini', 'php.ini'], true) || str_starts_with($low, '.git/') ? null : 'replace';
}

/** Check a manifest and its signature. @return array the manifest. Throws DomainException. */
function update_manifest_check(string $json, string $sig, ?array $keys = null): array
{
    $keys ??= updates_keys();
    if ($keys === []) {
        throw new DomainException('This copy of Gather has no release key yet, so it cannot check packages. See "Updating" in the guide.');
    }
    $raw = base64_decode(trim($sig), true);
    $good = false;
    foreach ($keys as $k) {
        $good = $good || ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_BYTES && sodium_crypto_sign_verify_detached($raw, $json, $k));
    }
    if (!$good) {
        throw new DomainException('The signature of this package is not right. It was changed, or it is not a Gather release. Nothing was touched.');
    }
    $m = json_decode($json, true);
    if (!is_array($m) || ($m['format'] ?? null) !== 1 || !is_array($m['files'] ?? null) || $m['files'] === [] || count($m['files']) > UPDATE_MAX_FILES
        || !is_string($m['version'] ?? null) || !preg_match('/^[0-9A-Za-z.+-]{1,60}$/', $m['version']) || !preg_match('/^[0-9a-f]{40}$/', (string) ($m['commit'] ?? '')) || strtotime((string) ($m['date'] ?? '')) === false) {
        throw new DomainException('This package was made for another version of the updater.');
    }
    foreach ($m['files'] as $p => $hash) {
        if (update_path_kind((string) $p) === null || !is_string($hash) || !preg_match('/^[0-9a-f]{64}$/', $hash)) {
            throw new DomainException('The package lists a file that an update must not contain: ' . mb_substr((string) $p, 0, 100));
        }
    }
    foreach (['public/index.php', 'src/load.php', 'src/updater/apply.php'] as $must) {
        if (!isset($m['files'][$must])) {
            throw new DomainException('The package is incomplete.');
        }
    }
    return $m;
}

/** Why this package cannot go on this site, or null. */
function update_unsuitable(array $m): ?string
{
    $have = updates_installed();
    if ($have['commit'] === $m['commit']) {
        return 'This version is already installed.';
    }
    if ($have['date'] !== '' && strtotime($m['date']) <= strtotime($have['date'])) {
        return 'This package (' . $m['version'] . ') is older than what is installed (' . $have['version'] . ').';
    }
    $php = (string) ($m['needs']['php'] ?? '8.2.0');
    if (version_compare(PHP_VERSION, $php, '<')) {
        return "This version needs PHP $php or newer. This server runs " . PHP_VERSION . '.';
    }
    $missing = array_filter((array) ($m['needs']['extensions'] ?? []), static fn (mixed $x): bool => !extension_loaded((string) $x));
    if ($missing !== []) {
        return 'This version needs PHP extensions that are missing here: ' . implode(', ', $missing) . '.';
    }
    // An installed copy without a manifest has no date: the database knows better.
    foreach (array_column(q_all('SELECT version FROM schema_migrations'), 'version') as $done) {
        if (!isset($m['files']['migrations/' . $done])) {
            return 'This package is older than the site: it does not know the database change ' . $done . '.';
        }
    }
    return null;
}

/** Why packages cannot be installed here at all, or null. */
function updates_blocked(): ?string
{
    $stuckCache = filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOL) && ini_get('opcache.restrict_api') !== '' && !filter_var(ini_get('opcache.validate_timestamps'), FILTER_VALIDATE_BOOL);
    return match (true) {
        $stuckCache => 'PHP on this server keeps running old files after they are replaced (opcache.validate_timestamps is off, and Gather may not clear the cache). Ask your host to change that, or update by hand and restart PHP.',
        file_exists(BASE . '/.git') => 'This copy of Gather came from Git. Update it with git pull (or your control panel’s Git screen), then finish the update here.',
        !class_exists('ZipArchive') => 'The PHP extension zip is missing. Ask your host to switch it on.',
        default => null,
    };
}

/** For screens whose tables come with an update: says so instead of failing while the database step is still to run. */
function update_finished_or_abort(string $migration): void
{
    if (in_array($migration, health_pending_migrations(), true)) {
        throw new Core\HttpException(503, 'This screen works once the update is finished. Open System, Updates, and choose “Finish the update”.');
    }
}

/** Is there room for an update of this size, its copies and the database backup? Throws DomainException. */
function update_space_check(int $bytes): void
{
    $db = (int) q_val('SELECT COALESCE(SUM(data_length), 0) FROM information_schema.TABLES WHERE table_schema = DATABASE()');
    $free = function_exists('disk_free_space') ? disk_free_space(BASE) : false;
    if ($free !== false && $free < $bytes * 3 + $db + 50 * 1048576) {
        throw new DomainException('There is not enough free disk space for this update.');
    }
}

/** Check a .zip and unpack it into storage/updates. Returns the staged update. Throws DomainException. */
function update_stage(string $zipPath): array
{
    if (($why = updates_blocked()) !== null) {
        throw new DomainException($why);
    }
    update_discard();
    $zip = new ZipArchive();
    if ((int) filesize($zipPath) > UPDATE_MAX_BYTES || $zip->open($zipPath, ZipArchive::RDONLY) !== true) {
        throw new DomainException('This is not a .zip file that can be read.');
    }
    $dir = updates_dir() . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4));
    try {
        $top = $zip->locateName('gather/MANIFEST.json') !== false ? 'gather/' : '';
        $json = update_zip_read($zip, $top . 'MANIFEST.json', UPDATE_MANIFEST_BYTES);
        $sig = update_zip_read($zip, $top . 'MANIFEST.sig', 1000);
        if ($json === null || $sig === null) {
            throw new DomainException('This is not a signed Gather package. Use the .zip attached to a release, not "Source code".');
        }
        $m = update_manifest_check($json, $sig);
        if (($why = update_unsuitable($m)) !== null) {
            throw new DomainException($why);
        }
        $total = 0;
        foreach ($m['files'] as $p => $hash) {
            $stat = $zip->statName($top . $p);
            if ($stat === false) {
                throw new DomainException('The package is incomplete: ' . $p . ' is missing.');
            }
            $total += (int) $stat['size'];
        }
        if ($total > UPDATE_MAX_UNPACKED) {
            throw new DomainException('The package is too large.');
        }
        update_space_check($total);
        foreach ($m['files'] as $p => $hash) {
            update_zip_extract($zip, $top . $p, $dir . '/new/' . $p, $hash);
        }
        file_put_contents($dir . '/new/MANIFEST.json', $json);
        file_put_contents($dir . '/new/MANIFEST.sig', $sig);
        $staged = ['dir' => basename($dir), 'version' => $m['version'], 'commit' => $m['commit'], 'date' => $m['date'], 'at' => time()];
        require_once BASE . '/src/updater/apply.php';
        upd_write(updates_dir() . '/staged.json', json_encode($staged, JSON_THROW_ON_ERROR));
        return $staged;
    } catch (Throwable $e) {
        update_remove_dir($dir);
        throw $e;
    } finally {
        $zip->close();
    }
}

function update_zip_read(ZipArchive $zip, string $name, int $max): ?string
{
    $stat = $zip->statName($name);
    if ($stat === false || $stat['size'] > $max) {
        return null;
    }
    $s = $zip->getFromName($name, $max);
    return is_string($s) ? $s : null;
}

function update_zip_extract(ZipArchive $zip, string $name, string $to, string $sha256): void
{
    if (!is_dir(dirname($to)) && !mkdir(dirname($to), 0750, true) && !is_dir(dirname($to))) {
        throw new DomainException('The folder storage/updates cannot be written to.');
    }
    $in = $zip->getStream($name);
    $out = fopen($to, 'wb');
    if ($in === false || $out === false) {
        throw new DomainException('The package cannot be unpacked: ' . $name);
    }
    $h = hash_init('sha256');
    $n = 0;
    while (!feof($in)) {
        $chunk = (string) fread($in, 65536);
        $n += strlen($chunk);
        hash_update($h, $chunk);
        if ($n > UPDATE_MAX_UNPACKED) {
            break;
        }
        backup_put($out, $chunk);
    }
    fclose($in);
    fclose($out);
    if (hash_final($h) !== $sha256) {
        throw new DomainException('A file in the package is damaged: ' . $name . '. Nothing was touched.');
    }
}

function update_remove_dir(string $dir): void
{
    require_once BASE . '/src/updater/apply.php';
    upd_remove_tree($dir);
}

/** The unpacked update waiting to be installed, or null. */
function update_staged(): ?array
{
    $f = updates_dir() . '/staged.json';
    $s = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($s) && preg_match('/^\d{8}-\d{6}-[0-9a-f]{8}$/', (string) ($s['dir'] ?? '')) && is_file(updates_dir() . '/' . $s['dir'] . '/new/MANIFEST.json') ? $s : null;
}

function update_discard(): void
{
    if (is_file(updates_dir() . '/active.json')) {
        throw new DomainException('An update is being installed.');
    }
    foreach (glob(updates_dir() . '/20[0-9][0-9]*-*', GLOB_ONLYDIR) ?: [] as $d) {
        update_remove_dir($d);
    }
    if (is_file(updates_dir() . '/staged.json')) {
        unlink(updates_dir() . '/staged.json');
    }
}

/**
 * What installing would do. Checks the signature again, so files changed on
 * disk since they were unpacked are noticed (each is also checked when copied).
 * @return array{replace:array<string,string>,remove:list<string>,kept:list<string>,edited:list<string>,unwritable:list<string>,modes:array<string,int>,from:string}
 */
function update_plan(array $staged): array
{
    $new = updates_dir() . '/' . $staged['dir'] . '/new';
    $json = (string) file_get_contents($new . '/MANIFEST.json');
    $sig = (string) file_get_contents($new . '/MANIFEST.sig');
    $m = update_manifest_check($json, $sig);
    if (($why = update_unsuitable($m)) !== null) {
        throw new DomainException($why);
    }
    $was = updates_installed()['files'];
    $out = ['replace' => [], 'remove' => [], 'kept' => [], 'edited' => [], 'unwritable' => [], 'modes' => [], 'from' => $new];
    $folders = [];
    $add = static function (string $p, string $hash) use (&$out, &$folders): void {
        $out['replace'][$p] = $hash;
        if (is_file(BASE . '/' . $p)) {
            $out['modes'][$p] = fileperms(BASE . '/' . $p) & 0777;
        }
        $folders[dirname($p)] = true;
    };
    foreach ($m['files'] as $p => $hash) {
        $have = is_file(BASE . '/' . $p) ? hash_file('sha256', BASE . '/' . $p) : null;
        if ($have === $hash || ($have !== null && update_path_kind($p) === 'create')) {
            continue;
        }
        $edited = $have !== null && isset($was[$p]) && $was[$p] !== $have;
        // Hosts and owners add their own rules to .htaccess: a changed one stays.
        if (basename($p) === '.htaccess' && $have !== null && ($edited || !isset($was[$p]))) {
            $out['kept'][] = $p;
            continue;
        }
        if ($edited) {
            $out['edited'][] = $p;
        }
        $add($p, $hash);
    }
    $names = array_change_key_case($m['files']); // on a disk that ignores case, Foo.php and foo.php are one file
    foreach ($was as $p => $hash) {
        if (!isset($names[strtolower((string) $p)]) && update_path_kind((string) $p) === 'replace' && is_file(BASE . '/' . $p)) {
            $out['remove'][] = (string) $p;
            $out['modes'][$p] = fileperms(BASE . '/' . $p) & 0777;
            $folders[dirname((string) $p)] = true;
        }
    }
    $add('MANIFEST.json', hash('sha256', $json));
    $add('MANIFEST.sig', hash('sha256', $sig));
    foreach (array_keys($folders) as $d) {
        $at = BASE . ($d === '.' ? '' : '/' . $d);
        while (!file_exists($at)) { // a new folder: its nearest existing parent counts
            $at = dirname($at);
        }
        $real = (string) realpath($at);
        if (!is_dir($at) || !is_writable($at) || !($real === realpath(BASE) || str_starts_with($real, realpath(BASE) . '/'))) {
            $out['unwritable'][] = $d === '.' ? 'the Gather folder itself' : (string) $d;
        }
    }
    return $out;
}

/** Start: from here every request goes to src/updater/apply.php. Without $staged only the database step runs. Returns the page to open. */
function update_start(?array $staged, int $userId): string
{
    require_once BASE . '/src/updater/apply.php';
    $plan = $staged !== null ? update_plan($staged) : ['replace' => [], 'remove' => [], 'kept' => [], 'modes' => [], 'from' => ''];
    if (($plan['unwritable'] ?? []) !== []) {
        throw new DomainException('PHP may not write to: ' . implode(', ', array_slice($plan['unwritable'], 0, 5)) . '. Ask your host to give the site’s files to the user PHP runs as, or update by hand.');
    }
    if (!upd_jobs_done(BASE)) { // asked before visitors are sent away
        throw new DomainException('A backup, an off-site copy or other scheduled work is running. Try again in a few minutes.');
    }
    $bytes = 0;
    foreach (array_keys($plan['replace']) as $p) {
        $bytes += (int) filesize($plan['from'] . '/' . $p);
    }
    update_space_check($bytes);
    $active = updates_dir() . '/active';
    $lock = fopen(updates_dir() . '/apply.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB) || is_file(updates_dir() . '/active.json')) {
        throw new DomainException('An update is being installed already.');
    }
    upd_remove_tree($active); // left by a start that failed half way
    if (!mkdir($active, 0750) || !copy(BASE . '/src/updater/apply.php', $active . '/apply.php')) {
        throw new DomainException('The folder storage/updates cannot be written to.');
    }
    upd_forget($active . '/apply.php'); // the last update's copy had the same name
    upd_write($active . '/reserve', str_repeat('0', UPD_RESERVE_BYTES)); // given back when the disk is full, so that undoing has room
    upd_write($active . '/plan.json', json_encode($plan, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    $token = bin2hex(random_bytes(24));
    upd_save_state(BASE, ['token' => $token, 'phase' => 'wait', 'i' => 0, 'started' => time(), 'tries' => [], 'user_id' => $userId, 'from' => updates_installed()['version'], 'to' => (string) ($staged['version'] ?? '')]);
    flock($lock, LOCK_UN);
    return '/admin/updates?run=' . $token;
}

/** The result of the last update, or null. */
function update_last(): ?array
{
    $f = updates_dir() . '/last.json';
    $s = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($s) ? $s : null;
}

// ---- GitHub ------------------------------------------------------------------

/** The newest release. @return array{version:string,notes_url:string,zip:?string,size:int,published:string} Throws DomainException. */
function update_github_latest(): array
{
    [$status, $body] = Core\Outbound::send('GET', 'https://api.github.com/repos/' . updates_repo() . '/releases/latest', ['Accept: application/vnd.github+json'], '', 'GitHub', 'updates.allow_private_hosts', 20, null, 1048576);
    if ($status !== 200) {
        throw new DomainException($status === 404 ? 'There is no release on GitHub yet.' : ($status === 0 ? 'GitHub could not be reached from this server.' : "GitHub answered $status. Try again later."));
    }
    return update_github_release(json_decode($body, true));
}

/** Pick the package out of GitHub's answer. */
function update_github_release(mixed $r): array
{
    if (!is_array($r) || !is_string($r['tag_name'] ?? null)) {
        throw new DomainException('GitHub sent an answer that could not be read.');
    }
    $zip = null;
    $size = 0;
    foreach ((array) ($r['assets'] ?? []) as $a) {
        $name = (string) ($a['name'] ?? '');
        $url = (string) ($a['browser_download_url'] ?? '');
        if (preg_match('/^gather-[A-Za-z0-9.-]+\.zip$/', $name) && !str_ends_with($name, '-flat.zip') && str_starts_with($url, 'https://github.com/' . updates_repo() . '/releases/download/')) {
            $zip = $url;
            $size = (int) ($a['size'] ?? 0);
        }
    }
    return ['version' => mb_substr($r['tag_name'], 0, 60), 'notes_url' => 'https://github.com/' . updates_repo() . '/releases', 'zip' => $zip, 'size' => $size, 'published' => mb_substr((string) ($r['published_at'] ?? ''), 0, 30)];
}

/** Download the newest release's package, check it and unpack it. */
function update_github_fetch(): array
{
    $r = update_github_latest();
    if ($r['zip'] === null) {
        throw new DomainException('The release ' . $r['version'] . ' has no package attached. Ask its publisher to attach the .zip that bin/package makes.');
    }
    $tmp = updates_dir() . '/download-' . bin2hex(random_bytes(6)) . '.zip';
    try {
        Core\Outbound::download($r['zip'], $tmp, UPDATE_MAX_BYTES, '/^(github\.com|[a-z0-9-]+\.githubusercontent\.com)$/', 'GitHub', 'updates.allow_private_hosts');
        return update_stage($tmp);
    } finally {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
}
