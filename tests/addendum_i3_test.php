<?php
declare(strict_types=1);

// Addendum I3 (off-site backups) and I4 (problem alerts).

/** Run $fn(endpoint, folder) against the S3 look-alike. */
function i_s3(callable $fn): void
{
    $dir = sys_get_temp_dir() . '/gather-s3-' . bin2hex(random_bytes(4));
    mkdir($dir);
    $sock = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr((string) strrchr((string) stream_socket_get_name($sock, false), ':'), 1);
    fclose($sock);
    $proc = proc_open([PHP_BINARY, '-d', 'post_max_size=64M', '-S', "127.0.0.1:$port", __DIR__ . '/fixtures/s3_server.php'],
        [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes, null, getenv() + ['S3_DIR' => $dir]);
    $was = config_all();
    $c = $was;
    $c['backups']['allow_private_hosts'] = ['127.0.0.1'];
    config_all($c);
    try {
        for ($i = 0; $i < 100 && ($try = stream_socket_client_quiet($port)) === false; $i++) {
            usleep(50000);
        }
        $fn("http://127.0.0.1:$port", $dir);
    } finally {
        config_all($was);
        proc_terminate($proc);
        proc_close($proc);
        array_map('unlink', glob($dir . '/*') ?: []);
        rmdir($dir);
        setting_set('backups.offsite', []);
        q('DELETE FROM offsite_copies');
    }
}

function stream_socket_client_quiet(int $port): bool
{
    return health_quiet(static function () use ($port): bool {
        $c = stream_socket_client("tcp://127.0.0.1:$port", $no, $err, 1);
        return $c !== false && fclose($c);
    });
}

function i_offsite(string $endpoint, array $over = []): array
{
    return $over + ['enabled' => true, 'endpoint' => $endpoint, 'region' => 'eu-west-2', 'bucket' => 'bucket', 'prefix' => 'my site/', 'key_id' => 'TESTKEY',
        'secret' => secret_seal('test-secret'), 'passphrase' => secret_seal('four random words here'), 'keep' => 2, 'since' => 1];
}

test('I3 requests are signed like the example in the AWS documentation', function (): void {
    $h = offsite_sign('GET', 'https://examplebucket.s3.amazonaws.com/?lifecycle=', hash('sha256', ''), 'us-east-1', 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', gmmktime(0, 0, 0, 5, 24, 2013));
    contains('Signature=fea454ca298b7da1c68078a5d1bdbfbbe0d65c699e0f91ac7a200a0136783543', $h[2]);
});

test('I3 encryption: round trip, wrong passphrase, damage and cut-off files', function (): void {
    $d = sys_get_temp_dir() . '/gather-enc-' . bin2hex(random_bytes(4));
    mkdir($d);
    try {
        foreach ([0, 10, OFFSITE_BLOCK, OFFSITE_BLOCK * 2 + 5] as $n) {
            file_put_contents("$d/a", $n ? random_bytes($n) : '');
            offsite_encrypt("$d/a", "$d/e", 'pass phrase one');
            offsite_decrypt("$d/e", "$d/b", 'pass phrase one');
            same(hash_file('sha256', "$d/a"), hash_file('sha256', "$d/b"), "$n bytes");
        }
        unlink("$d/b");
        $enc = (string) file_get_contents("$d/e");
        $broken = $enc;
        $broken[OFFSITE_BLOCK + 500] = $broken[OFFSITE_BLOCK + 500] === 'x' ? 'y' : 'x';
        foreach (['damaged' => $broken, 'cut inside' => substr($enc, 0, -3), 'cut between blocks' => substr($enc, 0, 48 + (OFFSITE_BLOCK + 17) * 2), 'longer' => $enc . 'x', 'other file' => 'hello'] as $what => $data) {
            file_put_contents("$d/x", $data);
            throws(RuntimeException::class, static fn () => offsite_decrypt("$d/x", "$d/b", 'pass phrase one'));
            ok(!file_exists("$d/b") && !file_exists("$d/b.part"), "$what leaves nothing behind");
        }
        throws(RuntimeException::class, static fn () => offsite_decrypt("$d/e", "$d/b", 'pass phrase two'));
    } finally {
        array_map('unlink', glob($d . '/*') ?: []);
        rmdir($d);
    }
});

test('I3 backups are sent, can be opened again, and old copies are removed', function (): void {
    i_s3(static function (string $url, string $dir): void {
        foreach (glob(backup_dir() . '/gather-*') ?: [] as $f) {
            unlink($f);
        }
        same(null, offsite_test(i_offsite($url)));
        same([], glob($dir . '/*'), 'the test file is gone');
        contains('did not accept', (string) offsite_test(i_offsite($url, ['secret' => secret_seal('wrong')])));
        contains('no bucket', (string) offsite_test(i_offsite($url, ['bucket' => 'other'])));
        setting_set('backups.offsite', i_offsite($url));
        $names = backup_run(false, null, true);
        contains('1 sent', cron_offsite());
        $obj = glob($dir . '/*');
        same(1, count($obj));
        contains('GATHERB1', (string) file_get_contents($obj[0]));
        $out = sys_get_temp_dir() . '/gather-dec-' . bin2hex(random_bytes(4));
        offsite_decrypt($obj[0], $out, 'four random words here');
        same(hash_file('sha256', (string) backup_path($names[0])), hash_file('sha256', $out), 'the same backup comes back');
        unlink($out);
        contains('0 sent', cron_offsite(), 'not sent twice');
        // Two newer ones: the oldest copy is deleted there, and is not sent again while it is still here.
        foreach ([1, 2] as $i) {
            copy((string) backup_path($names[0]), backup_dir() . '/' . preg_replace('/\d{8}-\d{6}/', '2099010' . $i . '-000000', $names[0]));
        }
        contains('2 sent, 1 old', cron_offsite());
        same(2, count(glob($dir . '/*')));
        contains('0 sent, 0 old', cron_offsite());
        // A file that is not ours stays.
        file_put_contents($dir . '/someone-elses', 'x');
        cron_offsite();
        ok(is_file($dir . '/someone-elses'));
        foreach (glob(backup_dir() . '/gather-*') ?: [] as $f) {
            unlink($f);
        }
    });
});

test('I3 a failed upload is recorded, waits, and is tried again', function (): void {
    i_s3(static function (string $url, string $dir): void {
        setting_set('backups.offsite', i_offsite($url));
        file_put_contents($dir . '/FULL', '1');
        backup_run(false, null, true);
        contains('failed', cron_offsite());
        contains('QuotaExceeded', offsite_state()['problem']);
        ok(isset(alerts_find()['offsite']), 'an alert');
        unlink($dir . '/FULL');
        contains('0 sent', cron_offsite(), 'waits before trying again');
        q('UPDATE offsite_copies SET next_try_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE');
        contains('1 sent', cron_offsite());
        same('', offsite_state()['problem']);
        same([], glob(backup_dir() . '/.offsite-*') ?: [], 'no encrypted files left behind');
        foreach (glob(backup_dir() . '/gather-*') ?: [] as $f) {
            unlink($f);
        }
    });
});

test('I3 the form: private addresses refused, secrets kept but never for another address', function (): void {
    $good = ['enabled' => '1', 'endpoint' => 'https://8.8.8.8', 'region' => 'auto', 'bucket' => 'b-1', 'prefix' => 'site', 'key_id' => 'KEY1', 'keep' => '30',
        'secret' => 's3cret', 'passphrase' => 'long enough words', 'passphrase_confirm' => 'long enough words'];
    [$s, $e] = offsite_validate($good, offsite_settings());
    same([], $e);
    same('site/', $s['prefix']);
    ok(!str_contains(json_encode($s), 's3cret') && !str_contains(json_encode($s), 'long enough'), 'sealed');
    [$t, $e] = offsite_validate(['secret' => '', 'passphrase' => '', 'passphrase_confirm' => ''] + $good, $s);
    same([], $e);
    same($s['secret'], $t['secret']);
    ok(isset(offsite_validate(['secret' => '', 'endpoint' => 'https://9.9.9.9'] + $good, $s)[1]['secret']), 'a new address needs the key again');
    foreach (['http://8.8.8.8', 'https://127.0.0.1', 'https://169.254.169.254', 'https://u:p@8.8.8.8', 'https://8.8.8.8/bucket', ''] as $bad) {
        ok(isset(offsite_validate(['endpoint' => $bad] + $good, $s)[1]['endpoint']), $bad);
    }
    ok(isset(offsite_validate(['prefix' => '../x'] + $good, $s)[1]['prefix']));
    ok(isset(offsite_validate(['passphrase' => 'short', 'passphrase_confirm' => 'short'] + $good, $s)[1]['passphrase']));
});

/** @return int emails of one template queued or written since the last call */
function i_alert_mails(): int
{
    static $before = 0;
    $n = (int) q_val("SELECT COUNT(*) FROM email_queue WHERE subject LIKE '%attention' OR subject LIKE '%: Solved'");
    $d = $n - $before;
    $before = $n;
    return $d;
}

test('I4 a problem is reported on the second check, once, then when it is solved', function (): void {
    $people = count(alert_recipients());
    if ($people === 0) {
        create_user('i4-' . bin2hex(random_bytes(3)) . '@example.org', 'correct horse battery', 'super_admin', 'Ada Owner');
        $people = 1;
    }
    setting_set('alerts.state', []);
    i_alert_mails();
    $t = 1900000000;
    $p = ['backup' => 'The daily backup failed.'];
    cron_alerts($t, $p);
    same(0, i_alert_mails(), 'first sight: wait');
    contains('1 reported', cron_alerts($t + 900, $p));
    same($people, i_alert_mails());
    contains('0 reported', cron_alerts($t + 1800, $p));
    contains('0 reported', cron_alerts($t + 6 * 86400, $p));
    contains('1 reported', cron_alerts($t + 900 + 7 * 86400, $p), 'again after a week');
    contains('1 solved', cron_alerts($t + 8 * 86400, []));
    contains('0 solved', cron_alerts($t + 8 * 86400 + 900, []));
    // A short blip is never mentioned.
    i_alert_mails();
    cron_alerts($t, $p);
    contains('0 solved', cron_alerts($t + 900, []));
    same(0, i_alert_mails());
    setting_set('alerts', ['enabled' => false, 'ping' => '']);
    same('off', cron_alerts($t, $p));
    setting_set('alerts', ['enabled' => true, 'ping' => '']);
});

test('I4 stopped cron: one email a day, none before the first run', function (): void {
    q("DELETE FROM settings WHERE `key` IN ('cron.last_run', 'alerts.cron_sent')");
    settings_all([]);
    $t = time();
    ok(!alert_cron_stopped($t), 'never ran: still being set up');
    setting_set('cron.last_run', gmdate('Y-m-d H:i:s', $t - 600));
    ok(!alert_cron_stopped($t));
    setting_set('cron.last_run', gmdate('Y-m-d H:i:s', $t - 7200));
    ok(alert_cron_stopped($t));
    ok(!alert_cron_stopped($t + 60));
    ok(alert_cron_stopped($t + 86400));
    q("DELETE FROM settings WHERE `key` IN ('cron.last_run', 'alerts.cron_sent')");
    settings_all([]);
});

test('I4 what counts as a problem', function (): void {
    setting_set('backups', ['enabled' => true, 'time' => '03:00', 'keep' => 7]);
    setting_set('cron.jobs', ['backups' => time() - 30 * 3600]);
    ok(isset(alerts_find()['backup']));
    setting_set('cron.jobs', ['backups' => time() - 3600]);
    ok(!isset(alerts_find()['backup']));
    setting_set('cron.failed', ['backups' => time(), 'payment_reminders' => time()]);
    $p = alerts_find();
    ok(isset($p['backup']));
    contains('payment reminders', $p['jobs']);
    setting_set('cron.failed', []);
    setting_set('cron.jobs', []);
    setting_set('backups', []);
    same([], array_diff_key(alerts_find(), ['mail_failed' => 1, 'disk' => 1]));
});

test('I3 a mended key keeps what was waiting; only what can still be sent is a problem', function (): void {
    $in = ['enabled' => '1', 'endpoint' => 'https://8.8.8.8', 'region' => 'auto', 'bucket' => 'b-1', 'prefix' => 'site', 'key_id' => 'KEY1', 'keep' => '30',
        'secret' => 's3cret', 'passphrase' => 'long enough words', 'passphrase_confirm' => 'long enough words'];
    $was = offsite_validate($in, offsite_settings())[0];
    $was['since'] = 1000;
    $was['enabled'] = false; // a mistyped key switched it off
    same(1000, offsite_validate($in, $was)[0]['since']);
    ok(offsite_validate(['bucket' => 'b-2'] + $in, $was)[0]['since'] > 1000, 'other storage starts afresh');
    ok(offsite_settings()['prefix'] !== '', 'each site has its own folder from the start');
    try {
        setting_set('backups.offsite', $was);
        q("INSERT INTO offsite_copies (name, object_key, target, error) VALUES ('gather-20200101-030000-db.sql.gz', 'x', ?, 'boom')", [offsite_target_id($was)]);
        same('', offsite_state()['problem'], 'that backup is gone');
    } finally {
        q('DELETE FROM offsite_copies');
        setting_set('backups.offsite', []);
    }
});

test('I4 no false alarms: a moved backup time, a switched-off job, a backup that is still running', function (): void {
    $tz = site_tz();
    $at = static fn (string $t): int => (new DateTimeImmutable($t, $tz))->getTimestamp();
    try {
        setting_set('backups', ['enabled' => true, 'time' => '20:00', 'keep' => 7]);
        setting_set('cron.jobs', ['backups' => $at('2027-03-01 03:00')]);
        ok(!isset(alerts_find($at('2027-03-01 23:00'))['backup']), 'today\'s was made before the time moved');
        ok(!isset(alerts_find($at('2027-03-02 20:30'))['backup']), 'just due');
        ok(isset(alerts_find($at('2027-03-02 22:30'))['backup']), 'missed');
        setting_set('cron.failed', ['no_such_job_any_more' => time()]);
        ok(!isset(alerts_find()['jobs']));
        $r = cron_run(null, true, ['backups' => ['daily_at' => '00:00', 'run' => static fn () => throw new Core\Busy('running'), 'own_lock' => true]]);
        contains('later', $r['backups']);
        ok(!isset(((array) setting('cron.failed', []))['backups']));
    } finally {
        foreach (['backups', 'cron.jobs', 'cron.failed'] as $k) {
            setting_set($k, []);
        }
    }
});