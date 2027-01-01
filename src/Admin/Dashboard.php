<?php
declare(strict_types=1);

namespace Admin;

final class Dashboard
{
    /** Overview counts (§7). Public so tests can check them. */
    public static function counts(?\DateTimeImmutable $now = null, ?array $user = null): array
    {
        $now ??= new \DateTimeImmutable('now', utc());
        $weekAgo = $now->modify('-7 days')->format('Y-m-d H:i:s');
        $nowUtc = $now->format('Y-m-d H:i:s');
        if ($user !== null && admin_scope($user) !== null) {
            return self::scopedCounts($user, $weekAgo, $nowUtc);
        }
        return [
            'members_active' => (int) q_val("SELECT COUNT(*) FROM users WHERE role IN ('member','group') AND status = 'active'"),
            'members_unverified' => (int) q_val("SELECT COUNT(*) FROM users WHERE role IN ('member','group') AND status = 'unverified'"),
            'members_new_week' => (int) q_val("SELECT COUNT(*) FROM users WHERE role IN ('member','group') AND created_at >= ?", [$weekAgo]),
            'events_upcoming' => (int) q_val('SELECT COUNT(*) FROM events WHERE ' . published_sql() . ' AND COALESCE(end_at, start_at) >= ?', [$nowUtc]),
            'registrations_week' => (int) q_val("SELECT COALESCE(SUM(quantity), 0) FROM event_registrations WHERE status <> 'cancelled' AND created_at >= ?", [$weekAgo]),
            'messages_unread' => (int) q_val('SELECT COUNT(*) FROM contact_messages WHERE read_at IS NULL AND ' . inbox_kind_sql(current_user())),
            'comments_pending' => comments_reported_count(),
            'jobs_pending' => (int) q_val("SELECT COUNT(*) FROM jobs WHERE status = 'pending'"),
            'team_unread' => msg_team_unread_count(),
            'message_reports' => msg_reports_open_count(),
            'posts_published' => (int) q_val('SELECT COUNT(*) FROM posts WHERE ' . published_sql()),
            'scheduled' => (int) q_val("SELECT (SELECT COUNT(*) FROM posts WHERE status = 'scheduled') + (SELECT COUNT(*) FROM events WHERE status = 'scheduled') + (SELECT COUNT(*) FROM pages WHERE status = 'scheduled')"),
            // H1 / H5 (0 without the permission or with the feature off).
            'volunteers_pending' => volunteer_pending_count($user ?? current_user()),
            'tier_pending' => tier_pending_count($user ?? current_user()),
            'proposals_new' => proposal_new_count($user ?? current_user()),
            'reports_new' => report_new_count($user ?? current_user()),
            'expenses_waiting' => expense_waiting_count($user ?? current_user()),
            'partner_offers' => partner_offer_pending_count($user ?? current_user()), // H7
            'form_entries' => form_unread_count($user ?? current_user()), // J1
            'enquiries_due' => enquiry_due_count($user ?? current_user()), // K1
            'listings_waiting' => listings_waiting_count($user ?? current_user()), // K2
            'pages_published' => (int) q_val('SELECT COUNT(*) FROM pages WHERE ' . published_sql()),
            'pages_draft' => (int) q_val("SELECT COUNT(*) FROM pages WHERE status = 'draft'"),
        ];
    }

    /** G5: the overview of a chapter admin counts only their chapters (global queues show 0 and are hidden). */
    private static function scopedCounts(array $user, string $weekAgo, string $nowUtc): array
    {
        [$m, $mp] = scope_sql('m.chapter_id', $user);
        [$c, $cp] = scope_sql('chapter_id', $user);
        [$e, $ep] = scope_sql('e.chapter_id', $user);
        $members = "SELECT COUNT(*) FROM users u JOIN members m ON m.user_id = u.id WHERE u.role = 'member' AND $m";
        return [
            'members_active' => (int) q_val("$members AND u.status = 'active'", $mp),
            'members_unverified' => (int) q_val("$members AND u.status = 'unverified'", $mp),
            'members_new_week' => (int) q_val("$members AND u.created_at >= ?", [...$mp, $weekAgo]),
            'events_upcoming' => (int) q_val('SELECT COUNT(*) FROM events WHERE ' . published_sql() . " AND COALESCE(end_at, start_at) >= ? AND $c", [$nowUtc, ...$cp]),
            'registrations_week' => (int) q_val("SELECT COALESCE(SUM(r.quantity), 0) FROM event_registrations r JOIN events e ON e.id = r.event_id WHERE r.status <> 'cancelled' AND r.created_at >= ? AND $e", [$weekAgo, ...$ep]),
            'messages_unread' => (int) q_val('SELECT COUNT(*) FROM contact_messages WHERE read_at IS NULL AND ' . inbox_kind_sql(current_user()) . " AND $c", $cp),
            'comments_pending' => 0, 'jobs_pending' => 0, 'team_unread' => 0, 'message_reports' => 0,
            'posts_published' => (int) q_val('SELECT COUNT(*) FROM posts WHERE ' . published_sql() . " AND $c", $cp),
            'scheduled' => (int) q_val("SELECT (SELECT COUNT(*) FROM posts WHERE status = 'scheduled' AND $c) + (SELECT COUNT(*) FROM events WHERE status = 'scheduled' AND $c)", [...$cp, ...$cp]),
            'volunteers_pending' => volunteer_pending_count($user),
            'tier_pending' => tier_pending_count($user),
            'proposals_new' => proposal_new_count($user),
            'reports_new' => report_new_count($user),
            'expenses_waiting' => expense_waiting_count($user),
            'enquiries_due' => enquiry_due_count($user),
            'scoped' => true,
        ];
    }

    /** Members whose birthday is today in the site timezone (29 Feb counts on 28 Feb in non-leap years). */
    public static function birthdaysToday(?\DateTimeImmutable $now = null): array
    {
        $local = ($now ?? new \DateTimeImmutable('now', utc()))->setTimezone(site_tz());
        $day = (int) $local->format('j');
        $month = (int) $local->format('n');
        $leap = $local->format('L') === '1';
        $extra = (!$leap && $month === 2 && $day === 28) ? ' OR (m.birth_month = 2 AND m.birth_day = 29)' : '';
        return q_all(
            "SELECT m.first_name, m.last_name, m.member_number FROM members m JOIN users u ON u.id = m.user_id
             WHERE u.status = 'active' AND ((m.birth_month = ? AND m.birth_day = ?)$extra) ORDER BY m.first_name LIMIT 50",
            [$month, $day]
        );
    }

    public static function overview(array $p): void
    {
        $user = require_staff();
        render('admin/overview', self::overviewData($user), 'admin');
    }

    /**
     * Overview panels for one staff user: everyone's recent activity is for super
     * admins (others see their own actions); birthdays need the members permission.
     */
    public static function overviewData(array $user): array
    {
        $all = user_can($user, 'super_admin');
        $activity = q_all(
            'SELECT a.*, u.display_name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id' . ($all ? '' : ' WHERE a.user_id = ?') . ' ORDER BY a.id DESC LIMIT 12',
            $all ? [] : [$user['id']]
        );
        $cron = setting('cron.last_run');
        // D1: birthday card with Today / This week / This month tabs (?bday=week|month, works without JS).
        $birthdays = null;
        // G5: the birthday list covers every member, so chapter admins do not get it.
        if (feature_on('birthdays') && !admin_is_scoped($user) && (user_can($user, 'members') || birthday_is_recipient($user))) {
            $tab = in_array(query_param('bday'), ['week', 'month'], true) ? query_param('bday') : 'today';
            $today = (new \DateTimeImmutable('now', site_tz()))->setTime(0, 0);
            $birthdays = [
                'tab' => $tab, 'rows' => birthday_period_members($tab, $today), 'today' => $today->format('Y-m-d'),
                'counts' => ['today' => birthday_count('today', $today), 'week' => birthday_count('week', $today), 'month' => birthday_count('month', $today)],
            ];
        }
        return [
            'title' => 'Overview',
            'counts' => self::counts(null, $user),
            'scope_label' => admin_is_scoped($user) ? scope_label(user_scope_roots($user)) : null,
            'birthdays' => $birthdays,
            'payments' => user_can($user, 'payments') && feature_on('payments') ? payment_dashboard() : null,
            'activity' => $activity,
            'activity_all' => $all,
            'user' => $user,
            'cron_last' => is_string($cron) ? $cron : null,
            'cron_line' => health_detected_cron_line(),
            'alerts' => $all ? alerts_now() : [],
        ];
    }

    public static function search(array $p): void
    {
        $user = require_staff();
        $q = mb_substr(query_param('q'), 0, 100);
        $results = [];
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            foreach (content_types() as $key => $type) {
                if (!user_can($user, $type['permission']) || !feature_path_on('/admin/' . $key) || !scope_route_allowed('/admin/' . $key) && admin_is_scoped($user)) {
                    continue;
                }
                // G5: a chapter admin finds only their chapters' items.
                [$scopeCond, $scopeParams] = scope_content_sql($type, '', $user);
                foreach (q_all('SELECT id, ' . db_ident($type['title']) . ' AS t FROM ' . db_ident($type['table']) . ' WHERE ' . db_ident($type['title']) . " LIKE ? AND $scopeCond ORDER BY id DESC LIMIT 10", [$like, ...$scopeParams]) as $r) {
                    $results[] = ['type' => $type['label'], 'title' => (string) $r['t'], 'url' => '/admin/' . $key . '/' . $r['id'] . '/edit'];
                }
            }
            if (user_can($user, 'gallery_media')) {
                $own = admin_is_scoped($user) ? ' AND uploaded_by = ' . (int) $user['id'] : '';
                foreach (q_all('SELECT id, title FROM media WHERE (title LIKE ? OR original_name LIKE ?) AND visibility <> \'private\' AND folder <> \'member-photos\'' . $own . ' ORDER BY id DESC LIMIT 10', [$like, $like]) as $r) {
                    $results[] = ['type' => 'Media', 'title' => (string) $r['title'], 'url' => '/admin/media/' . $r['id']];
                }
            }
        }
        render('admin/search', ['title' => 'Search', 'q' => $q, 'results' => $results], 'admin');
    }
}
