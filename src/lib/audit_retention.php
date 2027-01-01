<?php
declare(strict_types=1);

/*
 * Addendum J5: how long the audit log is kept. Off (for ever) until a super
 * admin chooses a limit; the nightly job then removes older entries and
 * records that it did.
 */

/** Months offered; 0 = for ever. */
const AUDIT_RETENTION_CHOICES = [0 => 'For ever', 6 => '6 months', 12 => '1 year', 24 => '2 years', 36 => '3 years', 60 => '5 years', 84 => '7 years', 120 => '10 years'];
const AUDIT_PRUNE_BATCH = 5000;

/** An unknown stored value deletes nothing. */
function audit_retention_months(): int
{
    $m = (int) setting('audit.retention_months', 0);
    return isset(AUDIT_RETENTION_CHOICES[$m]) ? $m : 0;
}

/** Entries before this moment (UTC) are past the limit. */
function audit_cutoff(int $months, ?int $now = null): string
{
    return (new DateTimeImmutable('@' . ($now ?? time())))->modify('-' . $months . ' months')->format('Y-m-d H:i:s');
}

/** How many entries a limit would remove now. */
function audit_over_limit(int $months, ?int $now = null): int
{
    return $months === 0 ? 0 : (int) q_val('SELECT COUNT(*) FROM audit_log WHERE created_at < ?', [audit_cutoff($months, $now)]);
}

/** Cron, nightly: in batches, so a log of years does not hold up the table; the rest goes the next night. */
function cron_audit_retention(?int $now = null, int $maxBatches = 40): string
{
    $months = audit_retention_months();
    if ($months === 0) {
        return 'kept (no limit)';
    }
    $cut = audit_cutoff($months, $now);
    $removed = 0;
    for ($i = 0; $i < $maxBatches; $i++) {
        $n = q('DELETE FROM audit_log WHERE created_at < ? ORDER BY created_at LIMIT ' . AUDIT_PRUNE_BATCH, [$cut])->rowCount();
        $removed += $n;
        if ($n < AUDIT_PRUNE_BATCH) {
            break;
        }
    }
    if ($removed > 0) {
        audit_as(null, null, 'prune', 'audit_log', null, pluralise($removed, 'entry', 'entries') . ' older than ' . AUDIT_RETENTION_CHOICES[$months] . ' removed');
    }
    return pluralise($removed, 'entry', 'entries') . ' removed';
}
