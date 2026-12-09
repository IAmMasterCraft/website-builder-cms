<?php
declare(strict_types=1);

/*
 * Addendum E5: demo content bookkeeping. Loading a demo takes a snapshot of
 * every table first (the highest id, or the primary keys of tables without
 * an id) and of the settings; afterwards every new row is recorded in
 * demo_rows and every changed setting in demo_settings. "Remove all demo
 * content" deletes those rows (media files with them) and puts the settings
 * back, and nothing else:
 *   - a demo row that the owner's own content still points at (a foreign key,
 *     a comment or like, a menu item, an image in a page) is kept, together
 *     with the demo rows it needs, and stays labelled as a sample;
 *   - a setting the owner has changed since is left as it is.
 * Logs and history (audit log, mail queue, page revisions...) follow their
 * parent rows and never keep demo content alive.
 */

/** Tables that are never recorded: logs, counters and the bookkeeping itself. */
const DEMO_UNTRACKED = [
    'schema_migrations', 'settings', 'demo_rows', 'demo_settings', 'audit_log', 'rate_hits', 'login_attempts', 'email_queue',
    'email_events', 'impersonations', 'user_tokens', 'password_resets', 'number_sequences', 'receipt_sequences', 'issued_numbers',
    'email_token_secrets', 'reader_requests',
];

/** Rows here never keep a demo row: they are logs or history that follow their parent. */
const DEMO_DEPENDENT = [
    'audit_log', 'rate_hits', 'login_attempts', 'email_queue', 'email_events', 'impersonations', 'user_tokens', 'password_resets',
    'campaign_recipients', 'notice_reads', 'birthday_sends', 'booking_admin_notices', 'payment_admin_notices', 'page_revisions',
];

/** @return array<string,list<string>> table => primary key columns (tables without one are left out) */
function demo_tables(): array
{
    $out = [];
    foreach (q_all("SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY TABLE_NAME, ORDINAL_POSITION") as $r) {
        $out[(string) $r['t']][] = (string) $r['c'];
    }
    return $out;
}

/** @return list<array{0:string,1:string,2:string,3:string}> [child table, child column, parent table, delete rule] (parents keyed by id) */
function demo_foreign_keys(): array
{
    $out = [];
    foreach (q_all("SELECT k.TABLE_NAME AS t, k.COLUMN_NAME AS c, k.REFERENCED_TABLE_NAME AS p, r.DELETE_RULE AS d FROM information_schema.KEY_COLUMN_USAGE k
        JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
        WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL AND k.REFERENCED_COLUMN_NAME = 'id'") as $r) {
        $out[] = [(string) $r['t'], (string) $r['c'], (string) $r['p'], (string) $r['d']];
    }
    return $out;
}

/** Row key of a row: its id, or its primary key values as a JSON array. */
function demo_row_key(array $row, array $pk): string
{
    if ($pk === ['id']) {
        return (string) (int) $row['id'];
    }
    return json_encode(array_map(static fn (string $c): string => (string) $row[$c], $pk), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}

/** @return list<string> every row key of a table without an id */
function demo_pk_keys(string $table, array $pk): array
{
    $cols = implode(', ', array_map('db_ident', $pk));
    return array_map(static fn (array $r): string => demo_row_key($r, $pk), q_all("SELECT $cols FROM " . db_ident($table)));
}

/** State before a demo is loaded. */
function demo_snapshot(): array
{
    $snap = ['tables' => [], 'settings' => []];
    foreach (demo_tables() as $t => $pk) {
        if (in_array($t, DEMO_UNTRACKED, true)) {
            continue;
        }
        $snap['tables'][$t] = $pk === ['id']
            ? (int) q_val('SELECT COALESCE(MAX(id), 0) FROM ' . db_ident($t))
            : array_fill_keys(demo_pk_keys($t, $pk), true);
    }
    foreach (q_all('SELECT `key`, `value` FROM settings') as $r) {
        $snap['settings'][(string) $r['key']] = $r['value'];
    }
    return $snap;
}

/** Record what was created since the snapshot; demo rows of tables with is_sample are flagged. */
function demo_record(array $snap, string $kind): int
{
    $tables = demo_tables();
    $n = 0;
    foreach ($snap['tables'] as $t => $before) {
        $pk = $tables[$t] ?? null;
        if ($pk === null) {
            continue;
        }
        $keys = is_int($before)
            ? array_map('strval', array_column(q_all('SELECT id FROM ' . db_ident($t) . ' WHERE id > ? ORDER BY id', [$before]), 'id'))
            : array_values(array_filter(demo_pk_keys($t, $pk), static fn (string $k): bool => !isset($before[$k])));
        foreach (array_chunk($keys, 200) as $chunk) {
            $rows = [];
            $params = [];
            foreach ($chunk as $k) {
                $rows[] = '(?, ?, ?)';
                array_push($params, $t, $k, $kind);
            }
            q('INSERT IGNORE INTO demo_rows (table_name, row_key, kind) VALUES ' . implode(', ', $rows), $params);
            if (is_int($before) && q_val("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'is_sample'", [$t]) !== null) {
                q('UPDATE ' . db_ident($t) . ' SET is_sample = 1 WHERE id IN (' . db_placeholders(count($chunk)) . ')', array_map('intval', $chunk));
            }
        }
        $n += count($keys);
    }
    foreach (q_all('SELECT `key`, `value` FROM settings') as $r) {
        $key = (string) $r['key'];
        $had = array_key_exists($key, $snap['settings']);
        if ($had && $snap['settings'][$key] === $r['value']) {
            continue;
        }
        // A second demo load keeps the value from before the first one.
        q('INSERT IGNORE INTO demo_settings (setting_key, had_before, before_value, demo_value) VALUES (?, ?, ?, ?)', [$key, $had ? 1 : 0, $had ? $snap['settings'][$key] : null, $r['value']]);
        q('UPDATE demo_settings SET demo_value = ? WHERE setting_key = ?', [$r['value'], $key]);
    }
    demo_row(null, 0, true);
    return $n;
}

/** Run a demo loader and record everything it created, even when it stops half way. */
function demo_tracked(string $kind, callable $load): void
{
    $snap = demo_snapshot();
    try {
        $load();
    } finally {
        demo_record($snap, $kind);
        settings_all([]);
    }
}

/** Is this row demo content? Pass $table null to forget the cache. */
function demo_row(?string $table, int $id, bool $reset = false): bool
{
    static $cache = [];
    if ($reset || $table === null) {
        $cache = [];
        return false;
    }
    if (!isset($cache[$table])) {
        try {
            $cache[$table] = array_fill_keys(array_column(q_all('SELECT row_key FROM demo_rows WHERE table_name = ?', [$table]), 'row_key'), true);
        } catch (PDOException) {
            $cache[$table] = []; // before migration 030
        }
    }
    return isset($cache[$table][(string) $id]);
}

/** @return array<string,int> table => number of demo rows still on the site */
function demo_counts(): array
{
    $out = [];
    try {
        foreach (q_all('SELECT table_name, COUNT(*) AS n FROM demo_rows GROUP BY table_name ORDER BY table_name') as $r) {
            $out[(string) $r['table_name']] = (int) $r['n'];
        }
    } catch (PDOException) {
        return [];
    }
    return $out;
}

function demo_present(): bool
{
    return demo_counts() !== [];
}

/** The kind of the demo that was loaded, or null. */
function demo_loaded_kind(): ?string
{
    try {
        $k = q_val('SELECT kind FROM demo_rows ORDER BY created_at LIMIT 1');
    } catch (PDOException) {
        return null;
    }
    return $k === null ? null : (string) $k;
}

/**
 * Demo rows to keep because the owner's content still uses them.
 * @param array<string,array<string,true>> $demo table => row keys
 * @return array<string,array<string,true>>
 */
function demo_rows_in_use(array $demo, array $tables): array
{
    $keep = [];
    // A row counts as the owner's when it is not demo content, or is demo content being kept.
    $live = static function (string $t, string $k) use ($demo, &$keep): bool {
        return !isset($demo[$t][$k]) || isset($keep[$t][$k]);
    };
    $fks = demo_foreign_keys();
    do {
        $changed = false;
        $mark = static function (string $t, string $k) use (&$keep, &$changed, $demo): void {
            if (isset($demo[$t][$k]) && !isset($keep[$t][$k])) {
                $keep[$t][$k] = true;
                $changed = true;
            }
        };
        foreach ($fks as [$child, $col, $parent]) {
            if (!isset($demo[$parent]) || in_array($child, DEMO_DEPENDENT, true) || !isset($tables[$child])) {
                continue;
            }
            $pk = $tables[$child];
            $cols = implode(', ', array_map('db_ident', array_unique([...$pk, $col])));
            foreach (array_chunk(array_map('intval', array_keys($demo[$parent])), 500) as $ids) {
                $rows = q_all("SELECT $cols FROM " . db_ident($child) . ' WHERE ' . db_ident($col) . ' IN (' . db_placeholders(count($ids)) . ')', $ids);
                foreach ($rows as $r) {
                    $ck = demo_row_key($r, $pk);
                    if ($child === $parent && (string) $r[$col] === $ck) {
                        continue;
                    }
                    if ($live($child, $ck)) {
                        $mark($parent, (string) (int) $r[$col]);
                    }
                }
            }
        }
        // Comments and likes on demo items, and menu items pointing at demo pages or items.
        foreach (engagement_items() as $type => [$itemTable]) {
            if (!isset($demo[$itemTable])) {
                continue;
            }
            foreach (['comments', 'likes'] as $t) {
                foreach (q_all('SELECT id, item_id FROM ' . db_ident($t) . ' WHERE item_type = ?', [$type]) as $r) {
                    if ($live($t, (string) (int) $r['id'])) {
                        $mark($itemTable, (string) (int) $r['item_id']);
                    }
                }
            }
        }
        foreach (q_all("SELECT id, target_type, target_ref, target_id FROM menu_items WHERE target_type IN ('page', 'item') AND target_id IS NOT NULL") as $r) {
            $t = $r['target_type'] === 'page' ? 'pages' : (menu_item_types()[(string) $r['target_ref']][0] ?? '');
            if ($t !== '' && $live('menu_items', (string) (int) $r['id'])) {
                $mark($t, (string) (int) $r['target_id']);
            }
        }
        // Media used outside foreign keys: page sections, rich text, settings.
        foreach (array_map('strval', array_keys($demo['media'] ?? [])) as $mk) {
            if (isset($keep['media'][$mk])) {
                continue;
            }
            foreach (media_references((int) $mk) as $ref) {
                $t = (string) ($ref['table'] ?? '');
                if (str_starts_with($t, 'settings:')) {
                    if (!demo_setting_is_demo(substr($t, 9))) {
                        $mark('media', $mk);
                    }
                } elseif ($t === '' || $live($t, (string) (int) $ref['row'])) {
                    $mark('media', $mk);
                }
            }
        }
    } while ($changed);
    return $keep;
}

/** Does a setting still hold the value the demo gave it? */
function demo_setting_is_demo(string $key): bool
{
    $d = q_one('SELECT demo_value FROM demo_settings WHERE setting_key = ?', [$key]);
    if ($d === null) {
        return false;
    }
    return q_val('SELECT `value` FROM settings WHERE `key` = ?', [$key]) === $d['demo_value'];
}

/** Child tables before their parents, so foreign keys never block a delete. @return list<string> */
function demo_delete_order(array $tables): array
{
    $parents = [];
    foreach (demo_foreign_keys() as [$child, , $parent, $rule]) {
        // Only blocking keys order the deletes (chapters and leaders point at each other with SET NULL).
        if (in_array($rule, ['SET NULL', 'CASCADE'], true)) {
            continue;
        }
        if ($child !== $parent && in_array($child, $tables, true) && in_array($parent, $tables, true)) {
            $parents[$parent][$child] = true;
        }
    }
    $order = [];
    $left = $tables;
    while ($left !== []) {
        $progress = false;
        foreach ($left as $i => $t) {
            // A table may go once none of its children are still waiting.
            $waiting = array_filter(array_keys($parents[$t] ?? []), static fn (string $c): bool => in_array($c, $left, true));
            if ($waiting === []) {
                $order[] = $t;
                unset($left[$i]);
                $progress = true;
            }
        }
        if (!$progress) {
            array_push($order, ...array_values($left));
            break;
        }
    }
    return $order;
}

/**
 * Remove all demo content. @return array{removed:int, files:int, kept:array<string,int>, settings:int}
 */
function demo_remove(): array
{
    $tables = demo_tables();
    $demo = [];
    foreach (q_all('SELECT table_name, row_key FROM demo_rows') as $r) {
        if (isset($tables[$r['table_name']])) {
            $demo[(string) $r['table_name']][(string) $r['row_key']] = true;
        }
    }
    $keep = demo_rows_in_use($demo, $tables);
    $removed = 0;
    $mediaRows = [];
    db_tx(static function () use ($demo, $keep, $tables, &$removed, &$mediaRows): void {
        foreach (demo_delete_order(array_keys($demo)) as $t) {
            $keys = array_keys(array_diff_key($demo[$t], $keep[$t] ?? []));
            if ($keys === []) {
                continue;
            }
            $pk = $tables[$t];
            if ($pk === ['id']) {
                foreach (array_chunk(array_map('intval', $keys), 500) as $ids) {
                    if ($t === 'media') {
                        foreach ($ids as $id) {
                            if (($m = media_find($id)) !== null) {
                                $mediaRows[] = $m;
                            }
                        }
                    }
                    $removed += q('DELETE FROM ' . db_ident($t) . ' WHERE id IN (' . db_placeholders(count($ids)) . ') ORDER BY id DESC', $ids)->rowCount();
                }
            } else {
                $where = implode(' AND ', array_map(static fn (string $c): string => db_ident($c) . ' = ?', $pk));
                foreach ($keys as $k) {
                    $removed += q('DELETE FROM ' . db_ident($t) . " WHERE $where", json_decode((string) $k, true, 4, JSON_THROW_ON_ERROR))->rowCount();
                }
            }
            foreach (array_chunk(array_map('strval', $keys), 500) as $chunk) {
                q('DELETE FROM demo_rows WHERE table_name = ? AND row_key IN (' . db_placeholders(count($chunk)) . ')', [$t, ...$chunk]);
            }
        }
    });
    foreach ($mediaRows as $m) {
        media_delete_files($m);
        media_forget((int) $m['id']);
    }
    // Settings the demo changed go back, unless the owner has changed them since.
    $restored = 0;
    foreach (q_all('SELECT * FROM demo_settings') as $s) {
        $current = q_val('SELECT `value` FROM settings WHERE `key` = ?', [$s['setting_key']]);
        if ($current === $s['demo_value']) {
            if ((int) $s['had_before'] === 1) {
                q('UPDATE settings SET `value` = ? WHERE `key` = ?', [$s['before_value'], $s['setting_key']]);
            } else {
                q('DELETE FROM settings WHERE `key` = ?', [$s['setting_key']]);
            }
            $restored++;
        }
    }
    q('DELETE FROM demo_settings');
    settings_all([]);
    $home = (int) setting('home.page_id', 0);
    if ($home > 0 && q_val('SELECT 1 FROM pages WHERE id = ?', [$home]) === null) {
        setting_set('home.page_id', null);
    }
    demo_row(null, 0, true);
    return ['removed' => $removed, 'files' => count($mediaRows), 'kept' => array_map('count', $keep), 'settings' => $restored];
}
