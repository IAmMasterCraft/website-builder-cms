<?php
declare(strict_types=1);

namespace Account;

use Core\HttpException;
use Core\UploadException;

/**
 * H3 member side (/account/reports): Officers write reports for their
 * chapter and edit them while submitted or returned; with the owner's switch
 * on, members read their chapter's acknowledged reports. Writers see their
 * own reports; readers only acknowledged ones of their chapter (404
 * otherwise). Staff write theirs under Admin → Reports.
 */
final class Reports
{
    /** @return array{0:array,1:array} [user, member] */
    private static function member(): array
    {
        $user = require_login();
        if (is_staff($user)) {
            redirect('/admin/reports/mine');
        }
        reader_away($user);
        if ($user['status'] !== 'active') {
            flash('Please verify your email first: open the link we sent you, or send a new one below.', 'info');
            redirect('/account');
        }
        $member = member_for_user((int) $user['id']);
        if ($member === null) {
            throw new HttpException(404, 'Reports are for member accounts.');
        }
        return [$user, $member];
    }

    private static function officer(): array
    {
        [$user, $member] = self::member();
        if (report_writer_kind($user) !== 'officer') {
            throw new HttpException(404, 'Reports are written by members marked Officer.');
        }
        return [$user, $member];
    }

    private static function page(string $view, string $title, array $data): void
    {
        Account::shell('account/' . $view, $title, 'reports', $data + ['extra_css' => ['assets/css/card.css']]);
    }

    public static function index(array $p): void
    {
        [$user, $member] = self::member();
        $officer = report_writer_kind($user) === 'officer';
        $mine = reports_of_user((int) $user['id']);
        $chapter = reports_for_member($user);
        if (!$officer && $mine === [] && !reports_members_see()) {
            throw new HttpException(404, 'Reports are written by members marked Officer.');
        }
        response_header('Cache-Control: private, no-store');
        self::page('reports', 'Reports', ['user' => $user, 'member' => $member, 'officer' => $officer, 'mine' => $mine,
            'chapter_reports' => array_values(array_filter($chapter, static fn (array $r): bool => (int) ($r['user_id'] ?? 0) !== (int) $user['id']))]);
    }

    public static function create(array $p): void
    {
        [$user, $member] = self::officer();
        $old = take_old_input();
        self::page('report_new', 'Write a report', ['user' => $user, 'member' => $member, 'values' => $old['values'] + ['activity_date' => (new \DateTimeImmutable('now', site_tz()))->format('Y-m-d')],
            'errors' => $old['errors'], 'types' => report_types(true), 'chapters' => report_chapter_choices($user), 'links' => report_link_options($user)]);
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
        [$user] = self::officer();
        $bucket = 'report-send:' . $user['id'];
        if (rate_limited($bucket, 20, 86400)) {
            flash('You have sent several reports today. Please try again tomorrow.', 'error');
            redirect('/account/reports');
        }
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
            redirect('/account/reports/new#report-form');
        }
        rate_hit($bucket);
        try {
            $id = report_create($user, $data, $mediaIds);
        } catch (\Throwable $e) {
            attachments_discard_media($mediaIds);
            throw $e;
        }
        if ($data['chapter_id'] !== null) {
            scope_note_chapter($data['chapter_id']);
        }
        audit('create', 'report', $id, mb_substr($data['title'], 0, 250));
        flash('Thank you! Your report was sent.');
        redirect('/account/reports/' . $id);
    }

    public static function show(array $p): void
    {
        [$user] = self::member();
        $r = q_one(REPORT_SELECT . ' WHERE r.id = ?', [(int) $p['id']]);
        if ($r === null || !report_can_view($r, $user)) {
            throw new HttpException(404);
        }
        $own = $r['user_id'] !== null && (int) $r['user_id'] === (int) $user['id'];
        $old = take_old_input();
        response_header('Cache-Control: private, no-store');
        self::page('report_show', $r['title'], [
            'user' => $user, 'report' => $r, 'own' => $own, 'files' => attachments_for('report', (int) $r['id']),
            'editable' => $own && in_array($r['status'], REPORT_EDITABLE, true) && report_writer_kind($user) === 'officer',
            'history' => $own ? workflow_history_for_owner('report', (int) $r['id'], (int) $user['id']) : [],
            'values' => $old['values'] !== [] ? $old['values'] : report_form_values($r), 'errors' => $old['errors'],
            'types' => report_types(), 'chapters' => report_chapter_choices($user), 'links' => $own ? report_link_options_for($user, $r) : [],
        ]);
    }

    public static function update(array $p): void
    {
        csrf_check();
        [$user] = self::officer();
        $r = q_one('SELECT * FROM reports WHERE id = ? AND user_id = ?', [(int) $p['id'], (int) $user['id']]);
        if ($r === null) {
            throw new HttpException(404);
        }
        $back = '/account/reports/' . $r['id'];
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
            redirect($back . '#report-form');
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
        audit('update', 'report', (int) $r['id'], mb_substr($data['title'] . ($r['status'] === 'returned' ? ', sent again' : ''), 0, 250));
        flash($r['status'] === 'returned' ? 'Your report was updated and sent again.' : 'Your report was updated.');
        redirect($back);
    }
}
