<?php
declare(strict_types=1);

namespace Admin;

/**
 * H7 admin side: partner offers to approve or decline (with a note the group
 * sees), partner openings (see and remove), CSV exports. Permission
 * `members` ("Members and groups"). Groups are site-wide, so chapter admins
 * never reach these screens (scope route guard: 403).
 */
final class Partners
{
    private const PER = 50;

    private static function guard(): array
    {
        $user = require_permission('members');
        if (admin_is_scoped($user)) {
            abort(403); // the route guard already refuses; checked again here
        }
        return $user;
    }

    private static function filters(): array
    {
        $status = query_param('status', 'pending');
        return [
            'status' => isset(PARTNER_OFFER_STATUSES[$status]) || $status === 'all' ? $status : 'pending',
            'group' => (string) max(0, input_int('group', 0, true)),
            'q' => mb_substr(query_param('q'), 0, 100),
        ];
    }

    private static function sqlFilters(array $f): array
    {
        return ['status' => $f['status'] === 'all' ? '' : $f['status']] + $f;
    }

    public static function index(array $p): void
    {
        self::guard();
        $f = self::filters();
        $page = max(1, input_int('page', 1, true));
        $list = partner_offer_admin_list(self::sqlFilters($f), self::PER, ($page - 1) * self::PER);
        render('admin/partner_offers_index', [
            'title' => 'Partner offers', 'rows' => $list['rows'], 'total' => $list['total'], 'page' => $page, 'per' => self::PER, 'filters' => $f,
            'counts' => partner_offer_status_counts(['group' => $f['group'], 'q' => $f['q']]), 'groups' => programme_group_options(),
        ], 'admin');
    }

    public static function csv(array $p): void
    {
        self::guard();
        $f = self::filters();
        $rows = partner_offer_csv_rows(self::sqlFilters($f));
        audit('export', 'partner_offers', null, (count($rows) - 1) . ' rows' . ($f['status'] !== 'all' ? ', ' . $f['status'] : ''));
        workflow_csv_out('partner-offers-' . gmdate('Y-m-d') . '.csv', $rows);
    }

    public static function show(array $p): void
    {
        self::guard();
        $o = partner_offer_admin_find((int) $p['id']);
        $old = take_old_input();
        render('admin/partner_offer_show', [
            'title' => 'Partner offer: ' . $o['name'], 'o' => $o, 'seen' => partner_offer_fingerprint($o), 'image' => media_find($o['image_media_id'] !== null ? (int) $o['image_media_id'] : null),
            'history' => workflow_history('partner_offer', (int) $o['id']), 'values' => $old['values'], 'errors' => $old['errors'],
        ], 'admin');
    }

    public static function decide(array $p): void
    {
        csrf_check();
        $admin = self::guard();
        $o = partner_offer_admin_find((int) $p['id']);
        $status = input('decision');
        $error = partner_offer_decide((int) $o['id'], $status, is_string($_POST['note'] ?? null) ? $_POST['note'] : '', $admin, input('seen'));
        if ($error === PARTNER_OFFER_CHANGED_ERROR) {
            flash($error, 'error');
            redirect('/admin/partners/' . $o['id']);
        }
        if ($error !== null) {
            remember_input($_POST, [in_array($status, ['approved', 'declined'], true) ? 'note' : 'decision' => $error]);
            flash($error, 'error');
            redirect('/admin/partners/' . $o['id'] . '#decide');
        }
        audit($status === $o['status'] ? 'note' : ($status === 'approved' ? 'approve' : 'decline'), 'partner_offer', (int) $o['id'],
            mb_substr($o['group_name'] . ': ' . $o['name'] . ($status !== $o['status'] ? ', ' . $o['status'] . ' -> ' . $status : ', note'), 0, 250));
        flash($status === $o['status'] ? 'Note saved.' : ($status === 'approved' ? 'Item approved: it now shows on the group’s page and to members. The group was emailed.' : 'Item declined. The group was emailed with your note.'));
        redirect('/admin/partners/' . $o['id']);
    }

    public static function delete(array $p): void
    {
        csrf_check();
        self::guard();
        $o = partner_offer_admin_find((int) $p['id']);
        partner_offer_delete((int) $o['id']);
        audit('delete', 'partner_offer', (int) $o['id'], mb_substr($o['group_name'] . ': ' . $o['name'], 0, 250));
        flash('Item removed.');
        redirect('/admin/partners?status=all');
    }

    // ---- Openings ---------------------------------------------------------------------------------

    private static function openingFilters(): array
    {
        $state = query_param('state', 'open');
        return [
            'state' => in_array($state, ['open', 'closed', 'all'], true) ? $state : 'open',
            'group' => (string) max(0, input_int('group', 0, true)),
            'q' => mb_substr(query_param('q'), 0, 100),
        ];
    }

    public static function openings(array $p): void
    {
        self::guard();
        $f = self::openingFilters();
        $page = max(1, input_int('page', 1, true));
        $sql = ['state' => $f['state'] === 'all' ? '' : $f['state']] + $f;
        $list = partner_opening_admin_list($sql, self::PER, ($page - 1) * self::PER);
        $counts = [];
        foreach (['open', 'closed', 'all'] as $s) {
            $counts[$s] = partner_opening_admin_list(['state' => $s === 'all' ? '' : $s, 'group' => $f['group'], 'q' => $f['q']], 1)['total'];
        }
        render('admin/partner_openings_index', [
            'title' => 'Partner openings', 'rows' => $list['rows'], 'total' => $list['total'], 'page' => $page, 'per' => self::PER, 'filters' => $f,
            'counts' => $counts, 'groups' => programme_group_options(),
        ], 'admin');
    }

    public static function openingsCsv(array $p): void
    {
        self::guard();
        $f = self::openingFilters();
        $rows = partner_opening_csv_rows(['state' => $f['state'] === 'all' ? '' : $f['state']] + $f);
        audit('export', 'partner_openings', null, (count($rows) - 1) . ' rows');
        workflow_csv_out('partner-openings-' . gmdate('Y-m-d') . '.csv', $rows);
    }

    public static function opening(array $p): void
    {
        self::guard();
        $o = partner_opening_admin_find((int) $p['id']);
        render('admin/partner_opening_show', ['title' => 'Partner opening: ' . $o['title'], 'o' => $o], 'admin');
    }

    public static function deleteOpening(array $p): void
    {
        csrf_check();
        self::guard();
        $o = partner_opening_admin_find((int) $p['id']);
        q('DELETE FROM partner_openings WHERE id = ?', [(int) $o['id']]);
        audit('delete', 'partner_opening', (int) $o['id'], mb_substr($o['group_name'] . ': ' . $o['title'], 0, 250));
        flash('Opening removed, with its list of interested members.');
        redirect('/admin/partners/openings');
    }
}
