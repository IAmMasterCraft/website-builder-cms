<?php
declare(strict_types=1);

namespace Agent;

/**
 * Regular tasks: words of an administrator, sent to the assistant again and
 * again. They run with that person's own permissions under the rules of a live
 * site: read, prepare drafts, propose. No tool makes or changes one.
 */
final class Schedules
{
    public const MOST = 10;
    public const RULES = ['weekly' => 'Every week', 'weekdays' => 'Monday to Friday', 'daily' => 'Every day', 'monthly' => 'Every month'];
    public const DAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /** The first time after $after (unix time), in UTC. */
    public static function next(string $rule, int $day, string $at, int $after): string
    {
        [$h, $m] = array_map('intval', explode(':', $at));
        $d = (new \DateTimeImmutable('@' . $after))->setTimezone(site_tz())->setTime(0, 0);
        for ($i = 0; $i <= 40; $i++) { // a monthly task is at most 31 days away
            $t = $d->modify("+$i days")->setTime($h, $m);
            $fits = match ($rule) {
                'daily' => true,
                'weekdays' => (int) $t->format('N') <= 5,
                'weekly' => (int) $t->format('N') === $day,
                'monthly' => (int) $t->format('j') === $day,
            };
            if ($fits && $t->getTimestamp() > $after) {
                return gmdate('Y-m-d H:i:s', $t->getTimestamp());
            }
        }
        throw new \LogicException("no next time for $rule $day $at");
    }

    public static function label(array $s): string
    {
        return match ($s['rule']) {
            'weekly' => 'Every ' . self::DAYS[(int) $s['day']],
            'monthly' => 'Every month on day ' . (int) $s['day'],
            default => self::RULES[$s['rule']],
        } . ' at ' . $s['at_time'];
    }

    /** @return list<array> */
    public static function of(int $userId): array
    {
        return q_all('SELECT s.*, (SELECT MAX(t.id) FROM agent_tasks t WHERE t.schedule_id = s.id) AS last_task FROM agent_schedules s WHERE s.user_id = ? ORDER BY s.id', [$userId]);
    }

    public static function find(int $id, int $userId): ?array
    {
        return q_one('SELECT * FROM agent_schedules WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    /** @param array{ask:string, rule:string, day:string, at:string} $in @return array<string,string> what is wrong, by field; empty: saved */
    public static function add(int $userId, array $in): array
    {
        $errors = [];
        $ask = trim($in['ask']);
        if ($ask === '' || mb_strlen($ask) > 2000) {
            $errors['ask'] = 'Write what the assistant should do, in up to 2,000 characters.';
        } elseif ($why = Brief::unsafe($ask)) {
            $errors['ask'] = "This looks like it holds $why. Take that out first.";
        }
        if (!isset(self::RULES[$in['rule']])) {
            $errors['rule'] = 'Choose how often.';
        }
        $top = ['weekly' => 7, 'monthly' => 28][$in['rule']] ?? 0;
        $day = $top === 0 ? 0 : (preg_match('/^\d{1,2}$/', $in['day']) ? (int) $in['day'] : 0);
        if ($top > 0 && ($day < 1 || $day > $top)) {
            $errors['day'] = $top === 7 ? 'Choose a day of the week.' : 'Give a day from 1 to 28.';
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $in['at'])) {
            $errors['at'] = 'Give a time such as 08:00.';
        }
        if ($errors === [] && (int) q_val('SELECT COUNT(*) FROM agent_schedules WHERE user_id = ?', [$userId]) >= self::MOST) {
            $errors['ask'] = 'You have ' . self::MOST . ' regular tasks, which is the most. Remove one first.';
        }
        if ($errors === []) {
            db_insert('agent_schedules', ['user_id' => $userId, 'ask' => $ask, 'rule' => $in['rule'], 'day' => $day, 'at_time' => $in['at'], 'next_at' => self::next($in['rule'], $day, $in['at'], time())]);
        }
        return $errors;
    }

    /** Switch on or off. Times that passed while it was off are not made up for. */
    public static function turn(array $s, bool $on): void
    {
        db_update('agent_schedules', (int) $s['id'], ['active' => $on ? 1 : 0, 'note' => ''] + ($on ? ['next_at' => self::next($s['rule'], (int) $s['day'], $s['at_time'], time())] : []));
    }

    public static function remove(array $s): void
    {
        q('DELETE FROM agent_schedules WHERE id = ?', [$s['id']]);
    }

    /** From the minute job: a new conversation for every task that is due. @return int how many */
    public static function start(?int $now = null): int
    {
        $now ??= time();
        if (!feature_on('agent') || Context::mode() !== 'managed') {
            return 0;
        }
        $n = 0;
        foreach (q_all('SELECT * FROM agent_schedules WHERE active = 1 AND next_at <= ? ORDER BY next_at LIMIT 50', [gmdate('Y-m-d H:i:s', $now)]) as $s) {
            // Whoever moves the time runs it: once, however many times were missed.
            if (q('UPDATE agent_schedules SET next_at = ?, last_at = ?, note = ? WHERE id = ? AND active = 1 AND next_at = ?', [self::next($s['rule'], (int) $s['day'], $s['at_time'], $now), gmdate('Y-m-d H:i:s', $now), '', $s['id'], $s['next_at']])->rowCount() !== 1) {
                continue;
            }
            if (!self::allowed((int) $s['user_id'])) {
                db_update('agent_schedules', (int) $s['id'], ['active' => 0, 'note' => 'Switched off: this account may not use the assistant any more.']);
                audit('update', 'agent_schedule', (int) $s['id'], 'switched off: the owner may not use the assistant any more');
                continue;
            }
            if (($why = Setup::problem()) !== null) {
                db_update('agent_schedules', (int) $s['id'], ['note' => mb_substr('Skipped the last time. ' . $why, 0, 300)]);
                continue;
            }
            Tasks::start((int) $s['user_id'], 'ask', (string) $s['ask'], schedule: (int) $s['id']);
            $n++;
        }
        return $n;
    }

    /** The owner as the worker would act for them, now. */
    private static function allowed(int $userId): bool
    {
        $session = $_SESSION ?? [];
        try {
            return Session::as($userId) && Setup::allowed(current_user(true));
        } finally {
            $_SESSION = $session;
            current_user(true);
        }
    }
}
