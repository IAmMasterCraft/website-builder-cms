<?php
declare(strict_types=1);

namespace Account;

use Core\HttpException;
use Core\UploadException;

/**
 * H6 claimant side for Officers and group accounts (/account/expenses):
 * their claims with status, notes and history; make a claim; change it
 * while submitted or queried (answering the question sends it back); withdraw
 * it before approval. A claimant sees only their own claims (404
 * otherwise). Staff claim from Admin → My expense claims. While an admin
 * views the site as the member, every POST here is refused (impersonation
 * default deny).
 */
final class Expenses
{
    /** @return array{0:array,1:bool} [user, may make new claims] */
    private static function claimant(): array
    {
        $user = require_login();
        if (is_staff($user)) {
            redirect('/admin/expenses/mine');
        }
        reader_away($user);
        if ($user['status'] !== 'active') {
            flash('Please verify your email first: open the link we sent you, or send a new one below.', 'info');
            redirect('/account');
        }
        $can = expense_claimant_kind($user) !== null;
        // Former Officers (or groups after the owner's switch goes off) still see and answer their own claims.
        if (!$can && q_val('SELECT 1 FROM expense_claims WHERE user_id = ? LIMIT 1', [(int) $user['id']]) === null) {
            throw new HttpException(404, 'Expense claims are made by Officers' . (expense_settings()['partners'] ? ' and partner groups' : '') . '.');
        }
        return [$user, $can];
    }

    private static function page(string $view, string $title, array $data): void
    {
        Account::shell('account/' . $view, $title, 'expenses', $data);
    }

    private static function own(array $p, array $user): array
    {
        $c = expense_own((int) $p['id'], (int) $user['id']);
        if ($c === null) {
            throw new HttpException(404);
        }
        return $c;
    }

    public static function index(array $p): void
    {
        [$user, $can] = self::claimant();
        response_header('Cache-Control: private, no-store');
        self::page('expenses', 'Expense claims', ['user' => $user, 'can_claim' => $can, 'claims' => expenses_of_user((int) $user['id'])]);
    }

    public static function create(array $p): void
    {
        [$user, $can] = self::claimant();
        if (!$can) {
            throw new HttpException(404);
        }
        $old = take_old_input();
        response_header('Cache-Control: private, no-store');
        self::page('expense_new', 'Make an expense claim', ['user' => $user, 'values' => $old['values'], 'errors' => $old['errors'], 'chapters' => expense_chapter_choices($user)]);
    }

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

    public static function store(array $p): void
    {
        csrf_check();
        [$user, $can] = self::claimant();
        if (!$can) {
            throw new HttpException(404);
        }
        // Review of stage 4: the atomic limit (two requests at once cannot both pass); the hit is released when nothing is sent.
        $hits = rate_take('expense-send:' . $user['id'], 20, 86400);
        if ($hits === null) {
            flash('You have sent several claims today. Please try again tomorrow.', 'error');
            redirect('/account/expenses');
        }
        [$data, $errors] = expense_validate($_POST, $user);
        $mediaIds = [];
        if (!$errors) {
            [$mediaIds, $fileError] = self::files($user, 0);
            if ($fileError !== null) {
                $errors['files'] = $fileError;
            }
        }
        if ($errors) {
            rate_release($hits);
            remember_input(expense_input_to_remember($_POST), $errors);
            redirect('/account/expenses/new#claim-form');
        }
        try {
            $id = expense_create($user, $data, $mediaIds);
        } catch (\Throwable $e) {
            rate_release($hits);
            attachments_discard_media($mediaIds);
            throw $e;
        }
        if ($data['chapter_id'] !== null) {
            scope_note_chapter($data['chapter_id']);
        }
        audit('create', 'expense_claim', $id, mb_substr($data['title'] . ', ' . money($data['total_minor'], $data['currency']), 0, 250));
        flash('Thank you! Your claim was sent.');
        redirect('/account/expenses/' . $id);
    }

    public static function show(array $p): void
    {
        [$user] = self::claimant();
        $c = self::own($p, $user);
        $old = take_old_input();
        response_header('Cache-Control: private, no-store');
        self::page('expense_show', $c['title'], [
            'user' => $user, 'claim' => $c, 'items' => expense_items((int) $c['id']), 'files' => attachments_for('expense_claim', (int) $c['id']),
            'bank' => expense_bank($c), 'editable' => in_array($c['status'], EXPENSE_EDITABLE, true),
            'history' => workflow_history_for_owner('expense_claim', (int) $c['id'], (int) $user['id']),
            'values' => $old['values'] + expense_form_values($c, true), 'errors' => $old['errors'], 'chapters' => expense_chapter_choices($user),
        ]);
    }

    public static function update(array $p): void
    {
        csrf_check();
        [$user] = self::claimant();
        $c = self::own($p, $user);
        $back = '/account/expenses/' . $c['id'];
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
            redirect($back . '#claim-form');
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
            redirect($back . '#claim-form');
        }
        audit('update', 'expense_claim', (int) $c['id'], mb_substr($data['title'] . ', ' . money($data['total_minor'], $data['currency']) . ($c['status'] === 'queried' ? ', answered' : ''), 0, 250));
        flash($c['status'] === 'queried' ? 'Thank you! Your answer was sent with the claim.' : 'Your claim was updated.');
        redirect($back);
    }

    public static function withdraw(array $p): void
    {
        csrf_check();
        [$user] = self::claimant();
        $c = self::own($p, $user);
        $error = expense_withdraw((int) $c['id'], $user);
        if ($error !== null) {
            flash($error, 'error');
            redirect('/account/expenses/' . $c['id']);
        }
        audit('withdraw', 'expense_claim', (int) $c['id'], mb_substr((string) $c['title'], 0, 250));
        flash('Claim withdrawn. The bank details you gave were removed from it.');
        redirect('/account/expenses/' . $c['id']);
    }
}
