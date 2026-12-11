<?php
declare(strict_types=1);

/*
 * Addendum H2: project proposals (feature `proposals`, permission `proposals`).
 *
 * Members and group accounts send proposals: a title, the problem or need,
 * where (the location lists), the people affected, the expected outcomes, a
 * rough cost (optional, in the chapter's currency) and up to three private
 * files (attachments.php). Reviewers move them through submitted, under
 * review, more information needed, approved and declined; a note to the
 * proposer is required for "more information needed" and "declined".
 * Proposers edit only while the status is submitted or more information
 * needed; an edit after "more information needed" sends it back to
 * "submitted" for the reviewers. An approved proposal can become a draft
 * post in the Projects list (the existing projects content: posts whose
 * category is shown in Projects); the proposal keeps the post's id and the
 * post's edit screen links back.
 *
 * Chapter: set when the proposal is sent. A member's proposal belongs to
 * the member's chapter; a group account has no chapter, so its proposal
 * belongs to the chapter that matches the place chosen in the form. With no
 * chapter only unscoped admins see it. Chapter admins with the proposals
 * permission review their chapters' proposals (scope_sql('p.chapter_id')).
 */

const PROPOSAL_STATUSES = [
    'submitted' => 'Submitted', 'under_review' => 'Under review', 'more_info' => 'More information needed', 'approved' => 'Approved', 'declined' => 'Declined',
];
/** Reviewers' moves. Approved and declined can be reopened (under review), approved only while no project was made from it. */
const PROPOSAL_ADMIN_MOVES = [
    'submitted' => ['under_review', 'more_info', 'approved', 'declined'],
    'under_review' => ['more_info', 'approved', 'declined'],
    'more_info' => ['under_review', 'approved', 'declined'],
    'approved' => ['under_review'],
    'declined' => ['under_review'],
];
/** Statuses that need a note to the proposer. */
const PROPOSAL_NOTE_REQUIRED = ['more_info', 'declined'];
/** Statuses in which the proposer may edit. */
const PROPOSAL_EDITABLE = ['submitted', 'more_info'];
const PROPOSAL_TEXT_MAX = 5000;

/** Badge classes per status (admin area or member account). @return array<string,string> */
function proposal_badge_classes(bool $admin): array
{
    return $admin
        ? ['submitted' => 'warn', 'under_review' => 'members', 'more_info' => 'warn', 'approved' => 'ok', 'declined' => 'bad']
        : ['submitted' => 'warn', 'under_review' => 'brand', 'more_info' => 'warn', 'approved' => 'brand', 'declined' => 'muted'];
}

/** The place field of the form (country required, state and local area optional, town). */
function proposal_place_config(): array
{
    return geo_config(['levels' => 3, 'city' => true, 'required' => 1, 'label' => 'Where', 'country_label' => 'Country', 'city_label' => 'Town, village or neighbourhood']);
}

/**
 * Who may send proposals: an active member account (with its member row) or
 * an active group account (with its group). Null for anyone else.
 * @return array{kind:string, member:?array, group:?array, name:string}|null
 */
function proposal_submitter(?array $user): ?array
{
    if ($user === null || $user['status'] !== 'active') {
        return null;
    }
    if ($user['role'] === 'member') {
        $m = member_for_user((int) $user['id']);
        return $m !== null ? ['kind' => 'member', 'member' => $m, 'group' => null, 'name' => member_full_name($m)] : null;
    }
    if ($user['role'] === 'group') {
        $g = q_one('SELECT * FROM groups_orgs WHERE user_id = ?', [(int) $user['id']]);
        return $g !== null ? ['kind' => 'group', 'member' => null, 'group' => $g, 'name' => (string) $g['name']] : null;
    }
    return null;
}

/** The chapter a new proposal belongs to: the member's chapter, or for a group the chapter matching the place. */
function proposal_chapter_for(array $submitter, ?array $place): ?int
{
    if ($submitter['kind'] === 'member') {
        return $submitter['member']['chapter_id'] !== null ? (int) $submitter['member']['chapter_id'] : null;
    }
    return feature_on('branches') ? chapter_match($place) : null;
}

/**
 * Validate the proposal form. $chapterId: the chapter it belongs to (null =
 * computed from the place for groups); the cost is read in that chapter's currency.
 * @return array{0:array<string,mixed>,1:array<string,string>}
 */
function proposal_validate(array $in, array $submitter, ?array $existing = null): array
{
    $errors = [];
    $text = static fn (string $k): string => trim(str_replace(["\r\n", "\r"], "\n", is_string($in[$k] ?? null) ? $in[$k] : ''));
    $title = trim((string) preg_replace('/\s+/u', ' ', $text('title'))); // one line: whitespace and newlines collapsed
    $problem = $text('problem');
    $people = $text('people_affected');
    $outcomes = $text('outcomes');
    if ($title === '' || mb_strlen($title) > 200) {
        $errors['title'] = 'Give your proposal a title (up to 200 characters).';
    }
    if ($problem === '' || mb_strlen($problem) > PROPOSAL_TEXT_MAX) {
        $errors['problem'] = 'Describe the problem or need (up to 5,000 characters).';
    }
    if ($people === '' || mb_strlen($people) > 300) {
        $errors['people_affected'] = 'Say who is affected and roughly how many (up to 300 characters).';
    }
    if ($outcomes === '' || mb_strlen($outcomes) > PROPOSAL_TEXT_MAX) {
        $errors['outcomes'] = 'Describe the outcomes you expect (up to 5,000 characters).';
    }
    [$place, $placeErrors] = geo_validate($in, 'pl', proposal_place_config());
    $errors += $placeErrors;
    // The chapter: kept on edit for members; a group's follows the place.
    if ($existing !== null && $submitter['kind'] === 'member') {
        $chapterId = $existing['chapter_id'] !== null ? (int) $existing['chapter_id'] : null;
    } else {
        $chapterId = $placeErrors === [] ? proposal_chapter_for($submitter, $place) : null;
    }
    $currency = $existing !== null && $submitter['kind'] === 'member' ? (string) $existing['currency'] : chapter_currency($chapterId);
    $costRaw = $text('cost');
    $cost = null;
    if ($costRaw !== '') {
        $cost = money_parse($costRaw, $currency);
        if ($cost === null) {
            $errors['cost'] = 'Enter an amount such as 250000 or 1,500.50, or leave it empty.';
        }
    }
    $place ??= geo_empty();
    return [[
        'title' => $title, 'problem' => $problem, 'people_affected' => $people, 'outcomes' => $outcomes,
        'country_code' => $place['country_code'], 'country_name' => $place['country_name'], 'admin1_code' => $place['admin1_code'], 'admin1_name' => $place['admin1_name'],
        'admin2_code' => $place['admin2_code'], 'admin2_name' => $place['admin2_name'], 'locality' => $place['locality'],
        'cost_minor' => $cost, 'currency' => $currency, 'chapter_id' => $chapterId,
    ], $errors];
}

/** Form values for an existing proposal (place fields included). */
function proposal_form_values(array $p): array
{
    return [
        'title' => (string) $p['title'], 'problem' => (string) $p['problem'], 'people_affected' => (string) $p['people_affected'], 'outcomes' => (string) $p['outcomes'],
        'cost' => $p['cost_minor'] !== null ? money_input((int) $p['cost_minor'], (string) $p['currency']) : '',
    ] + geo_form_values($p, 'pl');
}

/** "Ikeja, Lagos, Nigeria" */
function proposal_place(array $p): string
{
    return geo_display($p);
}

/**
 * Create a proposal with its files (media already stored). Returns the id.
 * @param list<int> $mediaIds
 */
function proposal_create(array $user, array $data, array $mediaIds): int
{
    $id = db_tx(static function () use ($user, $data, $mediaIds): int {
        $id = db_insert('proposals', ['user_id' => (int) $user['id']] + $data + ['status' => 'submitted']);
        attachments_link('proposal', $id, $mediaIds, (int) $user['id']);
        workflow_log('proposal', $id, (int) $user['id'], null, 'submitted', '', (int) $user['id']);
        return $id;
    });
    proposal_notify_reviewers($id);
    return $id;
}

/**
 * The proposer saves changes (only while editable, row locked). After
 * "more information needed" the proposal goes back to "submitted". Returns
 * an error or null.
 * @param list<int> $mediaIds new files, already stored
 * @param list<string>|mixed $remove attachment ids to remove
 */
function proposal_update(int $id, array $user, array $data, array $mediaIds, mixed $remove): ?string
{
    $purge = [];
    $result = db_tx(static function () use ($id, $user, $data, $mediaIds, $remove, &$purge): array {
        $p = q_one('SELECT * FROM proposals WHERE id = ? AND user_id = ? FOR UPDATE', [$id, (int) $user['id']]);
        if ($p === null) {
            return ['error' => 'This proposal no longer exists.'];
        }
        if (!in_array($p['status'], PROPOSAL_EDITABLE, true)) {
            return ['error' => 'This proposal is ' . strtolower(PROPOSAL_STATUSES[$p['status']]) . ', so it can no longer be changed.'];
        }
        if (attachments_count('proposal', $id) - count(attachments_chosen('proposal', $id, $remove)) + count($mediaIds) > ATTACHMENT_MAX_FILES) {
            return ['error' => 'You can attach up to ' . ATTACHMENT_MAX_FILES . ' files.'];
        }
        $purge = attachments_remove_chosen('proposal', $id, $remove);
        db_update('proposals', $id, $data + ($p['status'] === 'more_info' ? ['status' => 'submitted'] : []));
        attachments_link('proposal', $id, $mediaIds, (int) $user['id']);
        $to = $p['status'] === 'more_info' ? 'submitted' : (string) $p['status'];
        workflow_log('proposal', $id, (int) $user['id'], (string) $p['status'], $to, 'The proposal was updated.', (int) $user['id']);
        return ['resent' => $p['status'] === 'more_info'];
    });
    if (isset($result['error'])) {
        return $result['error'];
    }
    attachments_purge_media($purge); // after the commit: a rollback keeps the files
    if ($result['resent']) {
        proposal_notify_reviewers($id, true);
    }
    return null;
}

// ---- Access --------------------------------------------------------------------------------------

/** May this user see the proposal: its proposer, or an admin with the permission in whose chapters it is. */
function proposal_can_view(array $p, ?array $user): bool
{
    if ($user === null || $user['status'] !== 'active') {
        return false;
    }
    if ((int) $p['user_id'] === (int) $user['id']) {
        return true;
    }
    return is_staff($user) && user_can($user, 'proposals') && scope_allows_chapter($p['chapter_id'] !== null ? (int) $p['chapter_id'] : null, $user);
}

function proposal_can_view_id(int $id, ?array $user): bool
{
    $p = q_one('SELECT id, user_id, chapter_id FROM proposals WHERE id = ?', [$id]);
    return $p !== null && proposal_can_view($p, $user);
}

// ---- Member side ---------------------------------------------------------------------------------

/** @return list<array> the user's proposals, newest first */
function proposals_of_user(int $userId): array
{
    return q_all('SELECT p.*, (SELECT COUNT(*) FROM record_attachments a WHERE a.record_type = \'proposal\' AND a.record_id = p.id) AS files FROM proposals p WHERE p.user_id = ? ORDER BY p.created_at DESC, p.id DESC', [$userId]);
}

/** One of the user's own proposals (null when it is not theirs). */
function proposal_own(int $id, int $userId): ?array
{
    return q_one('SELECT * FROM proposals WHERE id = ? AND user_id = ?', [$id, $userId]);
}

// ---- Admin side ----------------------------------------------------------------------------------

const PROPOSAL_SELECT = "SELECT p.*, u.email, u.role AS proposer_role, u.status AS account_status, u.display_name,
        m.id AS member_id, m.first_name, m.last_name, m.member_number, g.name AS group_name, g.group_number,
        b.name AS chapter_name, d.display_name AS decided_by_name, po.title AS project_title, po.status AS project_status, po.slug AS project_slug
   FROM proposals p
   JOIN users u ON u.id = p.user_id
   LEFT JOIN members m ON m.user_id = p.user_id
   LEFT JOIN groups_orgs g ON g.user_id = p.user_id
   LEFT JOIN branches b ON b.id = p.chapter_id
   LEFT JOIN users d ON d.id = p.decided_by
   LEFT JOIN posts po ON po.id = p.project_post_id";

/** The proposer's name (a member's name or a group's name). */
function proposal_proposer(array $p): string
{
    if (($p['group_name'] ?? null) !== null) {
        return (string) $p['group_name'];
    }
    $name = trim((string) ($p['first_name'] ?? '') . ' ' . (string) ($p['last_name'] ?? ''));
    return $name !== '' ? $name : (string) ($p['display_name'] ?? '');
}

/**
 * WHERE for the admin list and CSV: the admin's chapters, then status,
 * chapter (and its local chapters), who sent it and a search.
 * @return array{0:string,1:list<mixed>}
 */
function proposal_filter_sql(array $f, ?array $user = null): array
{
    [$scope, $params] = scope_sql('p.chapter_id', $user);
    $where = [$scope];
    $status = (string) ($f['status'] ?? '');
    if (isset(PROPOSAL_STATUSES[$status])) {
        $where[] = 'p.status = ?';
        $params[] = $status;
    } elseif ($status === 'open') {
        $where[] = "p.status IN ('submitted','under_review','more_info')";
    }
    if ((int) ($f['chapter'] ?? 0) > 0) {
        $ids = chapter_descendant_ids((int) $f['chapter']);
        $where[] = $ids !== [] ? 'p.chapter_id IN (' . db_placeholders(count($ids)) . ')' : '1 = 0';
        array_push($params, ...$ids);
    }
    $from = (string) ($f['from'] ?? '');
    if (in_array($from, ['member', 'group'], true)) {
        $where[] = 'u.role = ?';
        $params[] = $from;
    }
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = "(p.title LIKE ? OR CONCAT(COALESCE(m.first_name, ''), ' ', COALESCE(m.last_name, '')) LIKE ? OR g.name LIKE ? OR u.email LIKE ?)";
        array_push($params, $like, $like, $like, $like);
    }
    return [implode(' AND ', $where), $params];
}

const PROPOSAL_FROM = 'FROM proposals p JOIN users u ON u.id = p.user_id LEFT JOIN members m ON m.user_id = p.user_id LEFT JOIN groups_orgs g ON g.user_id = p.user_id';

/** @return array{rows:list<array>, total:int} */
function proposal_admin_list(array $f, int $limit = 50, int $offset = 0): array
{
    [$where, $params] = proposal_filter_sql($f);
    $total = (int) q_val('SELECT COUNT(*) ' . PROPOSAL_FROM . " WHERE $where", $params);
    $rows = q_all(PROPOSAL_SELECT . " WHERE $where ORDER BY p.created_at DESC, p.id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset), $params);
    return ['rows' => $rows, 'total' => $total];
}

/** Counts per status inside the admin's chapters (tabs). @return array<string,int> */
function proposal_status_counts(array $f = [], ?array $user = null): array
{
    [$where, $params] = proposal_filter_sql(['status' => ''] + $f, $user);
    $out = array_fill_keys(array_keys(PROPOSAL_STATUSES), 0);
    foreach (q_all('SELECT p.status, COUNT(*) AS n ' . PROPOSAL_FROM . " WHERE $where GROUP BY p.status", $params) as $r) {
        $out[(string) $r['status']] = (int) $r['n'];
    }
    return $out;
}

/** New proposals ("submitted") the user may review (bell, sidebar badge, overview). */
function proposal_new_count(?array $user = null): int
{
    $user ??= current_user();
    if (!feature_on('proposals') || !user_can($user, 'proposals')) {
        return 0;
    }
    return proposal_status_counts([], $user)['submitted'];
}

/** One proposal for an admin: 404 when missing or outside their chapters (the chapter is noted for the audit). */
function proposal_admin_find(int $id): array
{
    $p = q_one(PROPOSAL_SELECT . ' WHERE p.id = ?', [$id]);
    if ($p === null) {
        abort(404);
    }
    scope_require_chapter($p['chapter_id'] !== null ? (int) $p['chapter_id'] : null);
    return $p;
}

/** The moves an admin may make from a status (approved stays approved once a project exists). @return list<string> */
function proposal_moves(array $p): array
{
    $moves = PROPOSAL_ADMIN_MOVES[(string) $p['status']] ?? [];
    if ($p['status'] === 'approved' && $p['project_post_id'] !== null) {
        return [];
    }
    return $moves;
}

/**
 * A reviewer changes the status with a note to the proposer (required for
 * "more information needed" and "declined"). Emails the proposer. Returns
 * an error or null.
 */
function proposal_decide(int $id, string $status, string $note, array $admin): ?string
{
    if (!isset(PROPOSAL_STATUSES[$status])) {
        return 'Choose a status.';
    }
    if (($err = workflow_note_error($note, 'the note to the proposer')) !== null) {
        return $err;
    }
    $note = workflow_note($note);
    if ($note === '' && in_array($status, PROPOSAL_NOTE_REQUIRED, true)) {
        return $status === 'declined' ? 'Add a note telling the proposer why the proposal is declined.' : 'Add a note telling the proposer what more you need.';
    }
    $err = db_tx(static function () use ($id, $status, $note, $admin): ?string {
        $p = q_one('SELECT * FROM proposals WHERE id = ? FOR UPDATE', [$id]);
        if ($p === null) {
            return 'This proposal no longer exists.';
        }
        if (!in_array($status, proposal_moves($p), true)) {
            return $p['status'] === $status ? 'The proposal is already ' . strtolower(PROPOSAL_STATUSES[$status]) . '.'
                : 'A proposal that is ' . strtolower(PROPOSAL_STATUSES[$p['status']]) . ' cannot become ' . strtolower(PROPOSAL_STATUSES[$status]) . ($p['project_post_id'] !== null ? ': a project was made from it' : '') . '.';
        }
        q('UPDATE proposals SET status = ?, admin_note = ?, decided_by = ?, decided_at = UTC_TIMESTAMP() WHERE id = ?', [$status, $note, (int) $admin['id'], $id]);
        workflow_log('proposal', $id, (int) $p['user_id'], (string) $p['status'], $status, $note, (int) $admin['id']);
        return null;
    });
    if ($err !== null) {
        return $err;
    }
    proposal_notify_proposer($id);
    return null;
}

/** An internal note for the reviewers (never shown to the proposer). Returns an error or null. */
function proposal_internal_note(int $id, string $note, array $admin): ?string
{
    if (($err = workflow_note_error($note)) !== null) {
        return $err;
    }
    $note = workflow_note($note);
    if ($note === '') {
        return 'Write the note first.';
    }
    $p = q_one('SELECT user_id, status FROM proposals WHERE id = ?', [$id]);
    if ($p === null) {
        return 'This proposal no longer exists.';
    }
    workflow_log('proposal', $id, (int) $p['user_id'], (string) $p['status'], (string) $p['status'], $note, (int) $admin['id'], false);
    return null;
}

// ---- Projects --------------------------------------------------------------------------------------

/** The category new project posts go in: the Projects list's base category (or any Projects category). */
function proposal_project_category(): ?int
{
    $id = q_val("SELECT id FROM categories WHERE base = 'projects' ORDER BY is_base DESC, sort, id LIMIT 1");
    return $id !== null ? (int) $id : null;
}

/** The proposal a project post was made from (for the post's edit screen). */
function proposal_for_post(int $postId): ?array
{
    return q_one('SELECT id, title, chapter_id FROM proposals WHERE project_post_id = ?', [$postId]);
}

/** Paragraphs of escaped text. */
function proposal_paragraphs(string $text): string
{
    $out = '';
    foreach (preg_split("/\n{2,}/", trim($text)) ?: [] as $para) {
        if (trim($para) !== '') {
            $out .= '<p>' . nl2br(e(trim($para)), false) . '</p>';
        }
    }
    return $out;
}

/**
 * Turn an approved proposal into a draft project post (Projects list,
 * tagged to the proposal's chapter). Returns [post id, null] or [null, error].
 * @return array{0:?int,1:?string}
 */
function proposal_make_project(int $id, array $admin): array
{
    $category = proposal_project_category();
    if ($category === null) {
        return [null, 'There is no category shown in Projects. Add one under Content → Categories first.'];
    }
    return db_tx(static function () use ($id, $admin, $category): array {
        $p = q_one('SELECT * FROM proposals WHERE id = ? FOR UPDATE', [$id]);
        if ($p === null) {
            return [null, 'This proposal no longer exists.'];
        }
        if ($p['status'] !== 'approved') {
            return [null, 'Only an approved proposal can become a project.'];
        }
        if ($p['project_post_id'] !== null) {
            return [null, 'A project was already made from this proposal.'];
        }
        $place = proposal_place($p);
        $body = '<h2>The need</h2>' . proposal_paragraphs((string) $p['problem'])
            . ($place !== '' ? '<h2>Where</h2><p>' . e($place) . '</p>' : '')
            . '<h2>Who it helps</h2>' . proposal_paragraphs((string) $p['people_affected'])
            . '<h2>What we expect to achieve</h2>' . proposal_paragraphs((string) $p['outcomes']);
        $postId = db_insert('posts', [
            'title' => mb_substr((string) $p['title'], 0, 200), 'slug' => unique_slug('posts', slugify((string) $p['title']) ?: 'project'),
            'summary' => excerpt((string) $p['problem'], 300), 'body' => \Core\Sanitizer::clean($body), 'status' => 'draft', 'visibility' => 'public',
            'author_id' => (int) $admin['id'], 'category_id' => $category, 'chapter_id' => $p['chapter_id'],
        ]);
        q('UPDATE proposals SET project_post_id = ? WHERE id = ?', [$postId, $id]);
        workflow_log('proposal', $id, (int) $p['user_id'], 'approved', 'approved', 'A draft project was made from this proposal.', (int) $admin['id'], false);
        return [$postId, null];
    });
}

// ---- Notifications ---------------------------------------------------------------------------------

/** Email the reviewers of the proposal's chapter about a new (or resent) proposal. */
function proposal_notify_reviewers(int $id, bool $resent = false): int
{
    $p = q_one(PROPOSAL_SELECT . ' WHERE p.id = ?', [$id]);
    if ($p === null || !email_template_available('proposal_new')) {
        return 0;
    }
    $n = 0;
    foreach (workflow_reviewers('proposals', $p['chapter_id'] !== null ? (int) $p['chapter_id'] : null) as $r) {
        $sent = send_template_mail((string) $r['email'], (string) $r['display_name'], 'proposal_new', [
            'title' => (string) $p['title'], 'proposer' => proposal_proposer($p),
            'chapter' => (string) ($p['chapter_name'] ?? 'no ' . chapter_word(false, true)),
            'what' => $resent ? 'was updated with more information' : 'was sent',
            'admin_url' => base_url('/admin/proposals/' . $id),
        ]);
        $n += $sent ? 1 : 0;
    }
    return $n;
}

/** Email the proposer about the proposal's status (each change). */
function proposal_notify_proposer(int $id): void
{
    $p = q_one(PROPOSAL_SELECT . ' WHERE p.id = ?', [$id]);
    if ($p === null || $p['account_status'] !== 'active') {
        return;
    }
    $name = ($p['first_name'] ?? null) !== null ? (string) $p['first_name'] : proposal_proposer($p);
    send_template_mail((string) $p['email'], $name, 'proposal_status', [
        'title' => (string) $p['title'], 'status' => PROPOSAL_STATUSES[$p['status']] ?? (string) $p['status'],
        'note' => (string) $p['admin_note'] !== '' ? 'A note from us: ' . $p['admin_note'] : '',
        'next' => match ((string) $p['status']) {
            'more_info' => 'Please open your proposal, add what we asked for and save it: it then comes back to us.',
            'approved' => 'We will be in touch about the next steps.',
            'declined' => 'Thank you for taking the time to send it.',
            default => 'We will email you again when it changes.',
        },
        'account_url' => base_url('/account/proposals/' . $id),
    ]);
}

// ---- CSV, export, deletion ---------------------------------------------------------------------------

/** CSV rows (header first) for the admin's filters and chapters (workflow_csv_out() makes cells safe). @return list<list<string>> */
function proposal_csv_rows(array $f): array
{
    [$where, $params] = proposal_filter_sql($f);
    $rows = [['proposal_id', 'title', 'proposer', 'proposer_type', 'member_or_group_number', 'email', 'chapter', 'place', 'people_affected', 'problem', 'outcomes', 'rough_cost', 'currency', 'files', 'status', 'note_to_proposer', 'sent_at', 'decided_at', 'decided_by', 'project']];
    foreach (q_all(PROPOSAL_SELECT . " WHERE $where ORDER BY p.created_at DESC, p.id DESC", $params) as $p) {
        $rows[] = [
            (string) $p['id'], (string) $p['title'], proposal_proposer($p), $p['proposer_role'] === 'group' ? 'group' : 'member', (string) ($p['member_number'] ?? $p['group_number'] ?? ''),
            (string) $p['email'], (string) ($p['chapter_name'] ?? ''), proposal_place($p), (string) $p['people_affected'], (string) $p['problem'], (string) $p['outcomes'],
            $p['cost_minor'] !== null ? money_input((int) $p['cost_minor'], (string) $p['currency']) : '', (string) $p['currency'], (string) attachments_count('proposal', (int) $p['id']),
            PROPOSAL_STATUSES[$p['status']] ?? (string) $p['status'], (string) $p['admin_note'], (string) $p['created_at'], (string) ($p['decided_at'] ?? ''), (string) ($p['decided_by_name'] ?? ''),
            (string) ($p['project_title'] ?? ''),
        ];
    }
    return $rows;
}

/** For the data export (the proposer's own proposals; file names, not files). @return list<array> */
function proposal_export(int $userId): array
{
    $out = [];
    foreach (q_all('SELECT * FROM proposals WHERE user_id = ? ORDER BY id', [$userId]) as $p) {
        $out[] = [
            'title' => $p['title'], 'problem' => $p['problem'], 'place' => proposal_place($p), 'people_affected' => $p['people_affected'], 'outcomes' => $p['outcomes'],
            'rough_cost' => $p['cost_minor'] !== null ? money_input((int) $p['cost_minor'], (string) $p['currency']) : null, 'currency' => $p['currency'],
            'files' => array_column(attachments_for('proposal', (int) $p['id']), 'original_name'),
            'status' => $p['status'], 'note_from_us' => $p['admin_note'], 'sent_at' => $p['created_at'], 'decided_at' => $p['decided_at'],
            'history' => workflow_history_for_owner('proposal', (int) $p['id'], $userId),
        ];
    }
    return $out;
}

/** Delete a proposal with its files and history (admin). */
function proposal_delete(int $id): void
{
    // Review of stage 3: rows go in one transaction; the stored files are deleted after the commit.
    $media = db_tx(static function () use ($id): array {
        $media = attachments_detach_all('proposal', $id);
        q("DELETE FROM record_history WHERE record_type = 'proposal' AND record_id = ?", [$id]);
        q('DELETE FROM proposals WHERE id = ?', [$id]);
        return $media;
    });
    attachments_purge_media($media);
}
