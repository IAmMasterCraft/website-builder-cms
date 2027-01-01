<?php
declare(strict_types=1);

namespace Admin;

/** Contact-form inbox with replies by email (§5, F14). */
final class Inbox
{
    private static function find(int $id): array
    {
        $m = q_one('SELECT * FROM contact_messages WHERE id = ?', [$id]);
        if ($m === null) {
            abort(404);
        }
        // Confidential concerns are for super admins only.
        if ($m['kind'] === 'concern' && !user_can(current_user(), 'super_admin')) {
            abort(404);
        }
        // G5: a chapter admin reads only messages sent to their chapters.
        scope_require_chapter($m['chapter_id'] !== null ? (int) $m['chapter_id'] : null);
        return $m;
    }

    public static function index(array $p): void
    {
        $user = require_permission('enquiries');
        $f = enquiry_filters();
        // G5: a chapter admin sees only messages sent to their chapters (enquiry_where() and $seen).
        [$where, $params] = enquiry_where($f, $user);
        $pg = paging(30);
        $rows = q_all("SELECT * FROM contact_messages WHERE $where ORDER BY created_at DESC, id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);
        $total = (int) q_val("SELECT COUNT(*) FROM contact_messages WHERE $where", $params);
        [$seen, $seenParams] = enquiry_where([], $user);
        $counts = q_one("SELECT COUNT(*) AS total, SUM(read_at IS NULL) AS unread, SUM(replied_at IS NOT NULL) AS replied FROM contact_messages WHERE $seen", $seenParams);
        $data = ['title' => 'Inbox', 'rows' => $rows, 'f' => $f, 'total' => $total, 'counts' => $counts, 'page' => $pg['page'], 'per' => $pg['per'], 'pipeline' => feature_on('enquiries')];
        if ($data['pipeline']) {
            $people = enquiry_people();
            $scope = admin_scope($user);
            $data += [
                'people' => $people,
                // A chapter admin is offered only the people who work on their chapters.
                'staff' => $scope === null ? $people : array_filter($people, static fn (array $u): bool => array_filter($scope, static fn (int $c): bool => scope_allows_chapter($c, $u)) !== []),
                'due' => enquiry_due_count($user), 'can_export' => enquiry_can_export($user),
                'topics' => array_column(q_all("SELECT DISTINCT topic FROM contact_messages WHERE topic <> '' AND $seen ORDER BY topic LIMIT 200", $seenParams), 'topic'),
                'listings' => array_column(q_all("SELECT listing_id, MAX(listing_name) AS name FROM contact_messages WHERE listing_id IS NOT NULL AND $seen GROUP BY listing_id ORDER BY name LIMIT 200", $seenParams), 'name', 'listing_id'),
                'emails_on' => (int) q_val('SELECT enquiry_emails FROM users WHERE id = ?', [(int) $user['id']]) === 1,
                'retention' => enquiry_retention_months(),
            ];
        }
        render('admin/inbox_index', $data, 'admin');
    }

    /** K1: the filtered list as a spreadsheet. Its own permission, recorded in the audit log. */
    public static function csv(array $p): void
    {
        $user = require_permission('enquiries');
        if (!enquiry_can_export($user)) {
            abort(403);
        }
        $f = enquiry_filters();
        $rows = enquiry_csv_rows($f, $user);
        $used = array_keys(array_filter($f, static fn (string $v): bool => $v !== ''));
        audit('export', 'contact_message', null, pluralise(count($rows) - 1, 'enquiry', 'enquiries') . ($used !== [] ? ', filtered by ' . implode(', ', $used) : ''));
        workflow_csv_out('enquiries-' . enquiry_today() . '.csv', $rows);
    }

    /** K1: emails about new enquiries, each admin for themselves. */
    public static function preferences(array $p): void
    {
        csrf_check();
        $user = require_permission('enquiries');
        $on = input('enquiry_emails') === '1';
        q('UPDATE users SET enquiry_emails = ? WHERE id = ?', [$on ? 1 : 0, (int) $user['id']]);
        audit('update', 'preferences', (int) $user['id'], 'new enquiry emails ' . ($on ? 'on' : 'off'));
        flash($on ? 'You will get an email about every new enquiry you can open.' : 'You only get emails about enquiries you are responsible for.');
        redirect('/admin/inbox#enquiry-emails');
    }

    public static function show(array $p): void
    {
        $user = require_permission('enquiries');
        $m = self::find((int) $p['id']);
        $old = take_old_input();
        $replies = q_all('SELECT r.*, u.display_name FROM contact_replies r LEFT JOIN users u ON u.id = r.user_id WHERE r.message_id = ? ORDER BY r.created_at', [$m['id']]);
        render('admin/inbox_show', ['title' => $m['subject'], 'm' => $m, 'replies' => $replies, 'values' => $old['values'], 'errors' => $old['errors'], 'user' => $user] + (self::worked($m) ? [
            'staff' => enquiry_staff($m['chapter_id'] !== null ? (int) $m['chapter_id'] : null), 'history' => workflow_history('enquiry', (int) $m['id']),
        ] : []), 'admin');
    }

    /** K1: is this one of the messages that are worked on (never a confidential concern)? */
    private static function worked(array $m): bool
    {
        return feature_on('enquiries') && $m['kind'] === 'message';
    }

    /** POST: stage, responsible person and follow-up date. */
    public static function work(array $p): void
    {
        csrf_check();
        $user = require_permission('enquiries');
        $m = self::find((int) $p['id']);
        if (!self::worked($m)) {
            abort(404);
        }
        $in = ['stage' => input('stage'), 'owner' => input('owner'), 'follow_up' => input('follow_up')];
        $seen = [];
        foreach (array_keys($in) as $k) {
            if (is_string($_POST['seen_' . $k] ?? null)) {
                $seen[$k] = input('seen_' . $k);
            }
        }
        [$changed, $errors] = enquiry_work_save($m, $in, (int) $user['id'], $seen);
        if ($errors) {
            remember_input($in + array_combine(array_map(static fn (string $k): string => 'seen_' . $k, array_keys($seen)), $seen), $errors);
            redirect('/admin/inbox/' . $m['id'] . '#work');
        }
        if ($changed !== []) {
            audit('update', 'contact_message', (int) $m['id'], implode(', ', $changed));
        }
        flash($changed !== [] ? 'Saved.' : 'Nothing was changed.', $changed !== [] ? 'success' : 'info');
        redirect('/admin/inbox/' . $m['id']);
    }

    /** POST: an internal note. */
    public static function note(array $p): void
    {
        csrf_check();
        $user = require_permission('enquiries');
        $m = self::find((int) $p['id']);
        if (!self::worked($m)) {
            abort(404);
        }
        $note = is_string($_POST['note'] ?? null) ? $_POST['note'] : '';
        $problem = enquiry_note_add($m, $note, (int) $user['id']);
        if ($problem !== null) {
            remember_input(['note' => $note], ['note' => $problem]);
            redirect('/admin/inbox/' . $m['id'] . '#notes');
        }
        audit('note', 'contact_message', (int) $m['id'], 'internal note');
        flash('Note added. The sender never sees it.');
        redirect('/admin/inbox/' . $m['id'] . '#notes');
    }

    /** POST: mark read/unread (the message page marks itself read through this with JavaScript). */
    public static function read(array $p): void
    {
        csrf_check();
        require_permission('enquiries');
        $m = self::find((int) $p['id']);
        $unread = input('unread') === '1';
        q('UPDATE contact_messages SET read_at = ' . ($unread ? 'NULL' : 'COALESCE(read_at, UTC_TIMESTAMP())') . ' WHERE id = ?', [$m['id']]);
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            json_out(['ok' => true]);
        }
        flash($unread ? 'Marked as unread.' : 'Marked as read.');
        redirect($unread ? '/admin/inbox' : '/admin/inbox/' . $m['id']);
    }

    public static function reply(array $p): void
    {
        csrf_check();
        $user = require_permission('enquiries');
        $m = self::find((int) $p['id']);
        if ((string) $m['email'] === '') {
            flash('This was sent without an email address, so there is no one to reply to.', 'error');
            redirect('/admin/inbox/' . $m['id']);
        }
        $subject = input('subject');
        $body = trim(str_replace("\r\n", "\n", is_string($_POST['body'] ?? null) ? $_POST['body'] : ''));
        $errors = reply_errors($subject, $body);
        if ($errors) {
            remember_input(['subject' => $subject, 'body' => $body], $errors);
            redirect('/admin/inbox/' . $m['id'] . '#reply');
        }
        $ok = contact_reply_send($m, $subject, $body, $user);
        audit('reply', 'contact_message', (int) $m['id'], (string) $m['email']);
        flash($ok ? 'Reply sent to ' . $m['email'] . '.' : 'The reply is saved but could not be sent right away; it will be retried automatically.', $ok ? 'success' : 'info');
        redirect('/admin/inbox/' . $m['id']);
    }

    public static function delete(array $p): void
    {
        csrf_check();
        require_permission('enquiries');
        $m = self::find((int) $p['id']);
        enquiries_delete([(int) $m['id']]);
        audit('delete', 'contact_message', (int) $m['id'], (string) $m['email']);
        flash('Message deleted.');
        redirect('/admin/inbox');
    }
}
