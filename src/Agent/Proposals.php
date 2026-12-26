<?php
declare(strict_types=1);

namespace Agent;

/**
 * Changes to a live site that wait for a person. A proposal keeps the tool and
 * its input, and what the change does, taken from a rehearsal that saved
 * nothing. Approving checks that nothing moved since, then runs the same tool.
 * No tool leads here: only the admin screens approve.
 */
final class Proposals
{
    /** Rehearse the tool and store what it would change. */
    public static function add(Tool $tool, array $input, Context $ctx): Result
    {
        $c = self::rehearse($tool, $input, $ctx);
        if (!user_can(current_user(), Changes::permission($c['kind'], $c['item_type']))) {
            throw new ToolError('The person you work for does not have permission to do this.');
        }
        if ($gaps = self::gaps($c)) {
            throw new ToolError('On a live site nothing with a [To confirm: …] marker can go live. Ask the person for: ' . implode('; ', array_slice($gaps, 0, 10)) . '.');
        }
        // A newer proposal for the same thing in this conversation takes the older one's place.
        foreach (q_all("SELECT id, item_id, input_json, before_json FROM agent_proposals WHERE status = 'waiting' AND task_id <=> ? AND tool = ? AND kind = ? AND item_type = ? AND item_id <=> ?", [$ctx->taskId, $tool->name, $c['kind'], $c['item_type'], $c['item_id']]) as $old) {
            if ($old['item_id'] !== null || $c['kind'] === 'menu' || $old['input_json'] === self::json($input) || (in_array($c['kind'], ['settings', 'files', 'bin'], true) && self::keys($old['before_json']) === self::keys($c['before_json']))) {
                q("UPDATE agent_proposals SET status = 'replaced' WHERE id = ?", [$old['id']]);
            }
        }
        $id = db_insert('agent_proposals', [
            'task_id' => $ctx->taskId, 'run_id' => $ctx->runId, 'user_id' => $ctx->userId, 'tool' => $tool->name, 'input_json' => self::json($input), 'kind' => $c['kind'], 'item_type' => $c['item_type'],
            'item_id' => $c['item_id'], 'summary' => $c['summary'], 'before_json' => $c['before_json'], 'after_json' => $c['after_json'],
        ]);
        return new Result(['proposal' => $id, 'status' => 'waiting', 'what' => $c['summary'], 'next' => 'Nothing has changed yet. A person has to approve this under Proposed changes. Do not say it is done.']);
    }

    /** What the tool would change, without changing it. @return array{kind:string, item_type:string, item_id:?int, summary:string, before_json:?string, after_json:?string} */
    private static function rehearse(Tool $tool, array $input, Context $ctx): array
    {
        return db_rehearse(static function () use ($tool, $input, $ctx): array {
            $last = (int) q_val('SELECT COALESCE(MAX(id), 0) FROM agent_changes');
            $undo = $tool->name === 'change_undo' ? Changes::find($input['id']) : null;
            ($tool->handler)($input, $ctx);
            if ($undo !== null) {
                return ['summary' => mb_substr('undo ' . $undo['summary'], 0, 250), 'before_json' => $undo['after_json'], 'after_json' => $undo['before_json'], 'item_id' => $undo['item_id'] === null ? null : (int) $undo['item_id']] + $undo;
            }
            $c = q_one('SELECT * FROM agent_changes WHERE id > ? ORDER BY id', [$last]);
            if ($c === null || $c['before_json'] === $c['after_json']) {
                throw new ToolError('The site is already like that, so there is nothing to change.');
            }
            // An item made in the rehearsal has no lasting id.
            return ['item_id' => $c['before_json'] === null || $c['item_id'] === null ? null : (int) $c['item_id']] + $c;
        });
    }

    /** @return list<int|string> which settings a change is about */
    private static function keys(?string $json): array
    {
        $keys = array_keys((array) json_decode((string) $json, true));
        sort($keys);
        return $keys;
    }

    /** Markers that would become visible. @return list<string> */
    private static function gaps(array $c): array
    {
        $after = (string) $c['after_json'];
        $before = json_decode((string) $c['before_json'], true);
        $now = json_decode($after, true);
        $known = self::visible($now) && !self::visible($before) ? [] : self::markers((string) $c['before_json']);
        return array_values(array_diff(self::markers($after), $known));
    }

    /** @return list<string> */
    private static function markers(string $json): array
    {
        $out = [];
        $data = json_decode($json, true);
        if (is_array($data)) {
            array_walk_recursive($data, static function (mixed $v) use (&$out): void {
                if (is_string($v)) {
                    $out = array_merge($out, Facts::placeholders($v));
                }
            });
        }
        return array_values(array_unique($out));
    }

    /** Whether visitors see an item in this state (now, or at its set time). */
    public static function visible(mixed $state): bool
    {
        return is_array($state) && in_array($state['status'] ?? 'published', ['published', 'scheduled'], true);
    }

    private static function json(mixed $v): string
    {
        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function find(int $id): ?array
    {
        return q_one('SELECT p.*, u.display_name AS person, d.display_name AS decider FROM agent_proposals p LEFT JOIN users u ON u.id = p.user_id LEFT JOIN users d ON d.id = p.decided_by WHERE p.id = ?', [$id]);
    }

    /** May this person decide on it? The same permission as doing it by hand. */
    public static function may(?array $user, array $proposal): bool
    {
        return !user_is_scoped($user) && user_can($user, Changes::permission((string) $proposal['kind'], (string) $proposal['item_type']));
    }

    /** @return list<array> those this person may decide on */
    public static function list(?array $user, string $status = 'waiting', ?int $taskId = null, int $limit = 200): array
    {
        $rows = q_all('SELECT p.*, u.display_name AS person, d.display_name AS decider FROM agent_proposals p LEFT JOIN users u ON u.id = p.user_id LEFT JOIN users d ON d.id = p.decided_by WHERE '
            . ($status === 'waiting' ? "p.status = 'waiting'" : "p.status <> 'waiting'") . ($taskId !== null ? ' AND p.task_id = ?' : '') . ' ORDER BY p.id DESC LIMIT ' . $limit, $taskId !== null ? [$taskId] : []);
        return array_values(array_filter($rows, static fn (array $r): bool => self::may($user, $r)));
    }

    public static function waiting(?array $user): int
    {
        $n = 0;
        foreach (q_all("SELECT kind, item_type, COUNT(*) AS n FROM agent_proposals WHERE status = 'waiting' GROUP BY kind, item_type") as $r) {
            $n += self::may($user, $r) ? (int) $r['n'] : 0;
        }
        return $n;
    }

    /**
     * Carry out a proposal for the logged-in person, exactly as it was shown.
     * @return int the change, for undo
     */
    public static function approve(int $id): int
    {
        $user = current_user(true);
        $p = self::find($id) ?? throw new ToolError('There is no such proposal.');
        if ($user === null || !self::may($user, $p)) {
            throw new ToolError('You do not have permission to approve this.');
        }
        // One winner when two people click at once.
        if (q("UPDATE agent_proposals SET status = 'approved', decided_by = ?, decided_at = UTC_TIMESTAMP(), note = '' WHERE id = ? AND status = 'waiting'", [(int) $user['id'], $id])->rowCount() !== 1) {
            throw new ToolError('This proposal has already been decided.');
        }
        $ctx = new Context((int) $user['id'], null, $p['run_id'] === null ? null : (int) $p['run_id'], live: true, model: (string) q_val('SELECT model FROM agent_runs WHERE id = ?', [$p['run_id']]), approved: true);
        $registry = new Registry($ctx);
        $stale = false;
        try {
            if (Context::mode() !== 'managed') {
                throw new ToolError('This is a local draft site.');
            }
            return $registry->guarded($p['tool'], static function () use ($registry, $p, $ctx, $id, &$stale): int {
                $tool = $registry->tool((string) $p['tool']);
                $input = json_decode((string) $p['input_json'], true, 64, JSON_THROW_ON_ERROR);
                $before = $p['before_json'] === null ? null : json_decode((string) $p['before_json'], true, 64, JSON_THROW_ON_ERROR);
                $stale = true; // whatever goes wrong in these two checks: the site moved on
                $unmoved = static function () use ($p, $before): void {
                    if (($p['item_id'] !== null || in_array($p['kind'], ['settings', 'menu', 'files', 'bin'], true))
                        && self::json(Changes::snapshot((string) $p['kind'], (string) $p['item_type'], $p['item_id'] === null ? null : (int) $p['item_id'], $before ?? [])) !== self::json($before)) {
                        throw new ToolError('This item has changed since the proposal was made, so it was not applied. Ask the assistant to look again.');
                    }
                };
                $unmoved();
                if (self::same(self::rehearse($tool, $input, $ctx)['after_json']) !== self::same($p['after_json'])) {
                    throw new ToolError('Applying this now would not give what was shown, so it was not applied. Ask the assistant to look again.');
                }
                $last = (int) q_val('SELECT COALESCE(MAX(id), 0) FROM agent_changes');
                $run = static function () use ($unmoved, $tool, $input, $ctx, &$stale): void {
                    $unmoved(); // the rehearsal took a moment: look once more, right before
                    $stale = false;
                    ($tool->handler)($input, $ctx);
                };
                in_array($p['kind'], ['bin', 'swap'], true) ? media_tx($run, Changes::fileIds($p)) : $run();
                $change = $p['tool'] === 'change_undo' ? (int) $input['id'] : (int) q_val('SELECT MIN(id) FROM agent_changes WHERE id > ? AND user_id = ?', [$last, $ctx->userId]);
                q('UPDATE agent_proposals SET change_id = ? WHERE id = ?', [$change ?: null, $id]);
                audit('approve', 'agent_proposal', $id, (string) $p['summary']);
                return $change;
            });
        } catch (ToolError $e) {
            if ($stale) {
                q("UPDATE agent_proposals SET status = 'outdated', note = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 500), $id]);
            } else {
                q("UPDATE agent_proposals SET status = 'waiting', decided_by = NULL, decided_at = NULL WHERE id = ?", [$id]);
            }
            throw $e;
        }
    }

    /** Publishing "now" gives another time at each try; that is not a difference. */
    private static function same(?string $json): string
    {
        $v = json_decode((string) $json, true);
        if (is_array($v) && ($v['status'] ?? '') === 'published') {
            unset($v['publish_at']);
        }
        return self::json($v);
    }

    public static function reject(int $id, string $note = ''): void
    {
        $user = current_user(true);
        $p = self::find($id) ?? throw new ToolError('There is no such proposal.');
        if ($user === null || !self::may($user, $p)) {
            throw new ToolError('You do not have permission to decide on this.');
        }
        if (q("UPDATE agent_proposals SET status = 'rejected', note = ?, decided_by = ?, decided_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'waiting'", [mb_substr($note, 0, 500), (int) $user['id'], $id])->rowCount() !== 1) {
            throw new ToolError('This proposal has already been decided.');
        }
        audit('reject', 'agent_proposal', $id, (string) $p['summary']);
    }
}
