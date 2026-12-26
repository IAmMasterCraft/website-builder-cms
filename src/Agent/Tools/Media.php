<?php
declare(strict_types=1);

namespace Agent\Tools;

use Agent\Changes;
use Agent\Context;
use Agent\Facts;
use Agent\Result;
use Agent\Tool;
use Agent\ToolError;

/** Pictures: only the ones the client supplied in the brief folder. */
final class Media
{
    private const VIEW_WIDTH = 900;

    /** @return list<Tool> */
    public static function tools(): array
    {
        $file = ['type' => 'string', 'minLength' => 1, 'maxLength' => 300, 'description' => 'A picture in the brief folder (see brief_read)'];
        $alt = ['type' => 'string', 'maxLength' => 300, 'description' => 'What the picture shows, for people who cannot see it. Only what is visible or in the brief'];
        return [
            new Tool('picture_view', 'Look at a picture of the brief before using it.', ['file' => $file], ['file'], 'pages_menus', false, self::view(...)),
            new Tool('media_list', 'The pictures in the media library, with where each is used.', [], [], '', false, self::list(...)),
            new Tool('media_view', 'Look at a picture of the media library.', ['id' => ['type' => 'integer', 'minimum' => 1]], ['id'], '', false, self::viewStored(...)),
            new Tool('media_add', 'Add a picture from the brief to the media library. Returns the media id that pages and settings use.', ['file' => $file, 'alt' => $alt, 'title' => ['type' => 'string', 'maxLength' => 200]], ['file', 'alt'], 'gallery_media', true, self::add(...)),
            new Tool('media_update', 'Change the description or title of a picture.', ['id' => ['type' => 'integer', 'minimum' => 1], 'alt' => $alt, 'title' => ['type' => 'string', 'maxLength' => 200]], ['id'], 'gallery_media', true, self::update(...)),
        ];
    }

    private static function view(array $in, Context $ctx): Result
    {
        return self::picture($ctx->brief()->path($in['file'], 'picture'), ['file' => $in['file']]);
    }

    private static function viewStored(array $in, Context $ctx): Result
    {
        $m = media_find($in['id']);
        if ($m === null || $m['kind'] !== 'image' || $m['visibility'] !== 'public' || !is_file(BASE . '/storage/originals/' . $m['path'])) {
            throw new ToolError('There is no such picture (see media_list).');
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
        $rows = q_all("SELECT id, title, alt, original_name, width, height FROM media WHERE kind = 'image' AND visibility = 'public' ORDER BY id DESC LIMIT 200");
        return new Result(['pictures' => array_map(static fn (array $r): array => $r + ['used_in' => array_map(static fn (array $u): string => $u[0] . ': ' . $u[1], media_usage((int) $r['id']))], $rows)]);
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
        $before = self::snapshot($in['id']) ?? throw new ToolError('There is no such picture.');
        $new = array_intersect_key($in, ['alt' => 1, 'title' => 1]);
        Facts::require($new);
        self::restore($in['id'], $new + $before, $ctx);
        Changes::record($ctx, 'media_update', 'media', 'media', $in['id'], 'picture details', $before, self::snapshot($in['id']));
        return new Result(['ok' => true]);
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
