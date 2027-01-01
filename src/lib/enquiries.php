<?php
declare(strict_types=1);

/*
 * Addendum K1: the enquiry pipeline on top of the contact inbox. Everything
 * here is about contact_messages of kind "message": confidential concerns
 * are never given a stage, an owner, a reminder, an export or an automatic
 * deletion. Changes and internal notes are kept in record_history (type
 * "enquiry"); they are for staff only and go with the enquiry.
 */

const ENQUIRY_STAGES = ['new' => 'New', 'in_review' => 'In review', 'contacted' => 'Contacted', 'qualified' => 'Qualified', 'closed' => 'Closed'];
const ENQUIRY_STAGE_BADGES = ['new' => 'warn', 'in_review' => 'scheduled', 'contacted' => 'members', 'qualified' => 'ok', 'closed' => 'draft'];
/** The same message from the same address counts once within this time. */
const ENQUIRY_DUPLICATE_HOURS = 24;
/** Emails to staff about new enquiries per hour; the rest wait in the inbox, marked unread. */
const ENQUIRY_NOTICES_PER_HOUR = 60;
const ENQUIRY_RETENTION_MIN = 6;
const ENQUIRY_RETENTION_MAX = 84;
/** When something last happened to an enquiry. */
const ENQUIRY_ACTIVITY_SQL = 'COALESCE(last_activity_at, replied_at, created_at)';

// ---- Arriving -----------------------------------------------------------------

/**
 * Store an enquiry, or find the one already there when the same address sent
 * the same thing within a day. Two requests arriving together are told apart
 * by a lock on the message, not by luck.
 * @param array<string,mixed> $row columns of contact_messages
 * @return array{0:int,1:bool} id, and whether it is new
 */
function enquiry_store(array $row): array
{
    if (!feature_on('enquiries') || ($row['kind'] ?? 'message') !== 'message') {
        return [db_insert('contact_messages', $row), true];
    }
    $row['dedupe_hash'] = hash('sha256', json_encode([
        strtolower((string) $row['email']), (string) $row['subject'], preg_replace('/\s+/u', ' ', trim((string) $row['body'])), $row['chapter_id'] ?? null, $row['listing_id'] ?? null,
    ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    // Lock names are shared by every site on the database server, so the site's own key goes in.
    $lock = 'gather:' . substr(app_sign('enquiry|' . $row['dedupe_hash']), 0, 40);
    $locked = (int) q_val('SELECT GET_LOCK(?, 10)', [$lock]) === 1;
    try {
        $there = q_val('SELECT id FROM contact_messages WHERE dedupe_hash = ? AND created_at > UTC_TIMESTAMP() - INTERVAL ' . ENQUIRY_DUPLICATE_HOURS . ' HOUR ORDER BY id LIMIT 1', [$row['dedupe_hash']]);
        if ($there !== null) {
            return [(int) $there, false];
        }
        $row['owner_id'] = enquiry_route((string) ($row['topic'] ?? ''), isset($row['listing_id']) ? (int) $row['listing_id'] : null, isset($row['chapter_id']) ? (int) $row['chapter_id'] : null);
        $id = db_insert('contact_messages', $row);
    } finally {
        if ($locked) {
            q_val('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
    if ($row['owner_id'] !== null) {
        workflow_log('enquiry', $id, null, null, 'owner', 'Given to ' . enquiry_staff_name($row['owner_id']) . ' by the enquiry settings', null, false);
    }
    return [$id, true];
}

/** Who answers this: the record's responsible person, else the topic's, else the default one, else nobody. Only people who may open it. */
function enquiry_route(string $topic, ?int $listingId, ?int $chapterId): ?int
{
    $able = enquiry_staff($chapterId);
    $rules = enquiry_topic_owners();
    $tries = [
        $listingId !== null && feature_on('listings') ? (int) q_val('SELECT owner_id FROM listings WHERE id = ?', [$listingId]) : 0,
        $topic !== '' ? ($rules[mb_strtolower($topic)] ?? 0) : 0,
        (int) setting('enquiries.default_owner', 0),
    ];
    foreach ($tries as $id) {
        if ($id > 0 && isset($able[$id])) {
            return $id;
        }
    }
    return null;
}

/** @return array<string,int> topic in lower case => user id */
function enquiry_topic_owners(): array
{
    $out = [];
    foreach ((array) setting('enquiries.topic_owners', []) as $r) {
        if (is_array($r) && is_string($r['topic'] ?? null) && (int) ($r['owner'] ?? 0) > 0) {
            $out[mb_strtolower($r['topic'])] = (int) $r['owner'];
        }
    }
    return $out;
}

/** Topics an owner can set a person for: first dropdown of every contact form, what came in, and what already has a rule. @return list<string> */
function enquiry_topics(): array
{
    $found = [];
    foreach (q_all("SELECT sections FROM pages WHERE sections LIKE '%\"contact\"%'") as $p) {
        foreach (builder_decode((string) $p['sections']) as $sec) {
            if (($sec['type'] ?? '') === \Sections\Contact::KEY) {
                foreach (\Sections\Contact::questions(array_merge(\Sections\Contact::defaults(), (array) ($sec['settings'] ?? [])))[0]['options'] ?? [] as $o) {
                    $found[] = $o['label'];
                }
            }
        }
    }
    foreach (q_all("SELECT topic, MAX(id) AS newest FROM contact_messages WHERE topic <> '' AND kind = 'message' GROUP BY topic ORDER BY newest DESC LIMIT 60") as $r) {
        $found[] = (string) $r['topic'];
    }
    foreach ((array) setting('enquiries.topic_owners', []) as $r) {
        $found[] = is_array($r) && is_string($r['topic'] ?? null) ? $r['topic'] : '';
    }
    $out = [];
    foreach ($found as $t) {
        if ($t !== '') {
            $out[mb_strtolower($t)] ??= $t;
        }
    }
    return array_values($out);
}

/**
 * Tell the responsible person, and every admin who asked for these emails and
 * may open this enquiry. The email says where it is, never what it says.
 * @param string $already an address that got the whole message by email already
 */
function enquiry_notify(int $id, string $already = ''): int
{
    $m = q_one("SELECT * FROM contact_messages WHERE id = ? AND kind = 'message'", [$id]);
    if (!feature_on('enquiries') || $m === null || rate_limited('enquiry-notice', ENQUIRY_NOTICES_PER_HOUR, 3600)) {
        return 0;
    }
    rate_hit('enquiry-notice');
    $sent = 0;
    foreach (enquiry_staff($m['chapter_id'] !== null ? (int) $m['chapter_id'] : null) as $uid => $u) {
        $mine = $uid === (int) $m['owner_id'];
        if ((!$mine && (int) $u['enquiry_emails'] !== 1) || strcasecmp((string) $u['email'], $already) === 0) {
            continue;
        }
        $sent += enquiry_mail($u, 'enquiry_new', [
            'about' => enquiry_about_line($m), 'assigned' => $mine ? 'You are the responsible person.' : ($m['owner_id'] !== null ? 'The responsible person is ' . enquiry_staff_name((int) $m['owner_id']) . '.' : 'Nobody is responsible for it yet.'),
            'enquiry_url' => base_url('/admin/inbox/' . $id),
        ], 'enquiry:' . $id . ':' . $uid) ? 1 : 0;
    }
    return $sent;
}

/** What an enquiry is about in the site's own words, never the sender's. */
function enquiry_about_line(array $m): string
{
    $parts = array_filter([(string) $m['listing_name'], (string) $m['topic']], static fn (string $s): bool => $s !== '');
    return $parts === [] ? 'the website' : implode(', ', $parts);
}

/** Queue one email to a member of staff. */
function enquiry_mail(array $staff, string $template, array $vars, string $dedupe, ?int $now = null): bool
{
    if (mail_undeliverable_reason((string) $staff['email']) !== null) { // leaving the newsletter does not stop work emails
        return false;
    }
    $parts = email_template_render($template, $vars + ['first_name' => explode(' ', (string) $staff['display_name'])[0]]);
    try {
        return mail_queue_message(new \Core\Mail\Message((string) $staff['email'], (string) $staff['display_name'], $parts['subject'], $parts['text'], $parts['html']), 'enquiry', $dedupe, 0, '', $now);
    } catch (InvalidArgumentException) {
        return false;
    }
}

// ---- People ---------------------------------------------------------------------

/** Active staff who may open enquiries of this chapter (null: of the whole site). @return array<int,array> id => user, with enquiry_emails */
function enquiry_staff(?int $chapterId): array
{
    $out = [];
    foreach (workflow_reviewers('enquiries', $chapterId) as $u) {
        $out[(int) $u['id']] = $u + ['enquiry_emails' => (int) q_val('SELECT enquiry_emails FROM users WHERE id = ?', [(int) $u['id']])];
    }
    return $out;
}

function enquiry_staff_name(int $userId): string
{
    return (string) (q_val('SELECT display_name FROM users WHERE id = ?', [$userId]) ?? 'a former admin');
}

/** Everybody who may open enquiries somewhere, chapter admins included. @return array<int,array> id => user with permissions and chapters */
function enquiry_people(): array
{
    $out = [];
    foreach (q_all("SELECT id, email, role, scoped, status, display_name FROM users WHERE role IN ('super_admin','admin') AND status = 'active' ORDER BY id") as $u) {
        $u['permissions'] = array_column(q_all('SELECT permission FROM admin_permissions WHERE user_id = ?', [(int) $u['id']]), 'permission');
        $u['chapters'] = $u['role'] === 'admin' ? admin_chapter_ids((int) $u['id']) : [];
        if (user_can($u, 'enquiries')) {
            $out[(int) $u['id']] = $u;
        }
    }
    return $out;
}

/** The responsible person's name, or null when nobody is, or they can no longer open it. @param array<int,array> $people from enquiry_people() */
function enquiry_owner_name(array $m, array $people): ?string
{
    $u = $people[(int) $m['owner_id']] ?? null;
    return $u !== null && scope_allows_chapter($m['chapter_id'] !== null ? (int) $m['chapter_id'] : null, $u) ? (string) $u['display_name'] : null;
}

/**
 * SQL for "has a responsible person who can still open it". Somebody who was
 * suspended or lost access does not count: what they had shows as unassigned.
 * @return array{0:string,1:list<int>}
 */
function enquiry_owned_sql(): array
{
    $cond = [];
    $params = [];
    foreach (enquiry_people() as $u) {
        [$sql, $p] = scope_sql('COALESCE(chapter_id, 0)', $u);
        $cond[] = "(COALESCE(owner_id, 0) = ? AND $sql)";
        array_push($params, (int) $u['id'], ...$p);
    }
    return [$cond === [] ? '1=0' : '(' . implode(' OR ', $cond) . ')', $params];
}

// ---- Working on one ----------------------------------------------------------------

/** Mark that something happened to it (the retention limit counts from here). */
function enquiry_touch(int $id): void
{
    q('UPDATE contact_messages SET last_activity_at = UTC_TIMESTAMP() WHERE id = ?', [$id]);
}

/** Move an enquiry to any other stage. @return bool whether something changed */
function enquiry_set_stage(array $m, string $stage, ?int $actorId): bool
{
    if ($m['kind'] !== 'message' || !isset(ENQUIRY_STAGES[$stage]) || $m['stage'] === $stage) {
        return false;
    }
    q('UPDATE contact_messages SET stage = ? WHERE id = ?', [$stage, (int) $m['id']]);
    workflow_log('enquiry', (int) $m['id'], null, (string) $m['stage'], $stage, '', $actorId, false);
    enquiry_touch((int) $m['id']);
    return true;
}

/**
 * Save stage, responsible person and follow-up date from the enquiry's screen.
 * @param array{stage:string, owner:string, follow_up:string} $in
 * @param array{stage?:string, owner?:string, follow_up?:string} $seen what the screen showed when it was opened: a
 *        field left as it was there is not a change, so a colleague's work in the meantime stays
 * @return array{0:list<string>, 1:array<string,string>} what changed (for the audit log); errors
 */
function enquiry_work_save(array $m, array $in, int $actorId, array $seen = []): array
{
    $id = (int) $m['id'];
    $errors = [];
    $able = enquiry_staff($m['chapter_id'] !== null ? (int) $m['chapter_id'] : null);
    $now = $m['owner_id'] !== null && isset($able[(int) $m['owner_id']]) ? (int) $m['owner_id'] : null;
    foreach (['stage' => (string) $m['stage'], 'owner' => (string) $now, 'follow_up' => (string) $m['follow_up_on']] as $k => $stored) {
        if (isset($seen[$k]) && $seen[$k] === $in[$k]) {
            $in[$k] = $stored;
        }
    }
    if (!isset(ENQUIRY_STAGES[$in['stage']])) {
        $errors['stage'] = 'Choose a stage.';
    }
    $owner = $in['owner'] === '' ? null : (ctype_digit($in['owner']) ? (int) $in['owner'] : 0);
    if ($owner !== null && !isset($able[$owner])) {
        $errors['owner'] = 'Choose somebody from the list.';
    }
    $due = $in['follow_up'] === '' ? null : $in['follow_up'];
    if ($due !== null && $due !== $m['follow_up_on']) {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $due);
        if ($d === false || $d->format('Y-m-d') !== $due) {
            $errors['follow_up'] = 'Enter a date.';
        } elseif ($due < enquiry_today()) {
            $errors['follow_up'] = 'Choose today or a later date.';
        } elseif ($due > date('Y-m-d', strtotime('+5 years'))) {
            $errors['follow_up'] = 'Choose a date within the next five years.';
        }
    }
    if ($errors) {
        return [[], $errors];
    }
    $changed = [];
    db_tx(static function () use ($m, $id, $in, $owner, $now, $due, $able, $actorId, &$changed): void {
        $changed = [];
        if (enquiry_set_stage($m, $in['stage'], $actorId)) {
            $changed[] = 'stage ' . ENQUIRY_STAGES[$in['stage']];
        }
        if ($owner !== $now) {
            q('UPDATE contact_messages SET owner_id = ? WHERE id = ?', [$owner, $id]);
            workflow_log('enquiry', $id, null, null, 'owner', $owner === null ? 'Nobody is responsible any more' : 'Given to ' . $able[$owner]['display_name'], $actorId, false);
            $changed[] = $owner === null ? 'no responsible person' : 'given to user ' . $owner;
        }
        if ($due !== $m['follow_up_on']) {
            q('UPDATE contact_messages SET follow_up_on = ?, reminded_on = NULL WHERE id = ?', [$due, $id]);
            workflow_log('enquiry', $id, null, null, 'follow_up', $due === null ? 'Follow-up date removed' : 'Follow up on ' . enquiry_date($due), $actorId, false);
            $changed[] = $due === null ? 'no follow-up' : 'follow-up ' . $due;
        }
        if ($changed !== []) {
            enquiry_touch($id);
        }
    });
    // Somebody who was just given an enquiry by a colleague hears about it.
    if ($owner !== null && $owner !== $now && $owner !== $actorId) {
        enquiry_mail($able[$owner], 'enquiry_assigned', ['about' => enquiry_about_line($m), 'sender' => enquiry_staff_name($actorId), 'enquiry_url' => base_url('/admin/inbox/' . $id)],
            'enqown:' . $id . ':' . $owner . ':' . bin2hex(random_bytes(6)));
    }
    return [$changed, []];
}

/** Add an internal note. @return ?string what is wrong with it */
function enquiry_note_add(array $m, string $note, int $actorId): ?string
{
    if (trim($note) === '') {
        return 'Write a note.';
    }
    if (($problem = workflow_note_error($note)) !== null) {
        return $problem;
    }
    workflow_log('enquiry', (int) $m['id'], null, null, 'note', $note, $actorId, false);
    enquiry_touch((int) $m['id']);
    return null;
}

/** Delete messages with their replies, notes and history. @param list<int> $ids */
function enquiries_delete(array $ids): int
{
    if ($ids === []) {
        return 0;
    }
    $in = db_placeholders(count($ids));
    return (int) db_tx(static function () use ($ids, $in): int {
        q("DELETE FROM record_history WHERE record_type = 'enquiry' AND record_id IN ($in)", $ids);
        return q("DELETE FROM contact_messages WHERE id IN ($in)", $ids)->rowCount(); // replies go with them
    });
}

// ---- Finding them --------------------------------------------------------------------

function enquiry_today(?int $now = null): string
{
    return (new DateTimeImmutable('@' . ($now ?? time())))->setTimezone(site_tz())->format('Y-m-d');
}

/** A plain date (no time zone) in words. */
function enquiry_date(?string $ymd): string
{
    $d = $ymd !== null ? DateTimeImmutable::createFromFormat('!Y-m-d', $ymd) : false;
    return $d === false ? '' : $d->format('j M Y');
}

/**
 * The list's filters as given in the address, with anything unknown dropped.
 * @return array{show:string,q:string,stage:string,owner:string,listing:string,topic:string,from:string,to:string,due:string}
 */
function enquiry_filters(): array
{
    $date = static function (string $v): string {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        return $d !== false && $d->format('Y-m-d') === $v ? $v : '';
    };
    $pick = static fn (string $v, array $of): string => in_array($v, $of, true) ? $v : '';
    $owner = query_param('owner');
    $listing = query_param('listing');
    return [
        'show' => $pick(query_param('show'), ['unread', 'replied']), 'q' => mb_substr(query_param('q'), 0, 100),
        'stage' => $pick(query_param('stage'), [...array_keys(ENQUIRY_STAGES), 'open']),
        'owner' => in_array($owner, ['me', 'none'], true) || preg_match('/^\d{1,9}$/', $owner) ? $owner : '',
        'listing' => preg_match('/^\d{1,9}$/', $listing) ? $listing : '', 'topic' => mb_substr(query_param('topic'), 0, 160),
        'from' => $date(query_param('from')), 'to' => $date(query_param('to')), 'due' => query_param('due') === '1' ? '1' : '',
    ];
}

/**
 * What the current admin may see of the inbox, narrowed by the filters. The
 * list, its counts, the export and the overview all come through here.
 * @param array<string,string> $f from enquiry_filters()
 * @return array{0:string,1:list<mixed>}
 */
function enquiry_where(array $f, ?array $user, bool $onlyEnquiries = false): array
{
    [$sql, $params] = scope_sql('chapter_id', $user);
    $sql .= ' AND ' . inbox_kind_sql($user) . ($onlyEnquiries ? " AND kind = 'message'" : '');
    $sql .= match ($f['show'] ?? '') { 'unread' => ' AND read_at IS NULL', 'replied' => ' AND replied_at IS NOT NULL', default => '' };
    if (($f['q'] ?? '') !== '') {
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $sql .= ' AND (name LIKE ? OR email LIKE ? OR subject LIKE ? OR body LIKE ? OR organisation LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if (!feature_on('enquiries')) {
        return [$sql, $params];
    }
    if (($f['stage'] ?? '') === 'open') {
        $sql .= " AND kind = 'message' AND stage <> 'closed'";
    } elseif (($f['stage'] ?? '') !== '') {
        $sql .= " AND kind = 'message' AND stage = ?";
        $params[] = $f['stage'];
    }
    if (($f['owner'] ?? '') === 'none') {
        [$owned, $op] = enquiry_owned_sql();
        $sql .= " AND kind = 'message' AND NOT $owned";
        array_push($params, ...$op);
    } elseif (($f['owner'] ?? '') !== '') {
        $sql .= ' AND owner_id = ?';
        $params[] = $f['owner'] === 'me' ? (int) ($user['id'] ?? 0) : (int) $f['owner'];
    }
    if (($f['listing'] ?? '') !== '') {
        $sql .= ' AND listing_id = ?';
        $params[] = (int) $f['listing'];
    }
    if (($f['topic'] ?? '') !== '') {
        $sql .= ' AND topic = ?';
        $params[] = $f['topic'];
    }
    foreach (['from' => '>=', 'to' => '<'] as $k => $op) {
        if (($f[$k] ?? '') !== '') {
            $day = new DateTimeImmutable($f[$k] . ($k === 'to' ? ' +1 day' : ''), site_tz());
            $sql .= " AND created_at $op ?";
            $params[] = $day->setTimezone(utc())->format('Y-m-d H:i:s');
        }
    }
    if (($f['due'] ?? '') === '1') {
        $sql .= " AND kind = 'message' AND stage <> 'closed' AND follow_up_on <= ?";
        $params[] = enquiry_today();
    }
    return [$sql, $params];
}

/** Follow-ups due today or earlier that this admin can see (0 with the feature off). */
function enquiry_due_count(?array $user): int
{
    if (!feature_on('enquiries') || !user_can($user, 'enquiries')) {
        return 0;
    }
    [$where, $params] = enquiry_where(['due' => '1'], $user);
    return (int) q_val("SELECT COUNT(*) FROM contact_messages WHERE $where", $params);
}

/** May this person download enquiries? Both permissions, and never for chapter admins. */
function enquiry_can_export(?array $user): bool
{
    return feature_on('enquiries') && user_can($user, 'enquiries') && user_can($user, 'enquiries_export') && !admin_is_scoped($user);
}

/** Rows for the export, header first. Internal notes are not in it. workflow_csv_out() neutralises formulas. @return list<list<string>> */
function enquiry_csv_rows(array $f, array $user): array
{
    [$where, $params] = enquiry_where($f, $user, true);
    $people = enquiry_people();
    $out = [['Number', 'Received', 'Stage', 'Responsible person', 'Follow up on', 'Name', 'Organisation', 'Email', 'Phone', 'Business or product', 'Topic', 'Subject', 'Message', 'Page', 'Replied', 'Last activity']];
    foreach (q_all("SELECT *, " . ENQUIRY_ACTIVITY_SQL . " AS active_at FROM contact_messages WHERE $where ORDER BY created_at DESC, id DESC", $params) as $m) {
        $out[] = [
            (string) $m['id'], fmt_datetime((string) $m['created_at']), ENQUIRY_STAGES[$m['stage']] ?? '', (string) enquiry_owner_name($m, $people), enquiry_date($m['follow_up_on']),
            (string) $m['name'], (string) $m['organisation'], (string) $m['email'], (string) $m['phone'], (string) $m['listing_name'], (string) $m['topic'], (string) $m['subject'], (string) $m['body'],
            (string) $m['page_title'], $m['replied_at'] !== null ? fmt_datetime((string) $m['replied_at']) : '', fmt_datetime((string) $m['active_at']),
        ];
    }
    return $out;
}

// ---- Switching on, and the nightly jobs ------------------------------------------------

/**
 * When the pipeline is switched on, messages nobody has worked on yet are
 * placed by what is known: answered = Contacted, opened = In review.
 */
function enquiry_stages_place(): int
{
    return q("UPDATE contact_messages SET stage = IF(replied_at IS NOT NULL, 'contacted', 'in_review')
        WHERE kind = 'message' AND stage = 'new' AND (replied_at IS NOT NULL OR (read_at IS NOT NULL AND last_activity_at IS NULL))")->rowCount();
}

/** Cron, every morning: one email per person with the follow-ups that are due; each date is reminded of once. */
function cron_enquiry_follow_ups(?int $now = null): string
{
    $now ??= time();
    $today = enquiry_today($now);
    $due = [];
    $people = [];
    foreach (q_all("SELECT * FROM contact_messages WHERE kind = 'message' AND stage <> 'closed' AND follow_up_on <= ? AND (reminded_on IS NULL OR reminded_on <> follow_up_on) ORDER BY follow_up_on, id LIMIT 500", [$today]) as $m) {
        $able = enquiry_staff($m['chapter_id'] !== null ? (int) $m['chapter_id'] : null);
        $able = array_filter($able, static fn (array $u): bool => mail_undeliverable_reason((string) $u['email']) === null);
        $to = isset($able[(int) $m['owner_id']]) ? [(int) $m['owner_id'] => $able[(int) $m['owner_id']]] : array_filter($able, static fn (array $u): bool => (int) $u['enquiry_emails'] === 1);
        if ($to === [] || q('UPDATE contact_messages SET reminded_on = follow_up_on WHERE id = ? AND follow_up_on = ? AND (reminded_on IS NULL OR reminded_on <> follow_up_on)', [(int) $m['id'], $m['follow_up_on']])->rowCount() !== 1) {
            continue; // nobody to tell yet, or another run was faster
        }
        foreach ($to as $uid => $u) {
            $people[$uid] = $u;
            $due[$uid][] = '- Enquiry ' . $m['id'] . ', about ' . enquiry_about_line($m) . ($m['follow_up_on'] < $today ? ' (was due ' . enquiry_date($m['follow_up_on']) . ')' : '') . "\n  Open: " . base_url('/admin/inbox/' . $m['id']);
        }
    }
    $sent = 0;
    foreach ($due as $uid => $lines) {
        $sent += enquiry_mail($people[$uid], 'enquiry_follow_up', ['count' => (string) count($lines), 'enquiry_list' => implode("\n", $lines), 'inbox_url' => base_url('/admin/inbox?due=1')],
            'enqdue:' . $uid . ':' . $today . ':' . substr(hash('sha256', implode("\n", $lines)), 0, 16), $now) ? 1 : 0;
    }
    return $sent . ' reminder email(s)';
}

/** Months to keep an enquiry after the last activity; 0 = until somebody deletes it. */
function enquiry_retention_months(): int
{
    $n = (int) setting('enquiries.retention_months', 0);
    return $n <= 0 ? 0 : max(ENQUIRY_RETENTION_MIN, min(ENQUIRY_RETENTION_MAX, $n));
}

/** SQL for the enquiries a limit of $months no longer covers. Confidential concerns are never among them. @return array{0:string,1:list<string>} */
function enquiry_expired_sql(int $months, ?int $now = null): array
{
    $cut = (new DateTimeImmutable('@' . ($now ?? time())))->modify('-' . $months . ' months')->format('Y-m-d H:i:s');
    return ["kind = 'message' AND " . ENQUIRY_ACTIVITY_SQL . ' < ? AND (follow_up_on IS NULL OR follow_up_on < ?)', [$cut, enquiry_today($now)]];
}

function enquiry_expired_count(int $months): int
{
    if ($months <= 0) {
        return 0;
    }
    [$where, $params] = enquiry_expired_sql($months);
    return (int) q_val("SELECT COUNT(*) FROM contact_messages WHERE $where", $params);
}

/** Cron, nightly, also while the pipeline is switched off: a limit that was set keeps its promise. */
function cron_enquiry_retention(?int $now = null): string
{
    $months = enquiry_retention_months();
    if ($months === 0) {
        return 'kept (no limit)';
    }
    [$where, $params] = enquiry_expired_sql($months, $now);
    $n = 0;
    do {
        $ids = array_map('intval', array_column(q_all("SELECT id FROM contact_messages WHERE $where ORDER BY id LIMIT 200", $params), 'id'));
        $n += enquiries_delete($ids);
    } while (count($ids) === 200);
    return pluralise($n, 'enquiry', 'enquiries') . ' removed';
}
