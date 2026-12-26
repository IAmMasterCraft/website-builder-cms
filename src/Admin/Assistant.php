<?php
declare(strict_types=1);

namespace Admin;

use Agent\Changes;
use Agent\Context;
use Agent\Diff;
use Agent\Proposals;
use Agent\Schedules;
use Agent\Setup;
use Agent\Tasks;
use Agent\ToolError;
use Agent\Worker;

/**
 * The AI assistant (docs/agent.md): conversations, the changes that wait for
 * approval, and what was done. Nothing here calls the AI service: the worker
 * does that in the background.
 */
final class Assistant
{
    private const MAX_MESSAGE = 8000;
    /** Conversations started and messages sent per person and hour. */
    private const PER_HOUR = 60;
    public const MAX_FILES = 5;

    /** Who may use the assistant is the owner's choice, not a permission of its own. */
    public static function guard(): array
    {
        $user = require_staff();
        if (!Setup::allowed($user)) {
            throw new \Core\HttpException(403);
        }
        return $user;
    }

    /** The build screens belong to a local draft site and to super admins. */
    public static function live(): bool
    {
        return Context::mode() === 'managed';
    }

    public static function index(array $p): void
    {
        $user = self::guard();
        if (!self::live()) {
            Studio::index($p);
            return;
        }
        $id = (int) query_param('id');
        $text = $id < 1 ? '' : match (query_param('about')) {
            'enquiry' => "Look at message $id in the inbox and draft a reply. I want to say: ",
            'booking' => "Look at booking request $id, check the opening hours, and suggest an answer.",
            default => '',
        };
        render('admin/assistant', self::common($user) + ['title' => 'Assistant', 'text' => $text, 'error' => null], 'admin');
    }

    /** Offer the assistant on another screen? */
    public static function offered(): bool
    {
        return self::live() && Setup::allowed(current_user());
    }

    /** The assistant's words, with addresses of admin screens as links. */
    public static function linked(string $text): string
    {
        return (string) preg_replace('~(?<![\w/.:])/admin(?:/[a-z0-9-]+)+(?![\w/])~', '<a href="$0">$0</a>', e($text));
    }

    public static function start(array $p): void
    {
        csrf_check();
        $user = self::guard();
        $text = input('message');
        $files = [];
        $error = self::refused($user, $text) ?? self::attach($user, $files);
        if ($error !== null) {
            if (!self::live()) {
                flash($error, 'error');
                redirect('/admin/assistant');
            }
            render('admin/assistant', self::common($user) + ['title' => 'Assistant', 'text' => $text, 'error' => $error], 'admin', 422);
            return;
        }
        $id = Tasks::start((int) $user['id'], 'ask', $text, files: $files);
        audit('create', 'agent_task', $id, 'asked the assistant');
        Worker::soon();
        redirect('/admin/assistant/' . $id);
    }

    public static function show(array $p): void
    {
        $user = self::guard();
        $task = Tasks::find((int) $p['id'], (int) $user['id']) ?? abort(404);
        self::page($user, $task);
    }

    private static function page(array $user, array $task, string $text = '', ?string $error = null): void
    {
        render('admin/assistant_talk', [
            'title' => $task['title'], 'task' => $task, 'messages' => Tasks::messages((int) $task['id']), 'proposals' => self::proposals((int) $task['id']),
            'cost' => (int) q_val('SELECT COALESCE(SUM(cost_microusd), 0) FROM agent_runs WHERE task_id = ?', [$task['id']]), 'closed' => Tasks::closed($task), 'problem' => Setup::problem(),
            'text' => $text, 'error' => $error, 'files' => self::attaches($user), 'slow' => self::slow($task), 'live' => self::live(), 'owner' => user_can($user, 'super_admin'),
        ], 'admin', $error !== null ? 422 : 200);
    }

    /** Waiting work that nothing picks up: the minute job is not running. */
    private static function slow(array $task): bool
    {
        return $task['status'] === 'queued' && strtotime($task['updated_at'] . ' UTC') < time() - 120 && !Worker::busy();
    }

    /** New lines of a conversation, for the script that keeps the page current. */
    public static function messages(array $p): void
    {
        $user = self::guard();
        $task = Tasks::find((int) $p['id'], (int) $user['id']);
        if ($task === null) {
            json_out(['error' => 'Not found.'], 404);
        }
        json_out(['status' => $task['status'], 'stopping' => (bool) $task['stop_requested'], 'slow' => self::slow($task),
            'messages' => array_map(static fn (array $m): array => ['id' => (int) $m['id'], 'role' => $m['role'], 'text' => $m['body'], 'files' => array_column(Tasks::files($m['files']), 'name')], Tasks::messages((int) $task['id'], max(0, (int) query_param('after', '0'))))]);
    }

    public static function reply(array $p): void
    {
        csrf_check();
        $user = self::guard();
        $task = Tasks::find((int) $p['id'], (int) $user['id']) ?? abort(404);
        $text = input('message');
        $files = [];
        $error = $task['kind'] !== 'ask' ? 'This one cannot be answered. Start a new conversation.' : (self::refused($user, $text) ?? Tasks::refuses($task) ?? self::attach($user, $files));
        if ($error === null) {
            try {
                Tasks::reply($task, $text, $files);
            } catch (\DomainException $e) {
                $error = $e->getMessage();
            }
        }
        if ($error !== null) {
            self::page($user, $task, $text, $error);
            return;
        }
        audit('update', 'agent_task', (int) $task['id'], 'answered the assistant');
        Worker::soon();
        redirect('/admin/assistant/' . $task['id'] . '#end');
    }

    public static function stop(array $p): void
    {
        csrf_check();
        $user = self::guard();
        $task = Tasks::find((int) $p['id'], (int) $user['id']) ?? abort(404);
        Tasks::stop($task);
        audit('update', 'agent_task', (int) $task['id'], 'stopped the assistant');
        flash('The assistant stops after the step it is on.');
        redirect('/admin/assistant/' . $task['id']);
    }

    /** May this person attach files? The same rule as uploading on the Media screen. */
    private static function attaches(array $user): bool
    {
        return self::live() && user_can($user, 'gallery_media');
    }

    /**
     * Put the attached files in the media library, under this person's name: the same as
     * uploading them there. All or none. @param list<int> $ids gets their numbers
     * @return ?string why not
     */
    private static function attach(array $user, array &$ids): ?string
    {
        $files = media_files_list($_FILES['files'] ?? []);
        if ($files === []) {
            return null;
        }
        if (!self::attaches($user)) {
            throw new \Core\HttpException(403);
        }
        if (count($files) > self::MAX_FILES) {
            return 'Attach at most ' . self::MAX_FILES . ' files to one message. Nothing was sent.';
        }
        $wrong = $ready = [];
        foreach ($files as $f) {
            try {
                $u = media_upload_from_files($f);
                media_validate($u['tmp'], $u['name'], $u['size']);
                $ready[] = $u;
            } catch (\Core\UploadException $e) {
                $wrong[] = basename((string) $f['name']) . ': ' . $e->getMessage();
            }
        }
        if ($wrong !== []) {
            return implode(' ', $wrong) . ' Nothing was sent. Choose the files again.';
        }
        foreach ($ready as $u) {
            $ids[] = $id = media_store($u['tmp'], $u['name'], $u['size'], (int) $user['id']);
            audit('upload', 'media', $id, $u['name']);
        }
        return null;
    }

    /** Why a message cannot be sent, or null. */
    private static function refused(array $user, string $text): ?string
    {
        $why = Setup::problem();
        return match (true) {
            $why !== null => 'The assistant is not ready yet. ' . $why,
            trim($text) === '' => 'Write what you want changed.',
            mb_strlen($text) > self::MAX_MESSAGE => 'Keep it under ' . number_format(self::MAX_MESSAGE) . ' characters.',
            \Agent\Brief::unsafe($text) !== null => 'This looks like it holds ' . \Agent\Brief::unsafe($text) . '. It was not sent. Take that out first.',
            (int) q_val('SELECT COUNT(*) FROM agent_messages m JOIN agent_tasks t ON t.id = m.task_id WHERE t.user_id = ? AND m.role = ? AND m.created_at > UTC_TIMESTAMP() - INTERVAL 1 HOUR', [$user['id'], 'person']) >= self::PER_HOUR => 'That is a lot of messages in one hour. Wait a little.',
            default => null,
        };
    }

    private static function common(array $user): array
    {
        return ['files' => self::attaches($user), 'problem' => Setup::problem(), 'recent' => Tasks::recent((int) $user['id'], 20), 'waiting' => Proposals::waiting($user), 'owner' => user_can($user, 'super_admin'),
            'company' => Setup::company(Setup::get()), 'cron' => health_cron_running() || function_exists('fastcgi_finish_request')];
    }

    /** @return list<array> the proposals of one conversation, whatever became of them */
    private static function proposals(int $taskId): array
    {
        return array_merge(Proposals::list(current_user(), 'waiting', $taskId), Proposals::list(current_user(), 'decided', $taskId));
    }

    // ---- Proposed changes -----------------------------------------------------

    public static function changes(array $p): void
    {
        $user = self::guard();
        $tab = query_param('show') === 'decided' ? 'decided' : 'waiting';
        render('admin/assistant_changes', ['title' => 'Proposed changes', 'tab' => $tab, 'proposals' => Proposals::list($user, $tab, null, 100), 'waiting' => Proposals::waiting($user)], 'admin');
    }

    /** @return array{0:array, 1:array} the person and a proposal they may decide on */
    private static function proposal(array $p): array
    {
        $user = self::guard();
        $x = Proposals::find((int) $p['id']);
        if ($x === null) {
            abort(404);
        }
        if (!Proposals::may($user, $x)) {
            throw new \Core\HttpException(403);
        }
        return [$user, $x];
    }

    public static function change(array $p): void
    {
        [$user, $x] = self::proposal($p);
        self::changePage($user, $x);
    }

    /** @param array<string,string> $typed the person's own wording, when it could not be sent */
    private static function changePage(array $user, array $x, array $typed = [], ?string $error = null): void
    {
        $decode = static fn (?string $j): ?array => $j === null ? null : (array) json_decode($j, true);
        [$before, $after] = [$decode($x['before_json']), $decode($x['after_json'])];
        $final = Changes::final((string) $x['kind']);
        render('admin/assistant_change', [
            'final' => $final, 'look' => $x['status'] === 'waiting' ? Proposals::look($x, $user) : null, 'words' => $final ? (array) $after : [], 'typed' => $typed, 'error' => $error,
            'title' => ucfirst((string) $x['summary']), 'x' => $x, 'rows' => Diff::rows((string) $x['kind'], (string) $x['item_type'], $before, $after), 'new' => $new = Diff::appears((string) $x['kind'], $before, $after),
            'about' => $about = $x['kind'] === 'media', 'pictures' => array_values(array_filter(array_map(media_find(...), $about ? [(int) $x['item_id']] : Diff::pictures($new ? null : $before, $after)), static fn (?array $m): bool => $m !== null && $m['kind'] === 'image')),
            'task' => $x['task_id'] !== null ? Tasks::find((int) $x['task_id'], (int) $user['id']) : null, 'edit' => self::editor($x), 'undone' => $x['change_id'] !== null && q_val('SELECT undone_at FROM agent_changes WHERE id = ?', [$x['change_id']]) !== null,
            'usage' => $x['kind'] === 'swap' ? media_usage((int) $x['item_id']) : null,
            'preview' => $x['kind'] === 'publish' || ($x['kind'] === 'content' && $x['item_type'] === 'page' && $x['item_id'] !== null) ? '/admin/pages/' . (int) $x['item_id'] . '/preview' : null,
        ], 'admin', $error !== null ? 422 : 200);
    }

    /** The screen where the same thing is changed by hand. */
    private static function editor(array $x): ?string
    {
        $type = $x['kind'] === 'content' ? content_type_by_item((string) $x['item_type']) : null;
        $id = (int) $x['item_id'];
        return match (true) {
            $x['kind'] === 'publish' => "/admin/pages/$id/builder",
            $type !== null && $id > 0 => '/admin/' . array_search($type, content_types(), true) . "/$id/edit",
            $x['kind'] === 'reply' => ($x['item_type'] === 'booking' ? '/admin/bookings/' : '/admin/inbox/') . $id,
            $x['kind'] === 'decision' => \Agent\Tools\Decisions::screen((string) $x['item_type'], $id),
            $x['kind'] === 'radio' => $x['item_type'] === 'radio_slot' ? '/admin/radio/schedule' : '/admin/radio/playlists',
            $x['kind'] === 'menu' => '/admin/menus',
            $x['kind'] === 'hours' => '/admin/hours',
            $x['kind'] === 'media' => "/admin/media/$id",
            in_array($x['kind'], ['files', 'bin'], true) => '/admin/media',
            $x['kind'] === 'swap' => "/admin/media/$id",
            $x['kind'] === 'settings' && $x['item_type'] === 'settings' => match ($x['tool']) {
                'features_set', 'site_kind_set' => '/admin/settings/features', 'design_set' => '/admin/design', default => '/admin/settings',
            },
            default => null,
        };
    }

    public static function approve(array $p): void
    {
        csrf_check();
        [$user, $x] = self::proposal($p);
        $final = Changes::final((string) $x['kind']);
        $typed = [];
        foreach ($final ? ['subject', 'message', 'note'] : [] as $k) {
            if (is_string($_POST["edit_$k"] ?? null)) {
                $typed[$k] = trim(str_replace("\r\n", "\n", $_POST["edit_$k"]));
            }
        }
        try {
            Proposals::approve((int) $x['id'], $typed, input('seen'));
            $how = $final ? q_val("SELECT JSON_UNQUOTE(JSON_EXTRACT(c.after_json, '$.delivery')) FROM agent_changes c JOIN agent_proposals p ON p.change_id = c.id WHERE p.id = ?", [$x['id']]) : null;
            flash('Done: ' . $x['summary'] . '.' . match (true) {
                !$final => ' You can undo it under History.',
                $how === 'queued' => ' The email could not be sent right away. It is tried again, unless the address was refused.',
                $how === 'not_sent' => ' The email could not be sent: this address cannot receive email.',
                default => '',
            }, in_array($how, ['queued', 'not_sent'], true) ? 'info' : 'success');
        } catch (ToolError $e) {
            $x = Proposals::find((int) $x['id']);
            if ($final && $x['status'] === 'waiting') { // keep what the person typed
                self::changePage($user, $x, $typed, $e->getMessage());
                return;
            }
            flash($e->getMessage(), 'error');
            redirect('/admin/assistant/changes/' . $x['id']);
        }
        redirect('/admin/assistant/changes');
    }

    public static function reject(array $p): void
    {
        csrf_check();
        [, $x] = self::proposal($p);
        try {
            Proposals::reject((int) $x['id'], mb_substr(input('note'), 0, 500));
            flash('Rejected. Nothing was changed.');
        } catch (ToolError $e) {
            flash($e->getMessage(), 'error');
        }
        redirect('/admin/assistant/changes');
    }

    // ---- Regular tasks --------------------------------------------------------

    public static function regular(array $p): void
    {
        $user = self::guard();
        self::regularPage($user, ['rule' => 'weekly', 'weekday' => '1', 'monthday' => '1', 'at' => '08:00'], []);
    }

    private static function regularPage(array $user, array $values, array $errors): void
    {
        if (!self::live()) {
            abort(404); // a local draft site has nothing to look after
        }
        render('admin/assistant_regular', ['title' => 'Regular tasks', 'tasks' => Schedules::of((int) $user['id']), 'values' => $values, 'errors' => $errors, 'problem' => Setup::problem(), 'owner' => user_can($user, 'super_admin'),
            'cron' => health_cron_running(), 'limit' => (float) Setup::get()['task_limit']], 'admin', $errors ? 422 : 200);
    }

    public static function addRegular(array $p): void
    {
        csrf_check();
        $user = self::guard();
        $in = ['ask' => input('ask'), 'rule' => input('rule'), 'weekday' => input('weekday'), 'monthday' => input('monthday'), 'at' => input('at')];
        $dayField = $in['rule'] === 'monthly' ? 'monthday' : 'weekday';
        $errors = self::live() ? Schedules::add((int) $user['id'], ['day' => $in[$dayField]] + $in) : [];
        if (isset($errors['day'])) {
            $errors[$dayField] = $errors['day'];
            unset($errors['day']);
        }
        if ($errors || !self::live()) {
            self::regularPage($user, $in, $errors);
            return;
        }
        audit('create', 'agent_schedule', null, $in['ask']);
        flash('Added. The result of each run is a conversation under Assistant.');
        redirect('/admin/assistant/regular');
    }

    public static function turnRegular(array $p): void
    {
        csrf_check();
        $user = self::guard();
        $s = Schedules::find((int) $p['id'], (int) $user['id']) ?? abort(404);
        Schedules::turn($s, input('on') === '1');
        audit('update', 'agent_schedule', (int) $s['id'], input('on') === '1' ? 'switched on' : 'switched off');
        flash(input('on') === '1' ? 'Switched on.' : 'Switched off.');
        redirect('/admin/assistant/regular');
    }

    public static function removeRegular(array $p): void
    {
        csrf_check();
        $user = self::guard();
        $s = Schedules::find((int) $p['id'], (int) $user['id']) ?? abort(404);
        Schedules::remove($s);
        audit('delete', 'agent_schedule', (int) $s['id'], (string) $s['ask']);
        flash('Removed.');
        redirect('/admin/assistant/regular');
    }

    // ---- History --------------------------------------------------------------

    public static function history(array $p): void
    {
        $user = self::guard();
        $rows = q_all('SELECT c.id, c.kind, c.item_type, c.item_id, c.summary, c.undone_at, c.created_at, JSON_UNQUOTE(JSON_EXTRACT(c.after_json, "$.delivery")) AS delivery, u.display_name AS person, r.model FROM agent_changes c LEFT JOIN users u ON u.id = c.user_id LEFT JOIN agent_runs r ON r.id = c.run_id ORDER BY c.id DESC LIMIT 200');
        render('admin/assistant_history', ['title' => 'History', 'changes' => array_values(array_filter($rows, static fn (array $c): bool => user_can($user, Changes::permission((string) $c['kind'], (string) $c['item_type']))))], 'admin');
    }

    public static function undo(array $p): void
    {
        csrf_check();
        $user = self::guard();
        try {
            // The person decides here themselves, so nothing waits for approval.
            $what = Changes::undo((int) $p['id'], new Context((int) $user['id'], null, null, live: self::live(), approved: true));
            flash('Undone: ' . $what . '.');
        } catch (ToolError $e) {
            flash($e->getMessage(), 'error');
        }
        redirect('/admin/assistant/history');
    }
}
