<?php
declare(strict_types=1);

namespace Account;

use Core\HttpException;

/**
 * H1 member side (/account/volunteering): my applications and their
 * statuses, apply for open areas, withdraw. Members only see and change
 * their own applications (404 otherwise). While an admin views the site as
 * the member, every POST here is refused (impersonation default deny).
 */
final class Volunteering
{
    /** @return array{0:array,1:array} [user, member] */
    private static function member(): array
    {
        $user = require_login();
        if (is_staff($user)) {
            redirect('/admin/volunteers');
        }
        reader_away($user);
        if ($user['status'] !== 'active') {
            flash('Please verify your email first: open the link we sent you, or send a new one below.', 'info');
            redirect('/account');
        }
        $member = member_for_user((int) $user['id']);
        if ($member === null) {
            throw new HttpException(404, 'Volunteering is for member accounts.');
        }
        return [$user, $member];
    }

    public static function index(array $p): void
    {
        [$user, $member] = self::member();
        $old = take_old_input();
        $taken = volunteer_open_area_ids((int) $member['id']);
        $areas = array_values(array_filter(volunteer_areas(true), static fn (array $a): bool => !in_array((int) $a['id'], $taken, true)));
        Account::shell('account/volunteering', 'Volunteering', 'volunteering', [
            'user' => $user, 'member' => $member, 'applications' => volunteer_member_applications((int) $member['id']),
            'areas' => $areas, 'values' => $old['values'], 'errors' => $old['errors'],
        ]);
    }

    public static function apply(array $p): void
    {
        csrf_check();
        [$user, $member] = self::member();
        $bucket = 'volunteer-apply:' . $user['id'];
        if (rate_limited($bucket, 10, 86400)) {
            flash('You have sent several applications today. Please try again tomorrow.', 'error');
            redirect('/account/volunteering');
        }
        [$data, $errors] = volunteer_apply_validate($_POST, (int) $member['id']);
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/account/volunteering#apply');
        }
        rate_hit($bucket);
        $ids = volunteer_apply($member, $data);
        foreach ($ids as $id) {
            audit('apply', 'volunteer_application', $id, (string) q_val('SELECT a.name FROM volunteer_applications x JOIN volunteer_areas a ON a.id = x.area_id WHERE x.id = ?', [$id]));
        }
        flash($ids === [] ? 'Nothing was sent: you already have an application for those areas.' : 'Thank you! ' . (count($ids) === 1 ? 'Your application was sent.' : 'Your ' . count($ids) . ' applications were sent.') . ' We will email you when there is a decision.', $ids === [] ? 'error' : 'success');
        redirect('/account/volunteering');
    }

    public static function withdraw(array $p): void
    {
        csrf_check();
        [, $member] = self::member();
        $id = (int) $p['id'];
        if (q_val('SELECT id FROM volunteer_applications WHERE id = ? AND member_id = ?', [$id, (int) $member['id']]) === null) {
            throw new HttpException(404);
        }
        $ok = volunteer_withdraw($id, $member);
        if ($ok) {
            audit('withdraw', 'volunteer_application', $id);
        }
        flash($ok ? 'Your application was withdrawn.' : 'This application can no longer be withdrawn.', $ok ? 'success' : 'error');
        redirect('/account/volunteering');
    }
}
