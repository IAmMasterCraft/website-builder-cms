<?php
declare(strict_types=1);

namespace Admin;

/**
 * H2 reviewer side: Admin → Proposals (tabs by status, chapter, sender and
 * search filters, CSV), one proposal with its files, history and internal
 * notes, the status change with a note to the proposer, "make a draft
 * project", and delete. Permission `proposals`; chapter admins see and act
 * only on their chapters' proposals (404 outside them).
 */
final class Proposals
{
    private const PER = 50;

    private static function filters(): array
    {
        $status = query_param('status', 'open');
        return [
            'status' => isset(PROPOSAL_STATUSES[$status]) || in_array($status, ['all', 'open'], true) ? $status : 'open',
            'chapter' => (string) max(0, input_int('chapter', 0, true)),
            'from' => in_array(query_param('from'), ['member', 'group'], true) ? query_param('from') : '',
            'q' => mb_substr(query_param('q'), 0, 100),
        ];
    }

    private static function sqlFilters(array $f): array
    {
        return ['status' => $f['status'] === 'all' ? '' : $f['status']] + $f;
    }

    public static function index(array $p): void
    {
        require_permission('proposals');
        $f = self::filters();
        $page = max(1, input_int('page', 1, true));
        $list = proposal_admin_list(self::sqlFilters($f), self::PER, ($page - 1) * self::PER);
        render('admin/proposals_index', [
            'title' => 'Proposals', 'rows' => $list['rows'], 'total' => $list['total'], 'page' => $page, 'per' => self::PER, 'filters' => $f,
            'counts' => proposal_status_counts(['chapter' => $f['chapter'], 'from' => $f['from'], 'q' => $f['q']]), 'scoped' => admin_is_scoped(),
            'chapters' => feature_on('branches') ? scope_chapter_options() : [],
        ], 'admin');
    }

    public static function csv(array $p): void
    {
        require_permission('proposals');
        $f = self::filters();
        $rows = proposal_csv_rows(self::sqlFilters($f));
        audit('export', 'proposals', null, (count($rows) - 1) . ' rows' . ($f['status'] !== 'all' ? ', ' . $f['status'] : ''));
        workflow_csv_out('proposals-' . gmdate('Y-m-d') . '.csv', $rows);
    }

    public static function show(array $p): void
    {
        $user = require_permission('proposals');
        $x = proposal_admin_find((int) $p['id']);
        $old = take_old_input();
        render('admin/proposal_show', [
            'title' => 'Proposal: ' . $x['title'], 'x' => $x, 'history' => workflow_history('proposal', (int) $x['id']),
            'files' => attachments_for('proposal', (int) $x['id']), 'moves' => proposal_moves($x),
            'values' => $old['values'], 'errors' => $old['errors'],
            'can_project' => user_can($user, 'content'), 'project_category' => proposal_project_category(),
            'reports' => feature_on('reports') ? q_all('SELECT r.id, r.title, r.status FROM reports r WHERE r.proposal_id = ? ORDER BY r.activity_date DESC', [(int) $x['id']]) : [],
        ], 'admin');
    }

    public static function decide(array $p): void
    {
        csrf_check();
        $admin = require_permission('proposals');
        $x = proposal_admin_find((int) $p['id']);
        $status = input('status');
        $note = is_string($_POST['note'] ?? null) ? $_POST['note'] : '';
        $error = proposal_decide((int) $x['id'], $status, $note, $admin);
        if ($error !== null) {
            remember_input($_POST, ['note' => $error]);
            flash($error, 'error');
            redirect('/admin/proposals/' . $x['id'] . '#decide');
        }
        audit('status', 'proposal', (int) $x['id'], mb_substr($x['title'] . ': ' . $x['status'] . ' -> ' . $status, 0, 250));
        flash('Status changed to “' . PROPOSAL_STATUSES[$status] . '”. The proposer was emailed.');
        redirect('/admin/proposals/' . $x['id']);
    }

    public static function note(array $p): void
    {
        csrf_check();
        $admin = require_permission('proposals');
        $x = proposal_admin_find((int) $p['id']);
        $error = proposal_internal_note((int) $x['id'], is_string($_POST['internal_note'] ?? null) ? $_POST['internal_note'] : '', $admin);
        if ($error !== null) {
            remember_input($_POST, ['internal_note' => $error]);
            redirect('/admin/proposals/' . $x['id'] . '#internal');
        }
        audit('note', 'proposal', (int) $x['id'], mb_substr($x['title'] . ': internal note', 0, 250));
        flash('Internal note added. The proposer does not see it.');
        redirect('/admin/proposals/' . $x['id'] . '#history');
    }

    public static function project(array $p): void
    {
        csrf_check();
        $admin = require_permission('proposals');
        $x = proposal_admin_find((int) $p['id']);
        if (!user_can($admin, 'content')) {
            throw new \Core\HttpException(403);
        }
        [$postId, $error] = proposal_make_project((int) $x['id'], $admin);
        if ($error !== null) {
            flash($error, 'error');
            redirect('/admin/proposals/' . $x['id']);
        }
        audit('create', 'post', $postId, mb_substr('Draft project from proposal #' . $x['id'] . ': ' . $x['title'], 0, 250));
        audit('project', 'proposal', (int) $x['id'], mb_substr($x['title'] . ' -> post #' . $postId, 0, 250));
        flash('A draft project was made from the proposal. Check it, add a cover image and publish it when it is ready.');
        redirect('/admin/posts/' . $postId . '/edit');
    }

    public static function delete(array $p): void
    {
        csrf_check();
        require_permission('proposals');
        $x = proposal_admin_find((int) $p['id']);
        proposal_delete((int) $x['id']);
        audit('delete', 'proposal', (int) $x['id'], mb_substr($x['title'] . ' (' . proposal_proposer($x) . ')', 0, 250));
        flash('Proposal deleted, with its files.');
        redirect('/admin/proposals');
    }
}
