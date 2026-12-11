<?php
declare(strict_types=1);

namespace Admin;

/**
 * H1 admin side: Admin → Volunteers (applications by status and area, the
 * decision with a note, CSV) and Volunteering areas (global list). Permission
 * `volunteers`. Chapter admins see and decide only applications of their
 * chapters' members (404 outside them) and cannot open the areas (route
 * guard: 403).
 */
final class Volunteers
{
    private const PER = 50;

    private static function filters(): array
    {
        $status = query_param('status', 'pending');
        return [
            'status' => isset(VOLUNTEER_STATUSES[$status]) || $status === 'all' ? $status : 'pending',
            'area' => (string) max(0, input_int('area', 0, true)),
            'chapter' => (string) max(0, input_int('chapter', 0, true)),
            'q' => mb_substr(query_param('q'), 0, 100),
        ];
    }

    /** The filters as SQL sees them ("all" = no status). */
    private static function sqlFilters(array $f): array
    {
        return ['status' => $f['status'] === 'all' ? '' : $f['status']] + $f;
    }

    public static function index(array $p): void
    {
        require_permission('volunteers');
        $f = self::filters();
        $page = max(1, input_int('page', 1, true));
        $list = volunteer_admin_list(self::sqlFilters($f), self::PER, ($page - 1) * self::PER);
        render('admin/volunteers_index', [
            'title' => 'Volunteers', 'rows' => $list['rows'], 'total' => $list['total'], 'page' => $page, 'per' => self::PER, 'filters' => $f,
            'counts' => volunteer_status_counts(['area' => $f['area'], 'chapter' => $f['chapter'], 'q' => $f['q']]),
            'areas' => volunteer_areas(), 'scoped' => admin_is_scoped(),
            'chapters' => feature_on('branches') ? scope_chapter_options() : [],
        ], 'admin');
    }

    public static function csv(array $p): void
    {
        require_permission('volunteers');
        $f = self::filters();
        $rows = volunteer_csv_rows(self::sqlFilters($f));
        audit('export', 'volunteer_applications', null, (count($rows) - 1) . ' rows' . ($f['status'] !== 'all' ? ', ' . $f['status'] : ''));
        workflow_csv_out('volunteers-' . gmdate('Y-m-d') . '.csv', $rows);
    }

    public static function show(array $p): void
    {
        require_permission('volunteers');
        $x = volunteer_admin_find((int) $p['id']);
        $old = take_old_input();
        render('admin/volunteer_show', [
            'title' => 'Volunteer: ' . member_full_name($x), 'x' => $x, 'history' => workflow_history('volunteer_application', (int) $x['id']),
            'others' => q_all('SELECT x.id, x.status, a.name AS area_name FROM volunteer_applications x JOIN volunteer_areas a ON a.id = x.area_id WHERE x.member_id = ? AND x.id <> ? ORDER BY x.created_at DESC', [(int) $x['member_id'], (int) $x['id']]),
            'values' => $old['values'], 'errors' => $old['errors'], 'can_members' => user_can(current_user(), 'members'),
        ], 'admin');
    }

    public static function decide(array $p): void
    {
        csrf_check();
        $admin = require_permission('volunteers');
        $x = volunteer_admin_find((int) $p['id']);
        $status = input('decision');
        $note = input('note');
        if (!in_array($status, ['approved', 'declined'], true)) {
            remember_input($_POST, ['decision' => 'Choose approve or decline.']);
            redirect('/admin/volunteers/' . $x['id']);
        }
        if (mb_strlen($note) > WORKFLOW_NOTE_MAX) {
            remember_input($_POST, ['note' => 'Keep the note under 1,000 characters.']);
            redirect('/admin/volunteers/' . $x['id']);
        }
        $error = volunteer_decide((int) $x['id'], $status, $note, $admin);
        if ($error !== null) {
            flash($error, 'error');
            redirect('/admin/volunteers/' . $x['id']);
        }
        audit($status === $x['status'] ? 'note' : ($status === 'approved' ? 'approve' : 'decline'), 'volunteer_application', (int) $x['id'],
            mb_substr(member_full_name($x) . ', ' . $x['area_name'] . ($status !== $x['status'] ? ': ' . $x['status'] . ' -> ' . $status : ': note'), 0, 250));
        flash($status === $x['status'] ? 'Note saved.' : ($status === 'approved' ? 'Application approved and the member emailed.' : 'Application declined and the member emailed.'));
        redirect('/admin/volunteers/' . $x['id']);
    }

    // ---- Areas (global list; never reached by chapter admins: scope route guard) -------------

    public static function areas(array $p): void
    {
        require_permission('volunteers');
        $old = take_old_input();
        render('admin/volunteer_areas', ['title' => 'Volunteering areas', 'areas' => volunteer_areas(), 'values' => $old['values'] + ['is_open' => '1'], 'errors' => $old['errors']], 'admin');
    }

    public static function storeArea(array $p): void
    {
        csrf_check();
        require_permission('volunteers');
        [$data, $errors] = volunteer_area_validate($_POST);
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/admin/volunteers/areas#new-area');
        }
        $id = db_insert('volunteer_areas', $data);
        audit('create', 'volunteer_area', $id, $data['name']);
        flash('Area added.');
        redirect('/admin/volunteers/areas');
    }

    private static function area(array $p): array
    {
        $a = volunteer_area((int) $p['id']);
        if ($a === null) {
            abort(404);
        }
        return $a;
    }

    public static function editArea(array $p): void
    {
        require_permission('volunteers');
        $a = self::area($p);
        $old = take_old_input();
        render('admin/volunteer_area_form', [
            'title' => 'Edit area: ' . $a['name'], 'area' => $a, 'values' => $old['values'] + array_map('strval', $a), 'errors' => $old['errors'],
            'applications' => (int) q_val('SELECT COUNT(*) FROM volunteer_applications WHERE area_id = ?', [(int) $a['id']]),
        ], 'admin');
    }

    public static function updateArea(array $p): void
    {
        csrf_check();
        require_permission('volunteers');
        $a = self::area($p);
        [$data, $errors] = volunteer_area_validate($_POST, $a);
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/admin/volunteers/areas/' . $a['id']);
        }
        db_update('volunteer_areas', (int) $a['id'], $data);
        audit('update', 'volunteer_area', (int) $a['id'], $data['name'] . ((int) $a['is_open'] !== $data['is_open'] ? ($data['is_open'] ? ', opened' : ', closed') : ''));
        flash('Area saved.');
        redirect('/admin/volunteers/areas');
    }

    public static function deleteArea(array $p): void
    {
        csrf_check();
        require_permission('volunteers');
        $a = self::area($p);
        if (q_val('SELECT id FROM volunteer_applications WHERE area_id = ? LIMIT 1', [(int) $a['id']]) !== null) {
            flash('This area has applications, so it cannot be deleted. Close it instead: members can then no longer apply for it.', 'error');
            redirect('/admin/volunteers/areas/' . $a['id']);
        }
        q('DELETE FROM volunteer_areas WHERE id = ?', [(int) $a['id']]);
        audit('delete', 'volunteer_area', (int) $a['id'], (string) $a['name']);
        flash('Area deleted.');
        redirect('/admin/volunteers/areas');
    }
}
