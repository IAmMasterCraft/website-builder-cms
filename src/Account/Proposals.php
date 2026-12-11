<?php
declare(strict_types=1);

namespace Account;

use Core\HttpException;
use Core\UploadException;

/**
 * H2 proposer side (/account/proposals): my proposals with their status,
 * notes and history, send a proposal, edit it while it is submitted or
 * waiting for more information. Member and group accounts only; a
 * proposer sees and changes only their own (404 otherwise). While an admin
 * views the site as the member, every POST here is refused (impersonation
 * default deny).
 */
final class Proposals
{
    /** @return array{0:array,1:array} [user, submitter] */
    private static function submitter(): array
    {
        $user = require_login();
        if (is_staff($user)) {
            redirect('/admin/proposals');
        }
        reader_away($user);
        if ($user['status'] !== 'active') {
            flash('Please verify your email first: open the link we sent you, or send a new one below.', 'info');
            redirect('/account');
        }
        $s = proposal_submitter($user);
        if ($s === null) {
            throw new HttpException(404, 'Proposals are for member and group accounts.');
        }
        return [$user, $s];
    }

    private static function own(int $id, array $user): array
    {
        $p = proposal_own($id, (int) $user['id']);
        if ($p === null) {
            throw new HttpException(404);
        }
        return $p;
    }

    private static function page(string $view, string $title, array $data): void
    {
        Account::shell('account/' . $view, $title, 'proposals', $data);
    }

    public static function index(array $p): void
    {
        [$user, $s] = self::submitter();
        self::page('proposals', 'Project proposals', ['user' => $user, 'submitter' => $s, 'proposals' => proposals_of_user((int) $user['id'])]);
    }

    public static function create(array $p): void
    {
        [$user, $s] = self::submitter();
        $old = take_old_input();
        self::page('proposal_new', 'Send a project proposal', [
            'user' => $user, 'submitter' => $s, 'values' => $old['values'], 'errors' => $old['errors'],
            // A group's chapter (and so its currency) follows the place it chooses.
            'currency' => $s['kind'] === 'member' ? chapter_currency($s['member']['chapter_id'] !== null ? (int) $s['member']['chapter_id'] : null) : (feature_on('branches') ? null : site_currency()),
        ]);
    }

    /**
     * Check the files of the form: [media ids stored, error]. Nothing is
     * stored when there is an error.
     * @return array{0:list<int>,1:?string}
     */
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
        [$user, $s] = self::submitter();
        if (isset($_POST['_loc_refresh'])) {
            remember_input($_POST, []);
            redirect('/account/proposals/new#place');
        }
        $bucket = 'proposal-send:' . $user['id'];
        if (rate_limited($bucket, 10, 86400)) {
            flash('You have sent several proposals today. Please try again tomorrow.', 'error');
            redirect('/account/proposals');
        }
        [$data, $errors] = proposal_validate($_POST, $s);
        $mediaIds = [];
        if (!$errors) {
            [$mediaIds, $fileError] = self::files($user, 0);
            if ($fileError !== null) {
                $errors['files'] = $fileError;
            }
        }
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/account/proposals/new#proposal-form');
        }
        rate_hit($bucket);
        try {
            $id = proposal_create($user, $data, $mediaIds);
        } catch (\Throwable $e) {
            attachments_discard_media($mediaIds);
            throw $e;
        }
        audit('create', 'proposal', $id, mb_substr($data['title'] . ($mediaIds ? ', ' . pluralise(count($mediaIds), 'file') : ''), 0, 250));
        flash('Thank you! Your proposal was sent. We will email you when its status changes.');
        redirect('/account/proposals/' . $id);
    }

    public static function show(array $p): void
    {
        [$user, $s] = self::submitter();
        $prop = self::own((int) $p['id'], $user);
        $old = take_old_input();
        $editable = in_array($prop['status'], PROPOSAL_EDITABLE, true);
        self::page('proposal_show', $prop['title'], [
            'user' => $user, 'submitter' => $s, 'proposal' => $prop, 'editable' => $editable,
            'files' => attachments_for('proposal', (int) $prop['id']),
            'history' => workflow_history_for_owner('proposal', (int) $prop['id'], (int) $user['id']),
            'project' => $prop['project_post_id'] !== null ? q_one('SELECT p.title, p.slug, p.status, c.base FROM posts p JOIN categories c ON c.id = p.category_id WHERE p.id = ?', [(int) $prop['project_post_id']]) : null,
            'values' => $old['values'] !== [] ? $old['values'] : proposal_form_values($prop), 'errors' => $old['errors'],
        ]);
    }

    public static function update(array $p): void
    {
        csrf_check();
        [$user, $s] = self::submitter();
        $prop = self::own((int) $p['id'], $user);
        $back = '/account/proposals/' . $prop['id'];
        if (!in_array($prop['status'], PROPOSAL_EDITABLE, true)) {
            flash('This proposal can no longer be changed.', 'error');
            redirect($back);
        }
        if (isset($_POST['_loc_refresh'])) {
            remember_input($_POST, []);
            redirect($back . '#place');
        }
        [$data, $errors] = proposal_validate($_POST, $s, $prop);
        $mediaIds = [];
        if (!$errors) {
            $keeping = attachments_count('proposal', (int) $prop['id']) - count(attachments_chosen('proposal', (int) $prop['id'], $_POST['remove'] ?? []));
            [$mediaIds, $fileError] = self::files($user, $keeping);
            if ($fileError !== null) {
                $errors['files'] = $fileError;
            }
        }
        if ($errors) {
            remember_input($_POST, $errors);
            redirect($back . '#proposal-form');
        }
        try {
            $error = proposal_update((int) $prop['id'], $user, $data, $mediaIds, $_POST['remove'] ?? []);
        } catch (\Throwable $e) {
            attachments_discard_media($mediaIds); // review of stage 2: as store() does
            throw $e;
        }
        if ($error !== null) {
            attachments_discard_media($mediaIds);
            flash($error, 'error');
            redirect($back);
        }
        audit('update', 'proposal', (int) $prop['id'], mb_substr($data['title'] . ($prop['status'] === 'more_info' ? ', sent back for review' : ''), 0, 250));
        flash($prop['status'] === 'more_info' ? 'Thank you! Your proposal was updated and sent back for review.' : 'Your proposal was updated.');
        redirect($back);
    }
}
