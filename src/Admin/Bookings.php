<?php
declare(strict_types=1);

namespace Admin;

/**
 * E2 (DE1): the bookings inbox. Requests from /book arrive as "new"; admins
 * with the Bookings permission reply, confirm a time (the customer gets an
 * .ics file), decline, mark them completed or reopen them. Every change is
 * kept in the request's history and in the audit log.
 */
final class Bookings
{
    private static function find(int $id): array
    {
        $b = booking_find($id);
        if ($b === null) {
            abort(404);
        }
        return $b;
    }

    /** @return array{0:string,1:array} WHERE clause and params for the list and the export */
    private static function filters(string $status, string $q): array
    {
        $where = [];
        $params = [];
        if (isset(BOOKING_STATUSES[$status])) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(ref LIKE ? OR name LIKE ? OR email LIKE ? OR service_name LIKE ? OR message LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }
        return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public static function index(array $p): void
    {
        $user = require_permission('bookings');
        $status = query_param('status');
        $status = isset(BOOKING_STATUSES[$status]) ? $status : '';
        $q = mb_substr(query_param('q'), 0, 100);
        [$where, $params] = self::filters($status, $q);
        $pg = paging(30);
        $rows = q_all("SELECT * FROM bookings $where ORDER BY (status = 'new') DESC, created_at DESC, id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);
        $total = (int) q_val("SELECT COUNT(*) FROM bookings $where", $params);
        $counts = array_fill_keys(array_keys(BOOKING_STATUSES), 0);
        foreach (q_all('SELECT status, COUNT(*) AS n FROM bookings GROUP BY status') as $r) {
            $counts[$r['status']] = (int) $r['n'];
        }
        $upcoming = q_all("SELECT * FROM bookings WHERE status = 'confirmed' AND confirmed_start >= ? ORDER BY confirmed_start LIMIT 5", [gmdate('Y-m-d H:i:s')]);
        render('admin/bookings_index', [
            'title' => 'Bookings', 'rows' => $rows, 'status' => $status, 'q' => $q, 'total' => $total, 'counts' => $counts, 'upcoming' => $upcoming,
            'page' => $pg['page'], 'per' => $pg['per'], 'emails_on' => (int) q_val('SELECT booking_emails FROM users WHERE id = ?', [(int) $user['id']]) === 1,
            'retention' => booking_retention_months(),
        ], 'admin');
    }

    public static function show(array $p): void
    {
        $user = require_permission('bookings');
        $b = self::find((int) $p['id']);
        $old = take_old_input();
        $events = q_all('SELECT e.*, u.display_name FROM booking_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.booking_id = ? ORDER BY e.id', [(int) $b['id']]);
        $service = $b['service_id'] !== null ? q_one('SELECT * FROM services WHERE id = ?', [(int) $b['service_id']]) : null;
        // The confirm form starts at the confirmed time, else the customer's first choice.
        $suggest = '';
        if ($b['confirmed_start'] !== null) {
            $suggest = utc_to_input((string) $b['confirmed_start']);
        } else {
            $pref = json_decode((string) ($b['preferred'] ?? ''), true);
            if (is_array($pref) && is_string($pref[0]['date'] ?? null)) {
                $suggest = $pref[0]['date'] . 'T' . (['afternoon' => '14:00', 'evening' => '18:00'][(string) ($pref[0]['time'] ?? '')] ?? '10:00');
            }
        }
        render('admin/booking_show', [
            'title' => 'Request ' . $b['ref'], 'b' => $b, 'events' => $events, 'service' => $service, 'user' => $user,
            'values' => $old['values'], 'errors' => $old['errors'], 'suggest_start' => $suggest,
            'suggest_minutes' => $b['confirmed_minutes'] ?? ($service['duration_minutes'] ?? 60),
        ], 'admin');
    }

    /** The admin's message (plain text) from a POST field. */
    private static function body(string $key = 'message', int $max = 10000): string
    {
        return mb_substr(trim(str_replace("\r\n", "\n", is_string($_POST[$key] ?? null) ? $_POST[$key] : '')), 0, $max);
    }

    /** L8: the message matches what happened to the email ('sent', 'queued' for a retry, or 'not_sent'). */
    private static function sentFlash(string $outcome, string $done, string $email): void
    {
        match ($outcome) {
            'sent' => flash($done . ' The email went to ' . $email . '.'),
            'queued' => flash($done . ' The email could not be sent right away; it will be retried automatically.', 'info'),
            default => flash($done . ' The email to ' . $email . ' could not be sent (the address is refusing mail or bounced before). Please contact them another way.', 'error'),
        };
    }

    public static function reply(array $p): void
    {
        csrf_check();
        $user = require_permission('bookings');
        $b = self::find((int) $p['id']);
        $subject = input('subject');
        $body = self::body();
        $errors = [];
        if ($subject === '' || mb_strlen($subject) > 200 || preg_match('/[\r\n]/', $subject)) {
            $errors['subject'] = 'Enter a subject (one line, up to 200 characters).';
        }
        if ($body === '') {
            $errors['message'] = 'Write your reply.';
        }
        if ($errors) {
            remember_input(['subject' => $subject, 'message' => $body], $errors);
            redirect('/admin/bookings/' . $b['id'] . '#reply');
        }
        $ok = booking_send($b, 'reply', $body, $user, $subject);
        q("UPDATE bookings SET replied_at = UTC_TIMESTAMP(), status = IF(status = 'new', 'replied', status) WHERE id = ?", [(int) $b['id']]);
        audit('reply', 'booking', (int) $b['id'], $b['ref']);
        self::sentFlash($ok, 'Reply sent.', (string) $b['email']);
        redirect('/admin/bookings/' . $b['id']);
    }

    public static function confirm(array $p): void
    {
        csrf_check();
        $user = require_permission('bookings');
        $b = self::find((int) $p['id']);
        $startIn = input('start');
        $minutes = input('minutes');
        $body = self::body();
        $errors = [];
        $start = local_to_utc($startIn);
        if ($start === null || strlen($startIn) < 16) { // a date alone is not enough
            $errors['start'] = local_time_problem($startIn) ?? 'Enter the date and time of the booking.';
            $start = null;
        } elseif ($start < gmdate('Y-m-d H:i:s', time() - 86400)) {
            $errors['start'] = 'Choose a time from today onwards.';
        }
        if (!preg_match('/^\d{1,4}$/', $minutes) || (int) $minutes < 5 || (int) $minutes > 1440) {
            $errors['minutes'] = 'Enter how long it takes in minutes (5 to 1,440).';
        }
        if (!in_array($b['status'], ['new', 'replied', 'confirmed'], true)) {
            $errors['start'] = 'Reopen the request before confirming it.';
        }
        if ($errors) {
            remember_input(['start' => $startIn, 'minutes' => $minutes, 'confirm_message' => $body], $errors);
            redirect('/admin/bookings/' . $b['id'] . '#confirm');
        }
        $was = (string) $b['status'];
        q("UPDATE bookings SET status = 'confirmed', confirmed_start = ?, confirmed_minutes = ?, replied_at = COALESCE(replied_at, UTC_TIMESTAMP()), closed_at = NULL WHERE id = ?", [$start, (int) $minutes, (int) $b['id']]);
        $b = self::find((int) $b['id']);
        $ok = booking_send($b, 'confirmed', $body, $user);
        audit($was === 'confirmed' ? 'reschedule' : 'confirm', 'booking', (int) $b['id'], $b['ref'] . ', ' . fmt_datetime($start));
        self::sentFlash($ok, $was === 'confirmed' ? 'New time confirmed.' : 'Booking confirmed with a calendar file.', (string) $b['email']);
        redirect('/admin/bookings/' . $b['id']);
    }

    public static function decline(array $p): void
    {
        csrf_check();
        $user = require_permission('bookings');
        $b = self::find((int) $p['id']);
        if (!in_array($b['status'], ['new', 'replied', 'confirmed'], true)) {
            flash('This request is already closed.', 'error');
            redirect('/admin/bookings/' . $b['id']);
        }
        q("UPDATE bookings SET status = 'declined', closed_at = UTC_TIMESTAMP(), replied_at = COALESCE(replied_at, UTC_TIMESTAMP()) WHERE id = ?", [(int) $b['id']]);
        $ok = booking_send($b, 'declined', self::body(), $user);
        audit('decline', 'booking', (int) $b['id'], $b['ref']);
        self::sentFlash($ok, 'Request declined.', (string) $b['email']);
        redirect('/admin/bookings/' . $b['id']);
    }

    public static function complete(array $p): void
    {
        csrf_check();
        $user = require_permission('bookings');
        $b = self::find((int) $p['id']);
        if (!in_array($b['status'], ['replied', 'confirmed'], true)) {
            flash('Only answered or confirmed requests can be marked as completed.', 'error');
            redirect('/admin/bookings/' . $b['id']);
        }
        q("UPDATE bookings SET status = 'completed', closed_at = UTC_TIMESTAMP() WHERE id = ?", [(int) $b['id']]);
        db_insert('booking_events', ['booking_id' => (int) $b['id'], 'user_id' => (int) $user['id'], 'event_type' => 'completed', 'subject' => '', 'body' => null]);
        audit('complete', 'booking', (int) $b['id'], $b['ref']);
        flash('Marked as completed.');
        redirect('/admin/bookings');
    }

    public static function reopen(array $p): void
    {
        csrf_check();
        $user = require_permission('bookings');
        $b = self::find((int) $p['id']);
        if (!in_array($b['status'], ['declined', 'completed'], true)) {
            redirect('/admin/bookings/' . $b['id']);
        }
        q("UPDATE bookings SET status = IF(replied_at IS NULL, 'new', 'replied'), closed_at = NULL, confirmed_start = NULL, confirmed_minutes = NULL WHERE id = ?", [(int) $b['id']]);
        db_insert('booking_events', ['booking_id' => (int) $b['id'], 'user_id' => (int) $user['id'], 'event_type' => 'reopened', 'subject' => '', 'body' => null]);
        audit('reopen', 'booking', (int) $b['id'], $b['ref']);
        flash('Request reopened. No email was sent.');
        redirect('/admin/bookings/' . $b['id']);
    }

    public static function notes(array $p): void
    {
        csrf_check();
        require_permission('bookings');
        $b = self::find((int) $p['id']);
        $notes = self::body('notes', 5000);
        q('UPDATE bookings SET notes = ? WHERE id = ?', [$notes !== '' ? $notes : null, (int) $b['id']]);
        audit('update', 'booking', (int) $b['id'], $b['ref'] . ': notes');
        flash('Notes saved. Customers never see them.');
        redirect('/admin/bookings/' . $b['id'] . '#notes');
    }

    public static function delete(array $p): void
    {
        csrf_check();
        require_permission('bookings');
        $b = self::find((int) $p['id']);
        q('DELETE FROM bookings WHERE id = ?', [(int) $b['id']]);
        audit('delete', 'booking', (int) $b['id'], $b['ref']);
        flash('Request ' . $b['ref'] . ' and its history deleted.');
        redirect('/admin/bookings');
    }

    public static function csv(array $p): void
    {
        require_permission('bookings');
        $status = query_param('status');
        $rows = bookings_csv_rows(isset(BOOKING_STATUSES[$status]) ? $status : '');
        audit('export', 'bookings', null, (count($rows) - 1) . ' rows' . (isset(BOOKING_STATUSES[$status]) ? ', ' . $status : ''));
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="bookings-' . gmdate('Y-m-d') . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($rows as $r) {
            fputcsv($out, $r, ',', '"', '');
        }
        fclose($out);
    }

    public static function preferences(array $p): void
    {
        csrf_check();
        $user = require_permission('bookings');
        $on = input('booking_emails') === '1';
        q('UPDATE users SET booking_emails = ? WHERE id = ?', [$on ? 1 : 0, (int) $user['id']]);
        audit('update', 'preferences', (int) $user['id'], 'booking request emails ' . ($on ? 'on' : 'off'));
        flash($on ? 'You will get an email about new requests (at most one every 15 minutes).' : 'Booking request emails are off for you.');
        redirect('/admin/bookings#booking-emails');
    }

    // ---- Settings (super admin) -------------------------------------------------------------

    public static function settings(array $p): void
    {
        require_permission('super_admin');
        $old = take_old_input();
        render('admin/booking_settings', [
            'title' => 'Booking settings', 'retention' => (string) ($old['values']['retention_months'] ?? booking_retention_months()), 'errors' => $old['errors'],
        ], 'admin');
    }

    public static function saveSettings(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $v = input('retention_months');
        if (!preg_match('/^\d{1,3}$/', $v) || (int) $v > 120) {
            remember_input(['retention_months' => $v], ['retention_months' => 'Enter a number of months from 0 to 120.']);
            redirect('/admin/settings/bookings');
        }
        setting_set('bookings.retention_months', (string) (int) $v);
        audit('update', 'settings', null, 'bookings retention ' . (int) $v . ' months');
        flash('Booking settings saved.');
        redirect('/admin/settings/bookings');
    }
}
