<?php
declare(strict_types=1);

/*
 * Addendum I2: redirects. Looked up only when a page would answer 404
 * (public/index.php), so a redirect can never hide a page that exists.
 */

/** Paths a redirect never starts from: screens and endpoints, not pages. */
const REDIRECT_CLOSED = '#^/(admin|account|login|logout|api|install|impersonation|webhooks|reset|media|assets)(/|\?|$)#';
/** Lines accepted in one paste. */
const REDIRECT_MAX_LINES = 1000;

/**
 * A source address as stored: path plus optional query string, without a
 * trailing slash. Accepts a full address of this site. Null when unusable.
 */
function redirect_from_normalise(string $from): ?string
{
    $from = trim($from);
    $base = base_url('');
    if ($base !== '' && stripos($from, $base . '/') === 0) {
        $from = substr($from, strlen($base));
    }
    $from = (string) strtok($from, '#');
    if ($from === '' || $from[0] !== '/' || str_starts_with($from, '//') || preg_match('/[\x00-\x20\x7F\\\\]/', $from) || strlen($from) > 400) {
        return null;
    }
    [$path, $query] = explode('?', $from, 2) + [1 => ''];
    $path = \Core\Router::normalise(rawurldecode($path));
    if ($path === '/' && $query === '' || !mb_check_encoding($path, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $path)) {
        return null;
    }
    $full = $path . ($query !== '' ? '?' . $query : '');
    return strlen($full) > 400 || preg_match(REDIRECT_CLOSED, $full) ? null : $full;
}

/** A target: a path on this site, or an https:// address. Null when unusable. */
function redirect_to_normalise(string $to): ?string
{
    $to = trim($to);
    $base = base_url('');
    if ($base !== '' && ($to === $base || stripos($to, $base . '/') === 0)) {
        $to = substr($to, strlen($base)) ?: '/';
    }
    if ($to === '' || strlen($to) > 500 || preg_match('/[\x00-\x20\x7F\\\\<>"]/', $to)) {
        return null;
    }
    if ($to[0] === '/') {
        return str_starts_with($to, '//') ? null : $to;
    }
    $p = parse_url($to);
    return is_array($p) && strtolower($p['scheme'] ?? '') === 'https' && ($p['host'] ?? '') !== '' && !isset($p['user']) && !isset($p['pass']) ? $to : null;
}

function redirect_find(string $from): ?array
{
    return q_one('SELECT * FROM redirects WHERE from_hash = ?', [hash('sha256', $from)]);
}

/**
 * Save one redirect. Redirects that pointed at $from go straight to $to, and a
 * redirect starting at $to goes away (that address is in use now), so there
 * are no chains and no loops. Returns a problem for the form, or null.
 */
function redirect_save(string $from, string $to, int $code = 301, bool $auto = false, ?int $userId = null): ?string
{
    $f = redirect_from_normalise($from);
    if ($f === null) {
        return 'The old address must start with / and cannot be the home page or an admin, login or account page.';
    }
    $t = redirect_to_normalise($to);
    if ($t === null) {
        return 'The new address must start with / or https://.';
    }
    // Follow where the target already leads, so a visitor is sent once.
    $local = redirect_from_normalise($t);
    if ($local !== null && !$auto && ($onward = redirect_find($local) ?? redirect_find((string) strtok($local, '?'))) !== null) {
        $t = (string) $onward['to_path'];
        $local = redirect_from_normalise($t);
    }
    // A query is ignored when nothing matches it exactly, so /old -> /old?x would go round and round.
    if ($local !== null && strtok($local, '?') === strtok($f, '?') && ($local === $f || !str_contains($f, '?'))) {
        return 'The old and the new address are the same, or lead back to each other.';
    }
    db_tx(static function () use ($f, $t, $local, $code, $auto, $userId): void {
        if ($local !== null) {
            q('DELETE FROM redirects WHERE from_hash = ?', [hash('sha256', $local)]);
        }
        q('UPDATE redirects SET to_path = ? WHERE to_path = ?', [$t, $f]);
        q('INSERT INTO redirects (from_path, from_hash, to_path, code, is_auto, created_by) VALUES (?, ?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE to_path = VALUES(to_path), code = VALUES(code), is_auto = VALUES(is_auto), created_by = VALUES(created_by)',
            [$f, hash('sha256', $f), $t, $code === 302 ? 302 : 301, $auto ? 1 : 0, $userId]);
    });
    return null;
}

/** Where a request that found nothing should go: [target, code], or null. Counts the visit. */
function redirect_for_request(string $uri): ?array
{
    $q = (string) parse_url($uri, PHP_URL_QUERY);
    $path = (string) strtok($uri, '?#');
    $tries = [];
    if ($q !== '') {
        $tries[] = redirect_from_normalise($path . '?' . $q);
    }
    $tries[] = redirect_from_normalise($path);
    foreach (array_unique(array_filter($tries)) as $from) {
        try {
            $r = redirect_find($from);
        } catch (PDOException) {
            return null; // new files, but the database is not updated yet: an ordinary 404
        }
        if ($r !== null) {
            if (redirect_from_normalise((string) $r['to_path']) === ($tries[0] ?? null)) {
                return null; // it leads back to this very address
            }
            q('UPDATE redirects SET hits = hits + 1, last_hit_at = UTC_TIMESTAMP() WHERE id = ?', [$r['id']]);
            return [(string) $r['to_path'], (int) $r['code']];
        }
    }
    return null;
}

/** Could visitors have seen this item at its own address? */
function redirect_was_public(array $row): bool
{
    if (array_key_exists('status', $row) && !in_array($row['status'], ['published', 'scheduled', 'active'], true)) {
        return false;
    }
    return empty($row['publish_at']) || $row['publish_at'] <= utc_now();
}

/** An item's own page. A group is shown on /groups, but a listed one has a page too. */
function redirect_item_url(string $item, array $row): string
{
    return $item === 'group' ? '/groups/' . $row['slug'] : content_public_url($item, $row);
}

/**
 * After an item was saved: when its public address changed, send the old one to
 * the new one, and forget a redirect that starts where the item is now. The
 * item is saved already, so a problem here is logged and never shown.
 */
function redirect_after_save(array $type, ?array $before, int $id, ?int $userId): void
{
    try {
        $after = q_one('SELECT * FROM ' . db_ident($type['table']) . ' WHERE id = ?', [$id]);
        if ($after === null || !isset($after['slug']) || !redirect_was_public($after)) { // a draft's new address is nobody's business yet
            return;
        }
        $old = $before !== null && redirect_was_public($before) ? (string) ($before['_url'] ?? '') : '';
        redirect_moved((string) $type['item'], $old, redirect_item_url((string) $type['item'], $after), $id, $userId);
    } catch (Throwable $e) {
        error_log('redirects: ' . $e->getMessage());
    }
}

/** Something public is at $new now, and was at $old ('' when nobody could see it). */
function redirect_moved(string $item, string $old, string $new, int $id, ?int $userId): void
{
    // Addresses inside a shared page (/faq#faq-3) have no page of their own.
    if (strpbrk($old . $new, '#?') !== false || $new === '/') {
        return;
    }
    q('DELETE FROM redirects WHERE from_hash = ?', [hash('sha256', $new)]);
    if ($old === '' || $old === $new || $old === '/') {
        return;
    }
    redirect_save($old, $new, 301, true, $userId);
    // What hangs on the address moved too: feeds, calendar files, a podcast show's episodes, a leader group's people.
    $below = match ($item) {
        'podcast_show' => ['/feed.xml', ...array_map(static fn (array $c): string => '/' . $c['slug'], q_all('SELECT slug FROM podcast_episodes WHERE show_id = ?', [$id]))],
        'leader_group' => array_map(static fn (array $c): string => '/' . $c['slug'], q_all('SELECT slug FROM leaders WHERE group_id = ?', [$id])),
        'author' => ['/feed.xml'],
        'event' => ['.ics'],
        default => [],
    };
    foreach ($below as $tail) {
        redirect_save($old . $tail, $new . $tail, 301, true, $userId);
    }
}
/**
 * Many at once: "old new" per line, separated by spaces, a tab, a comma or "->".
 * @return array{saved:int, problems:list<string>}
 */
function redirect_import(string $text, int $code, ?int $userId): array
{
    $saved = 0;
    $problems = [];
    $lines = preg_split('/\R/', $text) ?: [];
    foreach (array_slice($lines, 0, REDIRECT_MAX_LINES) as $n => $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $parts = preg_split('/\s*(?:->|,|\s)\s*/', $line, 2, PREG_SPLIT_NO_EMPTY) ?: [];
        $problem = count($parts) === 2 ? redirect_save($parts[0], $parts[1], $code, false, $userId) : 'Write the old address, a space, then the new one.';
        $problem === null ? $saved++ : $problems[] = 'Line ' . ($n + 1) . ': ' . $problem;
    }
    if (count($lines) > REDIRECT_MAX_LINES) {
        $problems[] = 'Only the first ' . REDIRECT_MAX_LINES . ' lines were read.';
    }
    return ['saved' => $saved, 'problems' => $problems];
}
