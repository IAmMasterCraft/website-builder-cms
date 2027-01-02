<?php
declare(strict_types=1);

namespace Admin;

use Core\UploadException;

/**
 * Super admin: your own artwork for the certificates and the member card.
 * The routes are under each feature's settings address, so a switched-off
 * feature closes them too (feature_guard()).
 */
final class Artwork
{
    private const MIN_WIDTH = 1000;

    private static function url(string $design): string
    {
        return (ARTWORK_DESIGNS[$design]['feature'] === 'certificates' ? '/admin/settings/certificates' : '/admin/settings/membership') . '/artwork/' . $design;
    }

    /** The design named in the address; 404 for an unknown one or one whose feature is off. Call after the permission check. */
    private static function design(array $p): string
    {
        $design = (string) ($p['design'] ?? '');
        if (!isset(ARTWORK_DESIGNS[$design]) || !feature_on(ARTWORK_DESIGNS[$design]['feature'])) {
            abort(404);
        }
        return $design;
    }

    private static function form(string $design, array $items, array $errors, int $status = 200): void
    {
        $tabs = [];
        foreach (ARTWORK_DESIGNS as $key => $d) {
            if (feature_on($d['feature'])) {
                $tabs[self::url($key)] = $d['label'];
            }
        }
        render('admin/artwork', [
            'title' => 'Artwork: ' . ARTWORK_DESIGNS[$design]['label'], 'design' => $design, 'action' => self::url($design), 'tabs' => $tabs, 'items' => $items, 'errors' => $errors,
            'picture' => artwork_picture($design), 'example' => artwork_example($design), 'extra_css' => ['assets/css/card.css'],
        ], 'admin', $status);
    }

    public static function edit(array $p): void
    {
        require_permission('super_admin');
        $design = self::design($p);
        self::form($design, artwork_design($design)['items'], []);
    }

    public static function update(array $p): void
    {
        csrf_check();
        $admin = require_permission('super_admin');
        $design = self::design($p);
        $d = ARTWORK_DESIGNS[$design];
        $errors = [];
        $items = [];
        foreach (array_slice(is_array($_POST['items'] ?? null) ? array_values($_POST['items']) : [], 0, ARTWORK_MAX_ITEMS) as $row) {
            $item = artwork_item(is_array($row) ? $row : []);
            if ($item['text'] === '') {
                continue;
            }
            if (($problem = artwork_text_problem($design, $item['text'])) !== null) {
                $errors['items'][count($items)] = $problem;
            }
            $items[] = $item;
        }
        $old = artwork_design($design)['media_id'];
        $media = input('picture_remove') === '1' ? 0 : $old;
        $file = $_FILES['picture'] ?? null;
        if ($errors === [] && is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $u = media_upload_from_files($file);
                $size = getimagesize($u['tmp']);
                if ($size !== false && $size[0] < self::MIN_WIDTH) {
                    throw new UploadException('The picture is too small to print well: use one at least ' . self::MIN_WIDTH . ' pixels wide.');
                }
                $media = media_store($u['tmp'], $u['name'], $u['size'], (int) $admin['id'], true, ['kind' => 'image', 'visibility' => $d['visibility'], 'folder' => $d['folder'], 'title' => 'Artwork: ' . $d['label']]);
            } catch (UploadException $e) {
                $errors['picture'] = $e->getMessage();
            }
        }
        if ($errors !== []) {
            self::form($design, $items, $errors, 422);
            return;
        }
        $all = setting('artwork', []);
        setting_set('artwork', [$design => ['media_id' => $media, 'items' => $items]] + (is_array($all) ? $all : []));
        audit('update', 'settings', null, 'artwork: ' . $d['label'] . ($media !== $old ? ($media === 0 ? ' (picture removed)' : ' (new picture)') : ''));
        flash($media === 0 ? 'Saved. Without a picture, Gather’s own design is used.' : 'Saved. The example below shows how it prints.');
        redirect(self::url($design));
    }
}
