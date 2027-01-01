<?php
declare(strict_types=1);

namespace Admin;

use Core\UploadException;

final class Media
{
    public const KINDS = ['image' => 'Images', 'document' => 'Documents', 'audio' => 'Audio', 'video' => 'Video'];

    /** @return array{0:string,1:array} WHERE clause + params for library filters */
    private static function filters(string $q, string $kind, string $folder): array
    {
        $where = ["visibility <> 'private'", "folder <> 'member-photos'"]; // member photos are managed from Members, not the library or picker
        $params = [];
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(title LIKE ? OR original_name LIKE ? OR alt LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if (isset(self::KINDS[$kind])) {
            $where[] = 'kind = ?';
            $params[] = $kind;
        }
        if ($folder !== '') {
            $where[] = 'folder = ?';
            $params[] = $folder;
        }
        return [implode(' AND ', $where), $params];
    }

    public static function index(array $p): void
    {
        require_permission('gallery_media');
        $q = mb_substr(query_param('q'), 0, 100);
        $kind = query_param('kind');
        $folder = slugify(query_param('folder'), 80);
        [$where, $params] = self::filters($q, $kind, $folder);
        // G5: a chapter admin's library is the files they uploaded (they may pick any library image in forms).
        if (admin_is_scoped()) {
            $where .= ' AND uploaded_by = ?';
            $params[] = (int) current_user()['id'];
        }
        $page = max(1, input_int('page', 1, true));
        $per = 48;
        $total = (int) q_val("SELECT COUNT(*) FROM media WHERE $where", $params);
        $rows = q_all("SELECT * FROM media WHERE $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
        $rows = array_map('media_decode', $rows);
        $folders = array_column(q_all("SELECT DISTINCT folder FROM media WHERE folder <> '' ORDER BY folder"), 'folder');
        render('admin/media_index', [
            'title' => 'Media library', 'rows' => $rows, 'total' => $total, 'page' => $page, 'per' => $per,
            'q' => $q, 'kind' => isset(self::KINDS[$kind]) ? $kind : '', 'folder' => $folder, 'folders' => $folders,
        ], 'admin');
    }

    /** JSON list of images for the media picker dialog. */
    public static function picker(array $p): void
    {
        require_staff();
        $q = mb_substr(query_param('q'), 0, 100);
        $kind = query_param('kind', 'image');
        [$where, $params] = self::filters($q, isset(self::KINDS[$kind]) ? $kind : 'image', '');
        $rows = array_map('media_decode', q_all("SELECT * FROM media WHERE $where ORDER BY id DESC LIMIT 60", $params));
        json_out(['items' => array_map(static fn (array $m): array => [
            'id' => (int) $m['id'],
            'title' => (string) $m['title'],
            'alt' => (string) $m['alt'],
            'kind' => (string) $m['kind'],
            'thumb' => $m['kind'] === 'image' ? media_url($m, 400) : null,
        ], $rows)]);
    }

    public static function upload(array $p): void
    {
        csrf_check();
        $user = require_permission('gallery_media');
        $files = media_files_list($_FILES['files'] ?? []);
        $folder = input('folder');
        $visibility = in_array(input('visibility'), ['public', 'members'], true) ? input('visibility') : 'public';
        if (media_folder_reserved($folder)) {
            flash('“' . $folder . '” is a folder Gather keeps for private files. Choose another folder name.', 'error');
            redirect('/admin/media');
        }
        if ($files === []) {
            flash('Choose one or more files to upload.', 'error');
            redirect('/admin/media');
        }
        $ok = 0;
        $failed = [];
        foreach (array_slice($files, 0, 50) as $f) {
            try {
                $u = media_upload_from_files($f);
                $id = media_store($u['tmp'], $u['name'], $u['size'], (int) $user['id'], true, ['folder' => $folder, 'visibility' => $visibility]);
                audit('upload', 'media', $id, $u['name']);
                $ok++;
            } catch (UploadException $e) {
                $failed[] = basename((string) $f['name']) . ': ' . $e->getMessage();
            }
        }
        if ($failed) {
            flash(($ok ? "$ok uploaded. " : '') . 'Not uploaded: ' . implode(' ', $failed), 'error');
        } else {
            flash(pluralise($ok, 'file') . ' uploaded.');
        }
        redirect('/admin/media');
    }

    private static function find(array $p): array
    {
        $m = media_find((int) $p['id']);
        // C3: message attachments are private to the conversation, never library items (nor receipts,
        // workflow attachments or the H4 signature images; a public certificate seal can be edited, not moved).
        if ($m === null || (media_folder_reserved((string) $m['folder']) && !((string) $m['folder'] === 'certificates' && $m['visibility'] === 'public'))) {
            abort(404);
        }
        // G5: a chapter admin edits, replaces and deletes only their own uploads.
        if (admin_is_scoped() && (int) ($m['uploaded_by'] ?? 0) !== (int) current_user()['id']) {
            abort(404);
        }
        return $m;
    }

    public static function edit(array $p): void
    {
        require_permission('gallery_media');
        $m = self::find($p);
        render('admin/media_edit', ['title' => 'Edit media', 'm' => $m, 'usage' => media_usage((int) $m['id']), 'errors' => []], 'admin');
    }

    public static function update(array $p): void
    {
        csrf_check();
        require_permission('gallery_media');
        $m = self::find($p);
        $title = input('title');
        $alt = input('alt');
        $extra = ['caption' => input('caption'), 'permission_note' => input('permission_note')]; // K5
        $errors = [];
        foreach (['caption' => 300, 'permission_note' => 500] as $k => $max) {
            if (mb_strlen($extra[$k]) > $max) {
                $errors[$k] = "Keep this under $max characters.";
            }
        }
        if ($title === '' || mb_strlen($title) > 200) {
            $errors['title'] = 'Enter a title (up to 200 characters).';
        }
        if (mb_strlen($alt) > 300) {
            $errors['alt'] = 'Alt text is limited to 300 characters.';
        }
        $focal = [];
        foreach (['focal_x' => 'Horizontal focal point', 'focal_y' => 'Vertical focal point'] as $k => $label) {
            $v = input($k, '50');
            if (!preg_match('/^\d{1,3}$/', $v) || (int) $v > 100) {
                $errors[$k] = "$label must be a whole number from 0 to 100.";
                $v = '50';
            }
            $focal[$k] = (int) $v;
        }
        if ($m['kind'] !== 'image') {
            $focal = [];
        }
        $folder = slugify(input('folder'), 80);
        if ($folder !== (string) $m['folder'] && (media_folder_reserved($folder) || media_folder_reserved((string) $m['folder']))) {
            $errors['folder'] = media_folder_reserved((string) $m['folder'])
                ? 'This file is in a folder Gather keeps for private files, so it cannot be moved.'
                : '“' . $folder . '” is a folder Gather keeps for private files. Choose another folder name.';
        }
        if ($errors) {
            render('admin/media_edit', ['title' => 'Edit media', 'm' => array_merge($m, ['title' => $title, 'alt' => $alt], $extra, $focal), 'usage' => media_usage((int) $m['id']), 'errors' => $errors], 'admin', 422);
            return;
        }
        db_update('media', (int) $m['id'], ['title' => $title, 'alt' => $alt, 'folder' => $folder] + ($m['kind'] === 'image' ? $extra : []) + $focal);
        audit('update', 'media', (int) $m['id'], $title);
        flash('Media details saved.');
        redirect('/admin/media/' . $m['id']);
    }

    public static function replace(array $p): void
    {
        csrf_check();
        require_permission('gallery_media');
        $m = self::find($p);
        try {
            $u = media_upload_from_files($_FILES['file'] ?? []);
            media_replace((int) $m['id'], $u['tmp'], $u['name'], $u['size'], true, (int) current_user()['id']);
            audit('replace', 'media', (int) $m['id'], $u['name']);
            flash('File replaced. Everything that uses it now shows the new file. ' . (q_val('SELECT 1 FROM media_bin WHERE path = ?', [$m['path']]) !== null ? 'The old one is in the bin for ' . MEDIA_BIN_DAYS . ' days.' : 'The old one is erased.'));
        } catch (UploadException $e) {
            flash($e->getMessage(), 'error');
        }
        redirect('/admin/media/' . $m['id']);
    }

    public static function delete(array $p): void
    {
        csrf_check();
        require_permission('gallery_media');
        $m = self::find($p);
        try {
            media_bin_put((int) $m['id'], (int) current_user()['id']);
        } catch (UploadException $e) {
            flash($e->getMessage(), 'error');
            redirect('/admin/media/' . $m['id']);
        }
        audit('delete', 'media', (int) $m['id'], (string) $m['title']);
        flash(media_bin_find((int) $m['id']) !== null ? 'File moved to the bin. You can put it back for ' . MEDIA_BIN_DAYS . ' days.' : 'File deleted.');
        redirect('/admin/media');
    }

    /** Files in the bin that this person may see: a chapter admin only their own uploads. */
    private static function binned(array $m): bool
    {
        return !admin_is_scoped() || (int) ($m['uploaded_by'] ?? 0) === (int) current_user()['id'];
    }

    private static function findBinned(array $p): array
    {
        $m = media_bin_find((int) $p['id']);
        if ($m === null || !self::binned($m)) {
            abort(404);
        }
        return $m;
    }

    public static function bin(array $p): void
    {
        require_permission('gallery_media');
        $rows = array_values(array_filter(array_map(media_bin_decode(...), q_all('SELECT * FROM media_bin ORDER BY binned_at DESC, media_id DESC')), self::binned(...)));
        $per = 48;
        $page = max(1, input_int('page', 1, true));
        render('admin/media_bin', ['title' => 'Bin', 'total' => count($rows), 'space' => array_sum(array_column($rows, 'size')), 'rows' => array_slice($rows, ($page - 1) * $per, $per), 'page' => $page, 'pages' => (int) ceil(count($rows) / $per)], 'admin');
    }

    /** The small copy of a picture in the bin: only here, only for people who manage files. */
    public static function binPicture(array $p): void
    {
        require_permission('gallery_media');
        $m = self::findBinned($p);
        $places = media_bin_places($m);
        $file = $m['kind'] === 'image' && isset($places[1]) ? $places[1][1] : '';
        if (str_contains($file, '..') || !is_file($file)) {
            abort(404);
        }
        send_file($file, 'image/webp', $m['id'] . '.webp', true, false);
    }

    public static function restore(array $p): void
    {
        csrf_check();
        require_permission('gallery_media');
        $m = self::findBinned($p);
        try {
            media_bin_restore((int) $m['id']);
        } catch (UploadException $e) {
            flash($e->getMessage(), 'error');
            redirect('/admin/media/bin');
        }
        audit('restore', 'media', (int) $m['id'], (string) $m['title']);
        flash('“' . ($m['title'] ?: $m['original_name']) . '” is back in the media library.');
        redirect('/admin/media/' . $m['id']);
    }

    public static function erase(array $p): void
    {
        csrf_check();
        require_permission('gallery_media');
        $m = self::findBinned($p);
        media_bin_erase((int) $m['id']);
        audit('erase', 'media', (int) $m['id'], (string) $m['title']);
        flash('File deleted for good.');
        redirect('/admin/media/bin');
    }
}
