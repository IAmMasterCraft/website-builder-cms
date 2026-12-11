<?php
declare(strict_types=1);

namespace Admin;

/**
 * H5 admin side: Members → Type change requests. Permission `members`.
 * Approve (the member's type changes now) or decline with a note. Chapter
 * admins see and decide only their chapters' members' requests (404
 * outside them).
 */
final class TierRequests
{
    private const PER = 50;

    private static function filters(): array
    {
        $status = query_param('status', 'pending');
        return ['status' => isset(TIER_STATUSES[$status]) || $status === 'all' ? $status : 'pending', 'q' => mb_substr(query_param('q'), 0, 100)];
    }

    public static function index(array $p): void
    {
        require_permission('members');
        $f = self::filters();
        $page = max(1, input_int('page', 1, true));
        $list = tier_admin_list(['status' => $f['status'] === 'all' ? '' : $f['status'], 'q' => $f['q']], self::PER, ($page - 1) * self::PER);
        $old = take_old_input();
        render('admin/tier_requests', [
            'title' => 'Membership type requests', 'rows' => $list['rows'], 'total' => $list['total'], 'page' => $page, 'per' => self::PER, 'filters' => $f,
            'counts' => tier_status_counts(), 'errors' => $old['errors'], 'values' => $old['values'], 'payments_on' => feature_on('payments'),
        ], 'admin');
    }

    public static function csv(array $p): void
    {
        require_permission('members');
        $f = self::filters();
        $rows = tier_csv_rows(['status' => $f['status'] === 'all' ? '' : $f['status'], 'q' => $f['q']]);
        audit('export', 'tier_requests', null, (count($rows) - 1) . ' rows' . ($f['status'] !== 'all' ? ', ' . $f['status'] : ''));
        workflow_csv_out('membership-type-requests-' . gmdate('Y-m-d') . '.csv', $rows);
    }

    public static function decide(array $p): void
    {
        csrf_check();
        $admin = require_permission('members');
        $r = tier_admin_find((int) $p['id']);
        $status = input('decision');
        $note = input('note');
        $back = '/admin/members/tier-requests#request-' . $r['id'];
        if (!in_array($status, ['approved', 'declined'], true) || mb_strlen($note) > WORKFLOW_NOTE_MAX) {
            flash(mb_strlen($note) > WORKFLOW_NOTE_MAX ? 'Keep the note under 1,000 characters.' : 'Choose approve or decline.', 'error');
            redirect($back);
        }
        $error = tier_request_decide((int) $r['id'], $status, $note, $admin);
        if ($error !== null) {
            remember_input(['id' => (string) $r['id'], 'note' => $note], ['note' => $error]);
            flash($error, 'error');
            redirect($back);
        }
        audit($status === 'approved' ? 'approve' : 'decline', 'tier_request', (int) $r['id'],
            mb_substr(member_full_name($r) . ': ' . $r['current_type'] . ' -> ' . $r['to_type'] . ($status === 'approved' ? ' (type changed)' : ''), 0, 250));
        flash($status === 'approved'
            ? member_full_name($r) . ' is now ' . $r['to_type'] . '. They were emailed. Existing dues stay as they are.'
            : 'Request declined and the member emailed.');
        redirect('/admin/members/tier-requests');
    }
}
