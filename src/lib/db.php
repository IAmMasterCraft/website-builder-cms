<?php
declare(strict_types=1);

/** Shared PDO connection. Pass a PDO to replace it (tests, installer). */
function db(?PDO $replace = null): PDO
{
    static $pdo = null;
    if ($replace !== null) {
        $pdo = $replace;
    }
    if ($pdo === null) {
        $pdo = db_connect((array) config('db', []));
    }
    return $pdo;
}

/** @param array<string,mixed> $db */
function db_connect(array $db): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        (string) ($db['host'] ?? '127.0.0.1'),
        (int) ($db['port'] ?? 3306),
        (string) ($db['name'] ?? '')
    );
    $pdo = new PDO($dsn, (string) ($db['user'] ?? ''), (string) ($db['pass'] ?? ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ]);
    // Every DATETIME column holds UTC.
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}

/** Run a prepared statement with bound values. */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/** @return list<array<string,mixed>> */
function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

/** @return array<string,mixed>|null */
function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function q_val(string $sql, array $params = []): mixed
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

/** Identifiers (tables, columns) only ever come from code; this guards against mistakes. */
function db_ident(string $name): string
{
    if (!preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
        throw new InvalidArgumentException('Bad identifier: ' . $name);
    }
    return '`' . $name . '`';
}

/** @param array<string,mixed> $data */
function db_insert(string $table, array $data): int
{
    $cols = array_map('db_ident', array_keys($data));
    $sql = 'INSERT INTO ' . db_ident($table) . ' (' . implode(',', $cols) . ') VALUES ('
        . implode(',', array_fill(0, count($data), '?')) . ')';
    q($sql, array_values($data));
    return (int) db()->lastInsertId();
}

/** @param array<string,mixed> $data */
function db_update(string $table, int $id, array $data): void
{
    if ($data === []) {
        return;
    }
    $sets = [];
    foreach (array_keys($data) as $col) {
        $sets[] = db_ident($col) . ' = ?';
    }
    $params = array_values($data);
    $params[] = $id;
    q('UPDATE ' . db_ident($table) . ' SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
}

/**
 * Run $fn and undo everything it did in the database, whatever happens: to see
 * what a change would do before a person approves it. Transactions inside it
 * become savepoints, and code that also writes files looks at db_rehearsing().
 */
function db_rehearse(callable $fn): mixed
{
    $pdo = db();
    $pdo->beginTransaction();
    db_rehearsing(true);
    try {
        return $fn();
    } finally {
        db_rehearsing(false);
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Forget what was read while the change was in place.
        settings_all([]);
        hours_cache('', null, true);
        $media = &media_cache();
        $media = [];
    }
}

function db_rehearsing(?bool $set = null): bool
{
    static $on = false;
    return $on = $set ?? $on;
}

/** Run $fn in a transaction; rolls back and rethrows on any error. */
function db_tx(callable $fn): mixed
{
    $pdo = db();
    if (db_rehearsing()) {
        static $depth = 0;
        $name = 'rehearsal_' . ++$depth;
        $pdo->exec("SAVEPOINT $name");
        try {
            return $fn();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->exec("ROLLBACK TO SAVEPOINT $name");
            }
            throw $e;
        } finally {
            $depth--;
        }
    }
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * db_tx() that runs $fn again (up to $tries times) when the database ends
 * it with a deadlock (1213) or a lock wait timeout (1205). Only for
 * closures whose work is all in the database (the rollback undoes it).
 */
function db_tx_retry(callable $fn, int $tries = 3): mixed
{
    for ($i = 1; ; $i++) {
        try {
            return db_tx($fn);
        } catch (PDOException $e) {
            if ($i >= $tries || !in_array((int) ($e->errorInfo[1] ?? 0), [1213, 1205], true)) {
                throw $e;
            }
            usleep(random_int(5_000, 40_000) * $i);
        }
    }
}

/**
 * Lock a counter row (created at 0 when missing) and return its value.
 * Call inside a transaction, then UPDATE the row. One INSERT ... ON
 * DUPLICATE KEY UPDATE takes an exclusive lock straight away: the older
 * INSERT IGNORE followed by SELECT ... FOR UPDATE took a shared lock first,
 * so two transactions at once deadlocked (1213) upgrading it (review of
 * Addendum H stage 3). Table and column names are the callers' constants.
 * @param array<string, int|string> $key key column => value
 */
function db_counter_lock(string $table, array $key, string $column): int
{
    if (!db()->inTransaction()) {
        throw new LogicException('db_counter_lock() must run inside a transaction');
    }
    [$insert, $select] = db_counter_sql($table, array_keys($key), $column);
    q($insert, [...array_values($key), 0]);
    return (int) q_val($select, array_values($key));
}

/**
 * The two statements of db_counter_lock() (key values, then 0, as
 * parameters of the first; key values of the second).
 * @param list<string> $keyCols
 * @return array{0:string,1:string}
 */
function db_counter_sql(string $table, array $keyCols, string $column): array
{
    $cols = array_map('db_ident', $keyCols);
    // A reserved word may be passed quoted ("`last_value`", MySQL 8): the code never names it bare.
    $col = db_ident(preg_match('/^`(\w+)`$/', $column, $m) ? $m[1] : $column);
    return [
        'INSERT INTO ' . db_ident($table) . ' (' . implode(', ', $cols) . ", $col) VALUES (" . db_placeholders(count($cols) + 1) . ") ON DUPLICATE KEY UPDATE $col = $col",
        "SELECT $col FROM " . db_ident($table) . ' WHERE ' . implode(' AND ', array_map(static fn (string $c): string => "$c = ?", $cols)) . ' FOR UPDATE',
    ];
}

/** "?, ?, ?" for IN lists. */
function db_placeholders(int $n): string
{
    return implode(',', array_fill(0, max(1, $n), '?'));
}
