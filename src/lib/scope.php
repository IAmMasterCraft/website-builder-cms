<?php
declare(strict_types=1);

/*
 * Addendum G stage 2: chapter admins (G5).
 *
 * An admin account (role admin; super admins never) can be limited to one or
 * more chapters, stored in admin_chapters. Its scope is those chapters and
 * every chapter below them. A scoped admin:
 *  - keeps only the permission keys that make sense inside a chapter
 *    (SCOPED_PERMISSIONS; user_can() answers false for the others);
 *  - reaches only the admin routes in scope_route_patterns() (everything
 *    else answers 403, checked by require_staff() and the front controller);
 *  - sees and changes only rows of its chapters: content tagged to them,
 *    the chapters themselves, their members, contact messages and
 *    campaigns sent to them (scope_sql() / scope_require_chapter()).
 * An admin with users.scoped = 0 is unscoped and works as before. A scoped
 * admin whose chapters are all gone has an empty scope (fails closed); only a
 * super admin, on Users and roles, makes an admin unscoped again.
 */

/** Permission keys a scoped admin keeps (pages and menus, radio, jobs, messages and bookings are global; payments are scoped since G9, volunteers since H1, proposals and reports since H2/H3, expenses since H6). */
const SCOPED_PERMISSIONS = ['content', 'events', 'gallery_media', 'members', 'communications', 'enquiries', 'essential_notices', 'impersonate', 'payments', 'volunteers', 'proposals', 'reports', 'expenses'];

/** Content types that carry a chapter (branches are the chapters themselves). */
const SCOPED_CONTENT_TYPES = ['posts', 'events', 'albums', 'downloads', 'leaders', 'branches'];

/** The chapters an account was limited to (ids as stored; [] = not scoped). @return list<int> */
function user_scope_roots(?array $user): array
{
    if ($user === null || ($user['role'] ?? '') !== 'admin') {
        return [];
    }
    if (isset($user['chapters']) && is_array($user['chapters'])) {
        return array_map('intval', $user['chapters']);
    }
    return admin_chapter_ids((int) $user['id']);
}

/** Chapter ids stored for an admin. @return list<int> */
function admin_chapter_ids(int $userId): array
{
    return array_map('intval', array_column(q_all('SELECT chapter_id FROM admin_chapters WHERE user_id = ? ORDER BY chapter_id', [$userId]), 'chapter_id'));
}

/**
 * Replace an admin's chapters and say whether they are limited (default: limited
 * when chapters are given). Only the super admin's Users screen and staff
 * creation call this; nothing else ever lifts a limit.
 * @param list<int> $chapterIds
 */
function admin_chapters_set(int $userId, array $chapterIds, ?bool $scoped = null): void
{
    q('DELETE FROM admin_chapters WHERE user_id = ?', [$userId]);
    foreach (array_unique(array_map('intval', $chapterIds)) as $cid) {
        q('INSERT INTO admin_chapters (user_id, chapter_id) VALUES (?, ?)', [$userId, $cid]);
    }
    q('UPDATE users SET scoped = ? WHERE id = ?', [($scoped ?? $chapterIds !== []) ? 1 : 0, $userId]);
}

/** Security review H1: is this account a chapter admin (even one with no chapters left)? */
function user_is_scoped(?array $user): bool
{
    if ($user === null || ($user['role'] ?? '') !== 'admin') {
        return false;
    }
    if (array_key_exists('scoped', $user)) {
        return (int) $user['scoped'] === 1 || user_scope_roots($user) !== [];
    }
    return (int) q_val('SELECT scoped FROM users WHERE id = ?', [(int) $user['id']]) === 1 || user_scope_roots($user) !== [];
}

function admin_is_scoped(?array $user = null): bool
{
    $user ??= current_user();
    return user_is_scoped($user);
}

/**
 * The chapters an admin may work in: the chosen chapters and every chapter
 * below them (any status). Null = not scoped (everything).
 * @return list<int>|null
 */
function admin_scope(?array $user = null): ?array
{
    $user ??= current_user();
    if (!user_is_scoped($user)) {
        return null;
    }
    $roots = user_scope_roots($user);
    $ids = []; // no chapters left: an empty scope, never the whole site
    foreach ($roots as $r) {
        foreach (chapter_descendant_ids($r) as $d) {
            $ids[$d] = true;
        }
    }
    return array_keys($ids);
}

/** May the current admin work with something tagged to this chapter? Untagged (global) items are out of every scope. */
function scope_allows_chapter(?int $chapterId, ?array $user = null): bool
{
    $scope = admin_scope($user);
    if ($scope === null) {
        return true;
    }
    return $chapterId !== null && in_array($chapterId, $scope, true);
}

/**
 * SQL condition limiting a chapter column to the current admin's scope.
 * @return array{0:string,1:list<int>} ['1=1', []] when not scoped
 */
function scope_sql(string $column, ?array $user = null): array
{
    $scope = admin_scope($user);
    if ($scope === null) {
        return ['1=1', []];
    }
    return $scope === [] ? ['1=0', []] : [$column . ' IN (' . db_placeholders(count($scope)) . ')', $scope];
}

/** The chapter column of a content type (null when the type has none: out of every scope). */
function scope_content_column(array $type, string $alias = ''): ?string
{
    if (!in_array($type['key'], SCOPED_CONTENT_TYPES, true)) {
        return null;
    }
    return ($alias !== '' ? $alias . '.' : '') . ($type['key'] === 'branches' ? 'id' : 'chapter_id');
}

/** @return array{0:string,1:list<int>} scope condition for a content type's rows */
function scope_content_sql(array $type, string $alias = '', ?array $user = null): array
{
    if (admin_scope($user) === null) {
        return ['1=1', []];
    }
    $col = scope_content_column($type, $alias);
    return $col === null ? ['1=0', []] : scope_sql($col, $user);
}

/** The chapter a content row belongs to (its own id for a chapter). */
function scope_row_chapter(array $type, array $row): ?int
{
    $col = $type['key'] === 'branches' ? 'id' : 'chapter_id';
    return isset($row[$col]) && $row[$col] !== null ? (int) $row[$col] : null;
}

/**
 * Out-of-scope items answer 404 (so ids of other chapters reveal nothing).
 * The chapter is remembered for the audit entry of this request.
 */
function scope_require_chapter(?int $chapterId): void
{
    if (!scope_allows_chapter($chapterId)) {
        abort(404);
    }
    scope_note_chapter($chapterId);
}

function scope_require_row(array $type, array $row): void
{
    if (admin_scope() === null) {
        return;
    }
    if (scope_content_column($type) === null) {
        abort(404);
    }
    scope_require_chapter(scope_row_chapter($type, $row));
}

/** Remember (or read) the chapter the current request works on, for audit(). */
function scope_note_chapter(?int $chapterId = null, bool $read = false): ?int
{
    static $noted = null;
    if ($read) {
        return $noted;
    }
    $noted = $chapterId;
    return $noted;
}

/** What audit() records for a scoped admin: the chapter worked on, else the admin's chapters. Null for unscoped staff. */
function scope_audit_label(?array $user): ?string
{
    if (!user_is_scoped($user)) {
        return null;
    }
    $roots = user_scope_roots($user);
    $noted = scope_note_chapter(null, true);
    if ($noted === null && $roots === []) {
        return '(no ' . chapter_word(true, true) . ' left)';
    }
    $ids = $noted !== null ? [$noted] : $roots;
    $names = [];
    foreach ($ids as $id) {
        $c = chapter_find($id);
        $names[] = $c !== null ? $c['name'] . ' (#' . $id . ')' : '#' . $id;
    }
    return mb_substr(implode(', ', $names), 0, 255);
}

/** Names of an admin's chapters, for lists ("Lagos State, Ikeja"). */
function scope_label(array $chapterIds): string
{
    $names = [];
    foreach ($chapterIds as $id) {
        $c = chapter_find((int) $id);
        $names[] = $c !== null ? (string) $c['name'] : '#' . (int) $id;
    }
    return implode(', ', $names);
}

/** Tree-ordered options of the chapters in scope (all chapters when not scoped). @return array<string,string> */
function scope_chapter_options(?array $user = null): array
{
    $all = chapter_tree_options();
    $scope = admin_scope($user);
    if ($scope === null) {
        return $all;
    }
    return array_filter($all, static fn (string $k): bool => in_array((int) $k, $scope, true), ARRAY_FILTER_USE_KEY);
}

// ---- Routes ------------------------------------------------------------------------------------

/**
 * Admin paths a scoped admin may open (their permission key is still checked
 * by each handler, and each handler checks the item's chapter). Every other
 * admin path answers 403: settings, design, layout, menus, pages, features,
 * users, payment settings, payment report emails, "message unpaid" (it
 * opens the message centre), email settings, backups, demo
 * content, templates, subscribers, notices, groups, imports, birthdays, the
 * message centre, radio, jobs, comments and the global content types.
 * @return list<string>
 */
function scope_route_patterns(): array
{
    $types = implode('|', SCOPED_CONTENT_TYPES);
    return [
        '#^/admin$#',
        '#^/admin/search$#',
        '#^/admin/profile(/[a-z/]+)?$#',
        '#^/admin/two-step(/(replace|setup|recovery))?$#',
        '#^/admin/help(/.*)?$#',
        '#^/admin/media(/picker|/upload|/\d+(/replace|/delete)?)?$#',
        '#^/admin/(' . $types . ')(/new|/\d+(/edit|/delete)?)?$#',
        '#^/admin/events/\d+/registrations(\.csv|/\d+)?$#',
        '#^/admin/albums/\d+/photos(/save|/\d+/(move|delete))?$#',
        '#^/admin/members(\.csv|/cards|/\d+(/status|/delete|/reset|/card-code|/notes|/card|/certificate|/officer)?)?$#',
        // H5: membership type requests of their chapters' members (each handler checks the member's chapter).
        '#^/admin/members/tier-requests(\.csv|/\d+/decide)?$#',
        // H1: volunteer applications of their chapters' members (the areas list is global: closed).
        '#^/admin/volunteers(\.csv|/\d+(/decide)?)?$#',
        // H2: proposals of their chapters (each handler checks the proposal's chapter).
        '#^/admin/proposals(\.csv|/\d+(/decide|/note|/project|/delete)?)?$#',
        // H3: reports of their chapters, and their own reports (the report types are global: closed).
        '#^/admin/reports(\.csv|/new|/mine(/\d+)?|/\d+(/decide|/delete)?)?$#',
        // H4: view and print their chapters' inauguration certificates (issuing and reissuing are closed).
        '#^/admin/certificates(\.csv|/\d+(/print)?)?$#',
        // H6: expense claims of their chapters (each handler checks the claim's chapter), and their own claims (not the settings).
        '#^/admin/expenses(\.csv|/new|/mine(/\d+(/withdraw)?)?|/\d+(/decide|/delete)?)?$#',
        '#^/admin/impersonate/\d+$#',
        '#^/admin/campaigns(/\d+(/preview|/test|/send|/cancel|/duplicate|/delete|/log|/retry|/resume)?)?$#',
        '#^/admin/inbox(/preferences|/\d+(/read|/reply|/work|/note|/delete)?)?$#', // K1: not the export and the settings
        // G9: payments of their chapters' members and items of their chapters (each handler checks the row).
        '#^/admin/payments(/bulk-approve|/all(\.csv)?|/record|/reports(\.csv)?)?$#',
        '#^/admin/payments/items(/new|/\d+(\.csv|/edit|/status|/duplicate|/delete|/remind|/members)?)?$#',
        '#^/admin/payments/member/\d+(/charges)?$#',
        '#^/admin/payments/charges/\d+$#',
        '#^/admin/payments/\d+(/approve|/reject|/info|/reverse|/receipt)?$#',
    ];
}

function scope_route_allowed(string $path): bool
{
    $path = \Core\Router::normalise($path);
    foreach (scope_route_patterns() as $re) {
        if (preg_match($re, $path)) {
            return true;
        }
    }
    return false;
}

/** 403 for a scoped admin on any admin path outside scope_route_patterns(). */
function scope_route_guard(string $path, ?array $user = null): void
{
    $path = \Core\Router::normalise($path);
    if ($path !== '/admin' && !str_starts_with($path, '/admin/')) {
        return;
    }
    $user ??= current_user();
    if (admin_is_scoped($user) && !scope_route_allowed($path)) {
        throw new \Core\HttpException(403);
    }
}

// ---- Content checks ------------------------------------------------------------------------------

/**
 * After validation: may the current admin save this content? Returns field
 * errors (empty when allowed). New and edited items must be tagged to a
 * chapter in scope; chapters must stay inside the scope: a new one sits
 * under a chapter in scope, an edited one keeps a parent in scope, and one
 * of the admin's own top chapters keeps the parent it has.
 * @return array<string,string>
 */
function scope_content_errors(array $type, array $data, ?array $row, ?array $user = null): array
{
    $user ??= current_user();
    $scope = admin_scope($user);
    if ($scope === null) {
        return [];
    }
    if (scope_content_column($type) === null) {
        return ['_scope' => 'You can only work on content of your ' . chapter_word(true, true) . '.'];
    }
    $word = chapter_word(false, true);
    if ($type['key'] === 'branches') {
        $parent = array_key_exists('parent_id', $data) ? ($data['parent_id'] !== null ? (int) $data['parent_id'] : null) : ($row !== null && $row['parent_id'] !== null ? (int) $row['parent_id'] : null);
        if ($row !== null && in_array((int) $row['id'], user_scope_roots($user), true)) {
            // One of the chapters they were given: its parent, place, level and order are the super admin's
            // (they decide which members it covers, and the currency of a national chapter).
            $before = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
            if ($parent !== $before) {
                return ['parent_id' => 'This ' . $word . ' is one of yours: only a super admin can move it.'];
            }
            $norm = static fn (mixed $v): string => (string) ($v ?? '');
            foreach (['country_code', 'admin1_code', 'admin1_name', 'admin2_code', 'admin2_name'] as $k) {
                if (array_key_exists($k, $data) && $norm($data[$k]) !== $norm($row[$k] ?? null)) {
                    return ['place_country' => 'This ' . $word . ' is one of yours: only a super admin can change its place.'];
                }
            }
            if (array_key_exists('level', $data) && (string) $data['level'] !== (string) $row['level']) {
                return ['level' => 'This ' . $word . ' is one of yours: only a super admin can change its level.'];
            }
            if (array_key_exists('sort', $data) && (int) $data['sort'] !== (int) $row['sort']) {
                return ['sort' => 'This ' . $word . ' is one of yours: only a super admin can change its order.'];
            }
            return [];
        }
        if ($parent === null || !in_array($parent, $scope, true)) {
            return ['parent_id' => 'Choose which of your ' . chapter_word(true, true) . ' it is part of.'];
        }
        // Security review H2: a place inside their own chapters' places only, never one another
        // chapter already covers (that would draw its members into their scope).
        if (chapter_place_depth($data) > 0) {
            $above = chapter_nearest_placed($parent);
            if ($above === null || !in_array((int) $above['id'], $scope, true)) {
                return ['place_country' => 'Only a super admin can give this ' . $word . ' a place: none of your ' . chapter_word(true, true) . ' above it has one.'];
            }
            $self = $row !== null ? (int) $row['id'] : 0;
            foreach (chapters_all() as $c) {
                if ((int) $c['id'] !== $self && !in_array((int) $c['id'], $scope, true) && chapter_same_place($data, $c)) {
                    return ['place_country' => '“' . $c['name'] . '” already covers this place. Ask a super admin.'];
                }
            }
        }
        return [];
    }
    $chapter = array_key_exists('chapter_id', $data) ? ($data['chapter_id'] !== null ? (int) $data['chapter_id'] : null) : ($row !== null && $row['chapter_id'] !== null ? (int) $row['chapter_id'] : null);
    if ($chapter === null || !in_array($chapter, $scope, true)) {
        return ['chapter_id' => 'Choose one of your ' . chapter_word(true, true) . ': you can only add content for them.'];
    }
    return [];
}

/** May the current admin delete this item? (Not one of their own top chapters.) */
function scope_delete_problem(array $type, array $row, ?array $user = null): ?string
{
    $user ??= current_user();
    if (admin_scope($user) === null) {
        return null;
    }
    if ($type['key'] === 'branches' && in_array((int) $row['id'], user_scope_roots($user), true)) {
        return 'This ' . chapter_word(false, true) . ' is one of yours: only a super admin can delete it.';
    }
    return null;
}

// ---- Campaigns -----------------------------------------------------------------------------------

/** Audience types that can be limited to a chapter (G4 members of a chapter; H8 coordinators, volunteers, Officers). */
const AUDIENCE_CHAPTER_TYPES = ['chapter', 'coordinators', 'volunteers', 'officers'];

/** The chapter of a campaign audience (null when it is not limited to one). */
function audience_chapter_id(array $a): ?int
{
    return in_array($a['type'], AUDIENCE_CHAPTER_TYPES, true) && (int) $a['value'] > 0 ? (int) $a['value'] : null;
}

/** For a scoped admin: one of the chapter audiences, limited to one of their chapters. */
function scope_audience_error(array $a, ?array $user = null): ?string
{
    if (admin_scope($user) === null) {
        return null;
    }
    $cid = audience_chapter_id($a);
    return $cid !== null && scope_allows_chapter($cid, $user) ? null : 'Choose the members of one of your ' . chapter_word(true, true) . ', or limit the audience to one of them.';
}

// ---- Payments (G9: chapter admins see their chapters' payments) -----------------------------------

/**
 * Condition for payment records (table alias $p) a chapter admin may work
 * with: records of their chapters' members, and records priced for their
 * chapters (an item of their chapter). ['1=1', []] when not scoped.
 * @return array{0:string,1:list<int>}
 */
function scope_payment_sql(string $p = 'p', ?array $user = null): array
{
    $scope = admin_scope($user);
    if ($scope === null) {
        return ['1=1', []];
    }
    if ($scope === []) {
        return ['1=0', []];
    }
    $in = db_placeholders(count($scope));
    return ["($p.chapter_id IN ($in) OR $p.member_id IN (SELECT sm.id FROM members sm WHERE sm.chapter_id IN ($in)))", [...$scope, ...$scope]];
}

/** Condition for charges (alias $c): of their chapters' members, or of an item of their chapters. @return array{0:string,1:list<int>} */
function scope_charge_sql(string $c = 'c', ?array $user = null): array
{
    $scope = admin_scope($user);
    if ($scope === null) {
        return ['1=1', []];
    }
    if ($scope === []) {
        return ['1=0', []];
    }
    $in = db_placeholders(count($scope));
    return ["($c.member_id IN (SELECT sm.id FROM members sm WHERE sm.chapter_id IN ($in)) OR $c.item_id IN (SELECT si.id FROM payment_items si WHERE si.chapter_id IN ($in)))", [...$scope, ...$scope]];
}

/**
 * Draft preview on the public site (staff see drafts, scheduled and hidden
 * items): a chapter admin previews only items of their chapters; anything
 * else (global items, other chapters', types without a chapter) they see
 * as a visitor does. $chapterId: the item's chapter; $hasChapter: false for
 * types that carry no chapter (pages, issues, portfolio, podcasts).
 */
function staff_can_preview(?array $viewer, ?int $chapterId = null, bool $hasChapter = true): bool
{
    if (!is_staff($viewer)) {
        return false;
    }
    if (admin_scope($viewer) === null) {
        return true;
    }
    return $hasChapter && scope_allows_chapter($chapterId, $viewer);
}
