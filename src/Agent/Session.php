<?php
declare(strict_types=1);

namespace Agent;

/** Command-line runs act as a real Gather account, with that account's permissions. */
final class Session
{
    /** @return int the user id */
    public static function start(string $email): int
    {
        return self::open($email !== '' ? 'email = ?' : '1 = 1', $email !== '' ? [$email] : [])
            ?? throw new \DomainException($email !== '' ? "There is no active administrator with the address $email." : 'Say which administrator the agent works for: --as=email');
    }

    /** Act as the person a conversation belongs to. False when that account is gone or suspended. */
    public static function as(int $userId): bool
    {
        return self::open('id = ?', [$userId]) !== null;
    }

    private static function open(string $where, array $params): ?int
    {
        $rows = q_all("SELECT id, session_version FROM users WHERE status = 'active' AND role IN ('admin', 'super_admin') AND $where LIMIT 2", $params);
        if (count($rows) !== 1) {
            return null;
        }
        $_SESSION = ['user_id' => (int) $rows[0]['id'], 'sv' => (int) $rows[0]['session_version'], 'ts_ok' => (int) $rows[0]['id']];
        session_mark();
        $_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
        return (int) $rows[0]['id'];
    }
}
