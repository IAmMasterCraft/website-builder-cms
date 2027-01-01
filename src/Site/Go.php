<?php
declare(strict_types=1);

namespace Site;

/**
 * Addendum K2: /go/<record>, a link that always leads where the record leads
 * now: its approved website, else the enquiry form. Draft, archived and
 * unknown records look the same: not found.
 */
final class Go
{
    public static function show(array $p): void
    {
        $l = listing_public((string) $p['slug']);
        $to = $l === null ? '' : listing_href(['without_url' => 'enquiry'] + $l);
        if ($to === '') {
            abort(404);
        }
        // Never kept by a browser or a proxy: the address can change or be withdrawn.
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        header('Location: ' . $to, true, 302);
    }
}
