<?php
declare(strict_types=1);

namespace Admin;

/**
 * E3 (DE2): newsletter subscribers (not members). Admins can see, filter,
 * export, unsubscribe and erase them; sign-ups only come in through the
 * double opt-in form, so nobody can be added without confirming.
 */
final class Subscribers
{
    private static function subscriber(array $p): array
    {
        $s = q_one('SELECT * FROM subscribers WHERE id = ?', [(int) $p['id']]);
        if ($s === null) {
            abort(404);
        }
        return $s;
    }

    public static function index(array $p): void
    {
        require_permission('communications');
        $status = query_param('status');
        $status = in_array($status, ['pending', 'active', 'unsubscribed'], true) ? $status : '';
        $topic = max(0, input_int('topic', 0, true));
        $q = mb_substr(query_param('q'), 0, 100);
        $page = max(1, input_int('page', 1, true));
        $list = subscribers_admin_list($status, $topic, $q, $page);
        $suppressed = [];
        $emails = array_column($list['rows'], 'email');
        if ($emails) {
            foreach (q_all('SELECT email, reason FROM email_suppressions WHERE email IN (' . db_placeholders(count($emails)) . ')', $emails) as $r) {
                $suppressed[$r['email']] = email_suppression_label((string) $r['reason']);
            }
        }
        render('admin/subscribers_index', [
            'title' => 'Subscribers', 'rows' => $list['rows'], 'total' => $list['total'], 'page' => $page, 'per' => 50,
            'status' => $status, 'topic' => $topic, 'q' => $q, 'counts' => subscriber_counts(), 'topics' => newsletter_topics(), 'suppressed' => $suppressed,
        ], 'admin');
    }

    public static function csv(array $p): void
    {
        require_permission('communications');
        $status = query_param('status');
        $status = in_array($status, ['pending', 'active', 'unsubscribed'], true) ? $status : '';
        $rows = subscribers_admin_list($status, max(0, input_int('topic', 0, true)), '', 1, 1000000)['rows'];
        audit('export', 'subscribers', null, count($rows) . ' rows' . ($status !== '' ? ', ' . $status : ''));
        response_header('Content-Type: text/csv; charset=utf-8');
        response_header('Content-Disposition: attachment; filename="subscribers-' . gmdate('Y-m-d') . '.csv"');
        response_header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Email', 'First name', 'Status', 'Topics', 'Signed up (UTC)', 'Confirmed (UTC)', 'Unsubscribed (UTC)', 'Source'], ',', '"', '');
        foreach ($rows as $r) {
            fputcsv($out, array_map('csv_safe', [(string) $r['email'], (string) $r['first_name'], (string) $r['status'], (string) ($r['topic_names'] ?? ''),
                (string) $r['created_at'], (string) ($r['confirmed_at'] ?? ''), (string) ($r['unsubscribed_at'] ?? ''), (string) $r['source']]), ',', '"', '');
        }
        fclose($out);
    }

    /** Everything stored about one subscriber, as a JSON file (a data request). */
    public static function export(array $p): void
    {
        require_permission('communications');
        $s = self::subscriber($p);
        audit('export', 'subscriber', (int) $s['id'], email_mask((string) $s['email']));
        response_header('Content-Type: application/json; charset=utf-8');
        response_header('Content-Disposition: attachment; filename="subscriber-' . (int) $s['id'] . '.json"');
        response_header('Cache-Control: no-store');
        echo json_encode(subscriber_export($s), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function unsubscribe(array $p): void
    {
        csrf_check();
        require_permission('communications');
        $s = self::subscriber($p);
        subscriber_unsubscribe((string) $s['email']);
        audit('unsubscribe', 'subscriber', (int) $s['id'], email_mask((string) $s['email']));
        flash('Unsubscribed. They will not get newsletters unless they sign up and confirm again.');
        redirect('/admin/subscribers');
    }

    public static function delete(array $p): void
    {
        csrf_check();
        require_permission('communications');
        $s = self::subscriber($p);
        subscriber_delete((int) $s['id']);
        audit('delete', 'subscriber', (int) $s['id'], email_mask((string) $s['email']));
        flash('Subscriber deleted. If they had unsubscribed or complained, the address stays on the suppression list so they are never emailed by mistake.');
        redirect('/admin/subscribers');
    }
}
