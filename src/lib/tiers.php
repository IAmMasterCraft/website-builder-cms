<?php
declare(strict_types=1);

/*
 * Addendum H5: change of membership type (feature `tier_changes`, decided
 * with the `members` permission), and the Officer flag (DH1).
 *
 * A member asks to move to another membership type from their account (one
 * request waiting at a time). An admin with the members permission approves
 * it (the member's type changes at once) or declines it with a note. Dues for
 * the new type apply from the next dues item for that type: charges that
 * already exist are never touched. Admins can still change a type directly
 * on the member's page. A request belongs to the member's chapter, so chapter
 * admins see and decide only their chapters' requests.
 */

const TIER_STATUSES = ['pending' => 'Waiting for a decision', 'approved' => 'Approved', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn'];
const TIER_ADMIN_MOVES = ['pending' => ['approved', 'declined']];
const TIER_MEMBER_MOVES = ['pending' => ['withdrawn']];

/** The types a member may ask for (the Membership settings list, without their own). @return list<string> */
function tier_choices(array $member): array
{
    return array_values(array_filter(member_settings()['types'], static fn (string $t): bool => $t !== (string) $member['membership_type']));
}

/** The member's waiting request, if any. */
function tier_pending_for(int $memberId): ?array
{
    return q_one("SELECT * FROM tier_requests WHERE member_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1", [$memberId]);
}

/** @return list<array> the member's requests, newest first */
function tier_member_requests(int $memberId): array
{
    return q_all('SELECT * FROM tier_requests WHERE member_id = ? ORDER BY created_at DESC, id DESC', [$memberId]);
}

/**
 * Validate a member's request.
 * @return array{0:array{to_type:string, reason:string},1:array<string,string>}
 */
function tier_request_validate(array $in, array $member): array
{
    $errors = [];
    $to = trim(is_string($in['to_type'] ?? null) ? $in['to_type'] : '');
    $reason = workflow_note(is_string($in['reason'] ?? null) ? $in['reason'] : '');
    if (!in_array($to, tier_choices($member), true)) {
        $errors['to_type'] = 'Choose the membership type you would like.';
    }
    if (mb_strlen(trim(is_string($in['reason'] ?? null) ? $in['reason'] : '')) > WORKFLOW_NOTE_MAX) {
        $errors['reason'] = 'Keep the reason under 1,000 characters.';
    }
    return [['to_type' => $to, 'reason' => $reason], $errors];
}

/** Create a request (null when one is already waiting: checked with the member row locked). */
function tier_request_create(array $member, array $data): ?int
{
    return db_tx(static function () use ($member, $data): ?int {
        q('SELECT id FROM members WHERE id = ? FOR UPDATE', [(int) $member['id']]);
        if (tier_pending_for((int) $member['id']) !== null) {
            return null;
        }
        $current = (string) q_val('SELECT membership_type FROM members WHERE id = ?', [(int) $member['id']]);
        $id = db_insert('tier_requests', ['member_id' => (int) $member['id'], 'from_type' => mb_substr($current, 0, 60), 'to_type' => $data['to_type'], 'reason' => $data['reason']]);
        workflow_log('tier_request', $id, (int) $member['user_id'], null, 'pending', $data['reason'], (int) $member['user_id']);
        return $id;
    });
}

/** The member withdraws their own waiting request. */
function tier_request_withdraw(int $id, array $member): bool
{
    return db_tx(static function () use ($id, $member): bool {
        $r = q_one('SELECT * FROM tier_requests WHERE id = ? AND member_id = ? FOR UPDATE', [$id, (int) $member['id']]);
        if ($r === null || !workflow_allows(TIER_MEMBER_MOVES, (string) $r['status'], 'withdrawn')) {
            return false;
        }
        q("UPDATE tier_requests SET status = 'withdrawn' WHERE id = ?", [$id]);
        workflow_log('tier_request', $id, (int) $member['user_id'], 'pending', 'withdrawn', '', (int) $member['user_id']);
        return true;
    });
}

/** @return array{0:string,1:list<mixed>} WHERE for the admin list and CSV (the admin's chapters, status, search) */
function tier_filter_sql(array $f, ?array $user = null): array
{
    [$scope, $params] = scope_sql('m.chapter_id', $user);
    $where = [$scope, "u.role = 'member'"];
    $status = (string) ($f['status'] ?? '');
    if (isset(TIER_STATUSES[$status])) {
        $where[] = 't.status = ?';
        $params[] = $status;
    }
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = "(CONCAT(m.first_name, ' ', m.last_name) LIKE ? OR u.email LIKE ? OR m.member_number LIKE ?)";
        array_push($params, $like, $like, $like);
    }
    return [implode(' AND ', $where), $params];
}

const TIER_SELECT = "SELECT t.*, m.first_name, m.last_name, m.member_number, m.membership_type AS current_type, m.chapter_id, m.user_id, u.email, u.status AS account_status,
        b.name AS chapter_name, d.display_name AS decided_by_name
   FROM tier_requests t
   JOIN members m ON m.id = t.member_id
   JOIN users u ON u.id = m.user_id
   LEFT JOIN branches b ON b.id = m.chapter_id
   LEFT JOIN users d ON d.id = t.decided_by";

/** @return array{rows:list<array>, total:int} */
function tier_admin_list(array $f, int $limit = 50, int $offset = 0): array
{
    [$where, $params] = tier_filter_sql($f);
    $total = (int) q_val("SELECT COUNT(*) FROM tier_requests t JOIN members m ON m.id = t.member_id JOIN users u ON u.id = m.user_id WHERE $where", $params);
    return ['rows' => q_all(TIER_SELECT . " WHERE $where ORDER BY t.created_at DESC, t.id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset), $params), 'total' => $total];
}

/** @return array<string,int> */
function tier_status_counts(?array $user = null): array
{
    [$where, $params] = tier_filter_sql([], $user);
    $out = array_fill_keys(array_keys(TIER_STATUSES), 0);
    foreach (q_all("SELECT t.status, COUNT(*) AS n FROM tier_requests t JOIN members m ON m.id = t.member_id JOIN users u ON u.id = m.user_id WHERE $where GROUP BY t.status", $params) as $r) {
        $out[(string) $r['status']] = (int) $r['n'];
    }
    return $out;
}

/** Waiting requests the user may decide (bell, sidebar). */
function tier_pending_count(?array $user = null): int
{
    $user ??= current_user();
    if (!feature_on('tier_changes') || !user_can($user, 'members')) {
        return 0;
    }
    return tier_status_counts($user)['pending'];
}

/** One request for an admin (404 outside their chapters; the chapter is noted for the audit). */
function tier_admin_find(int $id): array
{
    $r = q_one(TIER_SELECT . ' WHERE t.id = ?', [$id]);
    if ($r === null) {
        abort(404);
    }
    scope_require_chapter($r['chapter_id'] !== null ? (int) $r['chapter_id'] : null);
    return $r;
}

/**
 * Approve (the member's type changes now; existing charges stay as they
 * are) or decline (a note is required, so the member knows why). Returns an
 * error message or null.
 */
function tier_request_decide(int $id, string $status, string $note, array $admin): ?string
{
    $note = workflow_note($note);
    if ($status === 'declined' && $note === '') {
        return 'Add a note for the member saying why the request is declined.';
    }
    $err = db_tx(static function () use ($id, $status, $note, $admin): ?string {
        $r = q_one('SELECT t.*, m.user_id, m.membership_type AS current_type FROM tier_requests t JOIN members m ON m.id = t.member_id WHERE t.id = ? FOR UPDATE', [$id]);
        if ($r === null) {
            return 'This request no longer exists.';
        }
        if (!workflow_allows(TIER_ADMIN_MOVES, (string) $r['status'], $status)) {
            return 'This request was already ' . strtolower(TIER_STATUSES[$r['status']] ?? (string) $r['status']) . '.';
        }
        if ($status === 'approved') {
            // Review of stage 1: the type must still exist, and an admin may have changed the type directly since.
            if (!in_array((string) $r['to_type'], member_settings()['types'], true)) {
                return 'This type no longer exists; decline the request.';
            }
            if ((string) $r['current_type'] !== (string) $r['from_type']) {
                return 'The member’s type was changed to ' . ((string) $r['current_type'] !== '' ? (string) $r['current_type'] : 'none') . ' after they asked, so this request cannot be approved. Decline it with a note, or change the type on the member’s page.';
            }
        }
        q('UPDATE tier_requests SET status = ?, admin_note = ?, decided_by = ?, decided_at = UTC_TIMESTAMP() WHERE id = ?', [$status, $note, (int) $admin['id'], $id]);
        if ($status === 'approved') {
            q('UPDATE members SET membership_type = ? WHERE id = ?', [(string) $r['to_type'], (int) $r['member_id']]);
        }
        workflow_log('tier_request', $id, (int) $r['user_id'], 'pending', $status, $note, (int) $admin['id']);
        return null;
    });
    if ($err !== null) {
        return $err;
    }
    $r = q_one(TIER_SELECT . ' WHERE t.id = ?', [$id]);
    if ($r !== null && $r['account_status'] === 'active') {
        send_template_mail((string) $r['email'], (string) $r['first_name'], 'tier_change_' . $status, [
            'new_type' => (string) $r['to_type'],
            'note' => (string) $r['admin_note'] !== '' ? 'A note from us: ' . $r['admin_note'] : '',
            'account_url' => base_url('/account/membership'),
        ]);
    }
    return null;
}

/** @return list<list<string>> CSV rows, header first */
function tier_csv_rows(array $f): array
{
    [$where, $params] = tier_filter_sql($f);
    $rows = [['request_id', 'member_number', 'first_name', 'last_name', 'email', 'chapter', 'from_type', 'to_type', 'current_type', 'reason', 'status', 'note_to_member', 'asked_at', 'decided_at', 'decided_by']];
    foreach (q_all(TIER_SELECT . " WHERE $where ORDER BY t.created_at DESC, t.id DESC", $params) as $r) {
        $rows[] = [ // workflow_csv_out() makes every cell safe
            (string) $r['id'], (string) ($r['member_number'] ?? ''), (string) $r['first_name'], (string) $r['last_name'], (string) $r['email'], (string) ($r['chapter_name'] ?? ''),
            (string) $r['from_type'], (string) $r['to_type'], (string) $r['current_type'], (string) $r['reason'], TIER_STATUSES[$r['status']] ?? (string) $r['status'], (string) $r['admin_note'],
            (string) $r['created_at'], (string) ($r['decided_at'] ?? ''), (string) ($r['decided_by_name'] ?? ''),
        ];
    }
    return $rows;
}

/** For the member's data export. @return list<array> */
function tier_export(int $memberId): array
{
    return q_all('SELECT from_type, to_type, reason, status, admin_note AS note_from_us, created_at, decided_at FROM tier_requests WHERE member_id = ? ORDER BY id', [$memberId]);
}

// ---- Officers (DH1) ----------------------------------------------------------------------------

/** Is this member (row or id) marked Officer, with an active account? Reports (H3), expense claims (H6) and the Officers audience (H8) use it. */
function member_is_officer(array|int $member): bool
{
    $id = is_array($member) ? (int) $member['id'] : $member;
    return q_val("SELECT 1 FROM members m JOIN users u ON u.id = m.user_id WHERE m.id = ? AND m.officer = 1 AND u.status = 'active' AND u.role = 'member'", [$id]) !== null;
}

/** Is the logged-in account an Officer (members only; staff are admins, not officers)? */
function user_is_officer(?array $user): bool
{
    if ($user === null || $user['role'] !== 'member' || $user['status'] !== 'active') {
        return false;
    }
    $m = member_for_user((int) $user['id']);
    return $m !== null && (int) $m['officer'] === 1;
}

/** Mark or unmark a member as Officer. Returns false when nothing changed. */
function member_officer_set(int $memberId, bool $on): bool
{
    $before = (int) q_val('SELECT officer FROM members WHERE id = ?', [$memberId]) === 1;
    if ($before === $on) {
        return false;
    }
    q('UPDATE members SET officer = ? WHERE id = ?', [$on ? 1 : 0, $memberId]);
    return true;
}
