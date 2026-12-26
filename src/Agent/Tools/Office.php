<?php
declare(strict_types=1);

namespace Agent\Tools;

use Agent\Context;
use Agent\Privacy;
use Agent\Proposals;
use Agent\Result;
use Agent\Tool;

/** What needs attention, and numbers. Nothing here changes anything, and no result names anybody. */
final class Office
{
    /** @return list<Tool> */
    public static function tools(): array
    {
        $can = static fn (string $permission, string $feature = ''): \Closure => static fn (): bool => ($feature === '' || feature_on($feature)) && user_can(current_user(), $permission);
        return [
            new Tool('attention_list', 'What needs attention now: what waits, what is late, what failed, with exact counts. It covers only what this person may see. Start here for "what needs my attention" and for daily or weekly summaries.', [], [], '', false, self::attention(...), when: static fn (): bool => true),
            new Tool('health_read', 'The warnings of the System health screen, to explain them. Nothing can be repaired from here.', [], [], 'super_admin', false, self::health(...), when: $can('super_admin')),
            new Tool('registrations_read', 'Coming events with how many places are taken. Numbers only.', [], [], 'events', false, self::registrations(...), when: $can('events', 'events')),
            new Tool('member_numbers', 'How many members there are, new ones, and by membership type. Numbers only.', [], [], 'members', false, self::members(...), when: $can('members', 'membership')),
            new Tool('payment_numbers', 'Payments: how many reports wait, what came in this month, what is outstanding by item. Totals only.', [], [], 'payments', false, self::payments(...), when: $can('payments', 'payments')),
            new Tool('expense_numbers', 'Expense claims by state, with totals. No names or bank details.', [], [], 'expenses', false, self::expenses(...), when: $can('expenses', 'expenses')),
        ];
    }

    private static function attention(array $in, Context $ctx): Result
    {
        $user = current_user();
        $can = static fn (string $p): bool => user_can($user, $p);
        $out = $quiet = [];
        $add = static function (string $what, int $n, string $screen, ?string $oldest = null, string $more = '') use (&$out, &$quiet): void {
            if ($n === 0) {
                $quiet[] = $what;
                return;
            }
            $out[] = ['what' => $what, 'count' => $n, 'screen' => $screen] + ($oldest !== null ? ['oldest_waits_days' => Enquiries::waits($oldest)] : []) + ($more !== '' ? ['more' => $more] : []);
        };
        $rows = static fn (string $sql): array => q_one($sql) ?? ['n' => 0, 'oldest' => null];
        if ($can('communications')) {
            $r = $rows("SELECT COUNT(*) AS n, MIN(created_at) AS oldest, SUM(read_at IS NULL) AS unread FROM contact_messages WHERE kind = 'message' AND replied_at IS NULL");
            $add('contact messages without a reply', (int) $r['n'], '/admin/inbox', $r['oldest'], (int) $r['unread'] . ' of them not opened yet');
        }
        if (feature_on('bookings') && $can('bookings')) {
            $r = $rows("SELECT COUNT(*) AS n, MIN(created_at) AS oldest FROM bookings WHERE status = 'new'");
            $add('new booking requests', (int) $r['n'], '/admin/bookings', $r['oldest']);
            $add('confirmed bookings in the coming seven days', (int) q_val("SELECT COUNT(*) FROM bookings WHERE status = 'confirmed' AND confirmed_start BETWEEN UTC_TIMESTAMP() AND UTC_TIMESTAMP() + INTERVAL 7 DAY"), '/admin/bookings');
        }
        foreach (Decisions::waiting() as [$what, $n, $oldest, $screen]) {
            $add($what, $n, $screen, $oldest);
        }
        if (feature_on('payments') && $can('payments')) {
            $add('payment reports to check', payment_pending_count(), '/admin/payments');
        }
        if (feature_on('expenses') && $can('expenses')) {
            $add('expense claims to decide or pay', expense_waiting_count($user), '/admin/expenses');
        }
        if (feature_on('messages') && $can('messages')) {
            $add('reported private messages (you cannot read them)', msg_reports_open_count(), '/admin/messages/reports');
        }
        if (feature_on('campaigns') && $can('communications')) {
            $add('newsletters that stopped while sending', (int) q_val("SELECT COUNT(*) FROM campaigns WHERE status = 'paused'"), '/admin/campaigns');
            $add('newsletters planned to go out', (int) q_val("SELECT COUNT(*) FROM campaigns WHERE status = 'scheduled'"), '/admin/campaigns');
        }
        if ($can('content') || $can('pages_menus')) {
            $add('items past their publishing time that are not live', health_overdue_scheduled(), '/admin/posts');
        }
        $add('changes you prepared that wait for approval', Proposals::waiting($user), '/admin/assistant/changes');
        if ($can('super_admin')) {
            $jobs = array_filter(health_cron_jobs(), static fn (array $j): bool => $j['failed'] !== null || $j['stale']);
            $add('background jobs that failed or are late', health_cron_running() ? count($jobs) : 1, '/admin/health', null, health_cron_running() ? implode(', ', array_column($jobs, 'name')) : 'the background job of the site is not running at all');
            $add('emails that could not be sent in the last seven days', (int) q_val("SELECT COUNT(*) FROM email_queue WHERE status = 'failed' AND created_at > UTC_TIMESTAMP() - INTERVAL 7 DAY"), '/admin/health');
            $newest = backup_list()[0]['time'] ?? null;
            $late = $newest === null || $newest < time() - 7 * 86400;
            $add('no backup in the last seven days', $late ? 1 : 0, '/admin/backups', null, $newest === null ? 'there is no backup on this server' : 'the newest is from ' . fmt_datetime(gmdate('Y-m-d H:i:s', $newest)));
        }
        return new Result(['needs_attention' => $out, 'nothing_waiting' => $quiet, 'note' => 'These are all the areas this person may see. Report the counts as they are.']);
    }

    private static function health(array $in, Context $ctx): Result
    {
        $out = [];
        foreach (health_checks() as $group => $items) {
            foreach ($items as $i) {
                if ($i['status'] !== 'ok') {
                    $out[] = ['part' => $group, 'check' => $i['label'], 'state' => $i['status'] === 'bad' ? 'needs repair' : 'warning', 'detail' => Privacy::masked(str_replace(BASE, '[site folder]', $i['detail']))];
                }
            }
        }
        return new Result(['warnings' => $out, 'screen' => '/admin/health']);
    }

    private static function registrations(array $in, Context $ctx): Result
    {
        return new Result(['events' => array_map(static fn (array $e): array => ['id' => (int) $e['id'], 'title' => $e['title'], 'when' => fmt_datetime($e['start_at']), 'registration_open' => (bool) $e['registration_open'], 'places_taken' => (int) $e['taken'], 'places' => $e['capacity'] !== null ? (int) $e['capacity'] : 'no limit', 'new_in_seven_days' => (int) $e['week'], 'cancelled' => (int) $e['cancelled'], 'screen' => '/admin/events/' . (int) $e['id'] . '/registrations'],
            q_all("SELECT e.id, e.title, e.start_at, e.capacity, e.registration_open, COALESCE(SUM(IF(r.status <> 'cancelled', r.quantity, 0)), 0) AS taken, COALESCE(SUM(IF(r.status = 'cancelled', r.quantity, 0)), 0) AS cancelled,
                    COALESCE(SUM(IF(r.status <> 'cancelled' AND r.created_at > UTC_TIMESTAMP() - INTERVAL 7 DAY, r.quantity, 0)), 0) AS week
                FROM events e LEFT JOIN event_registrations r ON r.event_id = e.id WHERE COALESCE(e.end_at, e.start_at) >= UTC_TIMESTAMP() AND e.status <> 'draft' GROUP BY e.id ORDER BY e.start_at LIMIT 50"))]);
    }

    /** A very small group could point to one person. */
    public static function few(int $n): int|string
    {
        return $n > 0 && $n < 5 ? 'fewer than 5' : $n;
    }

    private static function members(array $in, Context $ctx): Result
    {
        $new = static fn (int $from, int $to): int => (int) q_val("SELECT COUNT(*) FROM users WHERE role = 'member' AND created_at > UTC_TIMESTAMP() - INTERVAL $from DAY AND created_at <= UTC_TIMESTAMP() - INTERVAL $to DAY");
        $count = static fn (string $status): int => (int) q_val("SELECT COUNT(*) FROM users WHERE role = 'member' AND status = ?", [$status]);
        return new Result(['active' => $count('active'), 'not_verified' => $count('unverified'), 'suspended' => $count('suspended'), 'new_in_7_days' => $new(7, 0), 'new_in_30_days' => $new(30, 0), 'new_in_the_30_days_before' => $new(60, 30),
            'active_by_membership_type' => array_map(static fn (array $r): array => ['type' => $r['t'] !== '' ? $r['t'] : 'none', 'members' => self::few((int) $r['n'])], q_all("SELECT COALESCE(m.membership_type, '') AS t, COUNT(*) AS n FROM members m JOIN users u ON u.id = m.user_id WHERE u.status = 'active' GROUP BY t ORDER BY n DESC LIMIT 30")), 'screen' => '/admin/members']);
    }

    /** @param array<string,int> $totals @return list<string> */
    private static function money(array $totals): array
    {
        return array_map(static fn (string $code, int $minor): string => $code . ' ' . money_input($minor, $code), array_keys($totals), $totals);
    }

    private static function payments(array $in, Context $ctx): Result
    {
        $d = payment_dashboard();
        return new Result(['reports_to_check' => $d['pending'], 'received_this_month' => self::money($d['month']) ?: 'nothing',
            'outstanding_by_item' => array_map(static fn (array $i): array => ['item' => $i['name'], 'outstanding' => self::money([$i['currency'] => (int) $i['outstanding_minor']])[0], 'collected' => self::money([$i['currency'] => (int) $i['collected_minor']])[0]],
                q_all("SELECT name, currency, outstanding_minor, collected_minor FROM payment_items WHERE status = 'open' AND outstanding_minor > 0 ORDER BY currency, outstanding_minor DESC LIMIT 20")), 'screen' => '/admin/payments']);
    }

    private static function expenses(array $in, Context $ctx): Result
    {
        $counts = expense_status_counts();
        $totals = expense_totals();
        return new Result(['claims' => array_combine(array_map(static fn (string $s): string => EXPENSE_STATUSES[$s], array_keys($counts)), $counts), 'paid' => self::money($totals['paid']) ?: 'nothing', 'outstanding' => self::money($totals['outstanding']) ?: 'nothing', 'screen' => '/admin/expenses']);
    }
}
