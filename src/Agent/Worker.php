<?php
declare(strict_types=1);

namespace Agent;

use Agent\Tools\Check;

/**
 * Does the waiting work, a few steps at a time: from the minute job, and right
 * after a page is sent. One at a time per site: the database lock belongs to
 * this connection, so it is free again when the process ends, however it ends.
 */
final class Worker
{
    private const LOCK = "CONCAT(DATABASE(), '.agent')";
    private const TRIES = 3;
    private const MAX_FIX_ROUNDS = 3;

    /** @param ?\Closure(array):Http $http for tests */
    public static function work(float $seconds, ?\Closure $http = null): string
    {
        if ((int) q_val('SELECT GET_LOCK(' . self::LOCK . ', 0)') !== 1) {
            return 'already working';
        }
        // An update waits for this lock (src/updater/apply.php), and no new turn starts while one runs.
        $file = fopen(BASE . '/storage/cache/agent.lock', 'c');
        if ($file !== false) {
            flock($file, LOCK_EX | LOCK_NB);
        }
        $until = microtime(true) + $seconds;
        $session = $_SESSION ?? [];
        $n = 0;
        try {
            // A model can take minutes to answer; some servers cut quiet connections sooner.
            q('SET SESSION wait_timeout = 1800');
            while (microtime(true) < $until && !is_file(BASE . '/storage/updates/active.json') && ($t = q_one("SELECT * FROM agent_tasks WHERE status IN ('working', 'queued') ORDER BY status = 'working' DESC, id LIMIT 1")) !== null) {
                $n++;
                try {
                    if (!self::turn($t, $until, $http)) {
                        break; // out of time: the next minute goes on
                    }
                } catch (\Throwable $e) {
                    error_log('agent task ' . $t['id'] . ': ' . $e);
                    self::finish($t, 'failed', 'Something went wrong on this site\'s side. It was logged. Start a new conversation to try again.');
                }
            }
        } finally {
            $_SESSION = $session;
            current_user(true);
            q('DO RELEASE_LOCK(' . self::LOCK . ')');
            if ($file !== false) {
                fclose($file);
            }
        }
        return $n . ' conversation(s) worked on';
    }

    /** Is something working right now? */
    public static function busy(): bool
    {
        return (int) q_val('SELECT IS_FREE_LOCK(' . self::LOCK . ')') === 0;
    }

    /** Begin right after the answer to this request is sent, where the server can do that. */
    public static function soon(): void
    {
        if (!function_exists('fastcgi_finish_request')) {
            return;
        }
        register_shutdown_function(static function (): void {
            session_write_close();
            fastcgi_finish_request();
            self::alone(45);
        });
    }

    /** Work inside a web request that nobody waits for. */
    public static function alone(float $seconds): void
    {
        ignore_user_abort(true);
        set_time_limit(420);
        try {
            self::work($seconds);
        } catch (\Throwable $e) {
            error_log('agent: ' . $e);
        }
    }

    /** Take one conversation forward. @return bool false: there is more to do on it */
    private static function turn(array $t, float $until, ?\Closure $http): bool
    {
        $id = (int) $t['id'];
        if (!Session::as((int) $t['user_id']) || !Setup::allowed(current_user(true))) {
            self::finish($t, 'failed', 'The assistant is switched off, or this account may not use it any more.');
            return true;
        }
        if ($why = Setup::problem() ?? self::moved($t)) {
            self::finish($t, 'failed', $why);
            return true;
        }
        if (Tasks::holdsWords($t)) {
            self::finish($t, 'failed', (string) Tasks::closed($t));
            return true;
        }
        $run = $t['run_id'] !== null ? q_one('SELECT * FROM agent_runs WHERE id = ?', [$t['run_id']]) : null;
        if ($run !== null && $run['status'] !== 'running') {
            self::finish($t, $run['status'] === 'done' ? 'ready' : (string) $run['status'], (string) $run['note']); // ended, but not written down in time
            return true;
        }
        $live = Context::mode() === 'managed';
        $kind = (string) $t['kind'];
        if ($live && $kind !== 'ask') {
            self::finish($t, 'failed', 'This belongs to a local draft site.');
            return true;
        }
        $said = Tasks::said($id);
        $fresh = $run === null;
        if ($fresh) {
            $task = self::task($t, $live);
            $runId = Runner::open((int) $t['user_id'], $kind, (string) $t['provider'], (string) $t['model'], $kind === 'ask' ? (string) q_val("SELECT body FROM agent_messages WHERE task_id = ? AND role = 'person' ORDER BY id DESC LIMIT 1", [$id]) : $kind);
            db_update('agent_runs', $runId, ['task_id' => $id]);
        } else {
            $task = '';
            $runId = (int) $run['id'];
            if ($t['status'] === 'working' && $t['progress'] !== null) {
                $t['tries']++;
                if ($t['tries'] >= self::TRIES) {
                    db_update('agent_runs', $runId, ['status' => 'failed', 'finished_at' => utc_now()]);
                    self::finish($t, 'failed', 'The server stopped the work several times. Your host may limit how long a script may run.');
                    return true;
                }
            }
        }
        $dir = self::briefDir();
        $ctx = new Context((int) $t['user_id'], !$live && $dir !== null ? new Brief($dir) : null, $runId, in_array($kind, ['plan', 'review'], true), $said, $kind === 'review', $live, $id, (string) $t['model']);
        $registry = new Registry($ctx);
        $setup = ['service' => $t['provider'], 'model' => $t['model'], 'base' => $t['base'], 'effort' => $t['effort']];
        $provider = Setup::provider($setup, $live ? Prompts::live() : ($kind === 'review' ? Prompts::review() : Prompts::site()), $registry->available(), $http !== null ? $http($t) : null);
        $runner = null;
        $runner = new Runner($registry, $ctx, $provider, Models::price((string) $t['model']), (int) $t['budget_microusd'] / 1e6,
            static function (string $line, string $what) use ($id): void {
                Tasks::say($id, $what === 'answer' ? 'agent' : 'step', match ($what) {
                    'tool' => Tasks::step($line),
                    'proposed' => 'Asked for your approval: ' . $line,
                    'refused' => Tasks::step((string) strtok($line, ':')) . ', but it was refused: ' . ltrim(substr($line, (int) strpos($line, '. ') + 1)),
                    default => $line,
                });
            },
            keep: static function (?array $progress) use ($id, &$runner): void {
                if ($progress === null) {
                    q('UPDATE agent_tasks SET state = ?, progress = NULL WHERE id = ?', [gzcompress($runner->export(), 3), $id]);
                } else {
                    q('UPDATE agent_tasks SET progress = ? WHERE id = ?', [json_encode($progress, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $id]);
                }
            },
            stopped: static fn (): bool => (int) q_val('SELECT stop_requested FROM agent_tasks WHERE id = ?', [$id]) === 1);
        if ($t['state'] !== null) {
            $runner->import((string) gzuncompress((string) $t['state']), $fresh || $t['progress'] === null ? null : json_decode((string) $t['progress'], true));
        }
        if ($fresh) {
            $ctx->spent([]); // limits count per request
        }
        q("UPDATE agent_tasks SET status = 'working', run_id = ?, tries = ? WHERE id = ?", [$runId, $t['tries'], $id]);
        if ($fresh) {
            $runner->begin($task);
            q('UPDATE agent_proposals SET told = 1 WHERE task_id = ? AND status <> ?', [$id, 'waiting']);
        }
        $end = $runner->advance($until);
        if ($end === null) {
            q('UPDATE agent_tasks SET tries = 0 WHERE id = ?', [$id]);
            return false;
        }
        if ($end['status'] !== 'done' && trim($end['text']) !== '') {
            Tasks::say($id, 'agent', trim($end['text']));
        }
        self::finish($t, $end['status'] === 'done' ? 'ready' : $end['status'], $end['note']);
        if ($end['status'] === 'done' && in_array($kind, ['build', 'fix'], true)) {
            self::check($t, (int) round(($end['cost_usd'] ?? 0) * 1e6));
        }
        return true;
    }

    /** The settings changed under this conversation: never send it, or a key, somewhere else. */
    private static function moved(array $t): ?string
    {
        return Setup::destination(['service' => $t['provider'], 'base' => $t['base']]) !== Setup::destination(Setup::get()) ? 'The AI service was changed in the settings. Start a new conversation.' : null;
    }

    private static function finish(array $t, string $status, string $note): void
    {
        q('UPDATE agent_tasks SET status = ?, progress = NULL, stop_requested = 0 WHERE id = ?', [$status, $t['id']]);
        if ($note !== '') {
            Tasks::say((int) $t['id'], 'note', $note);
        }
    }

    /** What the model is asked in this turn. */
    private static function task(array $t, bool $live): string
    {
        $last = q_one("SELECT body, files FROM agent_messages WHERE task_id = ? AND role = 'person' ORDER BY id DESC LIMIT 1", [$t['id']]);
        $words = (string) ($last['body'] ?? '');
        if ($t['state'] === null) {
            $first = match ($t['kind']) {
                'plan' => Prompts::plan(),
                'build' => Prompts::build(),
                'review' => 'Review the site.',
                'fix' => Prompts::fix(Check::run()['problems']),
                default => null,
            };
            if ($first !== null) {
                return $first . ($words !== '' ? "\nThe person adds: " . $words : '');
            }
        }
        $about = [];
        if ($live) {
            $user = current_user();
            $now = new \DateTimeImmutable('now', site_tz());
            $about[] = 'Now: ' . $now->format('l j F Y, H:i') . ' (' . site_tz()->getName() . ').';
            $about[] = 'The person is ' . (user_can($user, 'super_admin') ? 'a super admin and may change everything you can.' : 'an administrator with these permissions: ' . (implode(', ', $user['permissions'] ?? []) ?: 'none') . '.');
            if ($t['schedule_id'] !== null && $t['state'] === null) {
                $about[] = 'This is a regular task that starts by itself. Nobody is waiting, so do not ask questions: do what can be done, leave out what cannot, and end with a short summary.';
            }
            foreach (q_all("SELECT id, summary, status, note FROM agent_proposals WHERE task_id = ? AND told = 0 AND status IN ('approved', 'rejected', 'outdated') ORDER BY id", [$t['id']]) as $p) {
                $about[] = "Proposal {$p['id']} ({$p['summary']}) was {$p['status']}" . ($p['note'] !== '' ? ': ' . $p['note'] : '.');
            }
            foreach (Tasks::files((string) ($last['files'] ?? '')) as $f) {
                $size = $f['kind'] === 'image' ? ", {$f['media']['width']} x {$f['media']['height']}" : '';
                $about[] = "The person attached a file to this message; it is in the media library. id {$f['id']}, {$f['kind']}, {$f['size']}$size, file name " . json_encode(trim((string) preg_replace('/[\p{C}<>]+/u', ' ', $f['name'])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        return ($about ? "<state>\n" . implode("\n", $about) . "\n</state>\n\n" : '') . $words;
    }

    /** After building: the free check, and another round if it finds something. */
    private static function check(array $t, int $spent): void
    {
        $r = Check::run();
        $n = count($r['problems']);
        $list = implode("\n", array_map(static fn (array $p): string => "{$p['where']}: {$p['problem']}", array_slice($r['problems'], 0, 30)));
        Tasks::say((int) $t['id'], 'note', "Checked {$r['pages']} pages and {$r['links']} links: " . ($n ? pluralise($n, 'problem') . ".\n$list" : 'no problems.'));
        $left = (int) $t['budget_microusd'] - $spent;
        if ($n && (int) $t['round'] < self::MAX_FIX_ROUNDS && $left > 0) {
            Tasks::start((int) $t['user_id'], 'fix', '', 'Fix what the check found, round ' . ((int) $t['round'] + 1), (int) $t['round'] + 1, $left);
        }
    }

    /** The folder with the client's brief on a draft site; made when it is first needed. */
    public static function briefDir(bool $make = false): ?string
    {
        $dir = (string) config('agent.brief', '') ?: BASE . '/storage/agent-brief';
        if ($make && !is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        return is_dir($dir) ? $dir : null;
    }
}
