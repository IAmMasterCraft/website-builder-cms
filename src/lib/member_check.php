<?php
declare(strict_types=1);

/*
 * Addendum G7: the public member check (decision DG6: optional, off by
 * default, opt-in per member).
 *
 * When the membership setting members.public_check is on, /verify offers
 * "Check a member number". It answers only for members who switched on the
 * preference public_check in their account (default off), and then shows
 * only their name, whether their membership is current and their chapter.
 * An unknown number, a member who did not opt in and an account that is not
 * active all get the same answer, so the form cannot be used to find out
 * which numbers exist. A full card check still needs the card's QR code
 * (/verify/{number}/{code}).
 */

/** Checks per IP address per hour (the other public forms allow 5-10). */
const MEMBER_CHECK_LIMIT = 10;
const MEMBER_CHECK_WINDOW = 3600;

function member_check_on(): bool
{
    return member_settings()['public_check'] === true && feature_on('membership');
}

/** Tidy a typed number: trimmed, upper case, at most 60 characters of the allowed set, or '' when unusable. */
function member_check_number(string $raw): string
{
    $n = strtoupper(trim($raw));
    return preg_match('/^[A-Z0-9._\/ -]{1,60}$/', $n) ? $n : '';
}

/**
 * Look a number up. Always one query, whatever the outcome.
 * @return ?array{name:string, current:bool, chapter:?string} null = nothing to show
 *   (unknown number, not opted in, account not active, or not verified)
 */
function member_check_lookup(string $number, ?string $today = null): ?array
{
    if ($number === '') {
        return null;
    }
    $m = q_one(
        'SELECT m.*, u.status AS user_status FROM members m JOIN users u ON u.id = m.user_id WHERE m.member_number = ?',
        [$number]
    );
    if ($m === null || $m['user_status'] !== 'active' || !member_pref($m, 'public_check')) {
        return null;
    }
    $today ??= (new DateTimeImmutable('now', site_tz()))->format('Y-m-d');
    $chapter = feature_on('branches') ? member_chapter($m) : null;
    return [
        'name' => member_full_name($m),
        'current' => $m['card_valid_until'] === null || (string) $m['card_valid_until'] >= $today,
        'chapter' => $chapter !== null && chapter_is_published($chapter) ? (string) $chapter['name'] : null,
    ];
}
