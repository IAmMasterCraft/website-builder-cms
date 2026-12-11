<?php
declare(strict_types=1);

namespace Account;

use Core\HttpException;

/**
 * H7, member side: "Partner offers" (approved products and services of
 * listed partner groups, members only) and "Work with a partner" (open
 * openings; express interest with a short message, one per opening, and
 * withdraw it). Member accounts only (groups and staff: 404 / admin).
 */
final class PartnerOffers
{
    /** @return array{0:array,1:array} [user, member] */
    private static function member(): array
    {
        $user = require_login();
        if (is_staff($user)) {
            redirect('/admin/partners');
        }
        reader_away($user);
        if ($user['status'] !== 'active') {
            flash('Please verify your email first: open the link we sent you, or send a new one below.', 'info');
            redirect('/account');
        }
        $member = $user['role'] === 'member' ? member_for_user((int) $user['id']) : null;
        if ($member === null) {
            throw new HttpException(404, 'Partner offers are for members.');
        }
        return [$user, $member];
    }

    public static function offers(array $p): void
    {
        [$user] = self::member();
        $q = mb_substr(query_param('q'), 0, 100);
        $offers = partner_offers_approved(null, $q);
        media_preload(array_column($offers, 'image_media_id'));
        response_header('Cache-Control: private, no-store');
        Account::shell('account/offers', 'Partner offers', 'offers', ['user' => $user, 'offers' => $offers, 'q' => $q]);
    }

    public static function openings(array $p): void
    {
        [$user, $member] = self::member();
        $old = take_old_input();
        Account::shell('account/openings', 'Work with a partner', 'openings', [
            'user' => $user, 'openings' => partner_openings_for_member((int) $member['id']), 'values' => $old['values'], 'errors' => $old['errors'],
        ]);
    }

    public static function interest(array $p): void
    {
        csrf_check();
        [$user, $member] = self::member();
        $id = (int) $p['id'];
        $hits = rate_take('partner-interest:' . $user['id'], 20, 86400);
        if ($hits === null) {
            flash('You have expressed interest in several openings today. Please try again tomorrow.', 'error');
            redirect('/account/openings');
        }
        $message = is_string($_POST['message'] ?? null) ? $_POST['message'] : '';
        $error = partner_interest_express($member, $id, $message);
        if ($error !== null) {
            rate_release($hits);
            remember_input(['message' => $message, 'opening' => (string) $id], ['message' => $error]);
            flash($error, 'error');
            redirect('/account/openings#opening-' . $id);
        }
        audit('interest', 'partner_opening', $id, mb_substr(member_full_name($member), 0, 250));
        flash('Thank you! The partner has your name, email and message, and will contact you.');
        redirect('/account/openings#opening-' . $id);
    }

    public static function withdraw(array $p): void
    {
        csrf_check();
        [, $member] = self::member();
        $id = (int) $p['id'];
        if (!partner_interest_withdraw($member, $id)) {
            throw new HttpException(404);
        }
        audit('withdraw_interest', 'partner_opening', $id);
        flash('Your interest was withdrawn: the partner no longer sees your name or message.');
        redirect('/account/openings');
    }
}
