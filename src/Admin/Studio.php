<?php
declare(strict_types=1);

namespace Admin;

use Agent\Brief;
use Agent\Models;
use Agent\Plan;
use Agent\Setup;
use Agent\Tasks;
use Agent\ToolError;
use Agent\Tools\Check;
use Agent\Tools\Notes;
use Agent\Worker;

/** From a brief to a finished draft site, on a local draft site only: brief, plan, build, what is missing. */
final class Studio
{
    private const FILES = ['md', 'txt', 'csv', 'html', 'htm', 'jpg', 'jpeg', 'png', 'webp', 'gif'];
    private const MAX_BYTES = 15_000_000;
    private const NOTES = 'notes.md';

    private static function guard(): array
    {
        $user = require_permission('super_admin');
        if (Assistant::live()) {
            abort(404); // a live site is never rebuilt from a brief
        }
        Assistant::guard();
        return $user;
    }

    public static function index(array $p): void
    {
        $user = self::guard();
        $dir = Worker::briefDir();
        $own = $dir !== null && is_file("$dir/" . self::NOTES) && !is_link("$dir/" . self::NOTES) ? (string) file_get_contents("$dir/" . self::NOTES) : '';
        $plan = Plan::current();
        $busy = q_one("SELECT * FROM agent_tasks WHERE status IN ('queued', 'working') ORDER BY id DESC LIMIT 1");
        render('admin/studio', [
            'title' => 'Build this site', 'problem' => Setup::problem(), 'files' => $dir !== null ? (new Brief($dir))->files() : [], 'notes' => $own, 'plan' => $plan, 'mark' => Plan::mark(), 'busy' => $busy,
            'recent' => Tasks::recent((int) $user['id'], 20), 'missing' => Notes::missing(), 'built' => (int) q_val("SELECT COUNT(*) FROM agent_tasks WHERE kind = 'build' AND status = 'ready'") > 0,
            'cron' => health_cron_running() || function_exists('fastcgi_finish_request'),
        ], 'admin');
    }

    public static function brief(array $p): void
    {
        csrf_check();
        self::guard();
        $dir = (string) Worker::briefDir(true);
        $text = str_replace("\r\n", "\n", input('notes'));
        $bad = [];
        if (mb_strlen($text) > 100_000) {
            $bad[] = 'The text is too long: save it as a file instead.';
        } elseif (($why = Brief::unsafe($text)) !== null) {
            $bad[] = "Your text looks like it holds $why, so it was not saved.";
        } elseif (is_link("$dir/" . self::NOTES)) {
            $bad[] = 'notes.md is a link to another file, so it was not saved.';
        } elseif (trim($text) !== '' || is_file("$dir/" . self::NOTES)) {
            file_put_contents("$dir/" . self::NOTES, $text, LOCK_EX);
        }
        $saved = 0;
        foreach (media_files_list($_FILES['files'] ?? []) as $f) {
            if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $why = self::store($f, $dir);
            $why === null ? $saved++ : $bad[] = $why;
        }
        audit('update', 'agent_brief', null, $saved . ' file(s) added');
        flash($bad ? implode(' ', $bad) : 'Brief saved.' . ($saved ? ' ' . pluralise($saved, 'file') . ' added.' : ''), $bad ? 'error' : 'success');
        redirect('/admin/assistant#brief');
    }

    /** Save one uploaded file under a plain name. @return ?string what is wrong */
    private static function store(array $f, string $dir): ?string
    {
        $shown = mb_substr(basename((string) $f['name']), 0, 80);
        if ((int) $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            return "$shown did not arrive. It may be too large for this server.";
        }
        $ext = strtolower(pathinfo($shown, PATHINFO_EXTENSION));
        if (!in_array($ext, self::FILES, true)) {
            return "$shown was not added: use text (.md, .txt, .csv, .html) or pictures (.jpg, .png, .webp, .gif).";
        }
        if ((int) $f['size'] > self::MAX_BYTES) {
            return "$shown is larger than 15 MB.";
        }
        if (in_array($ext, ['md', 'txt', 'csv', 'html', 'htm'], true)) {
            $why = Brief::unsafe((string) file_get_contents((string) $f['tmp_name']));
            if ($why !== null) {
                return "$shown looks like it holds $why, so it was not added.";
            }
        } elseif (@getimagesize((string) $f['tmp_name']) === false) {
            return "$shown is not a picture.";
        }
        $name = (slugify(pathinfo($shown, PATHINFO_FILENAME)) ?: 'file') . '.' . $ext;
        $to = "$dir/$name";
        if ($name === self::NOTES || is_link($to)) {
            return "$shown needs another name.";
        }
        return move_uploaded_file((string) $f['tmp_name'], $to) ? null : "$shown could not be saved.";
    }

    public static function removeFile(array $p): void
    {
        csrf_check();
        self::guard();
        $dir = Worker::briefDir();
        $name = input('file');
        // Only a name from the list, so nothing outside the folder can be meant.
        if ($dir !== null && in_array($name, array_column((new Brief($dir))->files(), 'file'), true) && unlink("$dir/$name")) {
            audit('delete', 'agent_brief', null, $name);
            flash("$name was removed from the brief.");
        } else {
            flash('That file could not be removed.', 'error');
        }
        redirect('/admin/assistant#brief');
    }

    /** Start planning, building or the second opinion. */
    public static function run(array $p): void
    {
        csrf_check();
        $user = self::guard();
        $kind = (string) $p['kind'];
        $dir = Worker::briefDir();
        $why = match (true) {
            Setup::problem() !== null => 'The assistant is not ready yet. ' . Setup::problem(),
            q_val("SELECT id FROM agent_tasks WHERE status IN ('queued', 'working') LIMIT 1") !== null => 'The assistant is still working. Wait until it has finished.',
            $kind === 'plan' && ($dir === null || trim((new Brief($dir))->corpus()) === '') => 'Add the brief first.',
            $kind === 'plan' && Plan::approved() => 'The plan is already approved.',
            $kind === 'build' && !Plan::approved() => 'Read and approve the plan first.',
            default => null,
        };
        if ($why !== null) {
            flash($why, 'error');
            redirect('/admin/assistant');
        }
        $limit = min(100.0, max(1.0, (float) (preg_match('/^\d{1,3}(\.\d{1,2})?$/', input('limit')) ? input('limit') : 10)));
        $id = Tasks::start((int) $user['id'], $kind, '', ['plan' => 'Read the brief and propose a plan', 'build' => 'Build the site', 'review' => 'A second opinion on the site'][$kind], 0, (int) round($limit * 1e6));
        audit('create', 'agent_task', $id, "$kind started, at most $$limit");
        Worker::soon();
        redirect('/admin/assistant/' . $id);
    }

    public static function approve(array $p): void
    {
        csrf_check();
        $user = self::guard();
        try {
            Plan::approve((int) $user['id'], mb_substr(input('answers'), 0, 8000), input('mark'));
            flash('Plan approved. You can build the site now.');
        } catch (\DomainException $e) {
            flash($e->getMessage(), 'error');
        }
        redirect('/admin/assistant#plan');
    }

    /** The free check: opens every page of the draft site. */
    public static function check(array $p): void
    {
        csrf_check();
        self::guard();
        set_time_limit(300);
        session_write_close(); // the check opens this same site
        try {
            $r = Check::run();
        } catch (ToolError) {
            session_start();
            flash('The site could not open its own pages. Start it so that it can answer several requests at once: PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:' . (parse_url(base_url(), PHP_URL_PORT) ?: 8080) . ' -t public public/index.php', 'error');
            redirect('/admin/assistant#check');
        }
        session_start();
        setting_set('agent.checked', ['at' => utc_now()] + $r);
        flash($r['problems'] ? pluralise(count($r['problems']), 'problem') . ' found.' : "No problems on {$r['pages']} pages.", $r['problems'] ? 'error' : 'success');
        redirect('/admin/assistant#check');
    }

    /** Dollars, for a form. */
    public static function budget(): string
    {
        return (string) min(10, Models::monthlyLimit());
    }
}
