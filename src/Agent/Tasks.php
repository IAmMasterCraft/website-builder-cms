<?php
declare(strict_types=1);

namespace Agent;

/** Conversations in the admin area. */
final class Tasks
{
    /** What a finished step was, for the person. */
    private const STEPS = [
        'site_overview' => 'Looked at the site', 'text_find' => 'Searched the site', 'page_read' => 'Read a page', 'section_types' => 'Looked at the section types', 'section_schema' => 'Read how a section works',
        'content_schema' => 'Looked at the fields', 'content_list' => 'Looked at a list', 'content_read' => 'Read an item', 'content_create' => 'Prepared a new item', 'content_update' => 'Changed an item',
        'page_create' => 'Prepared a new page', 'page_update' => 'Changed a page\'s details', 'page_publish' => 'Asked to publish a page', 'sections_replace' => 'Rewrote a page', 'section_add' => 'Added a section',
        'section_update' => 'Changed a section', 'section_move' => 'Moved a section', 'section_remove' => 'Removed a section', 'menu_read' => 'Read the menus', 'menu_set' => 'Changed a menu', 'hours_set' => 'Changed the opening hours',
        'settings_update' => 'Changed settings', 'features_set' => 'Switched features', 'site_kind_set' => 'Set the kind of site', 'themes_find' => 'Looked for themes', 'design_options' => 'Looked at the design choices',
        'design_set' => 'Changed the design', 'list_intro_set' => 'Changed a list\'s introduction', 'media_list' => 'Looked at the files', 'media_report' => 'Went through the files', 'media_view' => 'Looked at a picture', 'media_add' => 'Added a picture',
        'media_update' => 'Changed titles, descriptions or folders of files', 'picture_view' => 'Looked at a picture of the brief', 'brief_read' => 'Read the brief', 'facts_record' => 'Noted facts', 'facts_list' => 'Read the facts',
        'missing_add' => 'Noted something missing', 'missing_list' => 'Listed what is missing', 'plan_submit' => 'Submitted the plan', 'plan_read' => 'Read the plan', 'search_checkup' => 'Checked how the site appears in search', 'site_check' => 'Checked every page', 'page_preview' => 'Looked at a page',
        'changes_list' => 'Looked at earlier changes', 'change_undo' => 'Undid a change',
        'attention_list' => 'Looked at what is waiting', 'health_read' => 'Read the system warnings', 'registrations_read' => 'Counted event registrations', 'member_numbers' => 'Counted members', 'payment_numbers' => 'Added up payments', 'expense_numbers' => 'Added up expense claims',
        'enquiry_list' => 'Looked at the inbox', 'enquiry_read' => 'Looked at a message', 'enquiry_reply' => 'Drafted a reply', 'booking_list' => 'Looked at the bookings', 'booking_read' => 'Checked a booking request', 'booking_reply' => 'Drafted a reply to a booking request',
        'booking_confirm' => 'Suggested confirming a booking', 'booking_decline' => 'Suggested declining a booking', 'request_list' => 'Looked at what waits for a decision', 'request_read' => 'Looked at a request', 'request_decide' => 'Suggested a decision',
        'audience_list' => 'Counted who a message can go to', 'newsletter_list' => 'Looked at the newsletters', 'newsletter_read' => 'Read a newsletter', 'newsletter_save' => 'Wrote a newsletter draft', 'notice_save' => 'Wrote a notice draft',
        'radio_read' => 'Looked at the radio schedule', 'playlist_save' => 'Prepared a playlist', 'slot_save' => 'Prepared a time on the radio schedule',
    ];
    /** Beyond this many tokens a conversation costs too much to go on. */
    public const LONG = 150_000;

    /** Start a conversation. It waits for the worker. @param list<int> $files media ids the person attached */
    public static function start(int $userId, string $kind, string $text, ?string $title = null, int $round = 0, ?int $budget = null, array $files = [], ?int $schedule = null): int
    {
        $s = Setup::get();
        return db_tx(static function () use ($userId, $kind, $text, $title, $round, $budget, $files, $schedule, $s): int {
            $id = db_insert('agent_tasks', ['user_id' => $userId, 'kind' => $kind, 'schedule_id' => $schedule, 'title' => self::title($title ?? $text), 'provider' => $s['service'], 'model' => $s['model'],
                'base' => $s['base'], 'effort' => $s['effort'], 'round' => $round, 'budget_microusd' => $budget ?? (int) round((float) $s['task_limit'] * 1e6)]);
            self::say($id, $title === null ? 'person' : 'note', $title ?? $text, $files);
            return $id;
        });
    }

    /** The first words, for lists and the heading. */
    private static function title(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        return mb_strlen($text) <= 70 ? $text : preg_replace('/\s+\S*$/u', '', mb_substr($text, 0, 70)) . '…';
    }

    /** Why this conversation cannot take a message now, or null. */
    public static function refuses(array $task): ?string
    {
        return in_array($task['status'], ['queued', 'working'], true) ? 'The assistant is still working on your last message.' : self::closed($task);
    }

    /** Continue a conversation with new words of the person. @param list<int> $files media ids the person attached */
    public static function reply(array $task, string $text, array $files = []): void
    {
        if ($why = self::refuses($task)) {
            throw new \DomainException($why);
        }
        self::say((int) $task['id'], 'person', $text, $files);
        // Only from a finished state, so that two clicks do not start two turns.
        q("UPDATE agent_tasks SET status = 'queued', run_id = NULL, progress = NULL, stop_requested = 0, tries = 0, budget_microusd = ? WHERE id = ? AND status IN ('ready', 'stopped', 'failed')", [(int) round((float) Setup::get()['task_limit'] * 1e6), $task['id']]);
    }

    /** Why this conversation cannot go on, or null. */
    public static function closed(array $task): ?string
    {
        $s = Setup::get();
        if ($task['provider'] !== $s['service'] || $task['base'] !== $s['base']) {
            return 'This conversation was with another AI service. Start a new one.';
        }
        if (self::holdsWords($task)) {
            return 'This conversation began when the assistant could read what people write. That was switched off since. Start a new one.';
        }
        $last = q_one('SELECT input_tokens, cached_tokens, cache_write_tokens, steps FROM agent_runs WHERE id = (SELECT MAX(id) FROM agent_runs WHERE task_id = ?)', [$task['id']]);
        return $task['state'] !== null && $last !== null && (int) $last['steps'] > 0 && ((int) $last['input_tokens'] + (int) $last['cached_tokens'] + (int) $last['cache_write_tokens']) / (int) $last['steps'] > self::LONG
            ? 'This conversation has become long, which makes every step dear. Start a new one.' : null;
    }

    /** Reading what people write was switched off after this conversation began, so it may hold such words. */
    public static function holdsWords(array $task): bool
    {
        return $task['created_at'] <= (string) setting('agent.words_off_at', '');
    }

    public static function say(int $taskId, string $role, string $body, array $files = []): void
    {
        db_insert('agent_messages', ['task_id' => $taskId, 'role' => $role, 'body' => mb_strcut($body, 0, 200_000), 'files' => implode(',', array_map('intval', $files))]);
    }

    /** The files of one message, as they are now. @return list<array{id:int, name:string, kind:string, size:string, media:array}> */
    public static function files(string $ids): array
    {
        $out = [];
        foreach (array_filter(array_map('intval', explode(',', $ids))) as $id) {
            $m = media_find($id);
            if ($m !== null && media_attachable($m)) { // one that was deleted or became private is not shown or sent
                $out[] = ['id' => $id, 'name' => (string) $m['original_name'], 'kind' => (string) $m['kind'], 'size' => Tools\Media::size((int) $m['size']), 'media' => $m];
            }
        }
        return $out;
    }

    /** Every file attached in a conversation. @return list<array> as files() */
    public static function attached(int $taskId): array
    {
        return self::files(implode(',', array_column(q_all("SELECT files FROM agent_messages WHERE task_id = ? AND files <> '' ORDER BY id", [$taskId]), 'files')));
    }

    public static function step(string $tool): string
    {
        return self::STEPS[$tool] ?? 'Took a step';
    }

    /** The person's own words in this conversation: a source for facts. */
    public static function said(int $taskId): string
    {
        return implode("\n", array_column(q_all("SELECT body FROM agent_messages WHERE task_id = ? AND role = 'person' ORDER BY id", [$taskId]), 'body'));
    }

    public static function find(int $id, int $userId): ?array
    {
        return q_one('SELECT * FROM agent_tasks WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    /** @return list<array> */
    public static function messages(int $taskId, int $after = 0): array
    {
        return q_all('SELECT id, role, body, files, created_at FROM agent_messages WHERE task_id = ? AND id > ? ORDER BY id', [$taskId, $after]);
    }

    /** @return list<array> newest first */
    public static function recent(int $userId, int $limit = 50): array
    {
        return q_all('SELECT id, kind, title, status, created_at, updated_at FROM agent_tasks WHERE user_id = ? ORDER BY id DESC LIMIT ' . $limit, [$userId]);
    }

    public static function stop(array $task): void
    {
        if (q("UPDATE agent_tasks SET status = 'stopped' WHERE id = ? AND status = 'queued' AND state IS NULL", [$task['id']])->rowCount() === 1) {
            self::say((int) $task['id'], 'note', 'You stopped it before it began.');
            return;
        }
        q("UPDATE agent_tasks SET stop_requested = 1 WHERE id = ? AND status IN ('queued', 'working')", [$task['id']]);
    }

    /** The model's side of old conversations is large and no longer needed; what was said stays. */
    public static function prune(): int
    {
        return q("UPDATE agent_tasks SET state = NULL, progress = NULL WHERE state IS NOT NULL AND status IN ('ready', 'stopped', 'failed') AND updated_at < UTC_TIMESTAMP() - INTERVAL 30 DAY")->rowCount();
    }
}
