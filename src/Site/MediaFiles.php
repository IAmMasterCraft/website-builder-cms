<?php
declare(strict_types=1);

namespace Site;

/** Serves originals (and private variants) after an access check. */
final class MediaFiles
{
    public static function original(array $p): void
    {
        $m = media_find((int) $p['id']);
        if ($m === null || !media_can_view($m, current_user())) {
            abort(404);
        }
        $file = media_file_path($m);
        if ($file === null) {
            abort(404);
        }
        $inline = in_array($m['kind'], ['image', 'audio', 'video'], true) || $m['mime'] === 'application/pdf';
        // The end of the name follows the file: it may have been replaced by one of another type.
        $name = pathinfo((string) $p['name'], PATHINFO_FILENAME) . '.' . strtolower(pathinfo((string) $m['path'], PATHINFO_EXTENSION));
        send_file($file, (string) $m['mime'], $name, $inline, $m['visibility'] === 'public',
            // A replaced document keeps its address: visitors should not see the old one for long.
            $m['kind'] === 'document' && $m['visibility'] === 'public' ? 'public, max-age=300' : null);
    }

    /** The picture for link previews (media_share_url()): public images only; any older address gives today's picture. */
    public static function share(array $p): void
    {
        $m = media_find((int) $p['id']);
        $file = $m !== null ? media_share_make($m) : null;
        if ($file === null) {
            abort(404);
        }
        send_file($file, 'image/jpeg', 'share-' . (int) $m['id'] . '.jpg', true, true);
    }

    public static function variant(array $p): void
    {
        $m = media_find((int) $p['id']);
        if ($m === null || $m['kind'] !== 'image' || !media_can_view($m, current_user())) {
            abort(404);
        }
        $file = media_file_path($m, (int) $p['w']);
        if ($file === null) {
            abort(404);
        }
        send_file($file, 'image/webp', $m['id'] . '-' . (int) $p['w'] . '.webp', true, $m['visibility'] === 'public');
    }
}
