<?php
declare(strict_types=1);

namespace Admin;

/** Addendum K2: approving and withdrawing the website of a business or product. Super admins only; the rest is Admin\Content. */
final class Listings
{
    private static function find(array $p): array
    {
        return q_one('SELECT * FROM listings WHERE id = ?', [(int) $p['id']]) ?? abort(404);
    }

    public static function approve(array $p): void
    {
        csrf_check();
        $user = require_permission('super_admin');
        $l = self::find($p);
        $problem = listing_approve($l, input('address'), (int) $user['id']);
        if ($problem === null) {
            audit('approve', 'listing', (int) $l['id'], $l['name'] . ': ' . $l['website_url'] . ($l['approved_url'] !== null ? ' instead of ' . $l['approved_url'] : ''));
            flash('Approved. Visitors now get ' . $l['website_url'] . '.');
        } else {
            flash($problem, 'error');
        }
        redirect('/admin/listings/' . $l['id'] . '/edit');
    }

    public static function withdraw(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $l = self::find($p);
        if ($l['approved_url'] !== null) {
            listing_withdraw((int) $l['id']);
            audit('withdraw', 'listing', (int) $l['id'], $l['name'] . ': ' . $l['approved_url']);
            flash('Withdrawn. Visitors no longer get ' . $l['approved_url'] . '.');
        }
        redirect('/admin/listings/' . $l['id'] . '/edit');
    }
}
