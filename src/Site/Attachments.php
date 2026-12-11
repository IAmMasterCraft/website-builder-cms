<?php
declare(strict_types=1);

namespace Site;

/**
 * H2/H3: download a private attachment of a proposal or report. The token
 * is random per file; the record's own access check decides (its owner, or
 * an admin allowed to see the record inside their chapters). Everything
 * else, including a logged-out visitor, gets 404 so nothing reveals that a
 * file exists. Never cached by shared caches. While an admin is logged in
 * as a member, the admin must pass the record's check too, and the download
 * is audited (review of stage 2, as for message attachments). PDFs download
 * as attachments (inline plus the CSP sandbox fails to render in Chromium);
 * images stay inline.
 */
final class Attachments
{
    public static function download(array $p): void
    {
        $a = attachment_by_token((string) $p['token']);
        if ($a === null || !attachment_can_view($a, current_user())) {
            abort(404);
        }
        $imp = impersonation();
        if ($imp !== null && (string) $a['record_type'] === 'expense_claim') {
            abort(404); // review of stage 4: receipts are never opened while viewing the site as the claimant
        }
        if ($imp !== null) {
            $real = self::realAdmin((int) $imp['admin_id']);
            if ($real === null || !attachment_can_view($a, $real)) {
                abort(404);
            }
            audit('attachment_access', (string) $a['record_type'], (int) $a['record_id'], mb_substr('opened the file “' . $a['original_name'] . '” while logged in as the member', 0, 250));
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
        send_file($file, (string) $m['mime'], $name, (string) $m['mime'] !== 'application/pdf', false, 'private, no-store');
    }

    /** The admin behind an impersonation, shaped like current_user() (permissions and chapters). */
    private static function realAdmin(int $id): ?array
    {
        $u = q_one('SELECT id, email, role, scoped, status, display_name FROM users WHERE id = ?', [$id]);
        if ($u === null) {
            return null;
        }
        $u['permissions'] = array_column(q_all('SELECT permission FROM admin_permissions WHERE user_id = ?', [$id]), 'permission');
        $u['chapters'] = $u['role'] === 'admin' ? admin_chapter_ids($id) : [];
        return $u;
    }
}
