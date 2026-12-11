<?php
declare(strict_types=1);

/*
 * Addendum H: the small pattern every H workflow shares: a record with a
 * status, a note the owner sees, and a history of who changed what (table
 * record_history). Each tool keeps its own table and its own rules (which
 * status may follow which); this file only records and reads the history
 * and checks a move against the tool's map.
 *
 * Used by volunteering (H1) and membership type requests (H5). Proposals
 * (H2), reports (H3) and expense claims (H6) can use it as they are.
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

/** A note as stored: trimmed, line endings normalised, at most WORKFLOW_NOTE_MAX characters. */
function workflow_note(string $note): string
{
    return mb_substr(trim(str_replace(["\r\n", "\r"], "\n", $note)), 0, WORKFLOW_NOTE_MAX);
}

/**
 * Record a status change (or a note with $from === $to) in the history.
 * $ownerUserId: the account the record is about (its history is deleted with
 * that account). $actorId: who did it (null = the system).
 */
function workflow_log(string $type, int $recordId, ?int $ownerUserId, ?string $from, string $to, string $note = '', ?int $actorId = null): void
{
    db_insert('record_history', [
        'record_type' => $type, 'record_id' => $recordId, 'owner_user_id' => $ownerUserId,
        'status_from' => $from, 'status_to' => $to, 'note' => workflow_note($note), 'actor_id' => $actorId,
    ]);
}

/**
 * A record's history, oldest first, with the actor's name and role.
 * @return list<array{id:int, status_from:?string, status_to:string, note:string, actor_id:?int, actor_name:?string, actor_role:?string, created_at:string}>
 */
function workflow_history(string $type, int $recordId): array
{
    return q_all(
        'SELECT h.id, h.status_from, h.status_to, h.note, h.actor_id, u.display_name AS actor_name, u.role AS actor_role, h.created_at
           FROM record_history h LEFT JOIN users u ON u.id = h.actor_id
          WHERE h.record_type = ? AND h.record_id = ? ORDER BY h.id',
        [$type, $recordId]
    );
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

/** Send rows as a CSV download (UTF-8 with a BOM for spreadsheets; cells already made safe by the caller). */
function workflow_csv_out(string $filename, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9._-]/i', '-', $filename) . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $r) {
        fputcsv($out, $r, ',', '"', '');
    }
    fclose($out);
}
