<?php
declare(strict_types=1);

namespace Account;

use Core\HttpException;
use Core\UploadException;

/**
 * H7, group side (/account/partner): the group's products and services
 * (each approved by an admin before it shows), its openings and the members
 * interested in them, the programmes it takes part in, and its share link.
 * A group only ever sees and changes its own items and openings (404
 * otherwise). While an admin views the site as the group, POSTs are refused
 * (impersonation default deny) and the list of interested members is closed.
 */
final class Partner
{
    /** @return array{0:array,1:array} [user, group] */
    private static function group(): array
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
        $group = partner_group_for_user($user);
        if ($group === null) {
            throw new HttpException(404, 'Partner tools are for group accounts.');
        }
        return [$user, $group];
    }

    private static function shell(string $view, string $title, array $data): void
    {
        Account::shell($view, $title, 'partner', $data);
    }

    public static function index(array $p): void
    {
        [$user, $group] = self::group();
        $offers = partner_offers_of_group((int) $group['id']);
        $openings = partner_openings_of_group((int) $group['id']);
        self::shell('account/partner', 'Partner tools', [
            'user' => $user, 'group' => $group, 'share_url' => partner_share_url((int) $group['id']),
            'programmes' => programmes_of_group((int) $group['id']),
            'offer_counts' => array_count_values(array_column($offers, 'status')),
            'open_openings' => count(array_filter($openings, static fn (array $o): bool => partner_opening_is_open($o))),
            'referrals' => partner_referral_counts([(int) $group['id']])[(int) $group['id']] ?? 0,
        ]);
    }

    // ---- Products and services ------------------------------------------------------------------

    public static function offers(array $p): void
    {
        [$user, $group] = self::group();
        $old = take_old_input();
        $offers = partner_offers_of_group((int) $group['id']);
        media_preload(array_column($offers, 'image_media_id'));
        self::shell('account/partner_offers', 'Products and services', [
            'user' => $user, 'group' => $group, 'offers' => $offers, 'values' => $old['values'], 'errors' => $old['errors'],
        ]);
    }

    /** The uploaded image, if any: [media id or null, error or null]. */
    private static function image(array $user, string $alt): array
    {
        $file = $_FILES['image'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [null, null];
        }
        try {
            return [partner_offer_image_store($file, (int) $user['id'], $alt), null];
        } catch (UploadException $e) {
            return [null, $e->getMessage()];
        }
    }

    public static function storeOffer(array $p): void
    {
        csrf_check();
        [$user, $group] = self::group();
        [$data, $errors] = partner_offer_validate($_POST);
        $image = null;
        if (!$errors) {
            [$image, $imgError] = self::image($user, $data['name']);
            if ($imgError !== null) {
                $errors['image'] = $imgError;
            }
        }
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/account/partner/offers#new-offer');
        }
        try {
            $id = partner_offer_create($group, $data, $image, (int) $user['id']);
        } catch (\Throwable $e) {
            partner_images_purge([$image]);
            throw $e;
        }
        if ($id === null) {
            partner_images_purge([$image]);
            flash('You have reached the limit of ' . PARTNER_OFFERS_MAX . ' items. Delete one you no longer offer first.', 'error');
            redirect('/account/partner/offers');
        }
        audit('create', 'partner_offer', $id, mb_substr($group['name'] . ': ' . $data['name'], 0, 250));
        flash('Thank you! Your item was sent for approval. It shows on your page and to members once an administrator approves it.');
        redirect('/account/partner/offers');
    }

    private static function ownOffer(array $p, array $group): array
    {
        $o = partner_offer_of_group((int) $p['id'], (int) $group['id']);
        if ($o === null) {
            throw new HttpException(404);
        }
        return $o;
    }

    public static function editOffer(array $p): void
    {
        [$user, $group] = self::group();
        $o = self::ownOffer($p, $group);
        $old = take_old_input();
        self::shell('account/partner_offer_edit', 'Edit: ' . $o['name'], [
            'user' => $user, 'group' => $group, 'offer' => $o, 'image' => media_find($o['image_media_id'] !== null ? (int) $o['image_media_id'] : null),
            'values' => $old['values'] + ['name' => (string) $o['name'], 'description' => (string) $o['description'], 'link' => (string) $o['link']], 'errors' => $old['errors'],
        ]);
    }

    public static function updateOffer(array $p): void
    {
        csrf_check();
        [$user, $group] = self::group();
        $o = self::ownOffer($p, $group);
        $back = '/account/partner/offers/' . $o['id'];
        [$data, $errors] = partner_offer_validate($_POST);
        $image = null;
        if (!$errors) {
            [$image, $imgError] = self::image($user, $data['name']);
            if ($imgError !== null) {
                $errors['image'] = $imgError;
            }
        }
        if ($errors) {
            remember_input($_POST, $errors);
            redirect($back);
        }
        try {
            [$changed, $purge] = partner_offer_update((int) $o['id'], (int) $group['id'], $data, $image, input('remove_image') === '1', (int) $user['id']);
        } catch (\Throwable $e) {
            partner_images_purge([$image]);
            throw $e;
        }
        if (!$changed) {
            partner_images_purge([$image]);
            flash('Nothing changed.', 'info');
            redirect($back);
        }
        partner_images_purge($purge);
        audit('update', 'partner_offer', (int) $o['id'], mb_substr($group['name'] . ': ' . $data['name'] . ($o['status'] !== 'pending' ? ' (sent for approval again)' : ''), 0, 250));
        flash($o['status'] === 'pending' ? 'Item saved. It is still waiting for approval.' : 'Item saved and sent for approval again. It is hidden until an administrator approves it.');
        redirect('/account/partner/offers');
    }

    public static function deleteOffer(array $p): void
    {
        csrf_check();
        [, $group] = self::group();
        $o = self::ownOffer($p, $group);
        partner_offer_delete((int) $o['id']);
        audit('delete', 'partner_offer', (int) $o['id'], mb_substr($group['name'] . ': ' . $o['name'], 0, 250));
        flash('Item deleted.');
        redirect('/account/partner/offers');
    }

    // ---- Openings ---------------------------------------------------------------------------------

    public static function openings(array $p): void
    {
        [$user, $group] = self::group();
        $old = take_old_input();
        self::shell('account/partner_openings', 'Work with us: openings', [
            'user' => $user, 'group' => $group, 'openings' => partner_openings_of_group((int) $group['id']),
            'values' => $old['values'] + ['closes_on' => (new \DateTimeImmutable(partner_today()))->modify('+30 days')->format('Y-m-d')], 'errors' => $old['errors'],
        ]);
    }

    public static function storeOpening(array $p): void
    {
        csrf_check();
        [, $group] = self::group();
        [$data, $errors] = partner_opening_validate($_POST);
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/account/partner/openings#new-opening');
        }
        $id = partner_opening_create($group, $data);
        if ($id === null) {
            flash('You have reached the limit of ' . PARTNER_OPENINGS_MAX . ' openings. Delete old ones first.', 'error');
            redirect('/account/partner/openings');
        }
        audit('create', 'partner_opening', $id, mb_substr($group['name'] . ': ' . $data['title'], 0, 250));
        flash('Opening posted. Members can now express interest until ' . partner_date_text($data['closes_on']) . '.');
        redirect('/account/partner/openings/' . $id);
    }

    private static function ownOpening(array $p, array $group): array
    {
        $o = partner_opening_of_group((int) $p['id'], (int) $group['id']);
        if ($o === null) {
            throw new HttpException(404);
        }
        return $o;
    }

    public static function opening(array $p): void
    {
        [$user, $group] = self::group();
        $o = self::ownOpening($p, $group);
        $old = take_old_input();
        response_header('Cache-Control: private, no-store');
        self::shell('account/partner_opening', $o['title'], [
            'user' => $user, 'group' => $group, 'opening' => $o, 'interests' => partner_interests_for_opening((int) $o['id']),
            'values' => $old['values'] + ['title' => (string) $o['title'], 'description' => (string) $o['description'], 'closes_on' => (string) $o['closes_on'], 'status' => (string) $o['status']],
            'errors' => $old['errors'],
        ]);
    }

    public static function updateOpening(array $p): void
    {
        csrf_check();
        [, $group] = self::group();
        $o = self::ownOpening($p, $group);
        [$data, $errors] = partner_opening_validate($_POST, $o);
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/account/partner/openings/' . $o['id'] . '#edit');
        }
        db_update('partner_openings', (int) $o['id'], $data);
        audit('update', 'partner_opening', (int) $o['id'], mb_substr($group['name'] . ': ' . $data['title'] . ($data['status'] !== $o['status'] ? ', ' . $data['status'] : ''), 0, 250));
        flash($data['status'] === 'closed' ? 'Opening saved and closed: it takes no new interest.' : 'Opening saved.');
        redirect('/account/partner/openings/' . $o['id']);
    }

    public static function deleteOpening(array $p): void
    {
        csrf_check();
        [, $group] = self::group();
        $o = self::ownOpening($p, $group);
        q('DELETE FROM partner_openings WHERE id = ?', [(int) $o['id']]);
        audit('delete', 'partner_opening', (int) $o['id'], mb_substr($group['name'] . ': ' . $o['title'], 0, 250));
        flash('Opening deleted, with the list of interested members.');
        redirect('/account/partner/openings');
    }
}
