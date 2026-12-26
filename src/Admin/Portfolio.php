<?php
declare(strict_types=1);

namespace Admin;

use Core\UploadException;

/** E3: a portfolio project's gallery: uploaded images and YouTube/Vimeo videos, captions, order. */
final class Portfolio
{
    private static function project(array $p): array
    {
        $row = q_one('SELECT * FROM portfolio_projects WHERE id = ?', [(int) $p['id']]);
        if ($row === null) {
            abort(404);
        }
        return $row;
    }

    private static function back(array $project, string $anchor = ''): never
    {
        redirect('/admin/portfolio/' . (int) $project['id'] . '/gallery' . $anchor);
    }

    public static function gallery(array $p): void
    {
        require_permission('content');
        $project = self::project($p);
        render('admin/portfolio_gallery', ['title' => 'Gallery: ' . $project['title'], 'project' => $project, 'items' => portfolio_items((int) $project['id'])], 'admin');
    }

    public static function upload(array $p): void
    {
        csrf_check();
        $user = require_permission('content');
        $project = self::project($p);
        $files = media_files_list($_FILES['images'] ?? []);
        $sort = (int) q_val('SELECT COALESCE(MAX(sort), -1) + 1 FROM portfolio_items WHERE project_id = ?', [$project['id']]);
        $ok = 0;
        $failed = [];
        foreach (array_slice($files, 0, 30) as $f) {
            try {
                $u = media_upload_from_files($f);
                $mid = media_store($u['tmp'], $u['name'], $u['size'], (int) $user['id'], true, ['kind' => 'image', 'folder' => 'portfolio', 'visibility' => 'public', 'alt' => (string) $project['title']]);
                db_insert('portfolio_items', ['project_id' => $project['id'], 'kind' => 'image', 'media_id' => $mid, 'alt' => mb_substr((string) $project['title'], 0, 300), 'sort' => $sort++]);
                $ok++;
            } catch (UploadException $e) {
                $failed[] = basename((string) $f['name']) . ': ' . $e->getMessage();
            }
        }
        if ($ok > 0 && $project['cover_media_id'] === null) {
            db_update('portfolio_projects', (int) $project['id'], ['cover_media_id' => (int) q_val("SELECT media_id FROM portfolio_items WHERE project_id = ? AND kind = 'image' ORDER BY sort, id LIMIT 1", [$project['id']])]);
        }
        audit('upload', 'project', (int) $project['id'], "$ok gallery image(s)");
        flash($failed ? ($ok ? "$ok added. " : '') . 'Not added: ' . implode(' ', $failed) : pluralise($ok, 'image') . ' added.', $failed ? 'error' : 'success');
        self::back($project);
    }

    public static function video(array $p): void
    {
        csrf_check();
        require_permission('content');
        $project = self::project($p);
        $error = portfolio_add_video((int) $project['id'], input('video_url'), input('caption'));
        if ($error !== null) {
            flash($error, 'error');
        } else {
            audit('update', 'project', (int) $project['id'], 'video added to the gallery');
            flash('Video added.');
        }
        self::back($project);
    }

    public static function save(array $p): void
    {
        csrf_check();
        require_permission('content');
        $project = self::project($p);
        $captions = is_array($_POST['caption'] ?? null) ? $_POST['caption'] : [];
        $alts = is_array($_POST['alt'] ?? null) ? $_POST['alt'] : [];
        foreach ($captions as $id => $caption) {
            if (!is_string($caption) || !ctype_digit((string) $id)) {
                continue;
            }
            $alt = isset($alts[$id]) && is_string($alts[$id]) ? $alts[$id] : '';
            q('UPDATE portfolio_items SET caption = ?, alt = ? WHERE id = ? AND project_id = ?', [mb_substr(trim($caption), 0, 300), mb_substr(trim($alt), 0, 300), (int) $id, $project['id']]);
        }
        audit('update', 'project', (int) $project['id'], 'gallery captions and alt text');
        flash('Captions saved.');
        self::back($project);
    }

    public static function move(array $p): void
    {
        csrf_check();
        require_permission('content');
        $project = self::project($p);
        $ids = array_map('intval', array_column(q_all('SELECT id FROM portfolio_items WHERE project_id = ? ORDER BY sort, id', [$project['id']]), 'id'));
        $pos = array_search((int) $p['item'], $ids, true);
        $swap = input('dir') === 'up' ? $pos - 1 : $pos + 1;
        if ($pos !== false && $swap >= 0 && $swap < count($ids)) {
            [$ids[$pos], $ids[$swap]] = [$ids[$swap], $ids[$pos]];
            db_tx(static function () use ($ids): void {
                foreach ($ids as $i => $id) {
                    q('UPDATE portfolio_items SET sort = ? WHERE id = ?', [$i, $id]);
                }
            });
            audit('move', 'portfolio_item', (int) $p['item'], 'project #' . $project['id'] . ' ' . (input('dir') === 'up' ? 'up' : 'down'));
        }
        self::back($project, '#item-' . (int) $p['item']);
    }

    public static function remove(array $p): void
    {
        csrf_check();
        require_permission('content');
        $project = self::project($p);
        $item = q_one('SELECT * FROM portfolio_items WHERE id = ? AND project_id = ?', [(int) $p['item'], $project['id']]);
        if ($item === null) {
            abort(404);
        }
        q('DELETE FROM portfolio_items WHERE id = ?', [$item['id']]);
        if ($item['media_id'] !== null && media_usage((int) $item['media_id']) === []) {
            media_bin_put((int) $item['media_id'], (int) current_user()['id']);
        }
        audit('delete', 'portfolio_item', (int) $item['id'], 'from project #' . $project['id']);
        flash($item['kind'] === 'video' ? 'Video removed.' : 'Image removed.');
        self::back($project);
    }
}
