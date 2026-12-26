<?php
declare(strict_types=1);

namespace Agent\Tools;

use Agent\Changes;
use Agent\Context;
use Agent\Facts;
use Agent\Result;
use Agent\Tool;
use Agent\ToolError;

/**
 * Files. On a draft site: the pictures the client supplied in the brief folder.
 * On a live site: the media library, never private files (members' photos,
 * receipts, message attachments) and never what is inside a document.
 */
final class Media
{
    private const VIEW_WIDTH = 900;
    /** Private files are left out in the query itself, so nothing after it can let one through. */
    private const LIBRARY = "visibility IN ('public', 'members') AND folder NOT IN ('member-photos', 'messages', 'receipts', 'attachments', 'certificates')";
    private const PER_PAGE = 100;
    private const REPORT_ROWS = 60;
    /** The most a duplicates report reads from the disk. */
    private const HASH_BYTES = 1_000_000_000;
    public const REPORTS = ['missing_descriptions', 'duplicates', 'largest', 'unused'];

    /** @return list<Tool> */
    public static function tools(): array
    {
        $file = ['type' => 'string', 'minLength' => 1, 'maxLength' => 300, 'description' => 'A picture in the brief folder (see brief_read)'];
        $alt = ['type' => 'string', 'maxLength' => 300, 'description' => 'What the picture shows, for people who cannot see it. Only what is visible or in the brief'];
        return [
            new Tool('picture_view', 'Look at a picture of the brief before using it.', ['file' => $file], ['file'], 'pages_menus', false, self::view(...)),
            new Tool('media_list', 'The files in the media library, newest first: pictures, documents, audio and video, with where each is used. Only name, type, size and use: what is inside a document cannot be read.', [
                'kind' => ['type' => 'string', 'enum' => ['image', 'document', 'audio', 'video']], 'folder' => ['type' => 'string', 'maxLength' => 80], 'search' => ['type' => 'string', 'maxLength' => 100, 'description' => 'Words of the title, file name or description'],
                'page' => ['type' => 'integer', 'minimum' => 1, 'description' => self::PER_PAGE . ' files a page'],
            ], [], '', false, self::list(...)),
            new Tool('media_report', 'Look through the whole media library for one thing. Changes nothing. missing_descriptions: pictures without a description. duplicates: files with exactly the same content. largest: what takes the most space. unused: files nothing on this site uses.',
                ['report' => ['type' => 'string', 'enum' => self::REPORTS]], ['report'], 'gallery_media', false, self::report(...)),
            new Tool('media_view', 'Look at a picture of the media library.', ['id' => ['type' => 'integer', 'minimum' => 1]], ['id'], '', false, self::viewStored(...)),
            new Tool('media_add', 'Add a picture from the brief to the media library. Returns the media id that pages and settings use.', ['file' => $file, 'alt' => $alt, 'title' => ['type' => 'string', 'maxLength' => 200]], ['file', 'alt'], 'gallery_media', true, self::add(...)),
            new Tool('media_update', 'Change the title, the folder or, for pictures, the description of files. Put all files of one job in one call, at most 20. Look at a picture with media_view before you describe it.', ['files' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'items' => [
                'type' => 'object', 'additionalProperties' => false, 'required' => ['id'],
                'properties' => ['id' => ['type' => 'integer', 'minimum' => 1], 'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200], 'alt' => $alt, 'folder' => ['type' => 'string', 'maxLength' => 80, 'description' => 'Small letters, digits and hyphens. Empty takes the file out of its folder']],
            ]]], ['files'], 'gallery_media', true, self::update(...)),
            new Tool('media_delete', 'Take files that nothing on this site uses off the site, into the bin of the Media screen. A person can put them back for 30 days. Put all files of one job in one call, at most 20. Only files the person asked to delete, or agreed to.',
                ['ids' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'items' => ['type' => 'integer', 'minimum' => 1]]], ['ids'], 'gallery_media', true, self::delete(...)),
            new Tool('media_replace', 'Let a new file take the place of an old one of the same kind, everywhere it is used. The old content goes to the bin. The item keeps its number, folder, title and description: give a new title or description here when the old one does not fit the new file (another year in the name, another picture). Look at a new picture with media_view first. Do not use media_update on the new file for this.', [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The file to replace'], 'with' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The new file: one the person attached, not used anywhere yet'],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200], 'alt' => $alt,
            ], ['id', 'with'], 'gallery_media', true, self::replace(...)),
        ];
    }

    private static function view(array $in, Context $ctx): Result
    {
        return self::picture($ctx->brief()->path($in['file'], 'picture'), ['file' => $in['file']]);
    }

    private static function viewStored(array $in, Context $ctx): Result
    {
        $m = q_one("SELECT * FROM media WHERE id = ? AND kind = 'image' AND " . self::LIBRARY, [$in['id']]);
        if ($m === null || !is_file(BASE . '/storage/originals/' . $m['path'])) {
            throw new ToolError('There is no such picture (see media_list).');
        }
        if ($m['visibility'] !== 'public') {
            throw new ToolError('This picture is for members only, so it is not sent to you. The person can describe it on the Media screen.');
        }
        return self::picture(BASE . '/storage/originals/' . $m['path'], ['media_id' => $in['id'], 'alt' => $m['alt']]);
    }

    private static function picture(string $path, array $about): Result
    {
        $info = media_validate($path, basename($path), (int) filesize($path), 'image');
        $img = image_orient(image_load($path, $info['mime']), exif_orientation($path));
        [$w, $h] = [imagesx($img), imagesy($img)];
        if ($w > self::VIEW_WIDTH) {
            $img = image_resize($img, self::VIEW_WIDTH, max(1, (int) round($h * self::VIEW_WIDTH / $w)));
        }
        ob_start();
        imagejpeg($img, null, 78);
        return new Result($about + ['width' => $w, 'height' => $h], [['mime' => 'image/jpeg', 'data' => (string) ob_get_clean()]]);
    }

    private static function list(array $in, Context $ctx): Result
    {
        [$where, $params] = [self::LIBRARY, []];
        if (isset($in['kind'])) {
            $where .= ' AND kind = ?';
            $params[] = $in['kind'];
        }
        if (isset($in['folder'])) {
            $where .= ' AND folder = ?';
            $params[] = slugify($in['folder'], 80);
        }
        if (trim($in['search'] ?? '') !== '') {
            $where .= ' AND (title LIKE ? OR original_name LIKE ? OR alt LIKE ?)';
            array_push($params, ...array_fill(0, 3, '%' . addcslashes(trim($in['search']), '%_\\') . '%'));
        }
        $total = (int) q_val("SELECT COUNT(*) FROM media WHERE $where", $params);
        $page = $in['page'] ?? 1;
        $rows = q_all("SELECT * FROM media WHERE $where ORDER BY id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . ($page - 1) * self::PER_PAGE, $params);
        return new Result(['total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / self::PER_PAGE)), 'files' => self::describe($rows, $rows === [] ? [] : media_reference_map()),
            'folders' => array_column(q_all('SELECT DISTINCT folder FROM media WHERE ' . self::LIBRARY . " AND folder <> '' ORDER BY folder"), 'folder')]);
    }

    /** What the assistant may know of files. @return list<array> */
    private static function describe(array $rows, array $uses): array
    {
        return array_map(static fn (array $m): array => [
            'id' => (int) $m['id'], 'kind' => $m['kind'], 'title' => $m['title'], 'file_name' => $m['original_name'], 'folder' => $m['folder'], 'size' => self::size((int) $m['size']), 'added' => substr((string) $m['created_at'], 0, 10),
        ] + ($m['kind'] === 'image' ? ['alt' => $m['alt'], 'width' => (int) $m['width'], 'height' => (int) $m['height']] : [])
          + ($m['visibility'] === 'members' ? ['only_for' => 'members'] : [])
          + ['used_in' => self::uses($uses[(int) $m['id']] ?? [])], $rows);
    }

    /** Where a file is used. Titles only of what this person works with: a newsletter or a job is named, not quoted. @return list<string> */
    private static function uses(array $refs): array
    {
        $types = array_column(content_types(), 'permission', 'table') + ['section_templates' => 'pages_menus', 'menu_items' => 'pages_menus'];
        $out = [];
        foreach ($refs as $r) {
            $open = str_starts_with($r['table'], 'settings:') || (isset($types[$r['table']]) && user_can(current_user(), $types[$r['table']]));
            $out[] = $r['label'] . ($open ? ': ' . $r['title'] : '');
        }
        $out = array_values(array_unique($out));
        return count($out) > 8 ? array_merge(array_slice($out, 0, 8), ['and ' . (count($out) - 8) . ' more places']) : $out;
    }

    public static function size(int $bytes): string
    {
        return $bytes >= 1_000_000 ? round($bytes / 1_000_000, 1) . ' MB' : max(1, (int) round($bytes / 1000)) . ' KB';
    }

    private static function report(array $in, Context $ctx): Result
    {
        $uses = media_reference_map();
        $all = 'SELECT * FROM media WHERE ' . self::LIBRARY;
        if ($in['report'] === 'duplicates') {
            return self::duplicates($uses);
        }
        $rows = match ($in['report']) {
            'missing_descriptions' => q_all("$all AND kind = 'image' AND TRIM(alt) = '' ORDER BY id DESC"),
            'largest' => q_all("$all ORDER BY size DESC, id LIMIT 20"),
            'unused' => array_values(array_filter(q_all("$all ORDER BY size DESC, id"), static fn (array $m): bool => !isset($uses[(int) $m['id']]))),
        };
        if ($in['report'] === 'missing_descriptions') {
            usort($rows, static fn (array $a, array $b): int => isset($uses[(int) $b['id']]) <=> isset($uses[(int) $a['id']])); // those on the site first
        }
        return new Result(['report' => $in['report'], 'count' => count($rows), 'together' => self::size((int) array_sum(array_column($rows, 'size'))), 'files' => self::describe(array_slice($rows, 0, self::REPORT_ROWS), $uses)]
            + (count($rows) > self::REPORT_ROWS ? ['shown' => self::REPORT_ROWS] : [])
            + ($in['report'] === 'unused' ? ['tell_the_person' => 'Unused means that nothing on this site uses the file. Other websites, printed codes and emails already sent may still link to it, and Gather cannot see that.'] : []));
    }

    /** Same content, found by a checksum of the files that have the same size. */
    private static function duplicates(array $uses): Result
    {
        $by = [];
        $left = self::HASH_BYTES;
        $unread = 0;
        $rows = q_all('SELECT m.* FROM media m JOIN (SELECT size, kind FROM media WHERE ' . self::LIBRARY . ' GROUP BY size, kind HAVING COUNT(*) > 1) s ON s.size = m.size AND s.kind = m.kind WHERE ' . str_replace(['visibility', 'folder'], ['m.visibility', 'm.folder'], self::LIBRARY) . ' ORDER BY m.size, m.id');
        foreach ($rows as $m) {
            $path = media_file_path(['variants' => []] + $m);
            if ($path === null || ($left -= (int) $m['size']) < 0) {
                $unread++;
                continue;
            }
            $by[(string) hash_file('sha256', $path)][] = $m;
        }
        $groups = array_values(array_filter($by, static fn (array $g): bool => count($g) > 1));
        $extra = array_sum(array_map(static fn (array $g): int => (int) $g[0]['size'] * (count($g) - 1), $groups));
        return new Result(['report' => 'duplicates', 'count' => count($groups), 'space_in_the_copies' => $extra > 0 ? self::size((int) $extra) : 'none', 'groups' => array_map(static fn (array $g): array => self::describe(array_slice($g, 0, 10), $uses), array_slice($groups, 0, 30))]
            + (count($groups) > 30 ? ['shown' => 30] : []) + ($unread > 0 ? ['not_compared' => $unread] : []));
    }

    private static function add(array $in, Context $ctx): Result
    {
        Facts::require(['alt' => $in['alt'], 'title' => $in['title'] ?? '']);
        $path = $ctx->brief()->path($in['file'], 'picture');
        $ctx->spend('pictures');
        $tmp = (string) tempnam(sys_get_temp_dir(), 'agent');
        try {
            if (!copy($path, $tmp)) {
                throw new \RuntimeException('could not copy the picture');
            }
            $id = media_store($tmp, basename($path), (int) filesize($tmp), $ctx->userId, false, ['kind' => 'image', 'folder' => 'client', 'alt' => $in['alt'], 'title' => $in['title'] ?? pathinfo($path, PATHINFO_FILENAME)]);
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
        Changes::record($ctx, 'media_add', 'media', 'media', $id, 'picture: ' . basename($path), null, self::snapshot($id));
        $m = media_find($id);
        return new Result(['media_id' => $id, 'width' => $m['width'], 'height' => $m['height']]);
    }

    private static function update(array $in, Context $ctx): Result
    {
        $before = $after = $texts = $own = [];
        foreach ($in['files'] ?? [$in] as $f) { // one file without a list: proposals from before there were lists
            $id = $f['id'];
            $m = q_one('SELECT * FROM media WHERE id = ? AND ' . self::LIBRARY, [$id]) ?? throw new ToolError("There is no file $id in the media library (see media_list).");
            if (isset($before[$id])) {
                throw new ToolError("File $id is in the list twice.");
            }
            $new = array_intersect_key($f, ['title' => 1, 'alt' => 1, 'folder' => 1]);
            if (isset($new['alt']) && $m['kind'] !== 'image') {
                throw new ToolError("File $id is not a picture, so it has no description. Give it a clear title.");
            }
            if (isset($new['title']) && trim($new['title']) === '') {
                throw new ToolError("File $id needs a title.");
            }
            if (isset($new['folder'])) {
                $new['folder'] = slugify($new['folder'], 80);
                if ($new['folder'] === 'member-photos' || media_folder_reserved($new['folder'])) {
                    throw new ToolError("Gather keeps the folder {$new['folder']} for private files. Choose another name.");
                }
            }
            $old = ['title' => $m['title'], 'alt' => $m['alt'], 'folder' => $m['folder']];
            $before[$id] = $old;
            $after[$id] = array_merge($old, $new);
            // The file's own name is a source: "Accounts 2025.pdf" may be called "Accounts 2025".
            $own[] = $m['original_name'] . "\n" . $m['title'] . "\n" . $m['alt'];
            foreach (['title', 'alt'] as $k) {
                if (isset($new[$k]) && $new[$k] !== $old[$k]) {
                    $texts["file $id, $k"] = [$new[$k], end($own)];
                }
            }
        }
        foreach ($texts as $place => [$text, $known]) {
            Facts::require([$place => $text], $known);
        }
        $before = array_filter($before, static fn (array $v, int $id): bool => $v !== $after[$id], ARRAY_FILTER_USE_BOTH);
        if ($before === []) {
            throw new ToolError('The files are already like that, so there is nothing to change.');
        }
        $after = array_intersect_key($after, $before);
        self::restoreFiles($after);
        $first = $before[array_key_first($before)]['title'];
        Changes::record($ctx, 'media_update', 'files', 'media', null, count($before) === 1 ? 'details of the file “' . $first . '”' : 'details of ' . count($before) . ' files', $before, self::filesSnapshot(array_keys($before)));
        return new Result(['ok' => true, 'files' => count($before)]);
    }

    /** Title, description and folder of several files, by id. One that is gone or became private is missing. @param list<int> $ids */
    public static function filesSnapshot(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $m = q_one('SELECT title, alt, folder FROM media WHERE id = ? AND ' . self::LIBRARY, [$id]);
            if ($m !== null) {
                $out[$id] = $m;
            }
        }
        return $out;
    }

    /** @param array<int,array{title:string, alt:string, folder:string}> $files */
    public static function restoreFiles(array $files): void
    {
        foreach ($files as $id => $v) {
            db_update('media', (int) $id, array_intersect_key($v, ['title' => 1, 'alt' => 1, 'folder' => 1]));
            media_forget((int) $id);
        }
    }

    private static function delete(array $in, Context $ctx): Result
    {
        $ids = array_values(array_unique($in['ids']));
        sort($ids);
        $before = self::binSnapshot($ids);
        $used = [];
        foreach ($ids as $id) {
            if (!isset($before[$id]) || $before[$id]['in_bin']) {
                throw new ToolError("There is no file $id in the media library (see media_list).");
            }
            if (($places = self::uses(media_references($id))) !== []) {
                $used[] = "$id (“{$before[$id]['title']}”) in " . implode(', ', $places);
            }
        }
        if ($used !== []) {
            throw new ToolError('Files in use cannot be deleted: ' . implode('; ', $used) . '. Take them off those places first, or leave them out.');
        }
        media_tx(static function () use ($ids, $before, $ctx): void {
            foreach ($ids as $id) {
                media_bin_put($id, $ctx->userId);
            }
            Changes::record($ctx, 'media_delete', 'bin', 'media', null, count($ids) === 1 ? 'delete the file “' . $before[$ids[0]]['title'] . '”' : 'delete ' . count($ids) . ' files', $before, self::binSnapshot($ids));
        }, $ids);
        return new Result(['ok' => true, 'files' => count($ids)]);
    }

    private static function replace(array $in, Context $ctx): Result
    {
        [$id, $with] = [$in['id'], $in['with']];
        foreach ([$id, $with] as $x) {
            if (q_val('SELECT id FROM media WHERE id = ? AND ' . self::LIBRARY, [$x]) === null) {
                throw new ToolError("There is no file $x in the media library (see media_list).");
            }
        }
        if ($id === $with) {
            throw new ToolError('A file cannot take its own place.');
        }
        $m = media_find($id);
        $n = media_find($with);
        $words = array_intersect_key($in, ['title' => 1, 'alt' => 1]);
        if (isset($words['alt']) && $m['kind'] !== 'image') {
            throw new ToolError('Only pictures have a description. Give the file a clear title.');
        }
        if (trim($words['title'] ?? 'x') === '') {
            throw new ToolError('The file needs a title.');
        }
        foreach ($words as $k => $text) {
            if ($text !== $m[$k]) {
                Facts::require([$k => $text], implode("\n", [$m['title'], $m['alt'], $n['title'], $n['alt'], $n['original_name']]));
            }
        }
        $like = ['with' => $with, 'was' => []];
        media_tx(static function () use ($id, $with, $m, $like, $words, $ctx): void {
            $before = self::swapSnapshot($id, $like);
            $was = media_take_place($id, $with, $ctx->userId);
            if ($words !== []) {
                db_update('media', $id, $words);
                media_forget($id);
            }
            Changes::record($ctx, 'media_replace', 'swap', 'media', $id, 'replace the file “' . $m['title'] . '”', $before, self::swapSnapshot($id, ['was' => $was] + $like));
        }, [$id, $with]);
        return new Result(['ok' => true] + ($m['kind'] === 'image' && !isset($in['alt']) ? ['check' => 'The description is still that of the old picture.'] : []));
    }

    /** Each file with whether it is in the bin; one that is gone for good or private is missing. @param list<int> $ids */
    public static function binSnapshot(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $m = self::stored((int) $id);
            if ($m !== null) {
                $out[$id] = ['title' => $m['title'], 'folder' => $m['folder'], 'kind' => $m['kind']] + self::about($m) + ['in_bin' => isset($m['binned_at'])];
            }
        }
        return $out;
    }

    public static function restoreBin(array $files): void
    {
        foreach (array_keys($files) as $id) {
            media_bin_restore((int) $id);
        }
    }

    /** What file an item holds, and where the one that takes or took its place is. @param array{with:int, was:array} $like, was: from media_take_place() */
    public static function swapSnapshot(int $id, array $like): ?array
    {
        $m = self::stored($id);
        $w = self::stored((int) $like['with']);
        return $m === null || isset($m['binned_at']) || $w === null ? null : ['kind' => $m['kind'], 'title' => $m['title'], 'alt' => $m['alt'], 'file' => self::about($m), 'with' => (int) $like['with'], 'with_file' => self::about($w), 'with_in_bin' => isset($w['binned_at']), 'was' => $like['was']];
    }

    public static function restoreSwap(int $id, array $before, array $after): void
    {
        db_update('media', $id, ['title' => $before['title'], 'alt' => $before['alt']]);
        media_swap_back($id, (int) $after['with'], $after['was']);
    }

    /** A file of the library, there or in the bin; never a private one. */
    private static function stored(int $id): ?array
    {
        return media_decode(q_one('SELECT * FROM media WHERE id = ? AND ' . self::LIBRARY, [$id])) ?? media_bin_find($id);
    }

    private static function about(array $m): array
    {
        return ['path' => $m['path'], 'name' => $m['original_name'], 'size' => (int) $m['size'], 'width' => $m['width'] === null ? null : (int) $m['width'], 'height' => $m['height'] === null ? null : (int) $m['height']];
    }

    /** The library item that holds this file now, if any. */
    public static function holding(string $path): ?array
    {
        return media_decode(q_one('SELECT * FROM media WHERE path = ? AND ' . self::LIBRARY, [$path]));
    }

    public static function snapshot(int $id): ?array
    {
        return q_one("SELECT title, alt FROM media WHERE id = ? AND kind = 'image' AND visibility = 'public'", [$id]);
    }

    public static function restore(int $id, ?array $before, ?Context $ctx = null): void
    {
        if ($before === null) {
            media_delete($id);
            return;
        }
        db_update('media', $id, $before);
        media_forget($id);
    }
}
