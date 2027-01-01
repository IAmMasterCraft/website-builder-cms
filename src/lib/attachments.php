<?php
declare(strict_types=1);

use Core\UploadException;

/*
 * Addendum H stage 2: private attachments for workflow records (proposals
 * H2, reports H3, expense claim receipts H6).
 *
 * Up to three files per record, each a PDF or an image of at most 5 MB. The
 * type is read from the content (media_validate() sniffs it; the extension
 * must match), never from the name. Files are stored as private media in
 * the "attachments" folder (images re-encoded, so EXIF and GPS are gone)
 * and are never served by their /media URL: media_can_view() refuses the
 * folder. They are downloaded only through /attachments/{token}, a random
 * 128-bit token per file, after the record's own access check
 * (attachment_can_view(): the record's owner, or an admin allowed to see
 * the record inside their chapters). Deleting a record, or the account that
 * owns it, deletes its files (attachments_delete_for()).
 *
 * Record types register their access check in attachment_record_types().
 */

const ATTACHMENT_MAX_FILES = 3;
const ATTACHMENT_MAX_BYTES = 5 * 1024 * 1024;
const ATTACHMENT_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'];
const ATTACHMENT_FOLDER = 'attachments';

/**
 * Record type => [feature key, access check (record id, user) => bool].
 * @return array<string, array{0:string, 1:callable(int, ?array): bool}>
 */
function attachment_record_types(): array
{
    return [
        'proposal' => ['proposals', 'proposal_can_view_id'],
        'report' => ['reports', 'report_can_view_id'],
        'expense_claim' => ['expenses', 'expense_can_view_id'], // H6 receipts
        'form_entry' => ['forms', 'form_entry_can_view_id'], // J1 files sent with a form
    ];
}

/** The chosen files of a multiple file input (none chosen = []). @return list<array> */
function attachment_files_from_request(string $field = 'files'): array
{
    $f = $_FILES[$field] ?? null;
    return is_array($f) ? media_files_list($f) : [];
}

/**
 * Check new files before anything is saved: how many (with the ones the
 * record keeps), each one's size and its real type.
 * $isUpload: false for local files (tests, seeding).
 * @param list<array> $files entries like $_FILES (name, tmp_name, size, error)
 * @return array{0:list<array{tmp:string,name:string,size:int}>, 1:?string} [uploads, error]
 */
function attachments_validate(array $files, int $keeping = 0, bool $isUpload = true): array
{
    if ($files === []) {
        return [[], null];
    }
    if ($keeping + count($files) > ATTACHMENT_MAX_FILES) {
        return [[], $keeping > 0
            ? 'You can attach up to ' . ATTACHMENT_MAX_FILES . ' files: remove one of the files already attached first, or choose fewer.'
            : 'Choose up to ' . ATTACHMENT_MAX_FILES . ' files.'];
    }
    $out = [];
    foreach ($files as $f) {
        $label = '“' . mb_substr(basename((string) ($f['name'] ?? 'file')), 0, 80) . '”';
        try {
            $u = $isUpload ? media_upload_from_files($f) : ['tmp' => (string) $f['tmp_name'], 'name' => (string) $f['name'], 'size' => (int) $f['size']];
            if ($u['size'] > ATTACHMENT_MAX_BYTES) {
                throw new UploadException('it is larger than 5 MB.');
            }
            $info = media_validate($u['tmp'], $u['name'], $u['size']);
            if (!in_array($info['mime'], ATTACHMENT_MIMES, true)) {
                throw new UploadException('attach a PDF or a photo (JPG, PNG, WebP or GIF).');
            }
        } catch (UploadException $e) {
            $msg = $e->getMessage();
            return [[], $label . ' was not attached: ' . (ctype_upper(mb_substr($msg, 0, 1)) ? lcfirst($msg) : $msg)];
        }
        $out[] = $u;
    }
    return [$out, null];
}

/**
 * Store checked files as private media (before the record's own rows are
 * written). Returns the media ids; on failure the ones stored are removed.
 * @param list<array{tmp:string,name:string,size:int}> $uploads
 * @return list<int>
 */
function attachments_store_media(array $uploads, ?int $userId, bool $isUpload = true): array
{
    $ids = [];
    try {
        foreach ($uploads as $u) {
            $ids[] = media_store($u['tmp'], $u['name'], $u['size'], $userId, $isUpload, [
                'visibility' => 'private', 'folder' => ATTACHMENT_FOLDER, 'title' => mb_substr(pathinfo($u['name'], PATHINFO_FILENAME), 0, 200), 'alt' => 'Attachment',
            ]);
        }
    } catch (Throwable $e) {
        attachments_discard_media($ids);
        throw $e;
    }
    return $ids;
}

/** Remove stored media that never got linked (a failed save). @param list<int> $mediaIds */
function attachments_discard_media(array $mediaIds): void
{
    foreach ($mediaIds as $mid) {
        $m = media_find($mid);
        if ($m !== null && (string) $m['folder'] === ATTACHMENT_FOLDER) {
            q('DELETE FROM media WHERE id = ?', [$mid]);
            media_delete_files($m);
            media_forget($mid);
        }
    }
}

/** Link stored media to a record (inside the record's transaction). @param list<int> $mediaIds */
function attachments_link(string $type, int $recordId, array $mediaIds, ?int $userId): void
{
    foreach ($mediaIds as $mid) {
        $m = q_one('SELECT original_name, mime, size FROM media WHERE id = ?', [$mid]);
        if ($m === null) {
            continue;
        }
        db_insert('record_attachments', [
            'record_type' => $type, 'record_id' => $recordId, 'media_id' => $mid, 'token' => bin2hex(random_bytes(16)),
            'original_name' => mb_substr((string) $m['original_name'], 0, 255), 'mime' => (string) $m['mime'], 'size' => (int) $m['size'], 'uploaded_by' => $userId,
        ]);
    }
}

/** A record's files, oldest first. @return list<array> */
function attachments_for(string $type, int $recordId): array
{
    return q_all('SELECT * FROM record_attachments WHERE record_type = ? AND record_id = ? ORDER BY id', [$type, $recordId]);
}

/** How many files a record has. */
function attachments_count(string $type, int $recordId): int
{
    return (int) q_val('SELECT COUNT(*) FROM record_attachments WHERE record_type = ? AND record_id = ?', [$type, $recordId]);
}

function attachment_by_token(string $token): ?array
{
    return preg_match('/^[a-f0-9]{32}$/', $token) ? q_one('SELECT * FROM record_attachments WHERE token = ?', [$token]) : null;
}

/** The download address (only useful to someone allowed to see the record). */
function attachment_url(array $a): string
{
    return '/attachments/' . $a['token'];
}

/** "PDF, 1.2 MB" for lists. */
function attachment_meta(array $a): string
{
    $kind = (string) $a['mime'] === 'application/pdf' ? 'PDF' : 'Image';
    $size = (int) $a['size'];
    return $kind . ', ' . ($size >= 1048576 ? number_format($size / 1048576, 1) . ' MB' : max(1, (int) round($size / 1024)) . ' KB');
}

/** May this user download the file? The record type's own check (owner, or an admin in scope). */
function attachment_can_view(array $a, ?array $user): bool
{
    $types = attachment_record_types();
    $t = $types[(string) $a['record_type']] ?? null;
    if ($t === null || $user === null || ($user['status'] ?? '') !== 'active' || !feature_on($t[0])) {
        return false;
    }
    return (bool) ($t[1])((int) $a['record_id'], $user);
}

/** Delete one file of a record (row and stored files). */
function attachment_delete(array $a): void
{
    $m = media_find((int) $a['media_id']);
    q('DELETE FROM record_attachments WHERE id = ?', [(int) $a['id']]);
    if ($m !== null) {
        q('DELETE FROM media WHERE id = ?', [(int) $m['id']]);
        media_delete_files($m);
        media_forget((int) $m['id']);
    }
}

/** Delete every file of a record (call when the record is deleted). Returns how many. */
function attachments_delete_for(string $type, int $recordId): int
{
    $n = 0;
    foreach (attachments_for($type, $recordId) as $a) {
        attachment_delete($a);
        $n++;
    }
    return $n;
}

/**
 * Detach every file of a record inside the caller's transaction: only the
 * attachment rows are deleted here; the caller deletes the returned media
 * with attachments_purge_media() after the commit, so a rollback keeps the
 * files (review of stage 3).
 * @return list<int> media ids to purge after the commit
 */
function attachments_detach_all(string $type, int $recordId): array
{
    $media = attachments_media_of($type, [$recordId]);
    q('DELETE FROM record_attachments WHERE record_type = ? AND record_id = ?', [$type, $recordId]);
    return $media;
}

/**
 * Media ids of the files of several records (collected inside a transaction,
 * deleted after it with attachments_purge_media()). @param list<int> $recordIds
 * @return list<int>
 */
function attachments_media_of(string $type, array $recordIds): array
{
    if ($recordIds === []) {
        return [];
    }
    return array_map('intval', array_column(q_all('SELECT media_id FROM record_attachments WHERE record_type = ? AND record_id IN (' . db_placeholders(count($recordIds)) . ')', [$type, ...$recordIds]), 'media_id'));
}

/** Delete media rows and their files (the attachment rows go with them: FK cascade). @param list<int> $mediaIds */
function attachments_purge_media(array $mediaIds): void
{
    foreach ($mediaIds as $mid) {
        $m = media_find($mid);
        if ($m === null) {
            continue;
        }
        q('DELETE FROM media WHERE id = ?', [$mid]);
        media_delete_files($m);
        media_forget($mid);
    }
}

/**
 * Remove files the owner ticked on an edit form (ids of this record only).
 * Safe inside a transaction: only the attachment rows are deleted here; the
 * caller deletes the files with attachments_purge_media() after the commit
 * (review of stage 2: a rollback must not lose the files).
 * @param list<string>|mixed $ids
 * @return list<int> media ids to purge after the commit
 */
function attachments_remove_chosen(string $type, int $recordId, mixed $ids): array
{
    $media = [];
    foreach (attachments_chosen($type, $recordId, $ids) as $a) {
        q('DELETE FROM record_attachments WHERE id = ?', [(int) $a['id']]);
        $media[] = (int) $a['media_id'];
    }
    return $media;
}

/**
 * The files of this record among the ticked ids (others are ignored).
 * @param list<string>|mixed $ids
 * @return list<array>
 */
function attachments_chosen(string $type, int $recordId, mixed $ids): array
{
    $chosen = [];
    foreach (is_array($ids) ? $ids : [] as $v) {
        if (is_string($v) && ctype_digit($v)) {
            $chosen[(int) $v] = true;
        }
    }
    return array_values(array_filter(attachments_for($type, $recordId), static fn (array $a): bool => isset($chosen[(int) $a['id']])));
}
