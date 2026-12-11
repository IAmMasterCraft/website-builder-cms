<?php
declare(strict_types=1);

namespace Admin;

use Core\HttpException;
use Core\UploadException;

/**
 * H6 admin side. Handling (permission `expenses`, chapter admins for their
 * chapters): the list with status tabs, chapter, claimant and date filters
 * and paid/outstanding totals per currency, CSV (no bank details), one
 * claim with its lines, receipts, bank details and history, decisions
 * (query, approve, pay, decline; never on one's own claim), delete
 * (declined, withdrawn, or paid past the records period). Claiming: any
 * admin makes and follows their own claims (/admin/expenses/new, /mine).
 * Expense settings are for super admins.
 */
final class Expenses
{
    private const PER = 50;

    private static function filters(): array
    {
        $status = query_param('status', 'open');
        $date = static fn (string $k): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', query_param($k)) ? query_param($k) : '';
        return [
            'status' => isset(EXPENSE_STATUSES[$status]) || in_array($status, ['all', 'open'], true) ? $status : 'open',
            'chapter' => (string) max(0, input_int('chapter', 0, true)),
            'claimant' => (string) max(0, input_int('claimant', 0, true)),
            'from' => $date('from'), 'to' => $date('to'),
            'q' => mb_substr(query_param('q'), 0, 100),
        ];
    }

    private static function sqlFilters(array $f): array
    {
        return ['status' => $f['status'] === 'all' ? '' : $f['status']] + $f;
    }

    // ---- Handling ------------------------------------------------------------------------------------

    public static function index(array $p): void
    {
        $user = require_permission('expenses');
        $f = self::filters();
        $page = max(1, input_int('page', 1, true));
        $list = expense_admin_list(self::sqlFilters($f), self::PER, ($page - 1) * self::PER);
        $rest = ['chapter' => $f['chapter'], 'claimant' => $f['claimant'], 'from' => $f['from'], 'to' => $f['to'], 'q' => $f['q']];
        response_header('Cache-Control: private, no-store');
        render('admin/expenses_index', [
            'title' => 'Expense claims', 'rows' => $list['rows'], 'total' => $list['total'], 'page' => $page, 'per' => self::PER, 'filters' => $f,
            'counts' => expense_status_counts($rest), 'totals' => expense_totals($rest), 'user' => $user,
            'scoped' => admin_is_scoped(), 'chapters' => feature_on('branches') ? scope_chapter_options() : [], 'claimants' => expense_claimant_options(),
        ], 'admin');
    }

    public static function csv(array $p): void
    {
        require_permission('expenses');
        $f = self::filters();
        $rows = expense_csv_rows(self::sqlFilters($f));
        audit('export', 'expense_claims', null, (count($rows) - 1) . ' rows' . ($f['status'] !== 'all' ? ', ' . $f['status'] : ''));
        workflow_csv_out('expense-claims-' . gmdate('Y-m-d') . '.csv', $rows);
    }

    public static function show(array $p): void
    {
        $user = require_permission('expenses');
        $c = expense_admin_find((int) $p['id']);
        $old = take_old_input();
        $own = $c['user_id'] !== null && (int) $c['user_id'] === (int) $user['id'];
        if (!$own) {
            scope_note_chapter($c['chapter_id'] !== null ? (int) $c['chapter_id'] : null, true);
        }
        response_header('Cache-Control: private, no-store');
        render('admin/expense_show', [
            'title' => 'Expense claim: ' . $c['title'], 'c' => $c, 'items' => expense_items((int) $c['id']), 'files' => attachments_for('expense_claim', (int) $c['id']),
            'bank' => expense_bank($c), 'history' => workflow_history('expense_claim', (int) $c['id']),
            'moves' => EXPENSE_ADMIN_MOVES[$c['status']] ?? [], 'values' => $old['values'], 'errors' => $old['errors'], 'own' => $own,
            'delete_problem' => expense_delete_problem($c), 'seen' => expense_fingerprint((int) $c['id']),
        ], 'admin');
    }

    public static function decide(array $p): void
    {
        csrf_check();
        $admin = require_permission('expenses');
        $c = expense_admin_find((int) $p['id']);
        $status = input('status');
        $note = is_string($_POST['note'] ?? null) ? $_POST['note'] : '';
        $error = expense_decide((int) $c['id'], $status, $note, $admin, ['paid_on' => input('paid_on'), 'reference' => input('reference')], input('seen'));
        if ($error !== null) {
            remember_input(expense_input_to_remember($_POST, $error), ['note' => $error]);
            flash($error, 'error');
            redirect('/admin/expenses/' . $c['id'] . '#decide');
        }
        scope_note_chapter($c['chapter_id'] !== null ? (int) $c['chapter_id'] : null);
        $verb = ['queried' => 'query', 'approved' => 'approve', 'paid' => 'pay', 'declined' => 'decline'][$status] ?? $status;
        audit($verb, 'expense_claim', (int) $c['id'], mb_substr($c['title'] . ', ' . money((int) $c['total_minor'], (string) $c['currency']) . ': ' . $c['status'] . ' -> ' . $status, 0, 250));
        flash(match ($status) {
            'queried' => 'Question sent. The claimant was emailed and can answer from the claim.',
            'approved' => 'Claim approved. The claimant was emailed.',
            'paid' => 'Claim marked as paid. The claimant was emailed.',
            default => 'Claim declined. The claimant was emailed and the bank details were removed.',
        });
        redirect('/admin/expenses/' . $c['id']);
    }

    public static function delete(array $p): void
    {
        csrf_check();
        require_permission('expenses');
        $c = expense_admin_find((int) $p['id']);
        if (($problem = expense_delete_problem($c)) !== null) {
            flash($problem, 'error');
            redirect('/admin/expenses/' . $c['id']);
        }
        expense_delete([(int) $c['id']]);
        scope_note_chapter($c['chapter_id'] !== null ? (int) $c['chapter_id'] : null);
        audit('delete', 'expense_claim', (int) $c['id'], mb_substr($c['title'] . ' (' . $c['claimant_name'] . ', ' . $c['status'] . ')', 0, 250));
        flash('Claim deleted, with its receipts and history.');
        redirect('/admin/expenses');
    }

    // ---- Claiming (any admin) ------------------------------------------------------------------------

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

    public static function mine(array $p): void
    {
        $user = require_staff();
        response_header('Cache-Control: private, no-store');
        render('admin/expenses_mine', ['title' => 'My expense claims', 'rows' => expenses_of_user((int) $user['id']), 'can_handle' => user_can($user, 'expenses')], 'admin');
    }

    public static function create(array $p): void
    {
        $user = require_staff();
        $old = take_old_input();
        response_header('Cache-Control: private, no-store');
        render('admin/expense_form', [
            'title' => 'Make an expense claim', 'claim' => null, 'items' => [], 'files' => [], 'bank' => null, 'editable' => true,
            'values' => $old['values'], 'errors' => $old['errors'], 'chapters' => expense_chapter_choices($user), 'history' => [],
        ], 'admin');
    }

    public static function store(array $p): void
    {
        csrf_check();
        $user = require_staff();
        [$data, $errors] = expense_validate($_POST, $user);
        $mediaIds = [];
        if (!$errors) {
            [$mediaIds, $fileError] = self::files($user, 0);
            if ($fileError !== null) {
                $errors['files'] = $fileError;
            }
        }
        if ($errors) {
            remember_input(expense_input_to_remember($_POST), $errors);
            redirect('/admin/expenses/new');
        }
        try {
            $id = expense_create($user, $data, $mediaIds);
        } catch (\Throwable $e) {
            attachments_discard_media($mediaIds);
            throw $e;
        }
        scope_note_chapter($data['chapter_id']);
        audit('create', 'expense_claim', $id, mb_substr($data['title'] . ', ' . money($data['total_minor'], $data['currency']), 0, 250));
        flash('Claim sent. Another admin approves and pays it.');
        redirect('/admin/expenses/mine/' . $id);
    }

    private static function own(array $p, array $user): array
    {
        $c = expense_own((int) $p['id'], (int) $user['id']);
        if ($c === null) {
            throw new HttpException(404);
        }
        return $c;
    }

    public static function mineShow(array $p): void
    {
        $user = require_staff();
        $c = self::own($p, $user);
        $old = take_old_input();
        response_header('Cache-Control: private, no-store');
        render('admin/expense_form', [
            'title' => $c['title'], 'claim' => $c, 'items' => expense_items((int) $c['id']), 'files' => attachments_for('expense_claim', (int) $c['id']),
            'bank' => expense_bank($c), 'editable' => in_array($c['status'], EXPENSE_EDITABLE, true),
            'values' => $old['values'] + expense_form_values($c, true), 'errors' => $old['errors'], 'chapters' => expense_chapter_choices($user),
            'history' => workflow_history_for_owner('expense_claim', (int) $c['id'], (int) $user['id']),
        ], 'admin');
    }

    public static function mineUpdate(array $p): void
    {
        csrf_check();
        $user = require_staff();
        $c = self::own($p, $user);
        $back = '/admin/expenses/mine/' . $c['id'];
        [$data, $errors] = expense_validate($_POST, $user, $c);
        $answer = is_string($_POST['answer'] ?? null) ? $_POST['answer'] : '';
        if ($c['status'] === 'queried' && workflow_note($answer) === '') {
            $errors['answer'] = 'Answer the question before sending the claim back.';
        }
        $mediaIds = [];
        if (!$errors) {
            $keeping = attachments_count('expense_claim', (int) $c['id']) - count(attachments_chosen('expense_claim', (int) $c['id'], $_POST['remove'] ?? []));
            [$mediaIds, $fileError] = self::files($user, $keeping);
            if ($fileError !== null) {
                $errors['files'] = $fileError;
            }
        }
        if ($errors) {
            remember_input(expense_input_to_remember($_POST), $errors);
            redirect($back);
        }
        try {
            $error = expense_update((int) $c['id'], $user, $data, $mediaIds, $_POST['remove'] ?? [], $answer);
        } catch (\Throwable $e) {
            attachments_discard_media($mediaIds);
            throw $e;
        }
        if ($error !== null) {
            attachments_discard_media($mediaIds);
            remember_input(expense_input_to_remember($_POST, $error), ['answer' => $error]);
            flash($error, 'error');
            redirect($back);
        }
        scope_note_chapter($data['chapter_id']);
        audit('update', 'expense_claim', (int) $c['id'], mb_substr($data['title'] . ', ' . money($data['total_minor'], $data['currency']) . ($c['status'] === 'queried' ? ', answered' : ''), 0, 250));
        flash($c['status'] === 'queried' ? 'Answer sent with the claim.' : 'Claim updated.');
        redirect($back);
    }

    public static function mineWithdraw(array $p): void
    {
        csrf_check();
        $user = require_staff();
        $c = self::own($p, $user);
        $error = expense_withdraw((int) $c['id'], $user);
        if ($error !== null) {
            flash($error, 'error');
            redirect('/admin/expenses/mine/' . $c['id']);
        }
        audit('withdraw', 'expense_claim', (int) $c['id'], mb_substr((string) $c['title'], 0, 250));
        flash('Claim withdrawn. The bank details were removed from it.');
        redirect('/admin/expenses/mine/' . $c['id']);
    }

    // ---- Settings (super admin) ----------------------------------------------------------------------

    public static function settings(array $p): void
    {
        require_permission('super_admin');
        $old = take_old_input();
        $s = expense_settings();
        render('admin/expense_settings', [
            'title' => 'Expense settings', 'values' => $old['values'] + ['partners' => $s['partners'] ? '1' : '0', 'blank_days' => (string) $s['blank_days']],
            'errors' => $old['errors'], 'retention_years' => payment_settings()['retention_years'],
        ], 'admin');
    }

    public static function saveSettings(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $days = trim(input('blank_days'));
        if (!preg_match('/^\d{1,3}$/', $days) || (int) $days > 365) {
            remember_input($_POST, ['blank_days' => 'Enter a number of days from 0 to 365.']);
            redirect('/admin/settings/expenses');
        }
        $partners = input('partners') === '1';
        setting_set('expenses', ['partners' => $partners, 'blank_days' => (int) $days]);
        audit('settings', 'expenses', null, 'partners can claim: ' . ($partners ? 'yes' : 'no') . ', bank details blanked ' . (int) $days . ' days after payment');
        flash('Expense settings saved.');
        redirect('/admin/settings/expenses');
    }
}
