<?php
declare(strict_types=1);

namespace Agent;

/** Command-line runs act as a real Gather account, with that account's permissions. */
final class Session
{
    /** @return int the user id */
    public static function start(string $email): int
    {
        $sql = "SELECT id, session_version FROM users WHERE status = 'active' AND role IN ('admin', 'super_admin')";
        $rows = $email !== '' ? q_all($sql . ' AND email = ?', [$email]) : q_all($sql . ' LIMIT 2');
        if (count($rows) !== 1) {
            throw new \DomainException($email !== '' ? "There is no active administrator with the address $email." : 'Say which administrator the agent works for: --as=email');
        }
        $_SESSION = ['user_id' => (int) $rows[0]['id'], 'sv' => (int) $rows[0]['session_version']];
        $_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
        return (int) $rows[0]['id'];
    }
}
