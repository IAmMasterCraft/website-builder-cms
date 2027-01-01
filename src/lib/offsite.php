<?php
declare(strict_types=1);

/*
 * Addendum I3: encrypted copies of the stored backups in S3-compatible storage
 * (Amazon S3, Backblaze B2, Cloudflare R2, Wasabi...). A job takes each new
 * file in storage/backups, encrypts it with a key made from the owner's
 * passphrase, and sends it. Only files this site sent are ever deleted there.
 *
 * Encrypted file: "GATHERB1" + 16-byte salt + secretstream header (24 bytes) +
 * blocks of 1 MiB (+17 bytes each); the last block carries the FINAL tag, so a
 * cut-off file is noticed. bin/backup-decrypt reads it back.
 */

const OFFSITE_MAGIC = 'GATHERB1';
const OFFSITE_BLOCK = 1048576;
const OFFSITE_KEY_ROUNDS = 6; // passes over 64 MB: slow to guess, and small enough for shared hosting
/** One PUT holds at most 5 GiB on every S3-compatible service. */
const OFFSITE_MAX_BYTES = 5_000_000_000;
const OFFSITE_ALLOW_KEY = 'backups.allow_private_hosts';
const OFFSITE_WHAT = 'the backup storage';

/** @return array{enabled:bool,endpoint:string,region:string,bucket:string,prefix:string,key_id:string,secret:string,passphrase:string,keep:int,since:int} sealed values stay sealed */
function offsite_settings(): array
{
    $s = (array) setting('backups.offsite', []);
    return [
        'enabled' => (bool) ($s['enabled'] ?? false),
        'endpoint' => (string) ($s['endpoint'] ?? ''), 'region' => (string) ($s['region'] ?? ''), 'bucket' => (string) ($s['bucket'] ?? ''),
        'prefix' => (string) ($s['prefix'] ?? preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) parse_url(base_url(), PHP_URL_HOST)) . '/'), 'key_id' => (string) ($s['key_id'] ?? ''),
        'secret' => (string) ($s['secret'] ?? ''), 'passphrase' => (string) ($s['passphrase'] ?? ''),
        'keep' => max(1, min(365, (int) ($s['keep'] ?? 30))), 'since' => (int) ($s['since'] ?? 0),
    ];
}

function offsite_ready(?array $s = null): bool
{
    $s ??= offsite_settings();
    return $s['endpoint'] !== '' && $s['region'] !== '' && $s['bucket'] !== '' && $s['key_id'] !== '' && $s['secret'] !== '' && $s['passphrase'] !== '';
}

/** Which storage a copy is in, so that changing the bucket never deletes from the wrong one. */
function offsite_target_id(array $s): string
{
    return hash('sha256', strtolower($s['endpoint']) . '|' . $s['bucket'] . '|' . $s['prefix']);
}

// ---- Encryption ------------------------------------------------------------

function offsite_key(string $passphrase, string $salt): string
{
    return sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, $passphrase, $salt,
        OFFSITE_KEY_ROUNDS, SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
}

function offsite_encrypt(string $from, string $to, string $passphrase): void
{
    $in = fopen($from, 'rb');
    $out = fopen($to, 'wb');
    if ($in === false || $out === false) {
        throw new RuntimeException('Cannot prepare the encrypted copy.');
    }
    try {
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push(offsite_key($passphrase, $salt));
        backup_put($out, OFFSITE_MAGIC . $salt . $header);
        $block = (string) stream_get_contents($in, OFFSITE_BLOCK);
        do {
            $next = (string) stream_get_contents($in, OFFSITE_BLOCK);
            $tag = $next === '' ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            backup_put($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $block, '', $tag));
            $block = $next;
        } while ($next !== '');
        if (!fflush($out)) {
            throw new RuntimeException('Could not write the encrypted copy (disk full?).');
        }
    } finally {
        fclose($in);
        fclose($out);
    }
}

/** Throws when the passphrase is wrong or the file is damaged or cut off; nothing is left at $to then. */
function offsite_decrypt(string $from, string $to, string $passphrase): void
{
    $in = fopen($from, 'rb');
    $part = $to . '.part';
    $out = fopen($part, 'wb');
    if ($in === false || $out === false) {
        throw new RuntimeException('Cannot open the files.');
    }
    $done = false;
    try {
        if (fread($in, strlen(OFFSITE_MAGIC)) !== OFFSITE_MAGIC) {
            throw new RuntimeException('This is not an encrypted Gather backup.');
        }
        $salt = (string) fread($in, SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $header = (string) fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        if (strlen($salt) !== SODIUM_CRYPTO_PWHASH_SALTBYTES || strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
            throw new RuntimeException('The file is cut off.');
        }
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, offsite_key($passphrase, $salt));
        $final = false;
        while (!$final) {
            $block = (string) stream_get_contents($in, OFFSITE_BLOCK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
            $r = strlen($block) >= SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES ? sodium_crypto_secretstream_xchacha20poly1305_pull($state, $block) : false;
            if ($r === false) {
                throw new RuntimeException('Wrong passphrase, or the file is damaged or cut off.');
            }
            backup_put($out, $r[0]);
            $final = $r[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
        }
        if (stream_get_contents($in, 1) !== '') {
            throw new RuntimeException('There is something after the end of the backup.');
        }
        $done = true;
    } finally {
        fclose($in);
        fclose($out);
        if (!$done) {
            unlink($part);
        }
    }
    if (!rename($part, $to)) {
        throw new RuntimeException('Could not write ' . basename($to));
    }
}

// ---- S3 requests (AWS Signature Version 4, path-style addresses) ------------

/** @return list<string> the signed headers of one request */
function offsite_sign(string $method, string $url, string $bodyHash, string $region, string $keyId, string $secret, ?int $now = null): array
{
    $t = gmdate('Ymd\THis\Z', $now ?? time());
    $day = substr($t, 0, 8);
    $p = parse_url($url);
    $host = $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $signed = 'host;x-amz-content-sha256;x-amz-date';
    $canonical = implode("\n", [$method, $p['path'] ?? '/', $p['query'] ?? '', "host:$host", "x-amz-content-sha256:$bodyHash", "x-amz-date:$t", '', $signed, $bodyHash]);
    $scope = "$day/$region/s3/aws4_request";
    $k = 'AWS4' . $secret;
    foreach ([$day, $region, 's3', 'aws4_request'] as $part) {
        $k = hash_hmac('sha256', $part, $k, true);
    }
    $sig = hash_hmac('sha256', "AWS4-HMAC-SHA256\n$t\n$scope\n" . hash('sha256', $canonical), $k);
    return ["x-amz-date: $t", "x-amz-content-sha256: $bodyHash", "Authorization: AWS4-HMAC-SHA256 Credential=$keyId/$scope, SignedHeaders=$signed, Signature=$sig"];
}

function offsite_url(array $s, string $objectKey): string
{
    return rtrim($s['endpoint'], '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $s['bucket'] . '/' . $objectKey)));
}

/** @return array{0:int,1:string} */
function offsite_request(array $s, string $method, string $objectKey, string $body = '', ?string $file = null): array
{
    $url = offsite_url($s, $objectKey);
    $hash = $file !== null ? (string) hash_file('sha256', $file) : hash('sha256', $body);
    $headers = offsite_sign($method, $url, $hash, $s['region'], $s['key_id'], secret_open($s['secret']));
    if ($method === 'PUT') {
        $headers[] = 'Content-Type: application/octet-stream';
    }
    return Core\Outbound::send($method, $url, $headers, $body, OFFSITE_WHAT, OFFSITE_ALLOW_KEY, $file !== null ? 7200 : 30, $file);
}

/** What went wrong, for the screen: the service's own code, never the request. */
function offsite_explain(int $status, string $reply): string
{
    $code = preg_match('#<Code>([A-Za-z0-9]{1,60})</Code>#', $reply, $m) ? $m[1] : '';
    return match (true) {
        $status === 0 => 'The storage could not be reached (' . mb_substr($reply, 0, 120) . ').',
        $code === 'NoSuchBucket' => 'There is no bucket with that name.',
        $code === 'SignatureDoesNotMatch', $code === 'InvalidAccessKeyId' => 'The storage did not accept the key ID or the secret key.',
        $status === 403 => 'The key may not do this in that bucket' . ($code !== '' ? " ($code)" : '') . '.',
        $status >= 300 && $status < 400 => 'The storage answered from another address: check the endpoint and the region.',
        default => "The storage answered $status" . ($code !== '' ? " ($code)" : '') . '.',
    };
}

/** Write, read back and delete one small file. Returns a problem, or null. */
function offsite_test(array $s): ?string
{
    $key = $s['prefix'] . 'gather-connection-test-' . bin2hex(random_bytes(4)) . '.txt';
    $text = 'Gather connection test ' . gmdate('c');
    try {
        [$st, $reply] = offsite_request($s, 'PUT', $key, $text);
        if ($st !== 200 && $st !== 201) {
            return 'Writing failed. ' . offsite_explain($st, $reply);
        }
        [$st, $reply] = offsite_request($s, 'GET', $key);
        $read = $st === 200 && $reply === $text;
        $readWhy = $st === 200 ? 'The file came back changed.' : offsite_explain($st, $reply);
        [$st, $reply] = offsite_request($s, 'DELETE', $key);
        if (!$read) {
            return 'Writing works, but reading back does not. ' . $readWhy;
        }
        return $st === 204 || $st === 200 ? null : 'Writing and reading work, but deleting does not, so old copies would stay there. ' . offsite_explain($st, $reply);
    } catch (DomainException $e) {
        return $e->getMessage();
    }
}

// ---- The job ------------------------------------------------------------------

/** Stored backups that still have to be sent, oldest first. @return list<array> */
function offsite_waiting(?int $now = null): array
{
    $s = offsite_settings();
    $known = [];
    foreach (q_all('SELECT name, sent_at, next_try_at FROM offsite_copies WHERE target = ?', [offsite_target_id($s)]) as $r) {
        $known[$r['name']] = $r;
    }
    $nowSql = gmdate('Y-m-d H:i:s', $now ?? time());
    return array_values(array_filter(array_reverse(backup_list()), static function (array $b) use ($known, $s, $nowSql): bool {
        $k = $known[$b['name']] ?? null;
        return $b['time'] >= $s['since'] && ($k === null || ($k['sent_at'] === null && ($k['next_try_at'] === null || $k['next_try_at'] <= $nowSql)));
    }));
}

/** Cron, every 5 minutes: send what is waiting, one failure at a time, then remove old copies. */
function cron_offsite(): string
{
    $s = offsite_settings();
    if (!$s['enabled'] || !offsite_ready($s)) {
        return 'off';
    }
    $lock = fopen(BASE . '/storage/cache/offsite.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        return 'already sending';
    }
    try {
        q('SET SESSION wait_timeout = 9000'); // the connection is quiet during an upload, which may take two hours
        foreach (glob(backup_dir() . '/.offsite-*.part') ?: [] as $stale) {
            unlink($stale);
        }
        $sent = 0;
        foreach (offsite_waiting() as $b) {
            if (($problem = offsite_send($s, $b)) !== null) {
                return "$sent sent; " . $b['name'] . ' failed: ' . $problem;
            }
            $sent++;
        }
        $gone = offsite_prune($s);
        return "$sent sent, $gone old copies removed";
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Send one backup. The outcome is recorded; returns the problem, or null. */
function offsite_send(array $s, array $b): ?string
{
    $target = offsite_target_id($s);
    $key = $s['prefix'] . $b['name'] . '.enc';
    q('INSERT IGNORE INTO offsite_copies (name, object_key, target) VALUES (?, ?, ?)', [$b['name'], $key, $target]);
    $part = backup_dir() . '/.offsite-' . bin2hex(random_bytes(6)) . '.part';
    $problem = null;
    $size = 0;
    try {
        $path = backup_path($b['name']);
        $pass = secret_open($s['passphrase']);
        if ($path === null) {
            $problem = 'The backup is no longer on the server.';
        } elseif ($pass === '' || secret_open($s['secret']) === '') {
            $problem = 'The stored key cannot be read. Enter the secret key and passphrase again.';
        } else {
            offsite_encrypt($path, $part, $pass);
            $size = (int) filesize($part);
            if ($size > OFFSITE_MAX_BYTES) {
                $problem = 'The file is larger than 5 GB, the most one upload can hold.';
            } else {
                [$st, $reply] = offsite_request($s, 'PUT', $key, '', $part);
                $problem = $st === 200 || $st === 201 ? null : offsite_explain($st, $reply);
            }
        }
    } catch (Throwable $e) {
        $problem = $e->getMessage();
    } finally {
        if (is_file($part)) {
            unlink($part);
        }
    }
    if ($problem === null) {
        q("UPDATE offsite_copies SET sent_at = UTC_TIMESTAMP(), size = ?, error = '', next_try_at = NULL, tries = tries + 1, object_key = ? WHERE target = ? AND name = ?", [$size, $key, $target, $b['name']]);
        return null;
    }
    error_log('off-site copy of ' . $b['name'] . ': ' . $problem);
    $tries = (int) q_val('SELECT tries FROM offsite_copies WHERE target = ? AND name = ?', [$target, $b['name']]);
    $wait = min(360, 15 * 2 ** min(5, $tries)); // 15 minutes, doubling up to 6 hours
    q('UPDATE offsite_copies SET error = ?, tries = tries + 1, next_try_at = UTC_TIMESTAMP() + INTERVAL ' . $wait . ' MINUTE WHERE target = ? AND name = ?', [mb_substr($problem, 0, 300), $target, $b['name']]);
    return $problem;
}

/** Delete the oldest copies beyond the number to keep (database and uploads counted separately). */
function offsite_prune(array $s): int
{
    $target = offsite_target_id($s);
    $seen = ['db' => 0, 'uploads' => 0];
    $gone = 0;
    foreach (q_all('SELECT id, name, object_key FROM offsite_copies WHERE target = ? AND sent_at IS NOT NULL AND object_key <> \'\' ORDER BY SUBSTRING(name, 8, 15) DESC, id DESC', [$target]) as $r) {
        $kind = str_ends_with($r['name'], 'uploads.zip') ? 'uploads' : 'db';
        if (++$seen[$kind] <= $s['keep']) {
            continue;
        }
        [$st, $reply] = offsite_request($s, 'DELETE', $r['object_key']);
        if ($st !== 204 && $st !== 200 && $st !== 404) {
            error_log('off-site copy ' . $r['name'] . ' not deleted: ' . offsite_explain($st, $reply));
            break; // tried again next time
        }
        // Keep the row while the file is still on the server, or it would be sent again.
        backup_path($r['name']) === null ? q('DELETE FROM offsite_copies WHERE id = ?', [$r['id']]) : q("UPDATE offsite_copies SET object_key = '' WHERE id = ?", [$r['id']]);
        $gone++;
    }
    // Failed tries for backups that no longer exist.
    foreach (q_all('SELECT id, name FROM offsite_copies WHERE target = ? AND (sent_at IS NULL OR object_key = \'\')', [$target]) as $r) {
        if (backup_path($r['name']) === null) {
            q('DELETE FROM offsite_copies WHERE id = ?', [$r['id']]);
        }
    }
    return $gone;
}

/** The state for the screens and alerts: [newest copy or null, last problem or '']. @return array{last:?string,problem:string,count:int} */
function offsite_state(): array
{
    $s = offsite_settings();
    $t = offsite_target_id($s);
    $none = ['last' => null, 'problem' => '', 'count' => 0];
    if (!offsite_ready($s)) {
        return $none; // also true while the table is still to be made
    }
    // Only what is still to be sent can be a problem.
    $waiting = array_column(array_filter(backup_list(), static fn (array $b): bool => $b['time'] >= $s['since']), 'name');
    $errors = array_column(q_all("SELECT name, error FROM offsite_copies WHERE target = ? AND sent_at IS NULL AND error <> '' ORDER BY id", [$t]), 'error', 'name');
    $errors = array_intersect_key($errors, array_flip($waiting));
    return [
        'last' => q_val('SELECT MAX(sent_at) FROM offsite_copies WHERE target = ?', [$t]),
        'problem' => (string) (end($errors) ?: ''),
        'count' => (int) q_val("SELECT COUNT(*) FROM offsite_copies WHERE target = ? AND sent_at IS NOT NULL AND object_key <> ''", [$t]),
    ];
}

/** Check the form. Empty secret fields keep what is stored. @return array{0:array,1:array<string,string>} */
function offsite_validate(array $in, array $was): array
{
    $v = static fn (string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
    $errors = [];
    $s = ['enabled' => $v('enabled') === '1', 'endpoint' => rtrim($v('endpoint'), '/'), 'region' => strtolower($v('region')) ?: 'us-east-1', 'bucket' => $v('bucket'),
        'prefix' => trim($v('prefix'), '/'), 'key_id' => $v('key_id'), 'keep' => (int) $v('keep'), 'secret' => $was['secret'], 'passphrase' => $was['passphrase'], 'since' => $was['since']];
    $s['prefix'] .= $s['prefix'] !== '' ? '/' : '';
    $p = parse_url($s['endpoint']);
    if (!is_array($p) || !isset($p['scheme'], $p['host']) || isset($p['path']) || isset($p['query']) || strlen($s['endpoint']) > 200) {
        $errors['endpoint'] = 'Enter the address only, for example https://s3.eu-west-2.amazonaws.com (without the bucket).';
    } else {
        try {
            Core\Outbound::target($s['endpoint'], OFFSITE_WHAT, OFFSITE_ALLOW_KEY);
        } catch (DomainException $e) {
            $errors['endpoint'] = $e->getMessage();
        }
    }
    if (!preg_match('/^[a-z0-9-]{1,40}$/', $s['region'])) {
        $errors['region'] = 'Use the region code, for example eu-west-2.';
    }
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{1,62}$/', $s['bucket'])) {
        $errors['bucket'] = 'Enter the name of the bucket.';
    }
    if (!preg_match('#^([A-Za-z0-9._-]+/)*$#', $s['prefix']) || strlen($s['prefix']) > 150 || str_contains('/' . $s['prefix'], '/../') || str_contains('/' . $s['prefix'], '/./')) {
        $errors['prefix'] = 'Use letters, numbers, dashes and slashes.';
    }
    if (!preg_match('/^[\x21-\x7E]{3,200}$/', $s['key_id'])) {
        $errors['key_id'] = 'Enter the access key ID.';
    }
    if ($s['keep'] < 1 || $s['keep'] > 365) {
        $errors['off_keep'] = 'Keep between 1 and 365 copies.';
    }
    $secret = $v('secret');
    if ($secret !== '') {
        $s['secret'] = secret_seal($secret);
    } elseif ($s['secret'] === '') {
        $errors['secret'] = 'Enter the secret access key.';
    } elseif ($s['endpoint'] !== $was['endpoint']) {
        // The stored secret is only ever used with the address it was entered for.
        $errors['secret'] = 'Enter the secret key again for the new address.';
    }
    $pass = is_string($in['passphrase'] ?? null) ? $in['passphrase'] : '';
    if ($pass !== '') {
        if (mb_strlen($pass) < 12 || mb_strlen($pass) > 200) {
            $errors['passphrase'] = 'Use at least 12 characters. A few random words work well.';
        } elseif ($pass !== ($in['passphrase_confirm'] ?? null)) {
            $errors['passphrase_confirm'] = 'The two passphrases do not match.';
        } else {
            $s['passphrase'] = secret_seal($pass);
        }
    } elseif ($s['passphrase'] === '') {
        $errors['passphrase'] = 'Choose a passphrase.';
    }
    // From when copies are made: backups from before it was switched on stay here.
    // A mended key or a pause keeps the day, so what was waiting is still sent.
    if ($s['enabled'] && ($s['since'] === 0 || offsite_target_id($s) !== offsite_target_id($was))) {
        $s['since'] = time();
    }
    return [$s, $errors];
}
