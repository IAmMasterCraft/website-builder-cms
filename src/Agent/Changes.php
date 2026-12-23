<?php
declare(strict_types=1);

namespace Agent;

/** The log of what the agent changed, with enough to put it back (rule T7). */
final class Changes
{
    public static function record(Context $ctx, string $tool, string $kind, string $itemType, ?int $itemId, string $summary, mixed $before, mixed $after): int
    {
        $json = static fn (mixed $v): ?string => $v === null ? null : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $id = db_insert('agent_changes', [
            'run_id' => $ctx->runId, 'user_id' => $ctx->userId, 'tool' => $tool, 'kind' => $kind, 'item_type' => $itemType, 'item_id' => $itemId,
            'summary' => mb_substr($summary, 0, 250), 'before_json' => $json($before), 'after_json' => $json($after),
        ]);
        audit($before === null ? 'create' : 'update', $itemType, $itemId, 'agent: ' . $summary);
        return $id;
    }

    public static function recent(int $limit = 50): array
    {
        return q_all('SELECT id, tool, item_type, item_id, summary, undone_at, created_at FROM agent_changes ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)));
    }

    /** The item as it is now, in the shape its changes store. */
    public static function snapshot(string $kind, string $itemType, ?int $itemId, mixed $like = null): mixed
    {
        return match ($kind) {
            'settings' => Tools\Site::rawSettings(array_keys((array) $like)),
            'sections' => Tools\Pages::stored((int) $itemId),
            'content' => self::content($itemType, (int) $itemId, $like),
            'menu' => Tools\Site::menuSnapshot($itemType),
            'hours' => Tools\Site::hoursSnapshot((int) $itemId),
            'media' => Tools\Media::snapshot((int) $itemId),
            default => throw new \LogicException('unknown change kind ' . $kind),
        };
    }

    private static function content(string $itemType, int $id, mixed $like): ?array
    {
        $now = Tools\Content::snapshot($itemType, $id);
        return $now !== null && isset($like['_sections']) ? $now + ['_sections' => Tools\Pages::stored($id)] : $now;
    }

    public static function undo(int $id, Context $ctx): string
    {
        $c = q_one('SELECT * FROM agent_changes WHERE id = ?', [$id]);
        if ($c === null || $c['undone_at'] !== null) {
            throw new ToolError($c === null ? 'There is no such change.' : 'That change was already undone.');
        }
        $before = $c['before_json'] === null ? null : json_decode((string) $c['before_json'], true, 64, JSON_THROW_ON_ERROR);
        $after = json_decode((string) $c['after_json'], true, 64, JSON_THROW_ON_ERROR);
        $itemId = $c['item_id'] !== null ? (int) $c['item_id'] : null;
        $now = self::snapshot((string) $c['kind'], (string) $c['item_type'], $itemId, $after);
        if (json_encode($now) !== json_encode($after)) {
            throw new ToolError('This item has changed since, so undoing would lose the newer change. Undo the newer change first, or edit it.');
        }
        match ($c['kind']) {
            'settings' => Tools\Site::restoreSettings($before),
            'sections' => Tools\Pages::restore((int) $itemId, $before ?? [], $ctx),
            'content' => Tools\Content::restore((string) $c['item_type'], (int) $itemId, $before, $ctx),
            'menu' => Tools\Site::restoreMenu((string) $c['item_type'], $before),
            'hours' => Tools\Site::restoreHours((int) $itemId, $before),
            'media' => Tools\Media::restore((int) $itemId, $before, $ctx),
        };
        q('UPDATE agent_changes SET undone_at = UTC_TIMESTAMP() WHERE id = ?', [$id]);
        audit('undo', (string) $c['item_type'], $itemId, 'agent: undid ' . $c['summary']);
        return (string) $c['summary'];
    }
}
