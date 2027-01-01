<?php
declare(strict_types=1);

/*
 * Addendum H: the small pattern every H workflow shares: a record with a
 * status, a note the owner sees, and a history of who changed what (table
 * record_history). Each tool keeps its own table and its own rules (which
 * status may follow which); this file only records and reads the history
 * and checks a move against the tool's map.
 *
 * Used by volunteering (H1), membership type requests (H5), proposals (H2)
 * and reports (H3); expense claims (H6) can use it as it is.
 *
 * History entries are either for the record's owner (owner_visible = 1: a
 * status change or a note they may read) or internal to the reviewers
 * (owner_visible = 0). Owners only ever get workflow_history_for_owner(),
 * which leaves out internal entries and the reviewers' names and roles.
 * Callers check ownership or the admin's scope before reading either.
 */

/** Longest note kept with a decision. */
const WORKFLOW_NOTE_MAX = 1000;

/**
 * May a record move from one status to another? $map: from => list of
 * statuses it may move to (missing = final).
 * @param array<string, list<string>> $map
 */
function workflow_allows(array $map, string $from, string $to): bool
{
    return in_array($to, $map[$from] ?? [], true);
}

/**
 * A note as stored: trimmed, line endings normalised. The cut at
 * WORKFLOW_NOTE_MAX is only a safety net: forms check the length first with
 * workflow_note_error() and show an error instead of cutting silently.
 */
function workflow_note(string $note): string
{
    return mb_substr(trim(str_replace(["\r\n", "\r"], "\n", $note)), 0, WORKFLOW_NOTE_MAX);
}

/** Error for a note that is too long (null when it fits). */
function workflow_note_error(string $note, string $what = 'the note'): ?string
{
    return mb_strlen(trim(str_replace(["\r\n", "\r"], "\n", $note))) > WORKFLOW_NOTE_MAX ? 'Keep ' . $what . ' under 1,000 characters.' : null;
}

/**
 * Record a status change (or a note with $from === $to) in the history.
 * $ownerUserId: the account the record is about (its history is deleted with
 * that account). $actorId: who did it (null = the system). $ownerVisible:
 * false for internal notes the owner never sees.
 */
function workflow_log(string $type, int $recordId, ?int $ownerUserId, ?string $from, string $to, string $note = '', ?int $actorId = null, bool $ownerVisible = true): void
{
    db_insert('record_history', [
        'record_type' => $type, 'record_id' => $recordId, 'owner_user_id' => $ownerUserId,
        'status_from' => $from, 'status_to' => $to, 'note' => workflow_note($note), 'owner_visible' => $ownerVisible ? 1 : 0, 'actor_id' => $actorId,
    ]);
}

/**
 * A record's full history for reviewers, oldest first, with the actor's
 * name and role and internal notes (owner_visible = 0). Only for admins
 * allowed to see the record (the caller checks permission and scope).
 * @return list<array{id:int, status_from:?string, status_to:string, note:string, actor_id:?int, actor_name:?string, actor_role:?string, created_at:string}>
 */
function workflow_history(string $type, int $recordId): array
{
    return q_all(
        'SELECT h.id, h.status_from, h.status_to, h.note, h.owner_visible, h.actor_id, u.display_name AS actor_name, u.role AS actor_role, h.created_at
           FROM record_history h LEFT JOIN users u ON u.id = h.actor_id
          WHERE h.record_type = ? AND h.record_id = ? ORDER BY h.id',
        [$type, $recordId]
    );
}

/**
 * A record's history as its owner sees it: only entries meant for them,
 * and no reviewer names or roles ("You" for their own steps, the
 * organisation's name for everyone else's). The caller has checked that
 * $ownerUserId owns the record.
 * @return list<array{id:int, status_from:?string, status_to:string, note:string, by:string, created_at:string}>
 */
function workflow_history_for_owner(string $type, int $recordId, int $ownerUserId): array
{
    $org = (string) setting('site.name', '') !== '' ? (string) setting('site.name') : 'An administrator';
    $out = [];
    foreach (q_all('SELECT id, status_from, status_to, note, actor_id, created_at FROM record_history WHERE record_type = ? AND record_id = ? AND owner_visible = 1 ORDER BY id', [$type, $recordId]) as $h) {
        $out[] = [
            'id' => (int) $h['id'], 'status_from' => $h['status_from'], 'status_to' => (string) $h['status_to'], 'note' => (string) $h['note'],
            'by' => $h['actor_id'] !== null && (int) $h['actor_id'] === $ownerUserId ? 'You' : $org, 'created_at' => (string) $h['created_at'],
        ];
    }
    return $out;
}

/**
 * A status as a badge: the words always show (never colour alone).
 * @param array<string,string> $labels status => words
 * @param array<string,string> $classes status => badge class
 */
function workflow_badge(string $status, array $labels, array $classes): string
{
    return '<span class="badge ' . e($classes[$status] ?? '') . '">' . e($labels[$status] ?? $status) . '</span>';
}

/** Badge classes of the admin area and of the member account for the four request statuses. */
function workflow_badge_classes(bool $admin): array
{
    return $admin
        ? ['pending' => 'warn', 'approved' => 'ok', 'declined' => 'bad', 'withdrawn' => 'draft']
        : ['pending' => 'warn', 'approved' => 'brand', 'declined' => 'muted', 'withdrawn' => 'muted'];
}

/** Send rows as a CSV download (UTF-8 with a BOM for spreadsheets; every cell goes through csv_safe() here). */
function workflow_csv_out(string $filename, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9._-]/i', '-', $filename) . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $r) {
        fwrite($out, workflow_csv_line($r));
    }
    fclose($out);
}

/**
 * One line of an export. A cell is quoted whenever a semicolon is in it too:
 * some spreadsheets split there, and the rest could be read as a formula.
 * @param list<mixed> $cells
 */
function workflow_csv_line(array $cells): string
{
    return implode(',', array_map(static function (mixed $v): string {
        $v = csv_safe((string) $v);
        return preg_match('/[",;\s]/', $v) ? '"' . str_replace('"', '""', $v) . '"' : $v;
    }, $cells)) . "\n";
}

/**
 * Active staff who may act on a record of this chapter with this permission
 * (super admins, unscoped admins with the key, and chapter admins whose
 * chapters include it). Used for "new record" emails to reviewers.
 * @return list<array> user rows with permissions and chapters
 */
function workflow_reviewers(string $permission, ?int $chapterId): array
{
    $out = [];
    foreach (q_all("SELECT id, email, role, scoped, status, display_name FROM users WHERE role IN ('super_admin','admin') AND status = 'active' ORDER BY id") as $u) {
        $u['permissions'] = array_column(q_all('SELECT permission FROM admin_permissions WHERE user_id = ?', [(int) $u['id']]), 'permission');
        $u['chapters'] = $u['role'] === 'admin' ? admin_chapter_ids((int) $u['id']) : [];
        if (user_can($u, $permission) && scope_allows_chapter($chapterId, $u)) {
            $out[] = $u;
        }
    }
    return $out;
}
