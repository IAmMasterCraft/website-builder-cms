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
        audit($before === null ? 'create' : 'update', $itemType, $itemId, 'agent' . ($ctx->model !== '' ? " ({$ctx->model})" : '') . ': ' . $summary);
        return $id;
    }

    /** @param ?int $userId only the changes made for this person */
    public static function recent(int $limit = 50, ?int $userId = null): array
    {
        return q_all('SELECT id, tool, item_type, item_id, summary, undone_at, created_at FROM agent_changes' . ($userId !== null ? ' WHERE user_id = ?' : '') . ' ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)), $userId !== null ? [$userId] : []);
    }

    /** The item as it is now, in the shape its changes store. */
    public static function snapshot(string $kind, string $itemType, ?int $itemId, mixed $like = null): mixed
    {
        return match ($kind) {
            'settings' => Tools\Site::rawSettings(array_keys((array) $like)),
            'sections' => Tools\Pages::stored((int) $itemId),
            'publish' => Tools\Pages::published((int) $itemId),
            'content' => self::content($itemType, (int) $itemId, $like),
            'menu' => Tools\Site::menuSnapshot($itemType),
            'hours' => Tools\Site::hoursSnapshot((int) $itemId),
            'media' => Tools\Media::snapshot((int) $itemId),
            'files' => Tools\Media::filesSnapshot(array_keys((array) $like)),
            'bin' => Tools\Media::binSnapshot(array_keys((array) $like)),
            'swap' => Tools\Media::swapSnapshot((int) $itemId, (array) $like),
            'reply' => Tools\Enquiries::snapshot($itemType, (int) $itemId),
            'decision' => Tools\Decisions::snapshot($itemType, (int) $itemId),
            'letter' => Tools\Letters::snapshot($itemType, (int) $itemId),
            'radio' => Tools\Station::snapshot($itemType, (int) $itemId),
            default => throw new \LogicException('unknown change kind ' . $kind),
        };
    }

    private static function content(string $itemType, int $id, mixed $like): ?array
    {
        $now = Tools\Content::snapshot($itemType, $id);
        return $now !== null && isset($like['_sections']) ? $now + ['_sections' => Tools\Pages::stored($id)] : $now;
    }

    /** The permission a person needs to make this kind of change by hand. */
    public static function permission(string $kind, string $itemType): string
    {
        return match ($kind) {
            'sections', 'publish', 'menu' => 'pages_menus',
            'content' => $itemType === 'page' ? 'pages_menus' : (string) (content_type_by_item($itemType)['permission'] ?? 'super_admin'),
            'settings' => isset(list_intro_defaults()[$itemType]) ? (string) content_types()[$itemType]['permission'] : 'super_admin',
            'hours' => 'content',
            'media', 'files', 'bin', 'swap' => 'gallery_media',
            'reply' => $itemType === 'booking' ? 'bookings' : 'communications',
            'decision' => Tools\Decisions::permission($itemType),
            'letter' => 'communications',
            'radio' => 'radio',
            default => 'super_admin',
        };
    }

    public static function find(int $id): array
    {
        return q_one('SELECT * FROM agent_changes WHERE id = ?', [$id]) ?? throw new ToolError('There is no such change.');
    }

    /** An answer or a decision that reached somebody: it cannot be taken back. */
    public static function final(string $kind): bool
    {
        return in_array($kind, ['reply', 'decision'], true);
    }

    public static function undo(int $id, Context $ctx): string
    {
        $c = self::find($id);
        if (self::final((string) $c['kind'])) {
            throw new ToolError('An answer or decision that was given cannot be undone. A person can write again, or decide again on its own screen.');
        }
        if (!user_can(current_user(), self::permission((string) $c['kind'], (string) $c['item_type']))) {
            throw new ToolError('This needs a permission the person does not have.');
        }
        if ($c['undone_at'] !== null) {
            throw new ToolError('That change was already undone.');
        }
        $before = $c['before_json'] === null ? null : json_decode((string) $c['before_json'], true, 64, JSON_THROW_ON_ERROR);
        $after = json_decode((string) $c['after_json'], true, 64, JSON_THROW_ON_ERROR);
        $itemId = $c['item_id'] !== null ? (int) $c['item_id'] : null;
        $look = static fn (): mixed => self::snapshot((string) $c['kind'], (string) $c['item_type'], $itemId, $after);
        $now = $look();
        $files = in_array($c['kind'], ['bin', 'swap'], true);
        if (!$files && json_encode($now) !== json_encode($after)) {
            throw new ToolError('This item has changed since, so undoing would lose the newer change. Undo the newer change first, or edit it.');
        }
        $undone = static fn (): \PDOStatement => q('UPDATE agent_changes SET undone_at = UTC_TIMESTAMP() WHERE id = ?', [$id]);
        if ($files) { // the files, their rows and this mark go together
            media_tx(static function () use ($c, $itemId, $before, $after, $undone, $look): void {
                if (json_encode($look()) !== json_encode($after) || q_val('SELECT undone_at FROM agent_changes WHERE id = ? FOR UPDATE', [$c['id']]) !== null) {
                    throw new ToolError('Not everything is as this change left it: a file was put back, erased, renamed or replaced since. See the Bin on the Media screen.');
                }
                $c['kind'] === 'bin' ? Tools\Media::restoreBin($before) : Tools\Media::restoreSwap((int) $itemId, $before, $after);
                $undone();
            }, self::fileIds($c));
            audit('undo', (string) $c['item_type'], $itemId, 'agent change undone: ' . $c['summary']);
            return (string) $c['summary'];
        }
        match ($c['kind']) {
            'settings' => Tools\Site::restoreSettings($before),
            'sections' => Tools\Pages::restore((int) $itemId, $before ?? [], $ctx),
            'publish' => Tools\Pages::restorePublished((int) $itemId, (array) $before, $ctx),
            'content' => Tools\Content::restore((string) $c['item_type'], (int) $itemId, $before, $ctx),
            'menu' => Tools\Site::restoreMenu((string) $c['item_type'], $before),
            'hours' => Tools\Site::restoreHours((int) $itemId, $before),
            'media' => Tools\Media::restore((int) $itemId, $before, $ctx),
            'files' => Tools\Media::restoreFiles((array) $before),
            'letter' => Tools\Letters::restore((string) $c['item_type'], (int) $itemId, $before),
            'radio' => Tools\Station::restore((string) $c['item_type'], (int) $itemId, $before),
        };
        $undone();
        if ($c['kind'] === 'publish') {
            self::editsUndone($id, (int) $itemId, (array) ($after['sections'] ?? []), (array) ($before['sections'] ?? []));
        }
        audit('undo', (string) $c['item_type'], $itemId, 'agent change undone: ' . $c['summary']);
        return (string) $c['summary'];
    }

    /** The files that a change of the kinds bin and swap is about. @return list<int> */
    public static function fileIds(array $c): array
    {
        $state = (array) json_decode((string) $c['before_json'], true);
        return $c['kind'] === 'bin' ? array_keys($state) : [(int) $c['item_id'], (int) ($state['with'] ?? 0)];
    }

    /** Undoing what went live puts the draft back too, so the edits that led to it are undone with it. */
    private static function editsUndone(int $publish, int $page, array $from, array $to): void
    {
        foreach (q_all("SELECT id, before_json, after_json FROM agent_changes WHERE kind = 'sections' AND item_id = ? AND id < ? AND undone_at IS NULL ORDER BY id DESC", [$page, $publish]) as $e) {
            if (json_encode($from) === json_encode($to) || json_encode(json_decode((string) $e['after_json'], true)) !== json_encode($from)) {
                return; // the rest was live before, or somebody else edited in between
            }
            q('UPDATE agent_changes SET undone_at = UTC_TIMESTAMP() WHERE id = ?', [$e['id']]);
            $from = json_decode((string) $e['before_json'], true);
        }
    }
}
