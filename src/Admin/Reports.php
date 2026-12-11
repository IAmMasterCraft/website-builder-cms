<?php
declare(strict_types=1);

namespace Admin;

use Core\HttpException;
use Core\UploadException;

/**
 * H3 admin side. Writing: any admin writes reports (/admin/reports/new) and
 * edits their own while submitted or returned (/admin/reports/mine); a
 * chapter admin only for their chapters. Reviewing (permission `reports`):
 * the list with type, chapter, status and date filters, CSV, one report
 * with its files and history, acknowledge or return with a note, delete.
 * Report types (global list) and Settings → Reports (members' switch) are
 * closed to chapter admins.
 */
final class Reports
{
    private const PER = 50;

    private static function filters(): array
    {
        $status = query_param('status', 'submitted');
        $date = static fn (string $k): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', query_param($k)) ? query_param($k) : '';
        return [
            'status' => isset(REPORT_STATUSES[$status]) || $status === 'all' ? $status : 'submitted',
            'type' => (string) max(0, input_int('type', 0, true)),
            'chapter' => (string) max(0, input_int('chapter', 0, true)),
            'from' => $date('from'), 'to' => $date('to'),
            'q' => mb_substr(query_param('q'), 0, 100),
        ];
    }

    private static function sqlFilters(array $f): array
    {
        return ['status' => $f['status'] === 'all' ? '' : $f['status']] + $f;
    }

    // ---- Reviewing -------------------------------------------------------------------------------

    public static function index(array $p): void
    {
        require_permission('reports');
        $f = self::filters();
        $page = max(1, input_int('page', 1, true));
        $list = report_admin_list(self::sqlFilters($f), self::PER, ($page - 1) * self::PER);
        render('admin/reports_index', [
            'title' => 'Reports', 'rows' => $list['rows'], 'total' => $list['total'], 'page' => $page, 'per' => self::PER, 'filters' => $f,
            'counts' => report_status_counts(['type' => $f['type'], 'chapter' => $f['chapter'], 'from' => $f['from'], 'to' => $f['to'], 'q' => $f['q']]),
            'types' => report_types(), 'scoped' => admin_is_scoped(), 'chapters' => feature_on('branches') ? scope_chapter_options() : [],
        ], 'admin');
    }

    public static function csv(array $p): void
    {
        require_permission('reports');
        $f = self::filters();
        $rows = report_csv_rows(self::sqlFilters($f));
        audit('export', 'reports', null, (count($rows) - 1) . ' rows' . ($f['status'] !== 'all' ? ', ' . $f['status'] : ''));
        workflow_csv_out('reports-' . gmdate('Y-m-d') . '.csv', $rows);
    }

    public static function show(array $p): void
    {
        $user = require_permission('reports');
        $r = report_admin_find((int) $p['id']);
        $old = take_old_input();
        render('admin/report_show', [
            'title' => 'Report: ' . $r['title'], 'r' => $r, 'history' => workflow_history('report', (int) $r['id']), 'files' => attachments_for('report', (int) $r['id']),
            'moves' => REPORT_ADMIN_MOVES[$r['status']] ?? [], 'values' => $old['values'], 'errors' => $old['errors'],
            'own' => $r['user_id'] !== null && (int) $r['user_id'] === (int) $user['id'], 'can_proposals' => user_can($user, 'proposals') && feature_on('proposals'),
        ], 'admin');
    }

    public static function decide(array $p): void
    {
        csrf_check();
        $admin = require_permission('reports');
        $r = report_admin_find((int) $p['id']);
        $status = input('status');
        $error = report_decide((int) $r['id'], $status, is_string($_POST['note'] ?? null) ? $_POST['note'] : '', $admin);
        if ($error !== null) {
            remember_input($_POST, ['note' => $error]);
            flash($error, 'error');
            redirect('/admin/reports/' . $r['id'] . '#decide');
        }
        audit($status === 'acknowledged' ? 'acknowledge' : 'return', 'report', (int) $r['id'], mb_substr($r['title'] . ': ' . $r['status'] . ' -> ' . $status, 0, 250));
        flash($status === 'acknowledged' ? 'Report acknowledged.' : 'Report returned for changes. The writer was emailed.');
        redirect('/admin/reports/' . $r['id']);
    }

    public static function delete(array $p): void
    {
        csrf_check();
        require_permission('reports');
        $r = report_admin_find((int) $p['id']);
        report_delete((int) $r['id']);
        audit('delete', 'report', (int) $r['id'], mb_substr($r['title'] . ' (' . $r['author_name'] . ')', 0, 250));
        flash('Report deleted, with its files.');
        redirect('/admin/reports');
    }

    // ---- Writing (any admin) ------------------------------------------------------------------------

    /** @return array{0:list<int>,1:?string} */
    private static function files(array $user, int $keeping): array
    {
        [$uploads, $error] = attachments_validate(attachment_files_from_request('files'), $keeping);
        if ($error !== null) {
            return [[], $error];
        }
        try {
            return [attachments_store_media($uploads, (int) $user['id']), null];
        } catch (UploadException $e) {
            return [[], $e->getMessage()];
        }
    }

    public static function create(array $p): void
    {
        $user = require_staff();
        $old = take_old_input();
        render('admin/report_form', [
            'title' => 'Write a report', 'report' => null, 'files' => [], 'editable' => true,
            'values' => $old['values'] + ['activity_date' => (new \DateTimeImmutable('now', site_tz()))->format('Y-m-d')], 'errors' => $old['errors'],
            'types' => report_types(true), 'chapters' => report_chapter_choices($user), 'links' => report_link_options($user), 'history' => [],
        ], 'admin');
    }

    public static function store(array $p): void
    {
        csrf_check();
        $user = require_staff();
        [$data, $errors] = report_validate($_POST, $user);
        $mediaIds = [];
        if (!$errors) {
            [$mediaIds, $fileError] = self::files($user, 0);
            if ($fileError !== null) {
                $errors['files'] = $fileError;
            }
        }
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/admin/reports/new');
        }
        try {
            $id = report_create($user, $data, $mediaIds);
        } catch (\Throwable $e) {
            attachments_discard_media($mediaIds);
            throw $e;
        }
        scope_note_chapter($data['chapter_id']);
        audit('create', 'report', $id, mb_substr($data['title'], 0, 250));
        flash('Report sent.');
        redirect('/admin/reports/mine/' . $id);
    }

    public static function mine(array $p): void
    {
        $user = require_staff();
        render('admin/reports_mine', ['title' => 'My reports', 'rows' => reports_of_user((int) $user['id']), 'can_review' => user_can($user, 'reports')], 'admin');
    }

    private static function own(array $p, array $user): array
    {
        $r = q_one(REPORT_SELECT . ' WHERE r.id = ? AND r.user_id = ?', [(int) $p['id'], (int) $user['id']]);
        if ($r === null) {
            throw new HttpException(404);
        }
        return $r;
    }

    public static function mineShow(array $p): void
    {
        $user = require_staff();
        $r = self::own($p, $user);
        $old = take_old_input();
        render('admin/report_form', [
            'title' => $r['title'], 'report' => $r, 'files' => attachments_for('report', (int) $r['id']), 'editable' => in_array($r['status'], REPORT_EDITABLE, true),
            'values' => $old['values'] !== [] ? $old['values'] : report_form_values($r), 'errors' => $old['errors'],
            'types' => report_types(), 'chapters' => report_chapter_choices($user), 'links' => report_link_options_for($user, $r),
            'history' => workflow_history_for_owner('report', (int) $r['id'], (int) $user['id']),
        ], 'admin');
    }

    public static function mineUpdate(array $p): void
    {
        csrf_check();
        $user = require_staff();
        $r = self::own($p, $user);
        $back = '/admin/reports/mine/' . $r['id'];
        [$data, $errors] = report_validate($_POST, $user, $r);
        $mediaIds = [];
        if (!$errors) {
            $keeping = attachments_count('report', (int) $r['id']) - count(attachments_chosen('report', (int) $r['id'], $_POST['remove'] ?? []));
            [$mediaIds, $fileError] = self::files($user, $keeping);
            if ($fileError !== null) {
                $errors['files'] = $fileError;
            }
        }
        if ($errors) {
            remember_input($_POST, $errors);
            redirect($back);
        }
        try {
            $error = report_update((int) $r['id'], $user, $data, $mediaIds, $_POST['remove'] ?? []);
        } catch (\Throwable $e) {
            attachments_discard_media($mediaIds); // review of stage 2: as store() does
            throw $e;
        }
        if ($error !== null) {
            attachments_discard_media($mediaIds);
            flash($error, 'error');
            redirect($back);
        }
        scope_note_chapter($data['chapter_id']);
        audit('update', 'report', (int) $r['id'], mb_substr($data['title'], 0, 250));
        flash($r['status'] === 'returned' ? 'Report updated and sent again.' : 'Report updated.');
        redirect($back);
    }

    // ---- Report types (global; never reached by chapter admins: scope route guard) ---------------

    public static function types(array $p): void
    {
        require_permission('reports');
        $old = take_old_input();
        render('admin/report_types', ['title' => 'Report types', 'types' => report_types(), 'values' => $old['values'] + ['is_active' => '1'], 'errors' => $old['errors']], 'admin');
    }

    public static function storeType(array $p): void
    {
        csrf_check();
        require_permission('reports');
        [$data, $errors] = report_type_validate($_POST);
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/admin/reports/types#new-type');
        }
        $id = db_insert('report_types', $data);
        audit('create', 'report_type', $id, $data['name']);
        flash('Report type added.');
        redirect('/admin/reports/types');
    }

    private static function type(array $p): array
    {
        $t = report_type((int) $p['id']);
        if ($t === null) {
            abort(404);
        }
        return $t;
    }

    public static function editType(array $p): void
    {
        require_permission('reports');
        $t = self::type($p);
        $old = take_old_input();
        render('admin/report_type_form', [
            'title' => 'Edit report type: ' . $t['name'], 'type' => $t, 'values' => $old['values'] + array_map('strval', $t), 'errors' => $old['errors'],
            'reports' => (int) q_val('SELECT COUNT(*) FROM reports WHERE type_id = ?', [(int) $t['id']]),
        ], 'admin');
    }

    public static function updateType(array $p): void
    {
        csrf_check();
        require_permission('reports');
        $t = self::type($p);
        [$data, $errors] = report_type_validate($_POST, $t);
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/admin/reports/types/' . $t['id']);
        }
        db_update('report_types', (int) $t['id'], $data);
        audit('update', 'report_type', (int) $t['id'], $data['name'] . ((int) $t['is_active'] !== $data['is_active'] ? ($data['is_active'] ? ', in use again' : ', retired') : ''));
        flash('Report type saved.');
        redirect('/admin/reports/types');
    }

    public static function deleteType(array $p): void
    {
        csrf_check();
        require_permission('reports');
        $t = self::type($p);
        if (q_val('SELECT id FROM reports WHERE type_id = ? LIMIT 1', [(int) $t['id']]) !== null) {
            flash('Reports use this type, so it cannot be deleted. Untick “Offered for new reports” instead.', 'error');
            redirect('/admin/reports/types/' . $t['id']);
        }
        q('DELETE FROM report_types WHERE id = ?', [(int) $t['id']]);
        audit('delete', 'report_type', (int) $t['id'], (string) $t['name']);
        flash('Report type deleted.');
        redirect('/admin/reports/types');
    }

    // ---- Settings (super admin) ----------------------------------------------------------------------

    public static function settings(array $p): void
    {
        require_permission('super_admin');
        render('admin/report_settings', ['title' => 'Report settings', 'members_see' => reports_members_see(), 'chapters_on' => feature_on('branches')], 'admin');
    }

    public static function saveSettings(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $on = input('members_see') === '1';
        setting_set('reports.members_see', $on);
        audit('settings', 'reports', null, $on ? 'members read their chapter’s acknowledged reports' : 'reports for admins only');
        flash('Report settings saved.');
        redirect('/admin/settings/reports');
    }
}
