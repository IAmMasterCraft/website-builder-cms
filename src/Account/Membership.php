<?php
declare(strict_types=1);

namespace Account;

use Core\HttpException;

/**
 * H5 member side (/account/membership): my membership type, ask to move to
 * another type (one request waiting at a time), withdraw it, and see past
 * requests with the admin's note.
 */
final class Membership
{
    /** @return array{0:array,1:array} [user, member] */
    private static function member(): array
    {
        $user = require_login();
        if (is_staff($user)) {
            redirect('/admin/members/tier-requests');
        }
        reader_away($user);
        if ($user['status'] !== 'active') {
            flash('Please verify your email first: open the link we sent you, or send a new one below.', 'info');
            redirect('/account');
        }
        $member = member_for_user((int) $user['id']);
        if ($member === null) {
            throw new HttpException(404, 'Membership types are for member accounts.');
        }
        return [$user, $member];
    }

    public static function index(array $p): void
    {
        [$user, $member] = self::member();
        $old = take_old_input();
        Account::shell('account/membership', 'Membership type', 'membership', [
            'user' => $user, 'member' => $member, 'choices' => tier_choices($member), 'pending' => tier_pending_for((int) $member['id']),
            'requests' => tier_member_requests((int) $member['id']), 'values' => $old['values'], 'errors' => $old['errors'],
            'payments_on' => feature_on('payments'),
        ]);
    }

    public static function request(array $p): void
    {
        csrf_check();
        [$user, $member] = self::member();
        $bucket = 'tier-request:' . $user['id'];
        if (rate_limited($bucket, 5, 86400)) {
            flash('You have sent several requests today. Please try again tomorrow.', 'error');
            redirect('/account/membership');
        }
        [$data, $errors] = tier_request_validate($_POST, $member);
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/account/membership#change');
        }
        rate_hit($bucket);
        $id = tier_request_create($member, $data);
        if ($id === null) {
            flash('You already have a request waiting for a decision.', 'error');
            redirect('/account/membership');
        }
        audit('request', 'tier_request', $id, mb_substr($member['membership_type'] . ' -> ' . $data['to_type'], 0, 250));
        flash('Your request was sent. We will email you when there is a decision.');
        redirect('/account/membership');
    }

    public static function withdraw(array $p): void
    {
        csrf_check();
        [, $member] = self::member();
        $id = (int) $p['id'];
        if (q_val('SELECT id FROM tier_requests WHERE id = ? AND member_id = ?', [$id, (int) $member['id']]) === null) {
            throw new HttpException(404);
        }
        $ok = tier_request_withdraw($id, $member);
        if ($ok) {
            audit('withdraw', 'tier_request', $id);
        }
        flash($ok ? 'Your request was withdrawn.' : 'This request has already been decided.', $ok ? 'success' : 'error');
        redirect('/account/membership');
    }
}
