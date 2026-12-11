<?php
declare(strict_types=1);

/*
 * Addendum H3: reports (feature `reports`, permission `reports`).
 *
 * Who writes them (DH1): any admin (a chapter admin for their chapters; no
 * permission key needed to write) and members an admin marked Officer
 * (from their member account, for their own chapter). A report has a type
 * (admins keep the list; four defaults), a title, a chapter, the date of
 * the meeting or activity, a rich-text body, up to three private files
 * (attachments.php) and an optional link to a project post or a proposal.
 *
 * Admins with the reports permission acknowledge reports or return them for
 * changes with a note (required). The writer edits while a report is
 * submitted or returned; an edit after "returned" sends it back as
 * submitted. With the owner's switch on (Settings → Reports), members of a
 * chapter (and of its local chapters) can read its acknowledged reports
 * from their account and the chapter page. Never public.
 */

const REPORT_STATUSES = ['submitted' => 'Submitted', 'acknowledged' => 'Acknowledged', 'returned' => 'Returned for changes'];
const REPORT_ADMIN_MOVES = ['submitted' => ['acknowledged', 'returned'], 'acknowledged' => ['returned'], 'returned' => ['acknowledged']];
const REPORT_EDITABLE = ['submitted', 'returned'];
const REPORT_BODY_MAX = 100000;

function report_badge_classes(bool $admin): array
{
    return $admin ? ['submitted' => 'warn', 'acknowledged' => 'ok', 'returned' => 'bad'] : ['submitted' => 'warn', 'acknowledged' => 'brand', 'returned' => 'warn'];
}

/** Owner switch: members of a chapter may read its acknowledged reports (off by default). */
function reports_members_see(): bool
{
    return (bool) setting('reports.members_see', false);
}

// ---- Types ---------------------------------------------------------------------------------------

/** @return list<array> types in order (with how many reports use each) */
function report_types(bool $activeOnly = false): array
{
    return q_all('SELECT t.*, (SELECT COUNT(*) FROM reports r WHERE r.type_id = t.id) AS reports FROM report_types t' . ($activeOnly ? ' WHERE t.is_active = 1' : '') . ' ORDER BY t.sort, t.name');
}

function report_type(int $id): ?array
{
    return q_one('SELECT * FROM report_types WHERE id = ?', [$id]);
}

/** @return array{0:array<string,mixed>,1:array<string,string>} */
function report_type_validate(array $in, ?array $row = null): array
{
    $errors = [];
    $name = trim(is_string($in['name'] ?? null) ? $in['name'] : '');
    $sortRaw = trim(is_string($in['sort'] ?? null) ? $in['sort'] : '0');
    if ($name === '' || mb_strlen($name) > 120) {
        $errors['name'] = 'Enter a name (up to 120 characters).';
    } elseif (q_val('SELECT id FROM report_types WHERE name = ? AND id <> ?', [$name, (int) ($row['id'] ?? 0)]) !== null) {
        $errors['name'] = 'There is already a type with this name.';
    }
    if ($sortRaw !== '' && !preg_match('/^-?\d{1,6}$/', $sortRaw)) {
        $errors['sort'] = 'Enter a whole number.';
    }
    return [['name' => $name, 'is_active' => ($in['is_active'] ?? '') === '1' ? 1 : 0, 'sort' => (int) $sortRaw], $errors];
}

// ---- Who writes ------------------------------------------------------------------------------------

/**
 * May this user write reports? 'staff' for any active admin, 'officer' for
 * an active member marked Officer, null otherwise.
 */
function report_writer_kind(?array $user): ?string
{
    if ($user === null || $user['status'] !== 'active') {
        return null;
    }
    if (is_staff($user)) {
        return 'staff';
    }
    return $user['role'] === 'member' && user_is_officer($user) ? 'officer' : null;
}

/**
 * The chapters a writer may choose: [options id => label, required, fixed
 * chapter]. Unscoped admins: none (the whole organisation) or any chapter;
 * chapter admins: one of theirs; Officers: their own chapter only.
 * @return array{0:array<string,string>,1:bool,2:?int}
 */
function report_chapter_choices(array $user): array
{
    if (report_writer_kind($user) === 'officer') {
        $m = member_for_user((int) $user['id']);
        $cid = $m !== null && $m['chapter_id'] !== null ? (int) $m['chapter_id'] : null;
        $c = $cid !== null ? chapter_find($cid) : null;
        return [$c !== null ? [(string) $cid => (string) $c['name']] : [], false, $cid];
    }
    if (!feature_on('branches')) {
        return admin_scope($user) === null ? [[], false, null] : [scope_chapter_options($user), true, null];
    }
    if (admin_scope($user) !== null) {
        return [scope_chapter_options($user), true, null];
    }
    return [['' => 'None (the whole organisation)'] + chapter_tree_options(), false, null];
}

/**
 * What a report may link to: approved proposals and project posts the
 * writer may see (inside their chapters). Keys "proposal:ID" / "project:ID".
 * @return array<string,string>
 */
function report_link_options(array $user): array
{
    $kind = report_writer_kind($user);
    $chapters = null; // null = every chapter
    if ($kind === 'officer') {
        $m = member_for_user((int) $user['id']);
        $chapters = $m !== null && $m['chapter_id'] !== null ? chapter_descendant_ids((int) $m['chapter_id']) : [];
    } elseif ($kind === 'staff') {
        $chapters = admin_scope($user);
    }
    $in = static function (string $col) use ($chapters): array {
        if ($chapters === null) {
            return ['1=1', []];
        }
        return $chapters === [] ? ['1=0', []] : ["$col IN (" . db_placeholders(count($chapters)) . ')', $chapters];
    };
    $out = ['' => 'No link'];
    [$c, $p] = $in('po.chapter_id');
    $published = $kind === 'staff' && user_can($user, 'content') ? '1=1' : "po.status = 'published'";
    foreach (q_all("SELECT po.id, po.title FROM posts po JOIN categories cat ON cat.id = po.category_id WHERE cat.base = 'projects' AND $published AND $c ORDER BY po.title LIMIT 300", $p) as $r) {
        $out['project:' . $r['id']] = 'Project: ' . $r['title'];
    }
    if (feature_on('proposals')) {
        [$c, $p] = $in('pr.chapter_id');
        foreach (q_all("SELECT pr.id, pr.title FROM proposals pr WHERE pr.status = 'approved' AND $c ORDER BY pr.title LIMIT 300", $p) as $r) {
            $out['proposal:' . $r['id']] = 'Approved proposal: ' . $r['title'];
        }
    }
    return $out;
}

/**
 * Validate the report form for this writer.
 * @return array{0:array<string,mixed>,1:array<string,string>}
 */
function report_validate(array $in, array $user, ?array $existing = null): array
{
    $errors = [];
    $str = static fn (string $k): string => trim(is_string($in[$k] ?? null) ? $in[$k] : '');
    $typeId = ctype_digit($str('type_id')) ? (int) $str('type_id') : 0;
    $type = $typeId > 0 ? report_type($typeId) : null;
    if ($type === null || (!(int) $type['is_active'] && (int) ($existing['type_id'] ?? 0) !== $typeId)) {
        $errors['type_id'] = 'Choose the type of report.';
    }
    $title = trim((string) preg_replace('/\s+/u', ' ', $str('title'))); // one line: whitespace and newlines collapsed
    if ($title === '' || mb_strlen($title) > 200) {
        $errors['title'] = 'Give the report a title (up to 200 characters).';
    }
    $date = $str('activity_date');
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $today = (new DateTimeImmutable('now', site_tz()))->format('Y-m-d');
    if ($d === false || $d->format('Y-m-d') !== $date) {
        $errors['activity_date'] = 'Enter the date of the meeting or activity.';
    } elseif ($date > $today) {
        $errors['activity_date'] = 'The date cannot be in the future.';
    } elseif ($date < '1990-01-01') {
        $errors['activity_date'] = 'Enter a date after 1990.';
    }
    $raw = is_string($in['body'] ?? null) ? $in['body'] : '';
    $body = mb_strlen($raw) > REPORT_BODY_MAX ? '' : \Core\Sanitizer::clean($raw);
    if (mb_strlen($raw) > REPORT_BODY_MAX) {
        $errors['body'] = 'The report is too long. Attach a file for long documents.';
    } elseif (trim(strip_tags($body)) === '') {
        $errors['body'] = 'Write the report.';
    }
    // Chapter: limited to the writer's.
    [$options, $required, $fixed] = report_chapter_choices($user);
    if (report_writer_kind($user) === 'officer') {
        $chapterId = $existing !== null ? ($existing['chapter_id'] !== null ? (int) $existing['chapter_id'] : null) : $fixed;
    } else {
        $choice = $str('chapter_id');
        $chapterId = $choice !== '' && ctype_digit($choice) ? (int) $choice : null;
        if ($chapterId === null ? $required : !isset($options[(string) $chapterId])) {
            $errors['chapter_id'] = 'Choose ' . ($required ? 'one of your ' . chapter_word(true, true) : 'a ' . chapter_word(false, true) . ' from the list') . '.';
        }
    }
    // Optional link to a project post or an approved proposal the writer may see.
    $link = $str('link');
    $proposalId = null;
    $postId = null;
    if ($link !== '') {
        $keep = $existing !== null && $link === report_link_key($existing);
        if (!$keep && !isset(report_link_options($user)[$link])) {
            $errors['link'] = 'Choose a project or proposal from the list.';
        } elseif (preg_match('/^(proposal|project):(\d+)$/', $link, $m)) {
            if ($m[1] === 'proposal') {
                $proposalId = (int) $m[2];
            } else {
                $postId = (int) $m[2];
            }
        }
    }
    return [[
        'type_id' => $typeId, 'title' => $title, 'activity_date' => $date, 'body' => $body,
        'chapter_id' => $chapterId, 'proposal_id' => $proposalId, 'project_post_id' => $postId,
    ], $errors];
}

/** The link of a saved report as a form key. */
function report_link_key(array $r): string
{
    return $r['proposal_id'] !== null ? 'proposal:' . $r['proposal_id'] : ($r['project_post_id'] !== null ? 'project:' . $r['project_post_id'] : '');
}

/** Form values of a saved report. */
function report_form_values(array $r): array
{
    return ['type_id' => (string) $r['type_id'], 'title' => (string) $r['title'], 'activity_date' => (string) $r['activity_date'], 'body' => (string) $r['body'],
        'chapter_id' => $r['chapter_id'] !== null ? (string) $r['chapter_id'] : '', 'link' => report_link_key($r)];
}

/** History owner: an Officer's report history goes with their account; staff reports keep theirs. */
function report_history_owner(array $user): ?int
{
    return $user['role'] === 'member' ? (int) $user['id'] : null;
}

/** @param list<int> $mediaIds already stored */
function report_create(array $user, array $data, array $mediaIds): int
{
    return db_tx(static function () use ($user, $data, $mediaIds): int {
        $id = db_insert('reports', ['user_id' => (int) $user['id'], 'author_name' => mb_substr((string) $user['display_name'], 0, 160), 'status' => 'submitted'] + $data);
        attachments_link('report', $id, $mediaIds, (int) $user['id']);
        workflow_log('report', $id, report_history_owner($user), null, 'submitted', '', (int) $user['id']);
        return $id;
    });
}

/**
 * The writer saves changes while the report is submitted or returned
 * (returned goes back to submitted). Returns an error or null.
 * @param list<int> $mediaIds
 */
function report_update(int $id, array $user, array $data, array $mediaIds, mixed $remove): ?string
{
    $purge = [];
    $error = db_tx(static function () use ($id, $user, $data, $mediaIds, $remove, &$purge): ?string {
        $r = q_one('SELECT * FROM reports WHERE id = ? AND user_id = ? FOR UPDATE', [$id, (int) $user['id']]);
        if ($r === null) {
            return 'This report no longer exists.';
        }
        if (!in_array($r['status'], REPORT_EDITABLE, true)) {
            return 'This report was acknowledged, so it can no longer be changed.';
        }
        if (attachments_count('report', $id) - count(attachments_chosen('report', $id, $remove)) + count($mediaIds) > ATTACHMENT_MAX_FILES) {
            return 'You can attach up to ' . ATTACHMENT_MAX_FILES . ' files.';
        }
        $purge = attachments_remove_chosen('report', $id, $remove);
        db_update('reports', $id, $data + ['status' => 'submitted']);
        attachments_link('report', $id, $mediaIds, (int) $user['id']);
        workflow_log('report', $id, report_history_owner($user), (string) $r['status'], 'submitted', 'The report was updated.', (int) $user['id']);
        return null;
    });
    if ($error === null) {
        attachments_purge_media($purge); // after the commit: a rollback keeps the files
    }
    return $error;
}

// ---- Access ----------------------------------------------------------------------------------------

/**
 * May this user read the report: its writer, an admin with the reports
 * permission in whose chapters it is, or (owner switch on) an active member
 * of its chapter or a chapter below once it is acknowledged.
 */
function report_can_view(array $r, ?array $user): bool
{
    if ($user === null || $user['status'] !== 'active') {
        return false;
    }
    if ($r['user_id'] !== null && (int) $r['user_id'] === (int) $user['id']) {
        return true;
    }
    if (is_staff($user)) {
        return user_can($user, 'reports') && scope_allows_chapter($r['chapter_id'] !== null ? (int) $r['chapter_id'] : null, $user);
    }
    return report_member_can_read($r, $user);
}

/** The members' switch: acknowledged, tagged to a chapter, and the member belongs to it (or a chapter below it). */
function report_member_can_read(array $r, array $user): bool
{
    if (!reports_members_see() || $r['status'] !== 'acknowledged' || $r['chapter_id'] === null || $user['role'] !== 'member' || $user['status'] !== 'active') {
        return false;
    }
    $mc = q_val('SELECT chapter_id FROM members WHERE user_id = ?', [(int) $user['id']]);
    return $mc !== null && in_array((int) $mc, chapter_descendant_ids((int) $r['chapter_id']), true);
}

function report_can_view_id(int $id, ?array $user): bool
{
    $r = q_one('SELECT id, user_id, chapter_id, status FROM reports WHERE id = ?', [$id]);
    return $r !== null && report_can_view($r, $user);
}

const REPORT_SELECT = "SELECT r.*, t.name AS type_name, b.name AS chapter_name, u.email AS author_email, u.role AS author_role, u.status AS author_status,
        d.display_name AS decided_by_name, pr.title AS proposal_title, po.title AS project_title, po.slug AS project_slug, po.status AS project_status
   FROM reports r
   JOIN report_types t ON t.id = r.type_id
   LEFT JOIN branches b ON b.id = r.chapter_id
   LEFT JOIN users u ON u.id = r.user_id
   LEFT JOIN users d ON d.id = r.decided_by
   LEFT JOIN proposals pr ON pr.id = r.proposal_id
   LEFT JOIN posts po ON po.id = r.project_post_id";

/** The writer's own reports, newest first. @return list<array> */
function reports_of_user(int $userId): array
{
    return q_all(REPORT_SELECT . ' WHERE r.user_id = ? ORDER BY r.activity_date DESC, r.id DESC', [$userId]);
}

/** Acknowledged reports a member may read through the switch (their chapter and the chapters above it). @return list<array> */
function reports_for_member(array $user, int $limit = 50): array
{
    if (!reports_members_see() || $user['role'] !== 'member') {
        return [];
    }
    $mc = q_val('SELECT chapter_id FROM members WHERE user_id = ?', [(int) $user['id']]);
    if ($mc === null || ($c = chapter_find((int) $mc)) === null) {
        return [];
    }
    $ids = array_merge([(int) $c['id']], array_map(static fn (array $a): int => (int) $a['id'], chapter_ancestors($c)));
    return q_all(REPORT_SELECT . " WHERE r.status = 'acknowledged' AND r.chapter_id IN (" . db_placeholders(count($ids)) . ') ORDER BY r.activity_date DESC, r.id DESC LIMIT ' . max(1, $limit), $ids);
}

/** Acknowledged reports of one chapter page for a member viewer (empty unless they belong to it). @return list<array> */
function reports_for_chapter_page(array $chapter, ?array $viewer, int $limit = 5): array
{
    if ($viewer === null || !feature_on('reports') || !reports_members_see() || ($viewer['role'] ?? '') !== 'member' || $viewer['status'] !== 'active') {
        return [];
    }
    $mc = q_val('SELECT chapter_id FROM members WHERE user_id = ?', [(int) $viewer['id']]);
    if ($mc === null || !in_array((int) $mc, chapter_descendant_ids((int) $chapter['id']), true)) {
        return [];
    }
    return q_all(REPORT_SELECT . " WHERE r.status = 'acknowledged' AND r.chapter_id = ? ORDER BY r.activity_date DESC, r.id DESC LIMIT " . max(1, $limit), [(int) $chapter['id']]);
}

// ---- Admin list ------------------------------------------------------------------------------------

/**
 * WHERE for the admin list and CSV: the admin's chapters, then type,
 * chapter (and below), status, a date range and a search.
 * @return array{0:string,1:list<mixed>}
 */
function report_filter_sql(array $f, ?array $user = null): array
{
    [$scope, $params] = scope_sql('r.chapter_id', $user);
    $where = [$scope];
    $status = (string) ($f['status'] ?? '');
    if (isset(REPORT_STATUSES[$status])) {
        $where[] = 'r.status = ?';
        $params[] = $status;
    }
    if ((int) ($f['type'] ?? 0) > 0) {
        $where[] = 'r.type_id = ?';
        $params[] = (int) $f['type'];
    }
    if ((int) ($f['chapter'] ?? 0) > 0) {
        $ids = chapter_descendant_ids((int) $f['chapter']);
        $where[] = $ids !== [] ? 'r.chapter_id IN (' . db_placeholders(count($ids)) . ')' : '1 = 0';
        array_push($params, ...$ids);
    }
    foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
        $v = (string) ($f[$k] ?? '');
        if ($v !== '' && ($d = DateTimeImmutable::createFromFormat('!Y-m-d', $v)) !== false && $d->format('Y-m-d') === $v) {
            $where[] = "r.activity_date $op ?";
            $params[] = $v;
        }
    }
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(r.title LIKE ? OR r.author_name LIKE ?)';
        array_push($params, $like, $like);
    }
    return [implode(' AND ', $where), $params];
}

/** @return array{rows:list<array>, total:int} */
function report_admin_list(array $f, int $limit = 50, int $offset = 0): array
{
    [$where, $params] = report_filter_sql($f);
    return [
        'rows' => q_all(REPORT_SELECT . " WHERE $where ORDER BY r.activity_date DESC, r.id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset), $params),
        'total' => (int) q_val("SELECT COUNT(*) FROM reports r WHERE $where", $params),
    ];
}

/** @return array<string,int> */
function report_status_counts(array $f = [], ?array $user = null): array
{
    [$where, $params] = report_filter_sql(['status' => ''] + $f, $user);
    $out = array_fill_keys(array_keys(REPORT_STATUSES), 0);
    foreach (q_all("SELECT r.status, COUNT(*) AS n FROM reports r WHERE $where GROUP BY r.status", $params) as $row) {
        $out[(string) $row['status']] = (int) $row['n'];
    }
    return $out;
}

/** Submitted reports waiting for the user (bell, sidebar, overview). */
function report_new_count(?array $user = null): int
{
    $user ??= current_user();
    if (!feature_on('reports') || !user_can($user, 'reports')) {
        return 0;
    }
    return report_status_counts([], $user)['submitted'];
}

/** One report for a reviewer: 404 when missing or outside their chapters. */
function report_admin_find(int $id): array
{
    $r = q_one(REPORT_SELECT . ' WHERE r.id = ?', [$id]);
    if ($r === null) {
        abort(404);
    }
    scope_require_chapter($r['chapter_id'] !== null ? (int) $r['chapter_id'] : null);
    return $r;
}

/** Acknowledge, or return for changes with a note (required). Emails the writer. Returns an error or null. */
function report_decide(int $id, string $status, string $note, array $admin): ?string
{
    if (!isset(REPORT_STATUSES[$status])) {
        return 'Choose acknowledge or return.';
    }
    if (($err = workflow_note_error($note)) !== null) {
        return $err;
    }
    $note = workflow_note($note);
    if ($status === 'returned' && $note === '') {
        return 'Add a note saying what should change.';
    }
    $err = db_tx(static function () use ($id, $status, $note, $admin): ?string {
        $r = q_one('SELECT r.*, u.role AS author_role FROM reports r LEFT JOIN users u ON u.id = r.user_id WHERE r.id = ? FOR UPDATE', [$id]);
        if ($r === null) {
            return 'This report no longer exists.';
        }
        // Review of stage 2: nobody acknowledges or returns their own report.
        if ($r['user_id'] !== null && (int) $r['user_id'] === (int) $admin['id']) {
            return 'You wrote this report, so another admin has to acknowledge or return it.';
        }
        if (!workflow_allows(REPORT_ADMIN_MOVES, (string) $r['status'], $status)) {
            return 'The report is already ' . strtolower(REPORT_STATUSES[$r['status']]) . '.';
        }
        q('UPDATE reports SET status = ?, admin_note = ?, decided_by = ?, decided_at = UTC_TIMESTAMP() WHERE id = ?', [$status, $note, (int) $admin['id'], $id]);
        workflow_log('report', $id, $r['author_role'] === 'member' ? (int) $r['user_id'] : null, (string) $r['status'], $status, $note, (int) $admin['id']);
        return null;
    });
    if ($err !== null) {
        return $err;
    }
    report_notify_writer($id);
    return null;
}

/** Email the writer that their report was acknowledged or returned. */
function report_notify_writer(int $id): void
{
    $r = q_one(REPORT_SELECT . ' WHERE r.id = ?', [$id]);
    if ($r === null || $r['user_id'] === null || $r['author_status'] !== 'active') {
        return;
    }
    send_template_mail((string) $r['author_email'], (string) $r['author_name'], 'report_status', [
        'title' => (string) $r['title'], 'status' => REPORT_STATUSES[$r['status']] ?? (string) $r['status'],
        'note' => (string) $r['admin_note'] !== '' ? 'A note from us: ' . $r['admin_note'] : '',
        'next' => $r['status'] === 'returned' ? 'Please open the report, make the changes and save it: it then comes back to us.' : 'Thank you for sending it.',
        'report_url' => base_url(($r['author_role'] === 'member' ? '/account/reports/' : '/admin/reports/mine/') . $id),
    ]);
}

/** @return list<list<string>> CSV rows, header first (cells made safe by workflow_csv_out()) */
function report_csv_rows(array $f): array
{
    [$where, $params] = report_filter_sql($f);
    $rows = [['report_id', 'type', 'title', 'chapter', 'activity_date', 'written_by', 'status', 'note_to_writer', 'linked_project', 'linked_proposal', 'files', 'text', 'sent_at', 'decided_at', 'decided_by']];
    foreach (q_all(REPORT_SELECT . " WHERE $where ORDER BY r.activity_date DESC, r.id DESC", $params) as $r) {
        $rows[] = [
            (string) $r['id'], (string) $r['type_name'], (string) $r['title'], (string) ($r['chapter_name'] ?? ''), (string) $r['activity_date'], (string) $r['author_name'],
            REPORT_STATUSES[$r['status']] ?? (string) $r['status'], (string) $r['admin_note'], (string) ($r['project_title'] ?? ''), (string) ($r['proposal_title'] ?? ''),
            (string) attachments_count('report', (int) $r['id']), excerpt((string) $r['body'], 2000), (string) $r['created_at'], (string) ($r['decided_at'] ?? ''), (string) ($r['decided_by_name'] ?? ''),
        ];
    }
    return $rows;
}

/** For an Officer's data export. @return list<array> */
function report_export(int $userId): array
{
    $out = [];
    foreach (reports_of_user($userId) as $r) {
        $out[] = ['type' => $r['type_name'], 'title' => $r['title'], 'chapter' => $r['chapter_name'], 'activity_date' => $r['activity_date'], 'body' => $r['body'],
            'files' => array_column(attachments_for('report', (int) $r['id']), 'original_name'), 'status' => $r['status'], 'note_from_us' => $r['admin_note'], 'sent_at' => $r['created_at']];
    }
    return $out;
}

/** Delete a report with its files and history. */
function report_delete(int $id): void
{
    // Review of stage 3: rows go in one transaction; the stored files are deleted after the commit.
    $media = db_tx(static function () use ($id): array {
        $media = attachments_detach_all('report', $id);
        q("DELETE FROM record_history WHERE record_type = 'report' AND record_id = ?", [$id]);
        q('DELETE FROM reports WHERE id = ?', [$id]);
        return $media;
    });
    attachments_purge_media($media);
}

/** A calendar date as words ("4 Mar 2027"), without any time zone change. */
function report_date(string $ymd): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
    return $d !== false ? $d->format('j M Y') : $ymd;
}

/** Link options when editing: the writer's choices plus the report's current link (kept even if no longer offered). @return array<string,string> */
function report_link_options_for(array $user, ?array $r): array
{
    $links = report_link_options($user);
    $k = $r !== null ? report_link_key($r) : '';
    if ($k !== '' && !isset($links[$k])) {
        $links[$k] = 'Current link: ' . (string) ($r['project_title'] ?? $r['proposal_title'] ?? '');
    }
    return $links;
}
