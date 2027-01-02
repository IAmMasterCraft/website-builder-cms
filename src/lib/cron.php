<?php
declare(strict_types=1);

/*
 * One crontab entry (`* * * * * php bin/cron`) dispatches every due job.
 * Each job: an interval in minutes ('every') or a local time of day
 * ('daily_at', site time zone), and a function name. Backups run daily when switched on.
 */
/** Every job (E1: jobs of switched-off features are left out, so they neither run nor show as stale). */
function cron_jobs(): array
{
    return array_filter(cron_jobs_all(), static fn (string $name): bool => cron_job_available($name), ARRAY_FILTER_USE_KEY);
}

function cron_jobs_all(): array
{
    return [
        'publish_scheduled' => ['every' => 1, 'run' => 'cron_publish_scheduled'],
        'cleanup' => ['every' => 60, 'run' => 'cron_cleanup'],
        'purge_unverified' => ['every' => 60, 'run' => 'cron_purge_unverified'],
        'campaigns_due' => ['every' => 1, 'run' => 'cron_campaigns_due'],
        'email_queue' => ['every' => 1, 'run' => 'cron_email_queue'],
        'birthdays' => ['daily_at' => birthday_time(), 'run' => 'cron_birthdays'],
        'job_expiry' => ['every' => 15, 'run' => 'cron_job_expiry'],
        // Vacancies from employers' own job lists; slow sites hold up nothing else.
        'job_finder' => ['every' => 360, 'run' => 'cron_job_finder', 'own_lock' => true],
        'bounce_mailbox' => ['every' => 5, 'run' => 'cron_bounce_mailbox'],
        // C3: unread message digests (after 15 minutes) and the optional retention limit.
        'message_digests' => ['every' => 2, 'run' => 'cron_message_digests'],
        'message_retention' => ['daily_at' => '03:30', 'run' => 'cron_message_retention'],
        // D2: charges for big memberships in batches, report emails to admins (at most one per 15 min each), reminders, receipt retention.
        'payment_charges' => ['every' => 1, 'run' => 'cron_payment_charges'],
        'payment_notices' => ['every' => 1, 'run' => 'cron_payment_notices'],
        'payment_reminders' => ['daily_at' => '09:00', 'run' => 'cron_payment_reminders'],
        'payment_retention' => ['daily_at' => '03:45', 'run' => 'cron_payment_retention'],
        'payment_reconcile' => ['daily_at' => '04:15', 'run' => 'cron_payment_reconcile'],
        // E2: new booking requests to admins (at most one email per 15 min each) and the retention limit.
        'booking_notices' => ['every' => 1, 'run' => 'cron_booking_notices'],
        'booking_retention' => ['daily_at' => '03:50', 'run' => 'cron_booking_retention'],
        // E3: newsletter sign-ups never confirmed, reader accounts whose link was never opened.
        'newsletter_cleanup' => ['every' => 60, 'run' => 'cron_newsletter_cleanup'],
        'readers_cleanup' => ['every' => 60, 'run' => 'cron_readers_cleanup'],
        // G4: members' chapters recalculated in batches after chapters change.
        'chapters_recalc' => ['every' => 1, 'run' => 'cron_chapters_recalc'],
        // H6: bank details of paid claims blanked after the set days, old receipts of former claimants (runs even with the feature off).
        'expense_privacy' => ['daily_at' => '04:05', 'run' => 'cron_expense_privacy'],
        // Deleted and replaced files of the media library are erased after 30 days.
        'media_bin' => ['daily_at' => '03:55', 'run' => 'cron_media_bin'],
        // J5: old entries of the audit log, when a limit is set.
        'audit_retention' => ['daily_at' => '03:45', 'run' => 'cron_audit_retention'],
        // J1: answers past their form's limit (runs even with the feature off).
        'form_retention' => ['daily_at' => '03:40', 'run' => 'cron_form_retention'],
        // K1: follow-up reminders, and enquiries past the limit (runs even with the feature off).
        'enquiry_follow_ups' => ['daily_at' => '07:30', 'run' => 'cron_enquiry_follow_ups'],
        'enquiry_retention' => ['daily_at' => '03:35', 'run' => 'cron_enquiry_retention'],
        // Backups can take long: they run after the main lock is released, under their own lock.
        'backups' => ['daily_at' => backup_settings()['time'], 'run' => 'cron_backups', 'own_lock' => true],
        // I3: new backups copied to off-site storage; a big upload holds up nothing else.
        'offsite' => ['every' => 5, 'run' => 'cron_offsite', 'own_lock' => true],
        // L6 and L7: old visit totals, and changed addresses sent to search engines (only when switched on).
        'search_visits' => ['daily_at' => '03:25', 'run' => 'cron_search_visits'],
        'indexnow' => ['every' => 10, 'run' => 'cron_indexnow', 'own_lock' => true],
        // I4: problems reported to super admins, and the call that tells an outside monitor all is well.
        'alerts' => ['every' => 15, 'run' => 'cron_alerts'],
        'monitor_ping' => ['every' => 5, 'run' => 'cron_monitor_ping', 'own_lock' => true],
        // The assistant's waiting work, a few steps each minute, one site-wide at a time (its own database lock).
        'agent' => ['every' => 1, 'run' => 'cron_agent', 'own_lock' => true],
    ];
}

function cron_job_finder(): string
{
    return job_finder_run();
}

function cron_agent(): string
{
    \Agent\Tasks::prune();
    \Agent\Schedules::start();
    return \Agent\Worker::work(50);
}

function cron_newsletter_cleanup(): string
{
    return newsletter_cleanup() . ' unconfirmed newsletter sign-up(s) removed';
}

function cron_readers_cleanup(): string
{
    return readers_cleanup() . ' unused reader account(s) removed';
}

function cron_publish_scheduled(): string
{
    return publish_due() . ' item(s) published';
}

function cron_cleanup(): string
{
    $a = q('DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL 1 DAY')->rowCount();
    $b = q('DELETE FROM rate_hits WHERE hit_at < UTC_TIMESTAMP() - INTERVAL 1 DAY')->rowCount();
    $c = q('DELETE FROM password_resets WHERE expires_at < UTC_TIMESTAMP() - INTERVAL 1 DAY')->rowCount();
    q('DELETE FROM user_tokens WHERE expires_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
    q("DELETE FROM settings WHERE `key` LIKE 'birthdays.digest.%' AND updated_at < UTC_TIMESTAMP() - INTERVAL 30 DAY");
    // Sent copies of queued emails hold full message bodies: keep them for the delivery log for 90 days.
    $d = q("DELETE FROM email_queue WHERE status IN ('sent','suppressed') AND COALESCE(sent_at, created_at) < UTC_TIMESTAMP() - INTERVAL " . MAIL_KEEP_SENT_DAYS . ' DAY')->rowCount();
    $e = email_domains_prune();
    return "removed $a attempts, $b rate hits, $c expired resets, $d old sent emails, $e cached domain checks";
}

/** Accounts that did not verify their email within 14 days are deleted (D7). */
function cron_purge_unverified(): string
{
    return purge_unverified() . ' unverified account(s) removed, ' . purge_orphan_group_logos() . ' orphaned group logo(s) deleted';
}

function cron_campaigns_due(): string
{
    return campaigns_due() . ' scheduled campaign(s) queued';
}

function cron_email_queue(): string
{
    $s = mail_queue_run();
    return "{$s['sent']} sent, {$s['retry']} to retry, {$s['failed']} failed";
}

/** A5: read the bounce mailbox (when one is configured). */
function cron_bounce_mailbox(): string
{
    $s = bounce_mailbox_poll();
    if ($s['error'] === 'off') {
        return 'bounce mailbox not configured';
    }
    if ($s['error'] !== '') {
        throw new RuntimeException('bounce mailbox: ' . $s['error']);
    }
    return "{$s['read']} read, {$s['recorded']} recorded, {$s['ignored']} ignored, {$s['unparsed']} unprocessed, {$s['pruned']} pruned";
}

function cron_message_digests(): string
{
    return msg_digest_run() . ' message notification(s) queued';
}

function cron_media_bin(): string
{
    return media_bin_purge() . ' file(s) in the media bin erased';
}

function cron_message_retention(): string
{
    return msg_retention_run() . ' old message(s) deleted';
}

function cron_job_expiry(): string
{
    return jobs_expire() . ' job(s) expired';
}

/** A failed daily job is tried again after this many seconds (until it succeeds or the day ends). */
const CRON_DAILY_RETRY_SECONDS = 900;
/** Sent queued emails are kept this long for the delivery log. */
const MAIL_KEEP_SENT_DAYS = 90;

/**
 * Is a job due, given its last successful run and now (unix times)?
 * Daily jobs that failed today ($lastFailure) are retried every 15 minutes.
 */
function cron_is_due(array $job, ?int $lastRun, int $now, ?DateTimeZone $tz = null, ?int $lastFailure = null): bool
{
    if (isset($job['daily_at'])) {
        $tz ??= site_tz();
        $local = (new DateTimeImmutable('@' . $now))->setTimezone($tz);
        if ($local->format('H:i') < (string) $job['daily_at']) {
            return false;
        }
        $doneToday = $lastRun !== null && (new DateTimeImmutable('@' . $lastRun))->setTimezone($tz)->format('Y-m-d') >= $local->format('Y-m-d');
        if ($doneToday) {
            return false;
        }
        return $lastFailure === null || $now - $lastFailure >= CRON_DAILY_RETRY_SECONDS;
    }
    if ($lastRun === null) {
        return true;
    }
    return $now - $lastRun >= ((int) $job['every']) * 60 - 5;
}

/**
 * Change one key of a JSON object setting under a row lock, so two cron
 * processes (the minute run and a long backup) never overwrite each other.
 */
function cron_state_set(string $key, string $job, ?int $value): void
{
    // Create the row outside the transaction, so two processes never deadlock on the insert.
    q('INSERT IGNORE INTO settings (`key`, `value`) VALUES (?, ?)', [$key, '{}']);
    db_tx(static function () use ($key, $job, $value): void {
        $state = json_decode((string) q_val('SELECT `value` FROM settings WHERE `key` = ? FOR UPDATE', [$key]), true);
        $state = is_array($state) ? $state : [];
        if ($value === null) {
            unset($state[$job]);
        } else {
            $state[$job] = $value;
        }
        q('UPDATE settings SET `value` = ? WHERE `key` = ?', [json_encode((object) $state, JSON_THROW_ON_ERROR), $key]);
    });
    settings_all([]);
}

/**
 * Run one job and record the outcome straight away: success -> cron.jobs
 * (last run); a daily job that throws is not marked done but noted in
 * cron.failed and retried every 15 minutes. Interval jobs simply run again
 * at their next interval.
 */
function cron_run_job(string $name, array $job, int $now): string
{
    try {
        $result = ($job['run'])();
    } catch (Core\Busy $e) {
        return 'later: ' . $e->getMessage(); // still due, so the next run tries again
    } catch (Throwable $e) {
        error_log('cron ' . $name . ': ' . $e->getMessage());
        if (isset($job['daily_at'])) {
            cron_state_set('cron.failed', $name, $now);
        } else {
            cron_state_set('cron.jobs', $name, $now);
        }
        return 'failed: ' . $e->getMessage();
    }
    cron_state_set('cron.jobs', $name, $now);
    cron_state_set('cron.failed', $name, null);
    return (string) $result;
}

/**
 * Run due jobs once. A lock file prevents overlapping runs; jobs marked
 * own_lock (backups) run after it is released, under their own lock, so a
 * long backup never holds up the mail queue or publishing.
 * @return array<string,string> job => result message
 */
function cron_run(?int $now = null, bool $force = false, ?array $jobs = null): array
{
    $now ??= time();
    $results = [];
    $later = [];
    $lock = fopen(BASE . '/storage/cache/cron.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        $results['_'] = 'another run is in progress';
    } else {
        try {
            settings_all([]);
            $last = (array) setting('cron.jobs', []);
            $failed = (array) setting('cron.failed', []);
            foreach ($jobs ?? cron_jobs() as $name => $job) {
                if (!cron_job_available($name)) {
                    continue; // E1: feature switched off
                }
                if (!$force && !cron_is_due($job, isset($last[$name]) ? (int) $last[$name] : null, $now, null, isset($failed[$name]) ? (int) $failed[$name] : null)) {
                    continue;
                }
                if (!empty($job['own_lock'])) {
                    $later[$name] = $job;
                    continue;
                }
                $results[$name] = cron_run_job($name, $job, $now);
            }
            setting_set('cron.last_run', gmdate('Y-m-d H:i:s', $now));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
    foreach ($later as $name => $job) {
        $results[$name] = cron_run_job($name, $job, $now);
    }
    return $results;
}
