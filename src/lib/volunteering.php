<?php
declare(strict_types=1);

/*
 * Addendum H1: volunteering (feature `volunteering`, permission `volunteers`).
 *
 * Admins keep one list of volunteering areas for the whole site. A member
 * applies for one or more open areas with their skills and availability;
 * each area becomes its own application. A member has at most one open
 * application (pending or approved) per area. Admins approve or decline
 * with a note the member sees (and an email); the member can withdraw.
 *
 * An application belongs to the member's chapter (members.chapter_id), so
 * a chapter admin sees and decides only their chapters' applications
 * (scope_sql('m.chapter_id')). The areas are global: only unscoped admins
 * with the volunteers permission manage them.
 */

const VOLUNTEER_STATUSES = ['pending' => 'Waiting for a decision', 'approved' => 'Approved', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn'];
/** Statuses that count as an open application (one per member and area). */
const VOLUNTEER_OPEN = ['pending', 'approved'];
/** Who may move an application where: admins decide, members withdraw. */
const VOLUNTEER_ADMIN_MOVES = ['pending' => ['approved', 'declined'], 'approved' => ['declined'], 'declined' => ['approved']];
const VOLUNTEER_MEMBER_MOVES = ['pending' => ['withdrawn'], 'approved' => ['withdrawn']];
const VOLUNTEER_TEXT_MAX = 2000;

// ---- Areas -------------------------------------------------------------------------------------

/** @return list<array> areas in their order (open ones only when asked) */
function volunteer_areas(bool $openOnly = false): array
{
    return q_all(
        'SELECT a.*, (SELECT COUNT(*) FROM volunteer_applications x WHERE x.area_id = a.id) AS applications,
                (SELECT COUNT(*) FROM volunteer_applications x WHERE x.area_id = a.id AND x.status = \'approved\') AS approved
           FROM volunteer_areas a' . ($openOnly ? ' WHERE a.is_open = 1' : '') . ' ORDER BY a.sort, a.name'
    );
}

function volunteer_area(int $id): ?array
{
    return q_one('SELECT * FROM volunteer_areas WHERE id = ?', [$id]);
}

/**
 * Validate the area form.
 * @return array{0:array<string,mixed>,1:array<string,string>}
 */
function volunteer_area_validate(array $in, ?array $row = null): array
{
    $errors = [];
    $name = trim((string) ($in['name'] ?? ''));
    $desc = trim(str_replace(["\r\n", "\r"], "\n", (string) ($in['description'] ?? '')));
    $sortRaw = trim((string) ($in['sort'] ?? '0'));
    if ($name === '' || mb_strlen($name) > 120) {
        $errors['name'] = 'Enter a name (up to 120 characters).';
    } elseif (q_val('SELECT id FROM volunteer_areas WHERE name = ? AND id <> ?', [$name, (int) ($row['id'] ?? 0)]) !== null) {
        $errors['name'] = 'There is already an area with this name.';
    }
    if (mb_strlen($desc) > 1000) {
        $errors['description'] = 'Keep the description under 1,000 characters.';
    }
    if ($sortRaw !== '' && !preg_match('/^-?\d{1,6}$/', $sortRaw)) {
        $errors['sort'] = 'Enter a whole number.';
    }
    return [['name' => $name, 'description' => $desc, 'is_open' => ($in['is_open'] ?? '') === '1' ? 1 : 0, 'sort' => (int) $sortRaw], $errors];
}

/** Areas to seed (site packs): names and descriptions; existing names are kept. @param list<array{0:string,1?:string}> $areas */
function volunteer_areas_seed(array $areas): int
{
    $n = 0;
    foreach ($areas as $i => $a) {
        if (q_val('SELECT id FROM volunteer_areas WHERE name = ?', [$a[0]]) === null) {
            db_insert('volunteer_areas', ['name' => mb_substr($a[0], 0, 120), 'description' => mb_substr($a[1] ?? '', 0, 1000), 'sort' => ($i + 1) * 10]);
            $n++;
        }
    }
    return $n;
}

// ---- Member side -------------------------------------------------------------------------------

/** A member's applications, newest first, with the area name. @return list<array> */
function volunteer_member_applications(int $memberId): array
{
    return q_all(
        'SELECT x.*, a.name AS area_name FROM volunteer_applications x JOIN volunteer_areas a ON a.id = x.area_id WHERE x.member_id = ? ORDER BY x.created_at DESC, x.id DESC',
        [$memberId]
    );
}

/** Area ids where the member has an open application. @return list<int> */
function volunteer_open_area_ids(int $memberId): array
{
    return array_map('intval', array_column(q_all("SELECT area_id FROM volunteer_applications WHERE member_id = ? AND status IN ('pending','approved')", [$memberId]), 'area_id'));
}

/**
 * Validate an application form.
 * @return array{0:array{areas:list<int>, skills:string, availability:string},1:array<string,string>}
 */
function volunteer_apply_validate(array $in, int $memberId): array
{
    $errors = [];
    $open = array_map('intval', array_column(volunteer_areas(true), 'id'));
    $taken = volunteer_open_area_ids($memberId);
    $areas = [];
    foreach (is_array($in['areas'] ?? null) ? $in['areas'] : [] as $v) {
        if (is_string($v) && ctype_digit($v)) {
            $areas[(int) $v] = true;
        }
    }
    $areas = array_keys($areas);
    $text = static fn (string $k): string => trim(str_replace(["\r\n", "\r"], "\n", is_string($in[$k] ?? null) ? $in[$k] : ''));
    $skills = $text('skills');
    $availability = $text('availability');
    if ($areas === []) {
        $errors['areas'] = 'Choose at least one area.';
    } elseif (array_diff($areas, $open) !== []) {
        $errors['areas'] = 'Choose areas from the list: one of them is no longer open.';
    } elseif (array_intersect($areas, $taken) !== []) {
        $errors['areas'] = 'You already have an application for one of these areas.';
    }
    if ($skills === '' || mb_strlen($skills) > VOLUNTEER_TEXT_MAX) {
        $errors['skills'] = 'Tell us about your skills (up to 2,000 characters).';
    }
    if ($availability === '' || mb_strlen($availability) > VOLUNTEER_TEXT_MAX) {
        $errors['availability'] = 'Tell us when you are available (up to 2,000 characters).';
    }
    return [['areas' => $areas, 'skills' => $skills, 'availability' => $availability], $errors];
}

/**
 * Create one application per area. The member row is locked so two
 * submissions at once cannot open the same area twice; areas that became
 * open meanwhile are skipped. Returns the new ids.
 * @param array{areas:list<int>, skills:string, availability:string} $data
 * @return list<int>
 */
function volunteer_apply(array $member, array $data): array
{
    return db_tx(static function () use ($member, $data): array {
        q('SELECT id FROM members WHERE id = ? FOR UPDATE', [(int) $member['id']]);
        $taken = volunteer_open_area_ids((int) $member['id']);
        $ids = [];
        foreach ($data['areas'] as $areaId) {
            if (in_array($areaId, $taken, true) || q_val('SELECT id FROM volunteer_areas WHERE id = ? AND is_open = 1', [$areaId]) === null) {
                continue;
            }
            $id = db_insert('volunteer_applications', ['member_id' => (int) $member['id'], 'area_id' => $areaId, 'skills' => $data['skills'], 'availability' => $data['availability']]);
            workflow_log('volunteer_application', $id, (int) $member['user_id'], null, 'pending', '', (int) $member['user_id']);
            $ids[] = $id;
        }
        return $ids;
    });
}

/** The member withdraws one of their own open applications. False when it is not theirs or not open. */
function volunteer_withdraw(int $applicationId, array $member): bool
{
    return db_tx(static function () use ($applicationId, $member): bool {
        $x = q_one('SELECT * FROM volunteer_applications WHERE id = ? AND member_id = ? FOR UPDATE', [$applicationId, (int) $member['id']]);
        if ($x === null || !workflow_allows(VOLUNTEER_MEMBER_MOVES, (string) $x['status'], 'withdrawn')) {
            return false;
        }
        q("UPDATE volunteer_applications SET status = 'withdrawn' WHERE id = ?", [$applicationId]);
        workflow_log('volunteer_application', $applicationId, (int) $member['user_id'], (string) $x['status'], 'withdrawn', '', (int) $member['user_id']);
        return true;
    });
}

// ---- Admin side --------------------------------------------------------------------------------

/**
 * WHERE for the admin list and CSV: the admin's chapters, then the filters
 * (status, area, chapter and its local chapters, search).
 * @param array{status?:string, area?:string|int, chapter?:string|int, q?:string} $f
 * @return array{0:string,1:list<mixed>}
 */
function volunteer_filter_sql(array $f, ?array $user = null): array
{
    [$scope, $params] = scope_sql('m.chapter_id', $user);
    $where = [$scope, "u.role = 'member'"];
    $status = (string) ($f['status'] ?? '');
    if (isset(VOLUNTEER_STATUSES[$status])) {
        $where[] = 'x.status = ?';
        $params[] = $status;
    }
    if ((int) ($f['area'] ?? 0) > 0) {
        $where[] = 'x.area_id = ?';
        $params[] = (int) $f['area'];
    }
    if ((int) ($f['chapter'] ?? 0) > 0) {
        $ids = chapter_descendant_ids((int) $f['chapter']);
        $where[] = $ids !== [] ? 'm.chapter_id IN (' . db_placeholders(count($ids)) . ')' : '1 = 0';
        array_push($params, ...$ids);
    }
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = "(CONCAT(m.first_name, ' ', m.last_name) LIKE ? OR u.email LIKE ? OR m.member_number LIKE ?)";
        array_push($params, $like, $like, $like);
    }
    return [implode(' AND ', $where), $params];
}

const VOLUNTEER_SELECT = "SELECT x.*, a.name AS area_name, m.first_name, m.last_name, m.member_number, m.chapter_id, m.user_id, u.email, u.status AS account_status,
        b.name AS chapter_name, d.display_name AS decided_by_name
   FROM volunteer_applications x
   JOIN volunteer_areas a ON a.id = x.area_id
   JOIN members m ON m.id = x.member_id
   JOIN users u ON u.id = m.user_id
   LEFT JOIN branches b ON b.id = m.chapter_id
   LEFT JOIN users d ON d.id = x.decided_by";

/** @return array{rows:list<array>, total:int} */
function volunteer_admin_list(array $f, int $limit = 50, int $offset = 0): array
{
    [$where, $params] = volunteer_filter_sql($f);
    $total = (int) q_val("SELECT COUNT(*) FROM volunteer_applications x JOIN members m ON m.id = x.member_id JOIN users u ON u.id = m.user_id WHERE $where", $params);
    $rows = q_all(VOLUNTEER_SELECT . " WHERE $where ORDER BY x.created_at DESC, x.id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset), $params);
    return ['rows' => $rows, 'total' => $total];
}

/** Counts per status inside the admin's chapters (for the tabs). @return array<string,int> */
function volunteer_status_counts(array $f = [], ?array $user = null): array
{
    [$where, $params] = volunteer_filter_sql(['status' => ''] + $f, $user);
    $out = array_fill_keys(array_keys(VOLUNTEER_STATUSES), 0);
    foreach (q_all("SELECT x.status, COUNT(*) AS n FROM volunteer_applications x JOIN members m ON m.id = x.member_id JOIN users u ON u.id = m.user_id WHERE $where GROUP BY x.status", $params) as $r) {
        $out[(string) $r['status']] = (int) $r['n'];
    }
    return $out;
}

/** Pending applications the user may decide (the bell and the sidebar badge). */
function volunteer_pending_count(?array $user = null): int
{
    $user ??= current_user();
    if (!feature_on('volunteering') || !user_can($user, 'volunteers')) {
        return 0;
    }
    return volunteer_status_counts([], $user)['pending'];
}

/** One application for an admin: 404 when it does not exist or is outside their chapters (the chapter is noted for the audit). */
function volunteer_admin_find(int $id): array
{
    $x = q_one(VOLUNTEER_SELECT . ' WHERE x.id = ?', [$id]);
    if ($x === null) {
        abort(404);
    }
    scope_require_chapter($x['chapter_id'] !== null ? (int) $x['chapter_id'] : null);
    return $x;
}

/**
 * An admin's decision: approve or decline with a note the member sees. The
 * same status again only updates the note (no email). Returns an error
 * message, or null when saved.
 */
function volunteer_decide(int $id, string $status, string $note, array $admin): ?string
{
    $note = workflow_note($note);
    $result = db_tx(static function () use ($id, $status, $note, $admin): array {
        $x = q_one('SELECT x.*, m.user_id FROM volunteer_applications x JOIN members m ON m.id = x.member_id WHERE x.id = ? FOR UPDATE', [$id]);
        if ($x === null) {
            return ['error' => 'This application no longer exists.'];
        }
        $from = (string) $x['status'];
        if ($from === $status && in_array($status, ['approved', 'declined'], true)) {
            if ($note === (string) $x['admin_note']) {
                return ['error' => 'Nothing changed.'];
            }
            q('UPDATE volunteer_applications SET admin_note = ? WHERE id = ?', [$note, $id]);
            workflow_log('volunteer_application', $id, (int) $x['user_id'], $from, $from, $note, (int) $admin['id']);
            return ['changed' => false];
        }
        if (!workflow_allows(VOLUNTEER_ADMIN_MOVES, $from, $status)) {
            return ['error' => $from === 'withdrawn' ? 'The member withdrew this application, so it cannot be changed.' : 'Choose approve or decline.'];
        }
        if ($status === 'approved' && $from === 'declined'
            && q_val("SELECT id FROM volunteer_applications WHERE member_id = ? AND area_id = ? AND id <> ? AND status IN ('pending','approved')", [(int) $x['member_id'], (int) $x['area_id'], $id]) !== null) {
            return ['error' => 'The member has a newer application for this area: decide that one instead.'];
        }
        q('UPDATE volunteer_applications SET status = ?, admin_note = ?, decided_by = ?, decided_at = UTC_TIMESTAMP() WHERE id = ?', [$status, $note, (int) $admin['id'], $id]);
        workflow_log('volunteer_application', $id, (int) $x['user_id'], $from, $status, $note, (int) $admin['id']);
        return ['changed' => true];
    });
    if (isset($result['error'])) {
        return $result['error'];
    }
    if ($result['changed']) {
        volunteer_notify($id);
    }
    return null;
}

/** Email the member about a decision (approved or declined). */
function volunteer_notify(int $id): void
{
    $x = q_one(VOLUNTEER_SELECT . ' WHERE x.id = ?', [$id]);
    if ($x === null || !in_array($x['status'], ['approved', 'declined'], true) || $x['account_status'] !== 'active') {
        return;
    }
    send_template_mail((string) $x['email'], (string) $x['first_name'], 'volunteer_' . $x['status'], [
        'area' => (string) $x['area_name'],
        'note' => (string) $x['admin_note'] !== '' ? 'A note from us: ' . $x['admin_note'] : '',
        'account_url' => base_url('/account/volunteering'),
    ]);
}

/** CSV rows (header first) for the admin's filters and chapters. @return list<list<string>> */
function volunteer_csv_rows(array $f): array
{
    [$where, $params] = volunteer_filter_sql($f);
    $rows = [['application_id', 'member_number', 'first_name', 'last_name', 'email', 'chapter', 'area', 'status', 'skills', 'availability', 'note_to_member', 'applied_at', 'decided_at', 'decided_by']];
    foreach (q_all(VOLUNTEER_SELECT . " WHERE $where ORDER BY x.created_at DESC, x.id DESC", $params) as $x) {
        $rows[] = [ // workflow_csv_out() makes every cell safe
            (string) $x['id'], (string) ($x['member_number'] ?? ''), (string) $x['first_name'], (string) $x['last_name'], (string) $x['email'], (string) ($x['chapter_name'] ?? ''),
            (string) $x['area_name'], VOLUNTEER_STATUSES[$x['status']] ?? (string) $x['status'], (string) $x['skills'], (string) $x['availability'], (string) $x['admin_note'],
            (string) $x['created_at'], (string) ($x['decided_at'] ?? ''), (string) ($x['decided_by_name'] ?? ''),
        ];
    }
    return $rows;
}

/** For the member's data export. @return list<array> */
function volunteer_export(int $memberId): array
{
    return q_all('SELECT a.name AS area, x.skills, x.availability, x.status, x.admin_note AS note_from_us, x.created_at, x.decided_at FROM volunteer_applications x JOIN volunteer_areas a ON a.id = x.area_id WHERE x.member_id = ? ORDER BY x.id', [$memberId]);
}
