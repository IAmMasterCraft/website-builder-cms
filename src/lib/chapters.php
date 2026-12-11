<?php
declare(strict_types=1);

/*
 * Addendum G stage 1: chapters (G1-G4).
 *
 * Chapters grow out of branches (DG1): one table, `branches`, and the
 * feature key `branches`; the owner picks the public word (Branches,
 * Chapters or Groups). A chapter has a level (national, state/region,
 * local), a parent, a place from the location lists, a coordinator, contact
 * details, a coordinator's desk and a status. Posts, events, albums,
 * downloads and leaders carry an optional chapter_id (no chapter = global).
 *
 * A member's chapter (members.chapter_id) is the deepest published chapter
 * whose place matches where the member lives (local area, then state, then
 * country), unless an admin set it by hand (members.chapter_override = 1).
 * When chapters change, every member is recalculated in the background by
 * the cron job chapters_recalc, in batches (state in the setting
 * chapters.recalc: gen = requested generation, done = finished generation,
 * cursor = last member id handled for gen).
 */

const CHAPTER_LEVELS = ['national' => 'National', 'state' => 'State or region', 'local' => 'Local'];
const CHAPTER_LEVEL_DEPTH = ['national' => 1, 'state' => 2, 'local' => 3];
/** Public word => [singular, plural]. */
const CHAPTER_WORDS = ['branches' => ['Branch', 'Branches'], 'chapters' => ['Chapter', 'Chapters'], 'groups' => ['Group', 'Groups']];
const CHAPTER_RECALC_BATCH = 500;
/** Seconds one cron run spends recalculating before it leaves the rest for the next minute. */
const CHAPTER_RECALC_SECONDS = 20;

// ---- Settings and wording ------------------------------------------------------------

/** @return array{word:string, member_count:bool, global_content:bool} */
function chapter_settings(): array
{
    $s = (array) setting('chapters', []);
    $word = (string) ($s['word'] ?? 'branches');
    return [
        'word' => isset(CHAPTER_WORDS[$word]) ? $word : 'branches',
        'member_count' => ($s['member_count'] ?? false) === true,
        'global_content' => ($s['global_content'] ?? false) === true,
    ];
}

/** The owner's public word: "Chapters", "chapter", ... */
function chapter_word(bool $plural = true, bool $lower = false): string
{
    $w = CHAPTER_WORDS[chapter_settings()['word']][$plural ? 1 : 0];
    return $lower ? strtolower($w) : $w;
}

// ---- Reading chapters ----------------------------------------------------------------

/**
 * Every chapter (any status), id => row, in tree order is not implied.
 * Cached per request; chapters_reset() clears it after a change.
 * @return array<int, array<string,mixed>>
 */
function chapters_all(bool $reset = false): array
{
    static $all = null;
    if ($reset) {
        $all = null;
        return [];
    }
    if ($all === null) {
        $all = [];
        foreach (q_all('SELECT * FROM branches ORDER BY sort, name, id') as $r) {
            $all[(int) $r['id']] = $r;
        }
    }
    return $all;
}

function chapters_reset(): void
{
    chapters_all(true);
    chapter_match_index(true);
}

function chapter_is_published(array $c): bool
{
    return $c['status'] === 'published' || ($c['status'] === 'scheduled' && $c['publish_at'] !== null && $c['publish_at'] <= utc_now());
}

function chapter_find(int $id): ?array
{
    return chapters_all()[$id] ?? null;
}

/** A published chapter by its slug, or null. */
function chapter_by_slug(string $slug): ?array
{
    foreach (chapters_all() as $c) {
        if ($c['slug'] === $slug && chapter_is_published($c)) {
            return $c;
        }
    }
    return null;
}

function chapter_url(array $c): string
{
    return '/chapters/' . $c['slug'];
}

function chapter_depth(array $c): int
{
    return CHAPTER_LEVEL_DEPTH[(string) $c['level']] ?? 3;
}

/** The chapter's place as a location (geo_empty keys), or null when none is set. */
function chapter_place(array $c): ?array
{
    $loc = array_intersect_key($c + geo_empty(), geo_empty());
    $loc['locality'] = null;
    return geo_is_empty($loc) ? null : $loc;
}

/** "Ikeja, Lagos, Nigeria" or the old free-text region for branches without a place. */
function chapter_place_label(array $c): string
{
    $place = chapter_place($c);
    return $place !== null ? geo_display($place) : trim((string) ($c['region'] ?? ''));
}

/** How deep the place goes: 0 none, 1 country, 2 state/region, 3 local area. */
function chapter_place_depth(array $c): int
{
    if (($c['country_code'] ?? null) === null || $c['country_code'] === '') {
        return 0;
    }
    if ((string) ($c['admin1_code'] ?? '') === '' && (string) ($c['admin1_name'] ?? '') === '') {
        return 1;
    }
    return (string) ($c['admin2_code'] ?? '') === '' && (string) ($c['admin2_name'] ?? '') === '' ? 2 : 3;
}

/**
 * Chapters in tree order (each parent followed by its children), with their depth in the tree.
 * @return list<array{0:array,1:int}>
 */
function chapter_tree(?array $rows = null): array
{
    $rows ??= chapters_all();
    $kids = [];
    foreach ($rows as $id => $c) {
        $parent = $c['parent_id'] !== null && isset($rows[(int) $c['parent_id']]) ? (int) $c['parent_id'] : 0;
        $kids[$parent][] = (int) $id;
    }
    $out = [];
    $seen = [];
    $walk = static function (int $parent, int $depth) use (&$walk, &$out, &$seen, $kids, $rows): void {
        foreach ($kids[$parent] ?? [] as $id) {
            if (isset($seen[$id])) {
                continue; // never loop on bad data
            }
            $seen[$id] = true;
            $out[] = [$rows[$id], $depth];
            $walk($id, $depth + 1);
        }
    };
    $walk(0, 0);
    foreach ($rows as $id => $c) {
        if (!isset($seen[(int) $id])) {
            $out[] = [$c, 0]; // part of a cycle: still listed
        }
    }
    return $out;
}

/** A chapter and all chapters below it (ids). @return list<int> */
function chapter_descendant_ids(int $id, bool $publishedOnly = false): array
{
    $all = chapters_all();
    if (!isset($all[$id])) {
        return [];
    }
    $kids = [];
    foreach ($all as $cid => $c) {
        if ($c['parent_id'] !== null) {
            $kids[(int) $c['parent_id']][] = (int) $cid;
        }
    }
    $out = [];
    $queue = [$id];
    while ($queue !== []) {
        $cur = array_shift($queue);
        if (isset($out[$cur])) {
            continue;
        }
        if ($publishedOnly && $cur !== $id && !chapter_is_published($all[$cur])) {
            continue; // an unpublished chapter hides its branch of the tree
        }
        $out[$cur] = true;
        foreach ($kids[$cur] ?? [] as $k) {
            $queue[] = $k;
        }
    }
    return array_keys($out);
}

/** Parent chain, nearest first. @return list<array> */
function chapter_ancestors(array $c): array
{
    $all = chapters_all();
    $out = [];
    $seen = [(int) $c['id'] => true];
    while ($c['parent_id'] !== null && isset($all[(int) $c['parent_id']]) && !isset($seen[(int) $c['parent_id']])) {
        $c = $all[(int) $c['parent_id']];
        $seen[(int) $c['id']] = true;
        $out[] = $c;
    }
    return $out;
}

/** Published chapters directly under a chapter. @return list<array> */
function chapter_children(int $id): array
{
    return array_values(array_filter(chapters_all(), static fn (array $c): bool => (int) $c['parent_id'] === $id && chapter_is_published($c)));
}

// ---- Option lists ----------------------------------------------------------------------

/** Chapters as tree-ordered options ("— Lagos State (State or region)"). @return array<string,string> */
function chapter_tree_options(?int $exclude = null): array
{
    $out = [];
    foreach (chapter_tree() as [$c, $depth]) {
        if ($exclude !== null && (int) $c['id'] === $exclude) {
            continue;
        }
        $out[(string) $c['id']] = str_repeat('— ', $depth) . $c['name'] . ' (' . (CHAPTER_LEVELS[$c['level']] ?? $c['level']) . ')' . (chapter_is_published($c) ? '' : ' [draft]');
    }
    return $out;
}

/** Content tagging: optional chapter. */
function chapter_options(): array
{
    // G5: a chapter admin tags content to one of their chapters (no "whole site" choice).
    if (admin_is_scoped()) {
        return scope_chapter_options();
    }
    return ['' => 'None (the whole site)'] + chapter_tree_options();
}

/** The parent field of a chapter. */
function chapter_parent_options(): array
{
    $user = current_user();
    if (admin_is_scoped($user)) {
        // G5: chapters in scope, plus the parents their own top chapters already have
        // (kept as they are; scope_content_errors() refuses any other move).
        $out = [];
        $all = chapter_tree_options();
        foreach (user_scope_roots($user) as $root) {
            $parent = chapter_find($root)['parent_id'] ?? null;
            if ($parent === null) {
                $out[''] = 'None (top level)';
            } elseif (isset($all[(string) $parent])) {
                $out[(string) $parent] = $all[(string) $parent];
            }
        }
        return $out + scope_chapter_options($user);
    }
    return ['' => 'None (top level)'] + chapter_tree_options();
}

/** The coordinator field: a leader of the site, or none (then the typed name is used). */
function chapter_leader_options(): array
{
    $out = ['' => 'Not one of our leaders (type the name below)'];
    foreach (q_all('SELECT l.id, l.name, l.role_title FROM leaders l ORDER BY l.name LIMIT 500') as $l) {
        $out[(string) $l['id']] = $l['name'] . ($l['role_title'] !== '' ? ' (' . $l['role_title'] . ')' : '');
    }
    return $out;
}

/** Builder: any chapter or one chapter (published ones). */
function chapter_any_options(): array
{
    $out = ['' => 'Every ' . chapter_word(false, true)];
    foreach (chapter_tree() as [$c, $depth]) {
        if (chapter_is_published($c)) {
            $out[(string) $c['id']] = str_repeat('— ', $depth) . $c['name'];
        }
    }
    return $out;
}

/** Countries that have published chapters. @return array<string,string> code => name */
function chapter_countries(): array
{
    $out = [];
    foreach (chapters_all() as $c) {
        if (chapter_is_published($c) && (string) $c['country_code'] !== '') {
            $out[(string) $c['country_code']] = geo_country_name((string) $c['country_code']) ?: (string) $c['country_name'];
        }
    }
    asort($out, SORT_FLAG_CASE | SORT_STRING);
    return $out;
}

function chapter_country_any_options(): array
{
    return ['' => 'Every country'] + chapter_countries();
}

function chapter_level_any_options(): array
{
    return ['' => 'Every level'] + CHAPTER_LEVELS;
}

// ---- Validation (content type hook) ---------------------------------------------------------

/** The place field: country, then state/region, then local area, all optional. */
function chapter_place_config(): array
{
    return geo_config(['levels' => 3, 'required' => 0, 'label' => 'Place', 'country_label' => 'Country']);
}

/** Same state/region or local area: by code when both have one, else by name (accent- and case-insensitive). */
function chapter_same_area(mixed $codeA, mixed $nameA, mixed $codeB, mixed $nameB): bool
{
    if ((string) $codeA !== '' && (string) $codeB !== '') {
        return (string) $codeA === (string) $codeB;
    }
    $a = geo_name_key((string) $nameA);
    return $a !== '' && $a === geo_name_key((string) $nameB);
}

/**
 * Security review H2: does place $inner lie inside place $outer? Same
 * country, the same state/region when $outer has one, the same local area
 * when $outer has one, and never wider than $outer. A chapter without a
 * place lies inside anything; an $outer without a place bounds nothing.
 */
function chapter_place_within(array $inner, array $outer): bool
{
    $od = chapter_place_depth($outer);
    $id = chapter_place_depth($inner);
    if ($od === 0 || $id === 0) {
        return true;
    }
    if ($id < $od || (string) $inner['country_code'] !== (string) $outer['country_code']) {
        return false;
    }
    if ($od >= 2 && !chapter_same_area($inner['admin1_code'] ?? null, $inner['admin1_name'] ?? null, $outer['admin1_code'] ?? null, $outer['admin1_name'] ?? null)) {
        return false;
    }
    return $od < 3 || chapter_same_area($inner['admin2_code'] ?? null, $inner['admin2_name'] ?? null, $outer['admin2_code'] ?? null, $outer['admin2_name'] ?? null);
}

/** Two chapters with exactly the same place (they would compete for the same members). */
function chapter_same_place(array $a, array $b): bool
{
    $d = chapter_place_depth($a);
    return $d > 0 && $d === chapter_place_depth($b) && chapter_place_within($a, $b);
}

/** The first chapter up the tree from $parentId (inclusive) that has a place, or null. */
function chapter_nearest_placed(?int $parentId): ?array
{
    $all = chapters_all();
    $seen = [];
    while ($parentId !== null && isset($all[$parentId]) && !isset($seen[$parentId])) {
        $seen[$parentId] = true;
        if (chapter_place_depth($all[$parentId]) > 0) {
            return $all[$parentId];
        }
        $parentId = $all[$parentId]['parent_id'] !== null ? (int) $all[$parentId]['parent_id'] : null;
    }
    return null;
}

/** Is a chapter's place inside the place of every chapter above it? (Bad older data is skipped by matching.) */
function chapter_place_consistent(array $c): bool
{
    foreach (chapter_ancestors($c) as $a) {
        if (!chapter_place_within($c, $a)) {
            return false;
        }
    }
    return true;
}

/**
 * content_validate hook for chapters: the place (from the location lists),
 * a place no deeper than the level, a parent one level up or more, no loops.
 */
function chapter_validate(array $data, array $input, array &$errors, ?array $existing): array
{
    [$loc, $locErrors] = geo_validate($input, 'place', chapter_place_config());
    $errors += $locErrors;
    $loc ??= geo_empty();
    foreach (['country_code', 'country_name', 'admin1_code', 'admin1_name', 'admin2_code', 'admin2_name'] as $k) {
        $data[$k] = ($loc[$k] ?? null) === '' ? null : ($loc[$k] ?? null);
    }
    $depth = CHAPTER_LEVEL_DEPTH[(string) ($data['level'] ?? 'local')] ?? 3;
    $placeDepth = chapter_place_depth($data);
    if ($placeDepth > $depth && !isset($errors['level'])) {
        $errors['place_country'] = $depth === 1
            ? 'A national ' . chapter_word(false, true) . ' covers a whole country: leave the state/region and local area empty.'
            : 'A state or region ' . chapter_word(false, true) . ' covers a whole state or region: leave the local area empty.';
    }
    $selfId = isset($existing['id']) ? (int) $existing['id'] : null;
    $parentId = $data['parent_id'] ?? null;
    if ($parentId !== null) {
        $parent = chapter_find((int) $parentId);
        if ($parent === null) {
            $errors['parent_id'] = 'Choose a valid parent.';
        } elseif ($selfId !== null && in_array((int) $parentId, chapter_descendant_ids($selfId), true)) {
            $errors['parent_id'] = 'A ' . chapter_word(false, true) . ' cannot sit under itself or under one of its own local ' . chapter_word(true, true) . '.';
        } elseif (chapter_depth($parent) >= $depth) {
            $errors['parent_id'] = 'The parent must be a level above: a local ' . chapter_word(false, true) . ' sits under a state or national one, a state one under a national one.';
        }
    }
    if ($selfId !== null) {
        foreach (chapters_all() as $c) {
            if ((int) $c['parent_id'] === $selfId && chapter_depth($c) <= $depth) {
                $errors['level'] = '“' . $c['name'] . '” sits under this ' . chapter_word(false, true) . ' at the same level or above it. Move it first.';
                break;
            }
        }
    }
    // Security review H2: a chapter's place lies inside the place of the chapters above it,
    // and the chapters below it stay inside its own (so no chapter reaches members outside its parent's place).
    if (!isset($errors['parent_id']) && !isset($errors['place_country']) && chapter_place_depth($data) > 0) {
        $above = chapter_nearest_placed($parentId !== null ? (int) $parentId : null);
        if ($above !== null && !chapter_place_within($data, $above)) {
            $errors['place_country'] = 'The place must lie inside “' . $above['name'] . '” (' . chapter_place_label($above) . '), which it is part of.';
        }
        if ($selfId !== null && !isset($errors['place_country'])) {
            foreach (chapter_descendant_ids($selfId) as $d) {
                $child = chapter_find($d);
                if ($d !== $selfId && $child !== null && !chapter_place_within($child, $data)) {
                    $errors['place_country'] = '“' . $child['name'] . '” (' . chapter_place_label($child) . ') is part of this ' . chapter_word(false, true) . ' and would lie outside the new place. Change or move it first.';
                    break;
                }
            }
        }
    }
    return chapter_validate_currency($data, $input, $errors, $existing);
}

/** content_save hook: chapters changed, so members may need a new chapter. */
function chapter_after_save(int $id, array $input): void
{
    chapters_changed();
}

// ---- Matching members to chapters ---------------------------------------------------------------

/**
 * Published chapters with a place, deepest place first, then their order.
 * @return list<array{id:int, cc:string, depth:int, a1c:?string, a1k:string, a2c:?string, a2k:string}>
 */
function chapter_match_index(bool $reset = false): array
{
    static $index = null;
    if ($reset) {
        $index = null;
        return [];
    }
    if ($index === null) {
        $index = [];
        foreach (chapters_all() as $c) {
            $depth = chapter_place_depth($c);
            // Security review H2: a chapter whose place lies outside a chapter above it (older data) takes no members.
            if ($depth === 0 || !chapter_is_published($c) || !chapter_place_consistent($c)) {
                continue;
            }
            $index[] = [
                'id' => (int) $c['id'], 'cc' => (string) $c['country_code'], 'depth' => $depth, 'sort' => (int) $c['sort'],
                'a1c' => (string) $c['admin1_code'] !== '' ? (string) $c['admin1_code'] : null, 'a1k' => geo_name_key((string) $c['admin1_name']),
                'a2c' => (string) $c['admin2_code'] !== '' ? (string) $c['admin2_code'] : null, 'a2k' => geo_name_key((string) $c['admin2_name']),
            ];
        }
        usort($index, static fn (array $a, array $b): int => [$b['depth'], $a['sort'], $a['id']] <=> [$a['depth'], $b['sort'], $b['id']]);
    }
    return $index;
}

/**
 * The deepest chapter matching a place (a member's residence): the local
 * area (by code, else by name, also against the typed town), then the
 * state/region, then the country. Null when nothing matches.
 */
function chapter_match(?array $loc, ?array $index = null): ?int
{
    $cc = (string) ($loc['country_code'] ?? '');
    if ($cc === '') {
        return null;
    }
    $a1c = (string) ($loc['admin1_code'] ?? '') !== '' ? (string) $loc['admin1_code'] : null;
    $a1k = geo_name_key((string) ($loc['admin1_name'] ?? ''));
    $a2c = (string) ($loc['admin2_code'] ?? '') !== '' ? (string) $loc['admin2_code'] : null;
    $a2k = geo_name_key((string) ($loc['admin2_name'] ?? ''));
    $townK = geo_name_key((string) ($loc['locality'] ?? ''));
    foreach ($index ?? chapter_match_index() as $c) {
        if ($c['cc'] !== $cc) {
            continue;
        }
        if ($c['depth'] >= 2) {
            $same = $c['a1c'] !== null && $a1c !== null ? $c['a1c'] === $a1c : ($c['a1k'] !== '' && $c['a1k'] === $a1k);
            if (!$same) {
                continue;
            }
        }
        if ($c['depth'] === 3) {
            $same = $c['a2c'] !== null && $a2c !== null ? $c['a2c'] === $a2c : ($c['a2k'] !== '' && ($c['a2k'] === $a2k || $c['a2k'] === $townK));
            if (!$same) {
                continue;
            }
        }
        return $c['id'];
    }
    return null;
}

/** Work out one member's chapter now (after their address changed). Leaves an admin's choice alone. */
function member_chapter_refresh(int $memberId): void
{
    $m = q_one('SELECT id, chapter_id, chapter_override FROM members WHERE id = ?', [$memberId]);
    if ($m === null || ((int) $m['chapter_override'] === 1 && $m['chapter_id'] !== null)) {
        return;
    }
    $loc = q_one("SELECT * FROM member_locations WHERE member_id = ? AND slot = 'residence'", [$memberId]);
    $new = chapter_match($loc);
    if ($new !== ($m['chapter_id'] !== null ? (int) $m['chapter_id'] : null) || (int) $m['chapter_override'] === 1) {
        q('UPDATE members SET chapter_id = ?, chapter_override = 0 WHERE id = ?', [$new, $memberId]);
    }
}

/** An admin sets a member's chapter by hand (null = back to automatic). */
function member_chapter_set(int $memberId, ?int $chapterId): void
{
    if ($chapterId === null) {
        q('UPDATE members SET chapter_override = 0 WHERE id = ?', [$memberId]);
        member_chapter_refresh($memberId);
        return;
    }
    q('UPDATE members SET chapter_id = ?, chapter_override = 1 WHERE id = ?', [$chapterId, $memberId]);
}

/** A member's chapter row, or null. */
function member_chapter(array $member): ?array
{
    return isset($member['chapter_id']) && $member['chapter_id'] !== null ? chapter_find((int) $member['chapter_id']) : null;
}

// ---- Background recalculation ------------------------------------------------------------------

/** @return array{gen:int, done:int, cursor:int, requested_at:?string, finished_at:?string} */
function chapters_recalc_state(): array
{
    $s = (array) setting('chapters.recalc', []);
    return [
        'gen' => (int) ($s['gen'] ?? 0), 'done' => (int) ($s['done'] ?? 0), 'cursor' => (int) ($s['cursor'] ?? 0),
        'requested_at' => isset($s['requested_at']) ? (string) $s['requested_at'] : null,
        'finished_at' => isset($s['finished_at']) ? (string) $s['finished_at'] : null,
    ];
}

function chapters_recalc_pending(): bool
{
    $s = chapters_recalc_state();
    return $s['gen'] > $s['done'];
}

/** Change the recalculation state under a row lock (a request and a cron batch never overwrite each other). */
function chapters_recalc_update(callable $change): void
{
    // Review of H stage 3: inside a chapter save's transaction, INSERT IGNORE would take a shared lock that
    // the FOR UPDATE below then upgrades (a deadlock with a second save); ON DUPLICATE KEY UPDATE locks exclusively.
    q('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = `value`', ['chapters.recalc', '{}']);
    $body = static function () use ($change): void {
        $state = json_decode((string) q_val("SELECT `value` FROM settings WHERE `key` = 'chapters.recalc' FOR UPDATE"), true);
        $state = $change(is_array($state) ? $state : []);
        q("UPDATE settings SET `value` = ? WHERE `key` = 'chapters.recalc'", [json_encode((object) $state, JSON_THROW_ON_ERROR)]);
    };
    // A chapter save already runs in a transaction (content_save): the row lock is held until it commits.
    db()->inTransaction() ? $body() : db_tx($body);
    settings_all([]);
}

/** Ask for every member's chapter to be worked out again (from the first member). */
function chapters_recalc_request(): void
{
    chapters_recalc_update(static function (array $s): array {
        $s['gen'] = (int) ($s['gen'] ?? 0) + 1;
        $s['cursor'] = 0;
        $s['requested_at'] = utc_now();
        return $s;
    });
}

/**
 * Chapters were added, moved, published or removed: when the set of
 * published places changed, members are recalculated in the background.
 */
function chapters_changed(): bool
{
    chapters_reset();
    $sig = [];
    foreach (chapter_match_index() as $c) {
        $sig[] = [$c['id'], $c['cc'], $c['a1c'], $c['a1k'], $c['a2c'], $c['a2k'], $c['sort']];
    }
    usort($sig, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
    $hash = hash('sha256', json_encode($sig, JSON_THROW_ON_ERROR));
    // Members set to a chapter that is gone (or never set) also need a pass: a removed chapter changes the hash too.
    if ($hash === (string) setting('chapters.signature', '')) {
        return false;
    }
    setting_set('chapters.signature', $hash);
    chapters_recalc_request();
    return true;
}

/**
 * Recalculate the next batch of members. Returns [members changed, finished].
 * @return array{0:int,1:bool}
 */
function chapters_recalc_batch(int $limit = CHAPTER_RECALC_BATCH): array
{
    settings_all([]);
    $state = chapters_recalc_state();
    if ($state['gen'] <= $state['done']) {
        return [0, true];
    }
    $gen = $state['gen'];
    $rows = q_all(
        "SELECT m.id, m.chapter_id, m.chapter_override, l.country_code, l.admin1_code, l.admin1_name, l.admin2_code, l.admin2_name, l.locality
           FROM members m LEFT JOIN member_locations l ON l.member_id = m.id AND l.slot = 'residence'
          WHERE m.id > ? ORDER BY m.id LIMIT " . max(1, $limit),
        [$state['cursor']]
    );
    $index = chapter_match_index();
    $changed = 0;
    $last = $state['cursor'];
    foreach ($rows as $r) {
        $last = (int) $r['id'];
        if ((int) $r['chapter_override'] === 1 && $r['chapter_id'] !== null) {
            continue; // an admin's choice stays
        }
        $new = chapter_match($r['country_code'] !== null ? $r : null, $index);
        $old = $r['chapter_id'] !== null ? (int) $r['chapter_id'] : null;
        if ($new !== $old || (int) $r['chapter_override'] === 1) {
            // chapter_override = 0 in the WHERE: an override set meanwhile is never undone.
            $changed += q('UPDATE members SET chapter_id = ?, chapter_override = 0 WHERE id = ? AND (chapter_override = 0 OR chapter_id IS NULL)', [$new, $last])->rowCount();
        }
    }
    $finished = count($rows) < $limit;
    chapters_recalc_update(static function (array $s) use ($gen, $last, $finished): array {
        if ((int) ($s['gen'] ?? 0) !== $gen) {
            return $s; // a newer request restarted from the beginning
        }
        $s['cursor'] = $last;
        if ($finished) {
            $s['done'] = $gen;
            $s['finished_at'] = utc_now();
        }
        return $s;
    });
    return [$changed, $finished];
}

/** Cron: recalculate members' chapters in batches for up to 20 seconds a run. */
function cron_chapters_recalc(): string
{
    $start = microtime(true);
    $changed = 0;
    do {
        [$n, $finished] = chapters_recalc_batch();
        $changed += $n;
    } while (!$finished && microtime(true) - $start < CHAPTER_RECALC_SECONDS);
    return $changed . ' member chapter(s) updated' . ($finished ? '' : ', more next run');
}

// ---- Public content ------------------------------------------------------------------------

/** Members counted in a chapter and the chapters below it (active members only). */
function chapter_member_count(array $ids): int
{
    if ($ids === []) {
        return 0;
    }
    return (int) q_val("SELECT COUNT(*) FROM members m JOIN users u ON u.id = m.user_id WHERE u.role = 'member' AND u.status = 'active' AND m.chapter_id IN (" . db_placeholders(count($ids)) . ')', $ids);
}

/**
 * Newest public posts of chapters (ids; [] = any chapter), then, when
 * $withGlobal, global posts to fill the list.
 * @return list<array>
 */
function chapter_posts(array $ids, ?array $viewer, int $limit, bool $withGlobal = false, bool $anyChapter = false): array
{
    $base = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug, c.base FROM posts p JOIN categories c ON c.id = p.category_id WHERE '
        . published_sql('p') . ' AND ' . visibility_sql('p', $viewer);
    $order = ' ORDER BY p.publish_at DESC, p.id DESC LIMIT ';
    if ($anyChapter) {
        // G6: every chapter's news: the visitor's chosen country first.
        [$first, $firstParams] = country_first_sql('p.chapter_id');
        $rows = q_all($base . ' AND p.chapter_id IS NOT NULL ORDER BY ' . $first . 'p.publish_at DESC, p.id DESC LIMIT ' . $limit, $firstParams);
    } else {
        $rows = $ids !== [] ? q_all($base . ' AND p.chapter_id IN (' . db_placeholders(count($ids)) . ')' . $order . $limit, $ids) : [];
    }
    if ($withGlobal && count($rows) < $limit) {
        $rows = array_merge($rows, q_all($base . ' AND p.chapter_id IS NULL' . $order . ($limit - count($rows))));
    }
    return $rows;
}

/** Upcoming public events of chapters, then global ones when asked. @return list<array> */
function chapter_events(array $ids, ?array $viewer, int $limit, bool $withGlobal = false, bool $anyChapter = false): array
{
    [$cond, $params] = event_when_sql('upcoming', new DateTimeImmutable('now', utc()), site_tz());
    $base = 'SELECT e.* FROM events e WHERE ' . published_sql('e') . ' AND ' . visibility_sql('e', $viewer) . ' AND ' . $cond;
    $order = ' ORDER BY e.start_at LIMIT ';
    if ($anyChapter) {
        [$first, $firstParams] = country_first_sql('e.chapter_id');
        $rows = q_all($base . ' AND e.chapter_id IS NOT NULL ORDER BY ' . $first . 'e.start_at LIMIT ' . $limit, array_merge($params, $firstParams));
    } else {
        $rows = $ids !== [] ? q_all($base . ' AND e.chapter_id IN (' . db_placeholders(count($ids)) . ')' . $order . $limit, array_merge($params, $ids)) : [];
    }
    if ($withGlobal && count($rows) < $limit) {
        $rows = array_merge($rows, q_all($base . ' AND e.chapter_id IS NULL' . $order . ($limit - count($rows)), $params));
    }
    return $rows;
}

/** Current, published leaders tagged to a chapter (with their group slug for the link). @return list<array> */
function chapter_leaders(int $id): array
{
    return q_all(
        'SELECT l.*, g.slug AS group_slug FROM leaders l JOIN leader_groups g ON g.id = l.group_id
          WHERE l.chapter_id = ? AND ' . published_sql('l') . ' AND (l.term_end IS NULL OR l.term_end >= CURDATE()) ORDER BY l.sort, l.name',
        [$id]
    );
}

/** Contact details a chapter can show or hide on the public site: flag => [columns, shown by default]. */
const CHAPTER_PUBLIC_DETAILS = [
    'coordinator' => [['contact_person', 'coordinator_leader_id'], true],
    'email' => [['email'], true],
    'phone' => [['phone'], true],
    'meeting' => [['meeting_venue'], true],
    'address' => [['address'], false],
];

/**
 * A chapter row as the public may see it: details the owner chose to hide are
 * blanked. Use it for every public listing and page; the contact form still
 * sends to the stored email, so a hidden email can be written to but not read.
 */
function chapter_public(array $c): array
{
    foreach (CHAPTER_PUBLIC_DETAILS as $flag => [$cols, $default]) {
        $shown = (int) ($c['show_' . $flag] ?? ($default ? 1 : 0)) === 1;
        if (!$shown) {
            foreach ($cols as $col) {
                $c[$col] = $col === 'coordinator_leader_id' ? null : '';
            }
        }
    }
    return $c;
}

/** The coordinator: a leader (with a link) or the typed name. @return array{name:string, url:?string, leader:?array} */
function chapter_coordinator(array $c): array
{
    if ($c['coordinator_leader_id'] !== null) {
        $l = q_one('SELECT l.*, g.slug AS group_slug FROM leaders l JOIN leader_groups g ON g.id = l.group_id WHERE l.id = ?', [(int) $c['coordinator_leader_id']]);
        if ($l !== null) {
            $published = q_val('SELECT 1 FROM leaders WHERE id = ? AND ' . published_sql(), [(int) $l['id']]) !== null;
            return ['name' => (string) $l['name'], 'url' => $published ? '/leaders/' . $l['group_slug'] . '/' . $l['slug'] : null, 'leader' => $l];
        }
    }
    return ['name' => trim((string) $c['contact_person']), 'url' => null, 'leader' => null];
}

/**
 * The ?chapter= filter of the news and events lists: a published chapter and
 * the ids it covers (itself and its published local chapters), or null.
 * @return array{0:array,1:list<int>}|null
 */
function chapter_filter(string $slug): ?array
{
    if ($slug === '' || !feature_on('branches')) {
        return null;
    }
    $c = chapter_by_slug($slug);
    return $c === null ? null : [$c, chapter_descendant_ids((int) $c['id'], true)];
}

/** Chapters offered in a list filter: published ones that have content of a kind. @return array<string,string> slug => name */
function chapter_filter_options(string $table): array
{
    if (!feature_on('branches') || !in_array($table, ['posts', 'events'], true)) {
        return [];
    }
    $used = array_map('intval', array_column(q_all('SELECT DISTINCT chapter_id FROM ' . db_ident($table) . ' WHERE chapter_id IS NOT NULL AND ' . published_sql()), 'chapter_id'));
    $out = [];
    foreach (chapter_tree() as [$c, $depth]) {
        if (!chapter_is_published($c)) {
            continue;
        }
        // A chapter is offered when it or one of its local chapters has content.
        if (array_intersect(chapter_descendant_ids((int) $c['id'], true), $used) !== []) {
            $out[(string) $c['slug']] = str_repeat('— ', $depth) . $c['name'];
        }
    }
    return $out;
}

/**
 * Published chapters for /chapters and the Chapters section, grouped by
 * country (chapters without a place last), each group in tree order.
 * @return array<string, array{label:string, rows:list<array>}>
 */
/** The chapter's country code, or its nearest ancestor's when it has no place of its own ('' = none). */
function chapter_country_code(array $c): string
{
    if ((string) ($c['country_code'] ?? '') !== '') {
        return (string) $c['country_code'];
    }
    foreach (chapter_ancestors($c) as $a) {
        if ((string) ($a['country_code'] ?? '') !== '') {
            return (string) $a['country_code'];
        }
    }
    return '';
}

function chapters_by_country(string $q = '', string $country = '', string $level = ''): array
{
    $q = geo_name_key($q, false);
    $groups = [];
    foreach (chapter_tree() as [$c, $depth]) {
        if (!chapter_is_published($c)) {
            continue;
        }
        // G8: a chapter with no place of its own is listed under its nearest ancestor's country.
        $cc = chapter_country_code($c);
        if ($country !== '' && $cc !== $country) {
            continue;
        }
        if ($level !== '' && $c['level'] !== $level) {
            continue;
        }
        if ($q !== '' && !str_contains(geo_name_key($c['name'] . ' ' . chapter_place_label($c) . ' ' . (string) $c['meeting_venue'], false), $q)) {
            continue;
        }
        $key = $cc !== '' ? $cc : '~';
        $groups[$key] ??= ['label' => $cc !== '' ? (geo_country_name($cc) ?: (string) $c['country_name']) : 'Other ' . chapter_word(true, true), 'rows' => []];
        $groups[$key]['rows'][] = $c;
    }
    uksort($groups, static fn (string $a, string $b): int => $a === '~' ? 1 : ($b === '~' ? -1 : strcasecmp($groups[$a]['label'], $groups[$b]['label'])));
    return $groups;
}

// ---- Currency (G9, decision DG8) ---------------------------------------------------------------

/** The national chapter a chapter belongs to (itself when national), or null. */
function chapter_national(?int $chapterId): ?array
{
    $c = $chapterId !== null ? chapter_find($chapterId) : null;
    if ($c === null) {
        return null;
    }
    foreach ([$c, ...chapter_ancestors($c)] as $a) {
        if ($a['level'] === 'national') {
            return $a;
        }
    }
    return null;
}

/** A currency code as stored on a national chapter, when valid (else null: the site's). */
function chapter_own_currency(array $c): ?string
{
    $code = strtoupper(trim((string) ($c['currency'] ?? '')));
    return $c['level'] === 'national' && $code !== '' && isset(currency_table()[$code]) ? $code : null;
}

/**
 * The currency a chapter prices in: its national chapter's currency (a
 * national chapter's own), else the site currency. Null = no chapter = the site's.
 */
function chapter_currency(?int $chapterId): string
{
    $n = chapter_national($chapterId);
    return ($n !== null ? chapter_own_currency($n) : null) ?? site_currency();
}

/** The currency a chapter row would have (level, parent_id, currency as saved). */
function chapter_currency_of(array $row): string
{
    if (($row['level'] ?? 'local') === 'national') {
        return chapter_own_currency($row) ?? site_currency();
    }
    return isset($row['parent_id']) && $row['parent_id'] !== null ? chapter_currency((int) $row['parent_id']) : site_currency();
}

/**
 * Locked once anything was priced in the chapter's currency: a payment item
 * (charges belong to items) or a payment record of the chapter or of any
 * chapter below it.
 */
function chapter_currency_locked(int $chapterId): bool
{
    $ids = chapter_descendant_ids($chapterId);
    if ($ids === []) {
        return false;
    }
    $in = db_placeholders(count($ids));
    return q_val("SELECT 1 FROM payment_items WHERE chapter_id IN ($in) LIMIT 1", $ids) !== null
        || q_val("SELECT 1 FROM payments WHERE chapter_id IN ($in) LIMIT 1", $ids) !== null;
}

/** Currency choices for a national chapter's form: "" = the site's. @return array<string,string> */
function chapter_currency_options(): array
{
    return ['' => 'The site’s currency (' . site_currency() . ')'] + currency_options();
}

/** The currency field is shown for national chapters to unscoped admins (chapter admins cannot change it). */
function chapter_currency_field_shown(array $values): bool
{
    return ($values['level'] ?? '') === 'national' && !admin_is_scoped();
}

/**
 * Validation for the currency (part of chapter_validate): set only on
 * national chapters, by unscoped admins; refused when the chapter's
 * currency (or, after a move or level change, its effective currency)
 * would change while it is locked.
 */
function chapter_validate_currency(array $data, array $input, array &$errors, ?array $existing): array
{
    if (!admin_is_scoped() && array_key_exists('currency', $input)) {
        $code = strtoupper(trim(is_string($input['currency']) ? $input['currency'] : ''));
        if ($code === '') {
            $data['currency'] = null;
        } elseif (!isset(currency_table()[$code])) {
            $errors['currency'] = 'Choose a currency from the list.';
        } else {
            $data['currency'] = $code;
        }
    }
    if (($data['level'] ?? 'local') !== 'national') {
        $data['currency'] = null; // state and local chapters use their national chapter's currency
    }
    if ($existing === null || isset($errors['currency'])) {
        return $data;
    }
    $after = chapter_currency_of([
        'level' => $data['level'] ?? $existing['level'],
        'parent_id' => array_key_exists('parent_id', $data) ? $data['parent_id'] : $existing['parent_id'],
        'currency' => array_key_exists('currency', $data) ? $data['currency'] : ($existing['currency'] ?? null),
    ]);
    if ($after !== chapter_currency((int) $existing['id']) && chapter_currency_locked((int) $existing['id'])) {
        $own = array_key_exists('currency', $data) && ($data['currency'] ?? null) !== ($existing['currency'] ?? null);
        $key = $own ? 'currency' : (($data['level'] ?? $existing['level']) !== $existing['level'] ? 'level' : 'parent_id');
        $errors[$key] = 'This would change the currency of this ' . chapter_word(false, true) . ' (' . chapter_currency((int) $existing['id']) . ' to ' . $after
            . '), which is locked: payment items or payments already use it.';
    }
    return $data;
}

/** before_delete hook: a chapter whose (non-site) currency is in use cannot be removed. */
function chapter_before_delete(int $id): void
{
    $word = chapter_word(false, true);
    if (chapter_currency($id) !== site_currency() && chapter_currency_locked($id)) {
        throw new DomainException('This ' . $word . ' cannot be deleted: payment items or payments use its currency (' . chapter_currency($id) . ').');
    }
    if (($problem = chapter_delete_problem($id)) !== null) {
        throw new DomainException($problem);
    }
}

/**
 * Security review H1/M2: why a chapter cannot be deleted (null = it can).
 * Refused while an admin is limited to it or to a chapter below it (their
 * scope would change under them), while it has payment items or payment
 * records (whatever their currency: they must keep their chapter), and, for
 * a top-level chapter, while content is tagged to it (it has no parent to
 * take the content over). Below a parent, content moves up instead
 * (chapter_on_delete()).
 */
function chapter_delete_problem(int $id): ?string
{
    $word = chapter_word(false, true);
    $tree = chapter_descendant_ids($id);
    if ($tree === []) {
        return null;
    }
    $in = db_placeholders(count($tree));
    $admins = q_all("SELECT DISTINCT u.display_name, u.email FROM admin_chapters ac JOIN users u ON u.id = ac.user_id WHERE ac.chapter_id IN ($in) ORDER BY u.display_name", $tree);
    if ($admins !== []) {
        $names = implode(', ', array_map(static fn (array $a): string => $a['display_name'] . ' (' . $a['email'] . ')', $admins));
        return 'This ' . $word . ' cannot be deleted: ' . $names . (count($admins) === 1 ? ' is' : ' are') . ' limited to it or to a ' . $word
            . ' below it. A super admin must change their ' . chapter_word(true, true) . ' in Users and roles first.';
    }
    $items = (int) q_val("SELECT COUNT(*) FROM payment_items WHERE chapter_id = ? OR (applies_to = 'chapter' AND applies_value = ?)", [$id, (string) $id]);
    $records = (int) q_val('SELECT COUNT(*) FROM payments WHERE chapter_id = ?', [$id]);
    if ($items + $records > 0) {
        return 'This ' . $word . ' cannot be deleted: it has ' . implode(' and ', array_filter([
            $items > 0 ? pluralise($items, 'payment item') : '', $records > 0 ? pluralise($records, 'payment record') : '',
        ])) . ', which must keep their ' . $word . '.';
    }
    $c = chapter_find($id);
    if ($c !== null && $c['parent_id'] === null) {
        $counts = chapter_tagged_counts($id);
        if ($counts !== []) {
            return 'This ' . $word . ' cannot be deleted: ' . implode(', ', $counts) . ' belong to it and it has no parent to take them over. Move or delete them first.';
        }
    }
    return null;
}

/** Tables whose rows carry a chapter_id that moves to the parent when a chapter is deleted => label. */
const CHAPTER_TAGGED_TABLES = ['posts' => 'post', 'events' => 'event', 'albums' => 'album', 'downloads' => 'download', 'leaders' => 'leader', 'contact_messages' => 'inbox message', 'campaigns' => 'campaign'];

/** "3 posts", "1 inbox message"... tagged to exactly this chapter. @return list<string> */
function chapter_tagged_counts(int $id): array
{
    $out = [];
    foreach (CHAPTER_TAGGED_TABLES as $table => $label) {
        $n = (int) q_val('SELECT COUNT(*) FROM ' . db_ident($table) . ' WHERE chapter_id = ?', [$id]);
        if ($n > 0) {
            $out[] = pluralise($n, $label);
        }
    }
    return $out;
}

/**
 * In the delete transaction (security review M2): a chapter's content and its
 * local chapters move up to its parent, so nothing it owned becomes global.
 * (A top-level chapter with content was refused by chapter_delete_problem().)
 */
function chapter_on_delete(int $id): void
{
    $parent = q_val('SELECT parent_id FROM branches WHERE id = ? FOR UPDATE', [$id]);
    if ($parent === null) {
        return;
    }
    foreach (array_keys(CHAPTER_TAGGED_TABLES) as $table) {
        q('UPDATE ' . db_ident($table) . ' SET chapter_id = ? WHERE chapter_id = ?', [(int) $parent, $id]);
    }
    q('UPDATE branches SET parent_id = ? WHERE parent_id = ?', [(int) $parent, $id]);
}

/** The currency of a member's charges and payments: their chapter's. */
function member_currency(int $memberId): string
{
    $cid = q_val('SELECT chapter_id FROM members WHERE id = ?', [$memberId]);
    return chapter_currency($cid !== null ? (int) $cid : null);
}
