<?php
declare(strict_types=1);

namespace Site;

/**
 * H2/H3: download a private attachment of a proposal or report. The token
 * is random per file; the record's own access check decides (its owner, or
 * an admin allowed to see the record inside their chapters). Everything
 * else, including a logged-out visitor, gets 404 so nothing reveals that a
 * file exists. Never cached by shared caches.
 */
final class Attachments
{
    public static function download(array $p): void
    {
        $a = attachment_by_token((string) $p['token']);
        if ($a === null || !attachment_can_view($a, current_user())) {
            abort(404);
        }
        $m = media_find((int) $a['media_id']);
        $file = $m !== null ? media_file_path($m) : null;
        if ($file === null) {
            abort(404);
        }
        $name = (string) $a['original_name'] !== '' ? (string) $a['original_name'] : 'attachment';
        // Stored images may have been re-encoded (GIF to PNG): name the download after what is sent.
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'][(string) $m['mime']] ?? 'bin';
        $name = pathinfo($name, PATHINFO_FILENAME) . '.' . $ext;
        send_file($file, (string) $m['mime'], $name, true, false, 'private, no-store');
    }
}
