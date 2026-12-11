<?php
declare(strict_types=1);

namespace Site;

/**
 * Public ID card check (§4.3): /verify/{number}/{code} shows valid,
 * expired or not valid, with the holder's name and photo only.
 */
final class Verify
{
    private static function lookup(array $p): array
    {
        $bucket = 'verify:' . client_ip();
        if (rate_limited($bucket, 60, 600)) {
            abort(429);
        }
        rate_hit($bucket);
        return card_lookup(rawurldecode((string) $p['number']), (string) $p['code']);
    }

    /**
     * G7: /verify with the "Check a member number" form (only while the
     * membership setting is on; 404 otherwise, as before). The result of a
     * check is shown once, after the redirect (PRG).
     */
    public static function index(array $p): void
    {
        if (!member_check_on()) {
            abort(404);
        }
        $result = is_array($_SESSION['member_check'] ?? null) ? $_SESSION['member_check'] : null;
        unset($_SESSION['member_check']);
        header('Cache-Control: no-store');
        render('site/verify_check', [
            'title' => 'Check a member', 'result' => $result, 'errors' => [], 'number' => $result['number'] ?? '',
            'word' => chapter_word(false), 'noindex' => true,
        ]);
    }

    /**
     * POST /verify. Unknown numbers, members who did not opt in and accounts
     * that are not active all store the same "no public record" answer, and
     * every request goes through the same redirect, so the response tells
     * nothing about which numbers exist.
     */
    public static function check(array $p): void
    {
        csrf_check();
        if (!member_check_on()) {
            abort(404);
        }
        $number = member_check_number(input('number'));
        if ($number === '') {
            header('Cache-Control: no-store');
            render('site/verify_check', [
                'title' => 'Check a member', 'result' => null, 'errors' => ['number' => 'Enter a member number, as printed on the card.'],
                'number' => mb_substr(input('number'), 0, 60), 'word' => chapter_word(false), 'noindex' => true,
            ], 'site', 422);
            return;
        }
        if (rate_take('member-check:' . client_ip(), MEMBER_CHECK_LIMIT, MEMBER_CHECK_WINDOW) === null) {
            header('Cache-Control: no-store');
            header('Retry-After: ' . MEMBER_CHECK_WINDOW);
            render('site/verify_check', [
                'title' => 'Check a member', 'result' => null, 'errors' => ['number' => 'Too many checks from your connection. Please try again in an hour.'],
                'number' => $number, 'word' => chapter_word(false), 'noindex' => true,
            ], 'site', 429);
            return;
        }
        $found = member_check_lookup($number);
        $_SESSION['member_check'] = ['number' => $number, 'found' => $found !== null] + ($found ?? []);
        redirect('/verify#result');
    }

    public static function show(array $p): void
    {
        $r = self::lookup($p);
        header('Cache-Control: no-store');
        render('site/verify_card', [
            'title' => 'Member card check', 'state' => $r['state'], 'member' => $r['member'],
            'photo_url' => $r['member'] !== null && $r['member']['photo_media_id'] ? '/verify/' . rawurlencode((string) $p['number']) . '/' . $p['code'] . '/photo' : null,
            'noindex' => true,
        ], 'site', $r['state'] === 'invalid' ? 404 : 200);
    }

    /**
     * H4: /verify/certificate/{number}/{code}. Genuine and still valid, expired
     * (membership), replaced (a newer inauguration certificate), withdrawn
     * (the chapter was deleted) or not valid. A membership certificate shows
     * no more than the card check: name, member number, valid until.
     */
    public static function certificate(array $p): void
    {
        $bucket = 'verify:' . client_ip();
        if (rate_limited($bucket, 60, 600)) {
            abort(429);
        }
        rate_hit($bucket);
        $r = certificate_lookup((string) $p['number'], (string) $p['code']);
        header('Cache-Control: no-store');
        render('site/verify_certificate', [
            'title' => 'Certificate check', 'state' => $r['state'], 'cert' => $r['cert'], 'member' => $r['member'], 'newer_date' => $r['newer_date'],
            'noindex' => true,
        ], 'site', $r['state'] === 'invalid' ? 404 : 200);
    }

    /** The holder's photo, only for a matching (valid or expired) card. */
    public static function photo(array $p): void
    {
        $r = self::lookup($p);
        $m = $r['member'] !== null && $r['member']['photo_media_id'] ? media_find((int) $r['member']['photo_media_id']) : null;
        $file = null;
        if ($m !== null && $m['variants'] !== []) {
            $width = array_key_last($m['variants']);
            foreach (array_keys($m['variants']) as $w) {
                if ($w >= 400) {
                    $width = $w;
                    break;
                }
            }
            $file = media_file_path($m, (int) $width);
        }
        if ($m === null || $file === null) {
            abort(404);
        }
        send_file($file, 'image/webp', 'photo.webp', true, false);
    }
}
