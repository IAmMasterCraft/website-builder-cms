<?php
declare(strict_types=1);

namespace Agent\Tools;

use Agent\Changes;
use Agent\Context;
use Agent\Result;
use Agent\Tool;
use Agent\ToolError;

/** The radio: playlists and the schedule. Listeners hear a change at once, so every one is a proposal. Nothing here deletes or uploads. */
final class Station
{
    /** @return list<Tool> */
    public static function tools(): array
    {
        $when = static fn (): bool => feature_on('radio') && user_can(current_user(), 'radio');
        $id = ['id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Leave out for a new one']];
        return [
            new Tool('radio_read', 'The programmes of the radio library, the playlists, and what is on air in the coming seven days.', [], [], 'radio', false, self::read(...), when: $when),
            new Tool('playlist_save', 'Propose a new playlist, or other programmes or another order in one.', $id + ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120], 'description' => ['type' => 'string', 'maxLength' => 500],
                'programmes' => ['type' => 'array', 'maxItems' => 200, 'items' => ['type' => 'integer', 'minimum' => 1], 'description' => 'Programme ids in the order they play; this replaces the whole list']], ['name', 'programmes'], 'radio', true, self::playlistSave(...), when: $when),
            new Tool('slot_save', 'Propose a new time on the schedule, or a change to one. Slots cannot overlap.', $id + ['programme_id' => ['type' => 'integer', 'minimum' => 1], 'playlist_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'One of programme_id and playlist_id'],
                'start' => ['type' => 'string', 'minLength' => 16, 'maxLength' => 16, 'description' => 'YYYY-MM-DDTHH:MM in the time of the site'], 'repeat' => ['type' => 'string', 'enum' => ['none', 'daily', 'weekly']],
                'days' => ['type' => 'array', 'maxItems' => 7, 'items' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 7], 'description' => 'For weekly: 1 is Monday'], 'until' => ['type' => 'string', 'maxLength' => 10, 'description' => 'Last day, YYYY-MM-DD; empty for no end'],
                'title' => ['type' => 'string', 'maxLength' => 160]], ['start', 'repeat'], 'radio', true, self::slotSave(...), when: $when),
        ];
    }

    private static function read(array $in, Context $ctx): Result
    {
        $length = static fn (?string $s): string => $s === null ? 'length unknown: cannot be scheduled' : radio_fmt_duration((float) $s);
        $from = time();
        $on = [];
        $slots = q_all('SELECT * FROM radio_slots ORDER BY start_at');
        foreach ($slots as $s) {
            foreach (radio_slot_occurrences($s, $from, $from + 7 * 86400) as [$a, $b]) {
                $on[$a . '-' . $s['id']] = ['from' => fmt_datetime(gmdate('Y-m-d H:i:s', $a)), 'to' => fmt_date(gmdate('Y-m-d H:i:s', $b), 'H:i'), 'what' => radio_slot_label($s), 'slot_id' => (int) $s['id']];
            }
        }
        ksort($on, SORT_NATURAL);
        return new Result([
            'programmes' => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'title' => $r['title'], 'length' => $length($r['duration'])], q_all('SELECT id, title, duration FROM radio_media ORDER BY id DESC LIMIT 300')),
            'playlists' => array_map(static fn (array $p): array => ['id' => (int) $p['id'], 'name' => $p['name'], 'description' => $p['description'], 'programmes' => array_map(static fn (array $i): int => (int) $i['id'], radio_playlist_items((int) $p['id'])),
                'length' => ($d = radio_playlist_duration((int) $p['id'])) === null ? 'empty or unknown' : radio_fmt_duration($d), 'plays_when_nothing_is_scheduled' => radio_loop_playlist_id() === (int) $p['id']], q_all('SELECT * FROM radio_playlists ORDER BY name LIMIT 100')),
            'slots' => array_map(static fn (array $s): array => ['id' => (int) $s['id'], 'what' => radio_slot_label($s), 'first' => fmt_datetime($s['start_at']), 'repeats' => radio_repeat_label($s)], $slots),
            'coming_seven_days' => array_slice(array_values($on), 0, 150),
        ]);
    }

    private static function playlistSave(array $in, Context $ctx): Result
    {
        $id = $in['id'] ?? null;
        $before = $id !== null ? (self::snapshot('radio_playlist', $id) ?? throw new ToolError('There is no such playlist.')) : null;
        foreach ($in['programmes'] as $p) {
            if (radio_media_find($p) === null) {
                throw new ToolError("There is no programme $p.");
            }
        }
        try {
            $id = radio_playlist_save($id, trim($in['name']), $in['description'] ?? $before['description'] ?? '', $in['programmes']);
        } catch (\PDOException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            throw $e instanceof ToolError ? $e : new ToolError($e->getMessage());
        }
        Changes::record($ctx, 'playlist_save', 'radio', 'radio_playlist', $id, 'playlist: ' . trim($in['name']), $before, self::snapshot('radio_playlist', $id));
        return new Result(['id' => $id]);
    }

    private static function slotSave(array $in, Context $ctx): Result
    {
        $id = $in['id'] ?? null;
        $before = $id !== null ? (self::snapshot('radio_slot', $id) ?? throw new ToolError('There is no such slot.')) : null;
        if (isset($in['programme_id']) === isset($in['playlist_id'])) {
            throw new ToolError('Give either a programme or a playlist.');
        }
        [$id, $row, $errors] = radio_slot_save(['source' => isset($in['programme_id']) ? 'media:' . $in['programme_id'] : 'playlist:' . $in['playlist_id'], 'start' => $in['start'], 'repeat_rule' => $in['repeat'], 'days' => $in['days'] ?? [], 'repeat_until' => $in['until'] ?? '', 'title' => $in['title'] ?? $before['title'] ?? ''], $id, $ctx->userId);
        if ($errors || $id === null) {
            throw ToolError::fields($errors);
        }
        Changes::record($ctx, 'slot_save', 'radio', 'radio_slot', $id, 'on air: ' . radio_slot_label($row) . ', ' . fmt_datetime($row['start_at']), $before, self::snapshot('radio_slot', $id));
        return new Result(['id' => $id]);
    }

    public static function snapshot(string $item, int $id): ?array
    {
        if ($item === 'radio_playlist') {
            $p = q_one('SELECT name, description FROM radio_playlists WHERE id = ?', [$id]);
            return $p === null ? null : $p + ['programmes' => array_map(static fn (array $i): int => (int) $i['id'], radio_playlist_items($id))];
        }
        return q_one('SELECT title, start_at, duration, repeat_rule, days_mask, repeat_until, media_id, playlist_id FROM radio_slots WHERE id = ?', [$id]);
    }

    /** What a person reads: titles and local times, not numbers. @return array<string,string> */
    public static function words(string $item, ?array $s): array
    {
        if ($s === null) {
            return [];
        }
        if ($item === 'radio_playlist') {
            return ['Name' => $s['name'], 'Description' => $s['description'], 'Programmes, in order' => implode("\n", array_map(static fn (int $id, int $n): string => ($n + 1) . '. ' . (radio_media_find($id)['title'] ?? "Programme $id, no longer there"), $s['programmes'], array_keys($s['programmes'])))];
        }
        return ['What' => radio_slot_label($s), 'First time' => fmt_datetime($s['start_at']), 'Length' => radio_fmt_duration((float) $s['duration']), 'Repeats' => radio_repeat_label($s)];
    }

    public static function restore(string $item, int $id, ?array $before): void
    {
        if ($item === 'radio_playlist') {
            if ($before !== null) {
                try {
                    radio_playlist_save($id, $before['name'], $before['description'], $before['programmes']);
                } catch (\PDOException) {
                    throw new ToolError('One of the programmes was deleted since.');
                } catch (\RuntimeException $e) {
                    throw new ToolError($e->getMessage());
                }
                return;
            }
            if (q_val('SELECT 1 FROM radio_slots WHERE playlist_id = ? LIMIT 1', [$id]) !== null || radio_loop_playlist_id() === $id) {
                throw new ToolError('This playlist is on the schedule now. Take it off first.');
            }
            q('DELETE FROM radio_playlists WHERE id = ?', [$id]);
            return;
        }
        if ($before === null) {
            q('DELETE FROM radio_slots WHERE id = ?', [$id]);
            return;
        }
        [, , $errors] = radio_slot_save(['source' => $before['media_id'] !== null ? 'media:' . $before['media_id'] : 'playlist:' . $before['playlist_id'], 'start' => utc_to_input($before['start_at']), 'repeat_rule' => $before['repeat_rule'],
            'days' => radio_mask_days((int) $before['days_mask']), 'repeat_until' => (string) $before['repeat_until'], 'title' => $before['title']], $id);
        if ($errors) {
            throw ToolError::fields($errors);
        }
    }
}
