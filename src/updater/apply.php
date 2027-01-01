<?php
declare(strict_types=1);

/*
 * Addendum I5: puts an update in place. SELF-CONTAINED on purpose: a copy of
 * this file runs from storage/updates/active/ while the program's own files are
 * being replaced, so it uses nothing from src/ except in the phases that say so.
 *
 * public/index.php hands every request over while storage/updates/active.json
 * exists. The admin's page (?run=token) does the work in short slices; if that
 * page is closed, any visit more than 30 seconds later carries on.
 *
 *   wait -> backup* -> save -> replace -> remove -> settle -> migrate* -> media* -> finish
 *   a failure before "replace": finish, nothing was changed
 *   a failure after it:        undo -> undo_settle -> undo_db* -> finish
 *   a failure while undoing:   tried again, then stuck (the page says what to do), and tried again every 10 minutes
 *
 * Phases with * load Gather itself (the version whose files are in place at that
 * moment), so each of them, and "settle", ends the request.
 */

const UPD_SLICE_SECONDS = 4;
const UPD_IDLE_SECONDS = 30;
const UPD_WAIT_LIMIT = 900;
const UPD_STUCK_SECONDS = 600;
const UPD_RESERVE_BYTES = 4194304;
/** Starts of one phase without progress before it counts as failed (a killed request never reports back). */
const UPD_TRIES = ['wait' => 5000, 'backup' => 3, 'save' => 5, 'replace' => 5, 'remove' => 5, 'settle' => 5, 'migrate' => 1, 'media' => 10, 'undo' => 20, 'undo_settle' => 20, 'undo_db' => 8];

function upd_dir(string $base): string
{
    return $base . '/storage/updates';
}

function upd_state(string $base): ?array
{
    $f = upd_dir($base) . '/active.json';
    clearstatcache(true, $f);
    $s = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($s) && isset($s['phase'], $s['token']) ? $s : null;
}

/** Write a whole file or throw; readers never see half of it. */
function upd_write(string $file, string $data): void
{
    $tmp = $file . '.tmp' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $data) !== strlen($data) || !rename($tmp, $file)) {
        if (is_file($tmp)) {
            unlink($tmp);
        }
        throw new RuntimeException('Cannot write ' . basename($file) . ' (disk full?).');
    }
}

function upd_save_state(string $base, array $s): void
{
    $s['touched'] = time();
    $json = json_encode($s, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    try {
        upd_write(upd_dir($base) . '/active.json', $json);
    } catch (Throwable $e) {
        if (!upd_use_reserve($base)) {
            throw $e;
        }
        upd_write(upd_dir($base) . '/active.json', $json);
    }
}

/** The disk is full: give back the room set aside at the start. False when that was done before. */
function upd_use_reserve(string $base): bool
{
    $f = upd_dir($base) . '/active/reserve';
    return is_file($f) && unlink($f);
}

/** Copy a file into place under a temporary name, check it, then swap it in. */
function upd_put(string $from, string $to, ?string $sha256, int $mode): void
{
    $dir = dirname($to);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create the folder ' . basename($dir) . '.');
    }
    $tmp = $dir . '/.gather-update-' . bin2hex(random_bytes(4));
    try {
        if (!copy($from, $tmp) || filesize($tmp) !== filesize($from) || ($sha256 !== null && hash_file('sha256', $tmp) !== $sha256)) {
            throw new RuntimeException('Cannot write ' . basename($to) . ' (disk full?).');
        }
        chmod($tmp, $mode);
        if (!rename($tmp, $to)) {
            throw new RuntimeException('Cannot replace ' . basename($to) . '.');
        }
    } finally {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
    upd_forget($to);
}

/** Make PHP read a changed file again. */
function upd_forget(string $file): void
{
    clearstatcache(true, $file);
    if (str_ends_with($file, '.php') && function_exists('opcache_invalidate') && ini_get('opcache.restrict_api') === '') {
        opcache_invalidate($file, true);
    }
}

function upd_remove_tree(string $dir): void
{
    if (is_link($dir) || !is_dir($dir)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}

/** Are the jobs that started before the update (cron, a backup, an off-site upload, the assistant) finished? */
function upd_jobs_done(string $base): bool
{
    foreach (['cron', 'backup', 'offsite', 'agent'] as $name) {
        $f = $base . '/storage/cache/' . $name . '.lock';
        if (!is_file($f)) {
            continue;
        }
        $h = fopen($f, 'c');
        if ($h === false || !flock($h, LOCK_EX | LOCK_NB)) {
            return false;
        }
        flock($h, LOCK_UN);
        fclose($h);
    }
    return true;
}

/** Load Gather itself, for the database phases. */
function upd_load_app(string $base): void
{
    if (!defined('GATHER_UPDATING')) {
        define('GATHER_UPDATING', true);
    }
    require_once $base . '/src/load.php';
}

/** Undoing can be repeated safely, so a short problem (no connection, no room) is waited out first. */
function upd_again(array $s, string $why): ?array
{
    $tries = (int) ($s['tries'][$s['phase']] ?? 0);
    if (!in_array($s['phase'], ['undo', 'undo_settle', 'undo_db'], true) || $tries >= UPD_TRIES[$s['phase']]) {
        return null;
    }
    error_log('Gather update, phase ' . $s['phase'] . ', try ' . $tries . ': ' . $why);
    $s['not_before'] = time() + min(60, 2 * $tries);
    return $s;
}

/** What happens after a failure in each phase. */
function upd_failed(array $s, string $why): array
{
    $s['error'] = ($s['error'] ?? '') !== '' ? $s['error'] : mb_substr($why, 0, 500);
    error_log('Gather update, phase ' . $s['phase'] . ': ' . $why);
    if (in_array($s['phase'], ['undo', 'undo_settle', 'undo_db'], true)) {
        $s['stuck_in'] = $s['phase'];
        $s['stuck_why'] = mb_substr($why, 0, 500);
        $s['phase'] = 'stuck';
    } elseif (in_array($s['phase'], ['replace', 'remove', 'settle', 'migrate'], true)) {
        $s['phase'] = 'undo';
    } else {
        $s['phase'] = 'finish';
    }
    $s['i'] = 0;
    return $s;
}

/**
 * Work for one slice. Call it with the lock held.
 * @return ?array the state afterwards; null when the update is over
 */
function upd_slice(string $base, array $s): ?array
{
    $until = microtime(true) + UPD_SLICE_SECONDS;
    $active = upd_dir($base) . '/active';
    $plan = json_decode((string) file_get_contents($active . '/plan.json'), true);
    $replace = (array) ($plan['replace'] ?? []); // path => sha256
    $remove = (array) ($plan['remove'] ?? []);
    $new = (string) ($plan['from'] ?? '');
    $stop = false;
    do {
        if ($s['phase'] === 'stuck') {
            if (time() - (int) ($s['touched'] ?? time()) < UPD_STUCK_SECONDS) {
                return $s;
            }
            $s['phase'] = $s['stuck_in']; // perhaps the cause is gone by now
            $s['tries'] = [];
        }
        if (($s['not_before'] ?? 0) > time()) {
            return $s;
        }
        $phase = (string) $s['phase'];
        // Counted before the work: a request that is killed half way has still used up a try.
        $s['tries'][$phase] = (int) ($s['tries'][$phase] ?? 0) + 1;
        if ($phase !== 'finish' && $s['tries'][$phase] > UPD_TRIES[$phase]) { // finishing is tried for ever: it only lets visitors in again
            $s = upd_failed($s, 'The server stopped this step before it was done (a time or memory limit).');
            upd_save_state($base, $s);
            continue;
        }
        upd_save_state($base, $s);
        try {
            switch ($phase) {
                case 'wait': // pages and jobs that were running get a moment to end
                    if (time() - (int) $s['started'] < 3 || !upd_jobs_done($base)) {
                        if (time() - (int) $s['started'] > UPD_WAIT_LIMIT) {
                            throw new RuntimeException('A backup or scheduled job is still running. Try again later.');
                        }
                        return $s;
                    }
                    $s['phase'] = 'backup';
                    break;
                case 'backup':
                    upd_load_app($base);
                    $s['backup'] = backup_run(false, null, true)[0];
                    $s['phase'] = $replace === [] && $remove === [] ? 'migrate' : 'save';
                    $stop = true;
                    break;
                case 'save':
                case 'replace':
                    $paths = $phase === 'save' ? array_merge(array_keys($replace), $remove) : array_keys($replace);
                    while ($s['i'] < count($paths) && microtime(true) < $until) {
                        $p = (string) $paths[$s['i']];
                        if ($phase === 'save') {
                            if (is_file("$base/$p")) {
                                upd_put("$base/$p", "$active/old/$p", null, 0600);
                            }
                        } else {
                            $mode = is_file("$base/$p") ? fileperms("$base/$p") & 0777 : (preg_match('#^bin/[a-z0-9-]+$#', $p) ? 0755 : 0644);
                            upd_put("$new/$p", "$base/$p", (string) $replace[$p], $mode);
                        }
                        $s['i']++;
                    }
                    $s['tries'][$phase] = 0;
                    if ($s['i'] >= count($paths)) {
                        $s['phase'] = $phase === 'save' ? 'replace' : 'remove';
                        $s['i'] = 0;
                    }
                    break;
                case 'remove':
                    foreach ($remove as $p) {
                        if (is_file("$base/$p")) {
                            unlink("$base/$p");
                            upd_forget("$base/$p");
                        }
                    }
                    $s['phase'] = 'settle';
                    break;
                case 'settle':
                case 'undo_settle':
                    if (function_exists('opcache_reset') && ini_get('opcache.restrict_api') === '') {
                        opcache_reset();
                    } elseif (function_exists('opcache_reset')) { // the cache looks at the files again by itself, a little later
                        $s['settled'][$phase] ??= time() + (int) ini_get('opcache.revalidate_freq') + 1;
                        if ($s['settled'][$phase] > time()) {
                            $s['tries'][$phase] = 0;
                            $stop = true;
                            break;
                        }
                    }
                    $s['phase'] = $phase === 'settle' ? 'migrate' : (empty($s['db_changed']) ? 'finish' : 'undo_db');
                    $stop = true;
                    break;
                case 'migrate':
                    $s['db_changed'] = true;
                    upd_save_state($base, $s);
                    upd_load_app($base);
                    $s['migrations'] = count(migrate_all(null, false)); // called by the version before it: keep these parameters
                    audit_as((int) $s['user_id'], null, 'update', 'site', null, $s['to'] !== '' ? 'Gather updated to ' . $s['to'] : 'database update finished');
                    $s['ok'] = true;
                    $s['phase'] = 'media';
                    $stop = true;
                    break;
                case 'media': // may take several requests on a big library; each goes on where the last one was
                    upd_load_app($base);
                    if (app_key_problem() === null) {
                        media_sync_all();
                    }
                    $s['phase'] = 'finish';
                    $stop = true;
                    break;
                case 'undo':
                    $s['undone'] = true;
                    $paths = array_merge(array_keys($replace), $remove);
                    while ($s['i'] < count($paths) && microtime(true) < $until) {
                        $p = (string) $paths[$s['i']];
                        if (is_file("$active/old/$p")) {
                            upd_put("$active/old/$p", "$base/$p", null, (int) ($plan['modes'][$p] ?? 0644));
                        } elseif (is_file("$base/$p")) {
                            unlink("$base/$p");
                            upd_forget("$base/$p");
                        }
                        $s['i']++;
                    }
                    $s['tries'][$phase] = 0;
                    if ($s['i'] >= count($paths)) {
                        $s['phase'] = 'undo_settle';
                    }
                    break;
                case 'undo_db':
                    upd_load_app($base);
                    $file = backup_path((string) $s['backup']);
                    if ($file === null) {
                        throw new RuntimeException('The database backup is missing.');
                    }
                    drop_all_tables(db()); // tables the failed update made are not in the backup
                    backup_restore($file, db());
                    $s['phase'] = 'finish';
                    $stop = true;
                    break;
                case 'finish':
                    try {
                        upd_write(upd_dir($base) . '/last.json', json_encode(['ok' => !empty($s['ok']), 'from' => $s['from'], 'to' => $s['to'], 'error' => $s['error'] ?? '', 'backup' => $s['backup'] ?? '',
                        'migrations' => $s['migrations'] ?? 0, 'kept' => $plan['kept'] ?? [], 'undone' => empty($s['ok']) && !empty($s['undone']), 'at' => time()], JSON_THROW_ON_ERROR));
                    } catch (Throwable $e) { // the report is lost, the site is not
                        error_log('Gather update: ' . $e->getMessage());
                    }
                    unlink(upd_dir($base) . '/active.json');
                    upd_remove_tree($active);
                    if (!empty($s['ok']) && $new !== '' && str_starts_with($new, upd_dir($base) . '/')) {
                        upd_remove_tree(dirname($new));
                        if (is_file(upd_dir($base) . '/staged.json')) {
                            unlink(upd_dir($base) . '/staged.json');
                        }
                    }
                    return null;
            }
        } catch (Throwable $e) {
            upd_use_reserve($base);
            $s = upd_again($s, $e->getMessage()) ?? upd_failed($s, $e->getMessage());
            $stop = true;
        }
        upd_save_state($base, $s);
    } while (!$stop && microtime(true) < $until);
    return $s;
}

/** Called first by public/index.php. True when the request was answered here. */
function upd_web(string $base): bool
{
    $s = upd_state($base);
    if ($s === null) {
        return false;
    }
    $run = is_string($_GET['run'] ?? null) ? $_GET['run'] : '';
    $mine = hash_equals((string) $s['token'], $run);
    $lock = fopen(upd_dir($base) . '/apply.lock', 'c');
    if (($mine || time() - (int) $s['touched'] > UPD_IDLE_SECONDS) && $lock !== false && flock($lock, LOCK_EX | LOCK_NB)) {
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            set_time_limit(0);
        }
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        ini_set('error_log', $base . '/storage/logs/php-error.log');
        // Where the server can, the page is sent first and the work goes on behind it, so that
        // closing the browser cannot cut it off. Visitors never wait for it.
        $finish = function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request' : (function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : null);
        $sent = !$mine || $finish !== null;
        if ($sent) {
            upd_page($s, $mine);
            if ($finish !== null) {
                $finish();
            }
        }
        $s = upd_state($base);
        try {
            $s = $s !== null ? upd_slice($base, $s) : null;
        } catch (Throwable $e) { // not even the state could be written: the next request tries again
            error_log('Gather update: ' . $e->getMessage());
            $s = upd_state($base);
        }
        flock($lock, LOCK_UN);
        if ($sent) {
            return true;
        }
        if ($s === null) {
            header('Location: /admin/updates', true, 303);
            return true;
        }
    }
    upd_page($s, $mine);
    return true;
}

function upd_page(array $s, bool $mine): void
{
    $steps = ['wait' => 'Waiting for running jobs to end', 'backup' => 'Backing up the database', 'save' => 'Keeping a copy of the old files', 'replace' => 'Replacing files', 'remove' => 'Removing old files',
        'settle' => 'Starting the new version', 'migrate' => 'Updating the database', 'media' => 'Checking who may see which file', 'finish' => 'Finishing', 'undo' => 'Something failed: putting the old files back', 'undo_settle' => 'Starting the old version again', 'undo_db' => 'Restoring the database'];
    $h = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    http_response_code(503);
    header('Retry-After: 60');
    header('Cache-Control: no-store');
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'");
    $stuck = $s['phase'] === 'stuck';
    if ($mine && $stuck) {
        $body = '<h1>The update needs a person</h1><p>The update failed, and putting everything back failed too. Visitors see a short “being updated” page.</p>'
            . '<p>First problem: ' . $h((string) $s['error']) . '<br>Then: ' . $h((string) ($s['stuck_why'] ?? '')) . '</p>'
            . '<p>Gather tries again every 10 minutes, in case the cause was a full disk or a database that did not answer. Otherwise your technical person can finish this on the server: the old files are in <code>storage/updates/active/old</code> and the database backup is <code>storage/backups/' . $h((string) ($s['backup'] ?? '')) . '</code>. '
            . 'Copy the old files back, run <code>GATHER_IGNORE_UPDATE=1 php bin/restore</code> with that backup, then delete <code>storage/updates/active.json</code>.</p>';
    } elseif ($mine) {
        $body = '<h1>Updating Gather</h1><p role="status">' . $h($steps[$s['phase']] ?? '') . '…</p><p>This page moves on by itself and takes you back to the admin area. Visitors see a short “being updated” page. If you close it, the update still finishes.</p>';
    } else {
        $body = '<h1>Back in a minute</h1><p>This site is being updated. Please try again shortly.</p>';
    }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>', $mine ? 'Updating' : 'Back in a minute', '</title>',
        $stuck ? '' : '<meta http-equiv="refresh" content="' . ($mine ? 1 : 30) . '">',
        '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;font:1.05rem/1.6 system-ui,sans-serif;background:#f6f5f2;color:#22262b}main{max-width:34rem;padding:2rem}h1{font-size:1.7rem;line-height:1.2;margin:0 0 .75rem}code{overflow-wrap:anywhere}@media(prefers-color-scheme:dark){body{background:#17191c;color:#e9e7e2}}</style></head><body><main>',
        $body, '</main></body></html>';
}
