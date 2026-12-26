<?php
declare(strict_types=1);

use Core\UploadException;

// The bin of the media library: deleted and replaced files wait 30 days in
// storage/bin, which nothing serves to visitors. Private files (members'
// photos, receipts, attachments) never go there; they are erased at once.

const MEDIA_BIN_DAYS = 30;
/** Columns that belong to the file itself; the rest (title, folder, use, whose it is) belongs to the item. */
const MEDIA_FILE_COLUMNS = ['path', 'original_name', 'mime', 'size', 'width', 'height', 'focal_x', 'focal_y', 'duration', 'variants'];

/** What media_tx() has done to files so far, or null outside it. */
function &media_journal(): ?array
{
    static $journal = null;
    return $journal;
}

/**
 * Change rows and move files as one step: when anything fails, the rows and the
 * files go back. Files are only erased after everything is saved. One at a time
 * for the whole site, and what $fn reads is newer than the lock.
 * @param list<int> $ids items to lock first, so that nothing starts to use them meanwhile
 */
function media_tx(callable $fn, array $ids = []): mixed
{
    $journal = &media_journal();
    if ($journal !== null) {
        return $fn(); // inside another one
    }
    // A rehearsal is rolled back and moves nothing. It must not wait here: it may hold rows that others wait for.
    $lock = db_rehearsing() ? null : 'gather_media_' . substr(hash('sha256', (string) q_val('SELECT DATABASE()')), 0, 16);
    if ($lock !== null && (int) q_val('SELECT GET_LOCK(?, 20)', [$lock]) !== 1) {
        throw new UploadException('Another change to files is still running. Try again in a moment.');
    }
    $cache = &media_cache();
    $cache = []; // read before the lock
    $journal = ['moved' => [], 'erase' => []];
    try {
        $r = db_tx(static function () use ($fn, $ids): mixed {
            if ($ids !== []) {
                q_all('SELECT id FROM media WHERE id IN (' . implode(', ', array_map(intval(...), $ids)) . ') ORDER BY id FOR UPDATE');
            }
            return $fn();
        });
        $erase = $journal['erase'];
        $journal = null;
        foreach ($erase as $f) {
            media_erase_file($f);
        }
        return $r;
    } catch (Throwable $e) {
        foreach (array_reverse($journal['moved'] ?? []) as [$from, $to]) {
            try { // each on its own: one that fails must not keep the others away
                if (!is_file($to) || is_file($from) || !rename($to, $from)) {
                    throw new RuntimeException('not possible');
                }
            } catch (Throwable $x) {
                error_log("media: could not put back $from from $to: " . $x->getMessage());
            }
        }
        $cache = [];
        settings_all([]);
        throw $e;
    } finally {
        $journal = null;
        if ($lock !== null) {
            q_val('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
}

/** Move one file, making its folder. A rehearsal moves nothing. @param bool $over whether a copy that is already there may go */
function media_move_file(string $from, string $to, bool $over = false): void
{
    if (db_rehearsing()) {
        return;
    }
    if (str_contains($from . $to, '..')) {
        throw new RuntimeException('Bad file path');
    }
    $dir = dirname($to);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create the folder for ' . basename($to));
    }
    if ((!$over && is_file($to)) || !rename($from, $to)) {
        throw new RuntimeException('Could not move ' . basename($from));
    }
    $journal = &media_journal();
    if ($journal !== null) {
        $journal['moved'][] = [$from, $to];
    }
}

/** Erase a file for good; inside media_tx() only once everything is saved. */
function media_erase_file(string $f): void
{
    if (db_rehearsing()) {
        return;
    }
    $journal = &media_journal();
    if ($journal !== null) {
        $journal['erase'][] = $f;
    } elseif (is_file($f) && str_starts_with((string) realpath($f), realpath(BASE) . DIRECTORY_SEPARATOR)) {
        try { // the change itself is saved: a file that cannot be erased is no reason to fail
            unlink($f);
        } catch (Throwable $e) {
            error_log("media: could not erase $f: " . $e->getMessage());
        }
    }
}

/** @return list<array{0:string, 1:string}> where each file of an item is, in the library and in the bin; the original first */
function media_bin_places(array $m): array
{
    $out = [[BASE . '/storage/originals/' . $m['path'], BASE . '/storage/bin/originals/' . $m['path']]];
    foreach ($m['variants'] as $p) {
        $rel = (string) preg_replace('#^uploads/#', '', $p);
        $out[] = [$m['visibility'] === 'public' ? BASE . '/public/' . $p : BASE . '/storage/variants/' . $p, BASE . '/storage/bin/variants/' . $rel];
    }
    return $out;
}

/** The link-preview copy beside the public sizes (media_share_url()); it is made again when needed. */
function media_share_file(array $m): ?string
{
    $rel = $m['variants'] === [] ? '' : (string) preg_replace('~^uploads/|-\d+\.webp$~', '', (string) $m['variants'][array_key_last($m['variants'])]);
    return $rel === '' ? null : BASE . '/public/uploads/' . $rel . '-share.jpg';
}

function media_is_private(array $m): bool
{
    return $m['visibility'] === 'private' || $m['folder'] === 'member-photos' || media_folder_reserved((string) $m['folder']);
}

/** Take a file off the site, into the bin; refused while it is in use. Private files are erased instead. */
function media_bin_put(int $id, ?int $userId = null): void
{
    media_tx(static function () use ($id, $userId): void {
        $row = q_one('SELECT * FROM media WHERE id = ? FOR UPDATE', [$id]);
        if ($row === null) {
            return;
        }
        $m = media_decode($row);
        if (media_is_private($m)) {
            media_delete($id);
            return;
        }
        if (media_usage($id) !== []) {
            throw new UploadException('This file is in use and cannot be deleted.');
        }
        db_insert('media_bin', ['media_id' => $id, 'path' => $row['path'], 'data' => json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'binned_by' => $userId]);
        q('DELETE FROM media WHERE id = ?', [$id]);
        media_forget($id);
        foreach (media_bin_places($m) as [$live, $bin]) {
            if (is_file($live)) {
                media_move_file($live, $bin);
            }
        }
        if (($share = media_share_file($m)) !== null) {
            media_erase_file($share);
        }
    });
}

/** An item in the bin, in the shape of media_find(), with binned_at and binned_by. */
function media_bin_find(int $id): ?array
{
    return media_bin_decode(q_one('SELECT * FROM media_bin WHERE media_id = ?', [$id]));
}

function media_bin_decode(?array $b): ?array
{
    return $b === null ? null : media_decode((array) json_decode((string) $b['data'], true, 16, JSON_THROW_ON_ERROR)) + ['binned_at' => $b['binned_at'], 'binned_by' => $b['binned_by']];
}

/** Put a file back in the library, under its old number. */
function media_bin_restore(int $id): void
{
    media_tx(static function () use ($id): void {
        $b = q_one('SELECT * FROM media_bin WHERE media_id = ? FOR UPDATE', [$id]);
        if ($b === null) {
            throw new UploadException('This file is no longer in the bin.');
        }
        $row = (array) json_decode((string) $b['data'], true, 16, JSON_THROW_ON_ERROR);
        $m = media_decode($row);
        $places = media_bin_places($m);
        if (q_val('SELECT id FROM media WHERE id = ?', [$id]) !== null) {
            throw new UploadException('There is another file with this number, so it cannot be put back.');
        }
        if (!is_file($places[0][1]) && !db_rehearsing()) {
            throw new UploadException('The file itself is missing from the bin, so it cannot be put back.');
        }
        if ($row['uploaded_by'] !== null && q_val('SELECT id FROM users WHERE id = ?', [$row['uploaded_by']]) === null) {
            $row['uploaded_by'] = null;
        }
        db_insert('media', $row);
        q('DELETE FROM media_bin WHERE media_id = ?', [$id]);
        media_forget($id);
        foreach ($places as [$live, $bin]) {
            if (is_file($bin)) {
                media_move_file($bin, $live);
            }
        }
    });
}

/** Erase a file in the bin for good. @param ?string $before only when it was put there before this time */
function media_bin_erase(int $id, ?string $before = null): void
{
    media_tx(static function () use ($id, $before): void {
        $b = q_one('SELECT * FROM media_bin WHERE media_id = ? FOR UPDATE', [$id]);
        if ($b === null || ($before !== null && $b['binned_at'] >= $before)) {
            return;
        }
        q('DELETE FROM media_bin WHERE media_id = ?', [$id]);
        foreach (media_bin_places(media_bin_decode($b)) as [, $bin]) {
            media_erase_file($bin);
        }
    });
}

/** Erase what has been in the bin for 30 days. */
function media_bin_purge(?string $nowUtc = null): int
{
    $cutoff = (new DateTimeImmutable($nowUtc ?? utc_now(), utc()))->modify('-' . MEDIA_BIN_DAYS . ' days')->format('Y-m-d H:i:s');
    $ids = array_column(q_all('SELECT media_id FROM media_bin WHERE binned_at < ? ORDER BY media_id', [$cutoff]), 'media_id');
    foreach ($ids as $id) {
        media_bin_erase((int) $id, $cutoff);
    }
    return count($ids);
}

/**
 * Let the file of item $new take the place of the file of item $old, everywhere: item $old keeps its number,
 * title and folder, so all that uses it shows the new file, and texts that name the old file are repaired.
 * Item $new then holds the old file, under the old file's title and description, and goes to the bin.
 * @return array{visibility:string, title:string, alt:string, links:list<array>} what media_swap_back() needs
 */
function media_take_place(int $old, int $new, ?int $userId = null): array
{
    return media_tx(static function () use ($old, $new, $userId): array {
        [$a, $b] = media_swap_pair($old, $new);
        if ($b['kind'] !== $a['kind']) {
            throw new UploadException('A file can only take the place of one of the same kind.');
        }
        media_swap_check($old);
        if (media_usage($new) !== []) {
            throw new UploadException('The new file is already used somewhere, so it cannot take the place of another one.');
        }
        $was = ['visibility' => (string) $b['visibility'], 'title' => (string) $b['title'], 'alt' => (string) $b['alt']];
        media_set_visibility($new, (string) $a['visibility']); // so that all its copies are where those of the old file were
        [$a, $b] = media_swap_files($old, $new);
        $was['links'] = media_rewrite_links($a, $b, $old);
        db_update('media', $new, ['title' => $a['title'], 'alt' => $a['alt']]); // the bin shows a file under its own name
        media_forget($new);
        media_bin_put($new, $userId);
        return $was;
    });
}

/** Undo media_take_place(): the old file comes back from the bin to its item, and the new one is an item of its own again. @param array $was from media_take_place() */
function media_swap_back(int $old, int $new, array $was): void
{
    media_tx(static function () use ($old, $new, $was): void {
        media_bin_restore($new);
        media_swap_pair($old, $new);
        media_set_visibility($new, (string) media_find($old)['visibility']);
        [$b, $a] = media_swap_files($old, $new);
        media_rewrite_links($b, $a, $old, $was['links']);
        db_update('media', $new, ['title' => $was['title'], 'alt' => $was['alt']]);
        media_forget($new);
        media_set_visibility($new, $was['visibility']);
    });
}

/** @return array{0:array, 1:array} both items, locked */
function media_swap_pair(int $x, int $y): array
{
    q_all('SELECT id FROM media WHERE id IN (?, ?) ORDER BY id FOR UPDATE', [$x, $y]);
    media_forget($x);
    media_forget($y);
    [$a, $b] = [media_find($x), media_find($y)];
    if ($a === null || $b === null || $x === $y) {
        throw new UploadException('Media item not found.');
    }
    return [$a, $b];
}

/** Audio with a measured length elsewhere cannot be swapped under it. */
function media_swap_check(int $id): void
{
    if (q_val('SELECT 1 FROM radio_media WHERE media_id = ? LIMIT 1', [$id]) !== null) {
        // Its measured duration drives the radio schedule: upload a new programme instead.
        throw new UploadException('This file is a radio programme. Upload a new programme in the Radio library instead of replacing it.');
    }
}

/** Exchange the files of two items. @return array{0:array, 1:array} the items as they were */
function media_swap_files(int $x, int $y): array
{
    $cols = array_flip(MEDIA_FILE_COLUMNS);
    [$a, $b] = [q_one('SELECT * FROM media WHERE id = ?', [$x]), q_one('SELECT * FROM media WHERE id = ?', [$y])];
    if ($a['visibility'] !== $b['visibility']) {
        throw new RuntimeException('Files can only be exchanged when the same people may open them.');
    }
    db_update('media', $x, array_intersect_key($b, $cols));
    db_update('media', $y, array_intersect_key($a, $cols));
    media_forget($x);
    media_forget($y);
    foreach ([$a, $b] as $m) {
        if (($share = media_share_file(media_decode($m))) !== null) {
            media_erase_file($share);
        }
    }
    return [media_decode($a), media_decode($b)];
}

/** Every stored text with $needle in it: [table, key column, key, column, text]. */
function media_text_cells(array $needles): Generator
{
    $cells = [['pages', 'id', 'sections'], ['page_revisions', 'id', 'sections'], ['page_revisions', 'id', 'body'], ['section_templates', 'id', 'sections'], ['campaigns', 'id', 'blocks'], ['campaigns', 'id', 'html_snapshot'], ['settings', 'key', 'value'], ['email_templates', 'template_key', 'body']];
    foreach (media_text_places() as [$table, $cols]) {
        foreach ($cols as $c) {
            $cells[] = [$table, 'id', $c];
        }
    }
    foreach ($cells as [$table, $key, $col]) {
        $c = db_ident($col);
        foreach (q_all('SELECT ' . db_ident($key) . " AS k, $c AS x FROM " . db_ident($table) . ' WHERE ' . implode(' OR ', array_fill(0, count($needles), "$c LIKE ?")) . ' ORDER BY ' . db_ident($key), $needles) as $r) {
            yield [$table, $key, (string) $r['k'], $col, (string) $r['x']];
        }
    }
}

/**
 * Texts that name a copy of picture $from now name the copy of $to that is at least as wide. Links by number
 * (/media/12/…) keep working by themselves, except those that ask for a width the new picture does not have.
 * With $was (from an earlier call), each text that still has the same number of names gets exactly those back.
 * @return list<array{0:string, 1:string, 2:string, 3:string, 4:list<string>}> table, key column, key, column, the names that were there
 */
function media_rewrite_links(array $from, array $to, int $id, array $was = []): array
{
    if ($from['variants'] === [] || $to['variants'] === []) {
        return [];
    }
    $name = pathinfo((string) $from['path'], PATHINFO_FILENAME);
    $exact = [];
    foreach ($was as [$t, $k, $key, $col, $names]) {
        $exact["$t|$key|$col"] = $names;
    }
    // uploads/2026/12/<name>-800.webp, or media/12/w/800; in JSON the slashes may be escaped.
    $re = '~uploads(\\\\?/)\d{4}\\\\?/\d\d\\\\?/' . preg_quote($name, '~') . '-(\d+|share)\.(?:webp|jpg)|(?<![\w-])media(\\\\?/)' . $id . '\\\\?/w\\\\?/(\d+)(?!\d)~';
    $url = parse_url(base_url());
    $own = ($url['host'] ?? '') . (isset($url['port']) ? ':' . $url['port'] : '');
    $changed = [];
    foreach (media_text_cells(["%$name-%", "%media/$id/w/%", "%media_/{$id}_/w_/%"]) as [$t, $k, $key, $col, $text]) {
        $n = preg_match_all($re, $text, $all);
        $back = $exact["$t|$key|$col"] ?? null;
        $back = $back !== null && count($back) === $n ? $back : null;
        $i = 0;
        $new = (string) preg_replace_callback($re, static function (array $found) use ($to, $id, $back, $text, $own, &$i): string {
            $m = array_map(static fn (array $x): string => (string) $x[0], $found);
            if ($back !== null) {
                return $back[$i++];
            }
            $named = $m[1] !== '';
            // A number says nothing on another website.
            if (!$named && preg_match('~//([^\s"\'<>/]+)/$~', str_replace('\\', '', substr($text, max(0, $found[0][1] - 300), min(300, $found[0][1]))), $h) && strcasecmp($h[1], $own) !== 0) {
                return $m[0];
            }
            $slash = $named ? $m[1] : $m[3];
            $want = $named ? $m[2] : $m[4];
            $width = array_key_last($to['variants']);
            foreach (array_keys($to['variants']) as $w) {
                if ($want !== 'share' && $w >= (int) $want) {
                    $width = $w;
                    break;
                }
            }
            $rel = $named && $to['visibility'] === 'public' ? $to['variants'][$width] : "media/$id/w/$width";
            return str_replace('/', $slash, $rel);
        }, $text, -1, $count, PREG_OFFSET_CAPTURE);
        if ($new !== $text) {
            q('UPDATE ' . db_ident($t) . ' SET ' . db_ident($col) . ' = ? WHERE ' . db_ident($k) . ' = ?', [$new, $key]);
            $changed[] = [$t, $k, $key, $col, $all[0]];
            // An editor that still has the old text open must not save it over this (builder_lock()).
            if ($t === 'pages' && $col === 'sections') {
                q('UPDATE pages SET revision = revision + 1 WHERE id = ?', [$key]);
            } elseif ($t === 'page_revisions' && $col === 'sections') {
                q('UPDATE pages SET revision = revision + 1 WHERE draft_revision_id = ?', [$key]);
            }
        }
    }
    settings_all([]);
    return $changed;
}
