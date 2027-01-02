<?php
declare(strict_types=1);

namespace Admin;

/** Vacancies the job finder found (waiting for a person) and the job lists it reads. */
final class JobFinder
{
    public const TABS = ['confirmed' => 'Confirmed', 'unconfirmed' => 'Needs checking', 'suspicious' => 'Suspicious'];
    private const PER = 50;

    public static function index(array $p): void
    {
        require_permission('jobs');
        $tab = self::tab(query_param('tab'));
        $counts = job_finds_counts();
        $pg = paging(self::PER);
        $rows = q_all("SELECT f.*, s.name AS source_name FROM job_finds f JOIN job_sources s ON s.id = f.source_id WHERE f.status = 'new' AND f.verdict = ?
            ORDER BY f.posted_on IS NULL, f.posted_on DESC, f.id DESC LIMIT " . $pg['per'] . ' OFFSET ' . $pg['offset'], [$tab]);
        render('admin/job_finds', ['title' => 'Found jobs', 'rows' => $rows, 'tab' => $tab, 'counts' => $counts, 'page' => $pg['page'], 'pages' => max(1, (int) ceil($counts[$tab] / $pg['per'])),
            'sources' => (int) q_val('SELECT COUNT(*) FROM job_sources')], 'admin');
    }

    /** Approve or dismiss the ticked vacancies. Those not confirmed also need the "I checked" box. */
    public static function decide(array $p): void
    {
        csrf_check();
        $user = require_permission('jobs');
        $tab = self::tab(input('tab'));
        $ids = array_slice(array_values(array_unique(array_map('intval', is_array($_POST['ids'] ?? null) ? array_filter($_POST['ids'], 'is_scalar') : []))), 0, self::PER);
        $approve = input('do') === 'approve';
        $checked = input('checked') === '1';
        $back = '/admin/jobs/finder?tab=' . $tab;
        if ($ids === [] || !in_array(input('do'), ['approve', 'dismiss'], true)) {
            flash('Tick at least one job first.', 'error');
            redirect($back);
        }
        if ($approve && $tab !== 'confirmed' && !$checked) {
            flash('These are not confirmed. Tick “I asked the employer myself” if you did.', 'error');
            redirect($back);
        }
        $done = 0;
        foreach ($ids as $id) {
            $job = $approve ? job_find_approve($id, (int) $user['id'], $checked) : null;
            if ($approve ? $job !== null : job_find_dismiss($id)) {
                $done++;
                audit($approve ? 'approve' : 'reject', $approve ? 'job' : 'job_find', $approve ? $job : $id, $approve && $checked ? 'checked with the employer' : '');
            }
        }
        $left = count($ids) - $done;
        flash(($approve ? pluralise($done, 'job') . ' put on the board.' : pluralise($done, 'job') . ' dismissed.') . ($left > 0 ? ' ' . pluralise($left, 'job') . ' could not be changed (closed, or decided already).' : ''), $done > 0 ? 'success' : 'error');
        redirect($back);
    }

    public static function sources(array $p): void
    {
        require_permission('jobs');
        $rows = q_all("SELECT s.*, (SELECT COUNT(*) FROM job_finds f WHERE f.source_id = s.id AND f.status = 'new') AS waiting,
            (SELECT COUNT(*) FROM job_finds f JOIN jobs j ON j.id = f.job_id WHERE f.source_id = s.id AND j.status = 'published') AS live FROM job_sources s ORDER BY s.name");
        render('admin/job_sources', ['title' => 'Job sources', 'rows' => $rows], 'admin');
    }

    public static function create(array $p): void
    {
        require_permission('jobs');
        self::form(null);
    }

    public static function edit(array $p): void
    {
        require_permission('jobs');
        self::form(job_source_find((int) $p['id']) ?? abort(404));
    }

    private static function form(?array $source): void
    {
        $old = take_old_input();
        render('admin/job_source_form', ['title' => $source === null ? 'Add a job source' : $source['name'], 'source' => $source,
            'values' => $old['values'] + ($source ?? ['role' => 'employer', 'is_active' => '1']), 'errors' => $old['errors']], 'admin');
    }

    public static function store(array $p): void
    {
        self::save(null);
    }

    public static function update(array $p): void
    {
        self::save((int) $p['id']);
    }

    private static function save(?int $id): void
    {
        csrf_check();
        $user = require_permission('jobs');
        $old = $id === null ? null : (job_source_find($id) ?? abort(404));
        [$d, $errors] = job_source_validate($_POST);
        if ($errors) {
            // An unticked box sends nothing; say so, or the form would show the stored value again.
            remember_input($_POST + ['is_active' => '0'], $errors);
            redirect($id === null ? '/admin/jobs/sources/new' : '/admin/jobs/sources/' . $id);
        }
        $sid = job_source_save($d, $old, input('confirmed') === '1', (int) $user['id']);
        audit($id === null ? 'create' : 'update', 'job_source', $sid, $d['name']);
        flash('Source saved.' . ($d['is_active'] ? ' Choose “Read now”, or wait for the next round.' : ''));
        redirect('/admin/jobs/sources');
    }

    public static function read(array $p): void
    {
        csrf_check();
        require_permission('jobs');
        $source = job_source_find((int) $p['id']) ?? abort(404);
        session_write_close(); // a slow site must not hold up the admin's other tabs
        set_time_limit(180);
        $free = (int) q_val("SELECT GET_LOCK('gather_job_finder', 0)") === 1;
        $line = $free ? job_source_run($source) : 'The job finder is reading right now. Try again in a few minutes.';
        if ($free) {
            q_val("SELECT RELEASE_LOCK('gather_job_finder')");
        }
        session_open();
        audit('read', 'job_source', (int) $source['id'], $line);
        flash($line, $free && (string) q_val('SELECT last_error FROM job_sources WHERE id = ?', [$source['id']]) === '' ? 'success' : 'error');
        redirect('/admin/jobs/sources');
    }

    public static function delete(array $p): void
    {
        csrf_check();
        require_permission('jobs');
        $source = job_source_find((int) $p['id']) ?? abort(404);
        job_source_delete((int) $source['id']);
        audit('delete', 'job_source', (int) $source['id'], (string) $source['name']);
        flash('Source deleted. Its jobs are off the board.');
        redirect('/admin/jobs/sources');
    }

    private static function tab(string $tab): string
    {
        return array_key_exists($tab, self::TABS) ? $tab : 'confirmed';
    }
}
