<?php
declare(strict_types=1);

/*
 * Addendum I4: tell the super admins when something needs them. alerts_find()
 * lists the problems of this moment; the job compares them with what was
 * already reported (setting alerts.state) and emails only changes.
 */

const ALERT_REPEAT_SECONDS = 7 * 86400;
const ALERT_CRON_SECONDS = 3600;
/** Less free disk space than this is a problem. */
const ALERT_FREE_BYTES = 512 * 1024 ** 2;

/** @return array{enabled:bool,ping:string} */
function alert_settings(): array
{
    $s = (array) setting('alerts', []);
    return ['enabled' => (bool) ($s['enabled'] ?? true), 'ping' => (string) ($s['ping'] ?? '')];
}

/** Problems now: key => sentence. */
function alerts_find(?int $now = null): array
{
    $now ??= time();
    $out = [];
    $failed = array_intersect_key((array) setting('cron.failed', []), cron_jobs()); // a job that was switched off needs nobody
    $b = backup_settings();
    if (isset($failed['backups'])) {
        $out['backup'] = 'The daily backup failed. It is tried again every 15 minutes.';
    } elseif ($b['enabled']) {
        $last = (int) (((array) setting('cron.jobs', []))['backups'] ?? 0);
        $tz = site_tz();
        $due = new DateTimeImmutable('@' . ($now - 2 * 3600));
        $due = $due->setTimezone($tz);
        $due = $due->format('H:i') >= $b['time'] ? $due : $due->modify('-1 day'); // the last day whose backup should be there by now
        if ($last > 0 && (new DateTimeImmutable('@' . $last))->setTimezone($tz)->format('Y-m-d') < $due->format('Y-m-d')) {
            $out['backup'] = 'There has been no daily backup since ' . fmt_datetime(gmdate('Y-m-d H:i:s', $last)) . '.';
        }
    }
    $o = offsite_settings();
    if ($o['enabled'] && offsite_ready($o)) {
        $state = offsite_state();
        if ($state['problem'] !== '') {
            $out['offsite'] = 'Backups are not reaching the off-site storage: ' . $state['problem'];
        } elseif ($b['enabled'] && max($o['since'], $state['last'] !== null ? (int) strtotime($state['last'] . ' UTC') : 0) < $now - 50 * 3600) {
            $out['offsite'] = 'No backup has been copied off-site for two days.';
        }
    }
    $pause = mail_pause_state($now);
    $stuck = (int) q_val("SELECT COUNT(*) FROM email_queue WHERE status = 'queued' AND created_at < UTC_TIMESTAMP() - INTERVAL 60 MINUTE");
    if ($pause !== null && $pause['active'] && $stuck > 0) {
        $out['mail'] = 'The mail server cannot be reached. ' . pluralise($stuck, 'email') . ' waiting for more than an hour.';
    }
    $mailFailed = (int) q_val("SELECT COUNT(*) FROM email_queue WHERE status = 'failed' AND created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY");
    if ($mailFailed >= 10) {
        $out['mail_failed'] = $mailFailed . ' emails could not be delivered in the last day.';
    }
    $jobs = array_diff(array_keys($failed), ['backups']);
    if ($jobs !== []) {
        $out['jobs'] = 'A daily job is failing: ' . implode(', ', array_map(static fn (string $j): string => str_replace('_', ' ', $j), $jobs)) . '.';
    }
    $free = function_exists('disk_free_space') ? disk_free_space(BASE) : false;
    if ($free !== false && $free < ALERT_FREE_BYTES) {
        $out['disk'] = 'The server is almost full: ' . human_bytes($free) . ' left.';
    }
    if (($n = count(health_pending_migrations())) > 0) {
        $out['migrations'] = 'An update is not finished: ' . pluralise($n, 'database change') . ' still to run. Open Updates to finish it.';
    }
    return $out;
}

/** Problems for the Overview. Never throws: a broken check must not take the dashboard down. */
function alerts_now(): array
{
    try {
        return alerts_find();
    } catch (Throwable $e) {
        error_log('alerts: ' . $e->getMessage());
        return [];
    }
}

/** @return list<array> active super admins */
function alert_recipients(): array
{
    return q_all("SELECT id, email, display_name FROM users WHERE role = 'super_admin' AND status = 'active' ORDER BY id");
}

function alert_mail(string $subject, string $text): int
{
    $n = 0;
    foreach (alert_recipients() as $u) {
        try {
            $n += send_template_mail((string) $u['email'], explode(' ', (string) $u['display_name'])[0], 'site_alert', ['subject' => $subject, 'problems' => $text, 'health_url' => base_url('/admin/health')]) ? 1 : 0;
        } catch (Throwable $e) {
            error_log('Alert not sent: ' . $e->getMessage());
        }
    }
    return $n;
}

/**
 * Cron, every 15 minutes. alerts.state: key => {seen, sent, text}. A problem is
 * emailed when it is still there at the next check, and again after a week.
 */
function cron_alerts(?int $now = null, ?array $problems = null): string
{
    if (!alert_settings()['enabled']) {
        return 'off';
    }
    $now ??= time();
    $problems ??= alerts_find($now);
    $state = array_filter((array) setting('alerts.state', []), 'is_array');
    $new = $repeat = $solved = [];
    foreach ($state as $key => $s) {
        if (!isset($problems[$key])) {
            if (($s['sent'] ?? 0) > 0) {
                $solved[] = (string) ($s['text'] ?? $key);
            }
            unset($state[$key]);
        }
    }
    foreach ($problems as $key => $text) {
        $s = $state[$key] ?? null;
        if ($s === null) {
            $state[$key] = ['seen' => $now, 'sent' => 0, 'text' => $text];
            continue;
        }
        if ((int) $s['sent'] === 0) {
            $new[] = $text;
        } elseif ($now - (int) $s['sent'] >= ALERT_REPEAT_SECONDS) {
            $repeat[] = $text;
        } else {
            continue;
        }
        $state[$key] = ['sent' => $now, 'text' => $text] + $s;
    }
    setting_set('alerts.state', $state);
    if ($new !== [] || $repeat !== []) {
        $all = array_merge($new, $repeat);
        alert_mail(count($all) === 1 ? 'Something needs your attention' : count($all) . ' things need your attention', implode("\n\n", $all));
    }
    if ($solved !== []) {
        alert_mail('Solved', "This is working again. It was reported as:\n\n" . implode("\n\n", $solved));
    }
    return count($problems) . ' problem(s), ' . (count($new) + count($repeat)) . ' reported, ' . count($solved) . ' solved';
}

/**
 * Cron, every 5 minutes: call the monitor's address while cron and email work.
 * When the calls stop, the outside service warns the owner.
 */
function cron_monitor_ping(): string
{
    $url = alert_settings()['ping'];
    if ($url === '') {
        return 'off';
    }
    if (isset(alerts_find()['mail'])) {
        return 'not called: email is not working';
    }
    [$status] = Core\Outbound::send('GET', $url, [], '', 'the monitor', 'alerts.allow_private_hosts', 10);
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException('the monitor address answered ' . $status);
    }
    return 'called';
}

/**
 * After a page was sent: has cron stopped? At most one email a day, claimed by
 * one conditional write so that many visitors at once send one.
 */
function alert_cron_stopped(?int $now = null): bool
{
    $now ??= time();
    $last = setting('cron.last_run');
    if (!alert_settings()['enabled'] || !is_string($last) || strtotime($last . ' UTC') > $now - ALERT_CRON_SECONDS) {
        return false; // never ran at all: the site is still being set up, and the Overview says so
    }
    if ((int) setting('alerts.cron_sent', 0) > $now - 86400) {
        return false;
    }
    q("INSERT IGNORE INTO settings (`key`, `value`) VALUES ('alerts.cron_sent', '0')");
    $won = q("UPDATE settings SET `value` = ? WHERE `key` = 'alerts.cron_sent' AND CAST(`value` AS UNSIGNED) <= ?", [(string) $now, $now - 86400])->rowCount() === 1;
    settings_all([]);
    if ($won) {
        alert_mail('Scheduled work has stopped', 'The cron job has not run since ' . fmt_datetime($last) . '. Backups, queued emails and reminders wait until it runs again. System health shows the line your host needs.');
    }
    return $won;
}

/** Called at the end of every web request (public/index.php). Visitors never wait for it. */
function alert_after_response(string $path): void
{
    try {
        $last = setting('cron.last_run');
        if (!is_string($last) || strtotime($last . ' UTC') > time() - ALERT_CRON_SECONDS || (int) setting('alerts.cron_sent', 0) > time() - 86400) {
            return;
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } elseif (!str_starts_with($path, '/admin')) {
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close(); // the visitor's next click must not wait for the email
        }
        alert_cron_stopped();
    } catch (Throwable $e) {
        error_log('alerts: ' . $e->getMessage());
    }
}
