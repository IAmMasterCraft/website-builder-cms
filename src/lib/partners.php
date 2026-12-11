<?php
declare(strict_types=1);

/*
 * Addendum H7: partner tools for group accounts (feature `partner_tools`,
 * admin permission `members`, the existing "Members and groups" key).
 *
 *  - Products and services ("offers"): a group adds items (name,
 *    description, link, one image). An admin approves each one before it
 *    shows on the group's public page (/groups/{slug}) and in the members'
 *    "Partner offers" list. An edit of an approved (or declined) item sends
 *    it back for approval.
 *  - Work with a partner ("openings", DH2): a group posts an opening with a
 *    closing date; members express interest with a short message (one per
 *    opening, they can withdraw). The group sees the interested members'
 *    names, emails and messages and contacts them itself. Nothing else is
 *    collected. Closed or expired openings take no new interest.
 *  - Programmes: a site-wide list kept by admins, each with the groups
 *    taking part and a public page when published.
 *  - Referrals (DH3): a share link /join/group?ref={code}; a group that
 *    registers through it records the referring group. Gather never sends
 *    email to addresses a user types.
 *
 * Groups have no chapter, so partner tools are site-wide: chapter admins
 * never reach these admin screens (the scope route guard answers 403).
 * Only active groups (listed in the directory) show offers, openings and
 * programme places to others.
 */

const PARTNER_OFFER_STATUSES = ['pending' => 'Waiting for approval', 'approved' => 'Approved', 'declined' => 'Declined'];
const PARTNER_OFFER_ADMIN_MOVES = ['pending' => ['approved', 'declined'], 'approved' => ['declined'], 'declined' => ['approved']];
const PARTNER_OPENING_STATUSES = ['open' => 'Open', 'closed' => 'Closed'];
const PARTNER_OFFERS_MAX = 50;
const PARTNER_OPENINGS_MAX = 50;
const PARTNER_MESSAGE_MAX = 1000;
const PARTNER_IMAGE_FOLDER = 'partners';

// ---- Groups --------------------------------------------------------------------------------------

/** The group row of a group account (active account, group not suspended), or null. */
function partner_group_for_user(?array $user): ?array
{
    if ($user === null || ($user['role'] ?? '') !== 'group' || ($user['status'] ?? '') !== 'active') {
        return null;
    }
    $g = q_one('SELECT * FROM groups_orgs WHERE user_id = ?', [(int) $user['id']]);
    return $g !== null && $g['status'] !== 'suspended' ? $g : null;
}

/** A listed (active) group by its slug. */
function partner_group_public(string $slug): ?array
{
    return q_one("SELECT * FROM groups_orgs WHERE slug = ? AND status = 'active'", [$slug]);
}

/** Today in the site's time zone (Y-m-d). */
function partner_today(?DateTimeImmutable $now = null): string
{
    return ($now ?? new DateTimeImmutable('now', utc()))->setTimezone(site_tz())->format('Y-m-d');
}

/** A date (Y-m-d) in words ("5 Jan 2027"), with a non-breaking space so it never wraps. */
function partner_date_text(string $ymd): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
    return $d !== false ? str_replace(' ', "\u{00A0}", $d->format('j M Y')) : $ymd;
}

/** One line of text: whitespace and newlines collapsed. */
function partner_line(mixed $v): string
{
    return trim((string) preg_replace('/\s+/u', ' ', is_string($v) ? $v : ''));
}

/** Free text with normalised line endings. */
function partner_text(mixed $v): string
{
    return trim(str_replace(["\r\n", "\r"], "\n", is_string($v) ? $v : ''));
}

/** A web address for a partner item: http(s) only, a host, no spaces or quotes (safe_url agrees). '' = none, null = invalid. */
function partner_link(string $url): ?string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (mb_strlen($url) > 500 || !preg_match('#^https?://[^\s"<>\\\\]+$#i', $url) || safe_url($url) !== $url) {
        return null;
    }
    $host = parse_url($url, PHP_URL_HOST);
    return is_string($host) && $host !== '' && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
}

// ---- Offers (products and services) ----------------------------------------------------------------

/**
 * Validate an offer form.
 * @return array{0:array{name:string, description:string, link:string}, 1:array<string,string>}
 */
function partner_offer_validate(array $in): array
{
    $errors = [];
    $name = partner_line($in['name'] ?? '');
    $desc = partner_text($in['description'] ?? '');
    $link = partner_link(is_string($in['link'] ?? null) ? $in['link'] : '');
    if ($name === '' || mb_strlen($name) > 160) {
        $errors['name'] = 'Enter the name of the product or service (up to 160 characters).';
    }
    if ($desc === '' || mb_strlen($desc) > 2000) {
        $errors['description'] = 'Describe it in up to 2,000 characters.';
    }
    if ($link === null) {
        $errors['link'] = 'Enter a full web address starting with https:// (or leave it empty).';
    }
    return [['name' => $name, 'description' => $desc, 'link' => (string) $link], $errors];
}

/** Store an uploaded image for an offer (public, folder "partners"). Throws Core\UploadException. */
function partner_offer_image_store(array $file, int $userId, string $alt, bool $isUpload = true): int
{
    if ($isUpload) {
        $u = media_upload_from_files($file);
    } else {
        $u = ['tmp' => (string) $file['tmp_name'], 'name' => (string) $file['name'], 'size' => (int) $file['size']];
    }
    return media_store($u['tmp'], $u['name'], $u['size'], $userId, $isUpload, ['kind' => 'image', 'folder' => PARTNER_IMAGE_FOLDER, 'alt' => mb_substr($alt, 0, 300)]);
}

/** Delete images no longer used by an offer (after the transaction; kept when used elsewhere). @param list<?int> $ids */
function partner_images_purge(array $ids): void
{
    foreach (array_unique(array_filter($ids)) as $id) {
        media_forget((int) $id);
        if (media_find((int) $id) !== null && media_usage((int) $id) === []) {
            media_delete((int) $id);
        }
    }
}

/** A group's offers, newest first. @return list<array> */
function partner_offers_of_group(int $groupId): array
{
    return q_all('SELECT * FROM partner_offers WHERE group_id = ? ORDER BY created_at DESC, id DESC', [$groupId]);
}

/** One offer of this group (null when it is another group's). */
function partner_offer_of_group(int $id, int $groupId): ?array
{
    return q_one('SELECT * FROM partner_offers WHERE id = ? AND group_id = ?', [$id, $groupId]);
}

/** A new offer, waiting for approval. Returns its id, or null when the group has too many. */
function partner_offer_create(array $group, array $data, ?int $imageId, int $userId): ?int
{
    return db_tx(static function () use ($group, $data, $imageId, $userId): ?int {
        q('SELECT id FROM groups_orgs WHERE id = ? FOR UPDATE', [(int) $group['id']]);
        if ((int) q_val('SELECT COUNT(*) FROM partner_offers WHERE group_id = ?', [(int) $group['id']]) >= PARTNER_OFFERS_MAX) {
            return null;
        }
        $id = db_insert('partner_offers', $data + ['group_id' => (int) $group['id'], 'image_media_id' => $imageId]);
        workflow_log('partner_offer', $id, $userId, null, 'pending', '', $userId);
        return $id;
    });
}

/**
 * The group edits an offer. Any change to an approved or declined item sends
 * it back to "waiting for approval". $newImage replaces the image; $removeImage
 * drops it. Returns [changed, media ids to purge after the commit].
 * @return array{0:bool,1:list<int>}
 */
function partner_offer_update(int $id, int $groupId, array $data, ?int $newImage, bool $removeImage, int $userId): array
{
    return db_tx(static function () use ($id, $groupId, $data, $newImage, $removeImage, $userId): array {
        $o = q_one('SELECT * FROM partner_offers WHERE id = ? AND group_id = ? FOR UPDATE', [$id, $groupId]);
        if ($o === null) {
            return [false, []];
        }
        $set = $data;
        $purge = [];
        if ($newImage !== null) {
            $set['image_media_id'] = $newImage;
        } elseif ($removeImage) {
            $set['image_media_id'] = null;
        }
        if (array_key_exists('image_media_id', $set) && $o['image_media_id'] !== null && (int) $o['image_media_id'] !== (int) $set['image_media_id']) {
            $purge[] = (int) $o['image_media_id'];
        }
        $changed = false;
        foreach ($set as $k => $v) {
            if ((string) ($o[$k] ?? '') !== (string) ($v ?? '')) {
                $changed = true;
            }
        }
        if (!$changed) {
            return [false, []];
        }
        if ($o['status'] !== 'pending') {
            $set += ['status' => 'pending', 'admin_note' => '', 'decided_by' => null, 'decided_at' => null];
            workflow_log('partner_offer', $id, $userId, (string) $o['status'], 'pending', '', $userId);
        }
        db_update('partner_offers', $id, $set);
        return [true, $purge];
    });
}

/** Delete an offer (the group or an admin). Its image is purged after the commit. */
function partner_offer_delete(int $id): bool
{
    $image = null;
    $ok = db_tx(static function () use ($id, &$image): bool {
        $o = q_one('SELECT * FROM partner_offers WHERE id = ? FOR UPDATE', [$id]);
        if ($o === null) {
            return false;
        }
        $image = $o['image_media_id'] !== null ? (int) $o['image_media_id'] : null;
        q("DELETE FROM record_history WHERE record_type = 'partner_offer' AND record_id = ?", [$id]);
        q('DELETE FROM partner_offers WHERE id = ?', [$id]);
        return true;
    });
    if ($ok) {
        partner_images_purge([$image]);
    }
    return $ok;
}

/**
 * Approved offers of listed groups: one group's (its public page), or all
 * (the members' list, optionally searched).
 * @return list<array>
 */
function partner_offers_approved(?int $groupId = null, string $search = ''): array
{
    $where = ["o.status = 'approved'", "g.status = 'active'"];
    $params = [];
    if ($groupId !== null) {
        $where[] = 'o.group_id = ?';
        $params[] = $groupId;
    }
    $search = trim($search);
    if ($search !== '') {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $where[] = '(o.name LIKE ? OR o.description LIKE ? OR g.name LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    return q_all('SELECT o.*, g.name AS group_name, g.slug AS group_slug FROM partner_offers o JOIN groups_orgs g ON g.id = o.group_id WHERE '
        . implode(' AND ', $where) . ' ORDER BY ' . ($groupId !== null ? 'o.name' : 'g.name, o.name') . ', o.id LIMIT 500', $params);
}

// ---- Offers: admin ---------------------------------------------------------------------------------

const PARTNER_OFFER_SELECT = 'SELECT o.*, g.name AS group_name, g.slug AS group_slug, g.status AS group_status, g.group_number, g.email AS group_email, g.user_id AS group_user_id,
        d.display_name AS decided_by_name
   FROM partner_offers o
   JOIN groups_orgs g ON g.id = o.group_id
   LEFT JOIN users d ON d.id = o.decided_by';

/**
 * @param array{status?:string, group?:string|int, q?:string} $f
 * @return array{0:string,1:list<mixed>}
 */
function partner_offer_filter_sql(array $f): array
{
    $where = ['1=1'];
    $params = [];
    $status = (string) ($f['status'] ?? '');
    if (isset(PARTNER_OFFER_STATUSES[$status])) {
        $where[] = 'o.status = ?';
        $params[] = $status;
    }
    if ((int) ($f['group'] ?? 0) > 0) {
        $where[] = 'o.group_id = ?';
        $params[] = (int) $f['group'];
    }
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(o.name LIKE ? OR g.name LIKE ? OR g.group_number LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    return [implode(' AND ', $where), $params];
}

/** @return array{rows:list<array>, total:int} */
function partner_offer_admin_list(array $f, int $limit = 50, int $offset = 0): array
{
    [$where, $params] = partner_offer_filter_sql($f);
    $total = (int) q_val("SELECT COUNT(*) FROM partner_offers o JOIN groups_orgs g ON g.id = o.group_id WHERE $where", $params);
    $rows = q_all(PARTNER_OFFER_SELECT . " WHERE $where ORDER BY o.updated_at DESC, o.id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset), $params);
    return ['rows' => $rows, 'total' => $total];
}

/** @return array<string,int> */
function partner_offer_status_counts(array $f = []): array
{
    [$where, $params] = partner_offer_filter_sql(['status' => ''] + $f);
    $out = array_fill_keys(array_keys(PARTNER_OFFER_STATUSES), 0);
    foreach (q_all("SELECT o.status, COUNT(*) AS n FROM partner_offers o JOIN groups_orgs g ON g.id = o.group_id WHERE $where GROUP BY o.status", $params) as $r) {
        $out[(string) $r['status']] = (int) $r['n'];
    }
    return $out;
}

/** Offers waiting for approval, for admins who decide them (the bell and the sidebar badge). Chapter admins: 0 (groups are site-wide). */
function partner_offer_pending_count(?array $user = null): int
{
    $user ??= current_user();
    if (!feature_on('partner_tools') || !user_can($user, 'members') || admin_is_scoped($user)) {
        return 0;
    }
    return (int) q_val("SELECT COUNT(*) FROM partner_offers WHERE status = 'pending'");
}

function partner_offer_admin_find(int $id): array
{
    $o = q_one(PARTNER_OFFER_SELECT . ' WHERE o.id = ?', [$id]);
    if ($o === null) {
        abort(404);
    }
    return $o;
}

const PARTNER_OFFER_CHANGED_ERROR = 'The item changed while you were looking at it: check it again.';

/** What the admin saw (review of stage 5, M1): the item's name, description, link, image and status. */
function partner_offer_fingerprint(array $o): string
{
    return hash('sha256', json_encode([(string) $o['name'], (string) $o['description'], (string) $o['link'], $o['image_media_id'] !== null ? (int) $o['image_media_id'] : null, (string) $o['status']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}

/**
 * An admin approves or declines an offer (a note is required to decline).
 * $seen is the fingerprint of the version shown to the admin (null skips the
 * check, for scripts): a group's edit made meanwhile is refused, so no
 * version an admin never saw is published. Returns an error, or null when saved.
 */
function partner_offer_decide(int $id, string $status, string $note, array $admin, ?string $seen = null): ?string
{
    if (!in_array($status, ['approved', 'declined'], true)) {
        return 'Choose approve or decline.';
    }
    if (($err = workflow_note_error($note)) !== null) {
        return $err;
    }
    $note = workflow_note($note);
    if ($status === 'declined' && $note === '') {
        return 'Add a note for the group saying why the item is declined.';
    }
    $result = db_tx(static function () use ($id, $status, $note, $admin, $seen): array {
        $o = q_one('SELECT o.*, g.user_id AS group_user_id FROM partner_offers o JOIN groups_orgs g ON g.id = o.group_id WHERE o.id = ? FOR UPDATE', [$id]);
        if ($o === null) {
            return ['error' => 'This item no longer exists.'];
        }
        if ($seen !== null && !hash_equals(partner_offer_fingerprint($o), $seen)) {
            return ['error' => PARTNER_OFFER_CHANGED_ERROR];
        }
        $owner = $o['group_user_id'] !== null ? (int) $o['group_user_id'] : null;
        $from = (string) $o['status'];
        if ($from === $status) {
            if ($note === (string) $o['admin_note']) {
                return ['error' => 'Nothing changed.'];
            }
            q('UPDATE partner_offers SET admin_note = ? WHERE id = ?', [$note, $id]);
            workflow_log('partner_offer', $id, $owner, $from, $from, $note, (int) $admin['id']);
            return ['changed' => false];
        }
        if (!workflow_allows(PARTNER_OFFER_ADMIN_MOVES, $from, $status)) {
            return ['error' => 'Choose approve or decline.'];
        }
        q('UPDATE partner_offers SET status = ?, admin_note = ?, decided_by = ?, decided_at = UTC_TIMESTAMP() WHERE id = ?', [$status, $note, (int) $admin['id'], $id]);
        workflow_log('partner_offer', $id, $owner, $from, $status, $note, (int) $admin['id']);
        return ['changed' => true];
    });
    if (isset($result['error'])) {
        return $result['error'];
    }
    if ($result['changed']) {
        partner_offer_notify($id);
    }
    return null;
}

/** Email the group about a decision on its item. */
function partner_offer_notify(int $id): void
{
    $o = q_one(PARTNER_OFFER_SELECT . ' WHERE o.id = ?', [$id]);
    if ($o === null || $o['group_user_id'] === null || !in_array($o['status'], ['approved', 'declined'], true)) {
        return;
    }
    $u = q_one('SELECT email, status FROM users WHERE id = ?', [(int) $o['group_user_id']]);
    if ($u === null || $u['status'] !== 'active') {
        return;
    }
    send_template_mail((string) $u['email'], (string) $o['group_name'], 'partner_offer_status', [
        'group_name' => (string) $o['group_name'], 'item' => (string) $o['name'],
        'status' => $o['status'] === 'approved' ? 'approved: it now shows on your public page and to members' : 'not approved',
        'note' => (string) $o['admin_note'] !== '' ? 'A note from us: ' . $o['admin_note'] : '',
        'account_url' => base_url('/account/partner/offers'),
    ]);
}

/** @return list<list<string>> */
function partner_offer_csv_rows(array $f): array
{
    [$where, $params] = partner_offer_filter_sql($f);
    $rows = [['item_id', 'group', 'group_id', 'name', 'description', 'link', 'status', 'note_to_group', 'sent_at', 'decided_at', 'decided_by']];
    foreach (q_all(PARTNER_OFFER_SELECT . " WHERE $where ORDER BY o.created_at DESC, o.id DESC", $params) as $o) {
        $rows[] = [(string) $o['id'], (string) $o['group_name'], (string) ($o['group_number'] ?? ''), (string) $o['name'], (string) $o['description'], (string) $o['link'],
            PARTNER_OFFER_STATUSES[$o['status']] ?? (string) $o['status'], (string) $o['admin_note'], (string) $o['created_at'], (string) ($o['decided_at'] ?? ''), (string) ($o['decided_by_name'] ?? '')];
    }
    return $rows;
}

// ---- Openings ("work with a partner") ----------------------------------------------------------------

/** Does an opening take new interest (open, closing date not passed)? */
function partner_opening_is_open(array $o, ?string $today = null): bool
{
    return $o['status'] === 'open' && (string) $o['closes_on'] >= ($today ?? partner_today());
}

/** The status members see: Open, Closed, or Closed (date passed). */
function partner_opening_state(array $o): string
{
    if ($o['status'] === 'closed') {
        return 'Closed';
    }
    return partner_opening_is_open($o) ? 'Open' : 'Closed (closing date passed)';
}

/**
 * Validate an opening form. An open opening needs a closing date from today on.
 * @return array{0:array{title:string, description:string, closes_on:string, status:string}, 1:array<string,string>}
 */
function partner_opening_validate(array $in, ?array $row = null): array
{
    $errors = [];
    $title = partner_line($in['title'] ?? '');
    $desc = partner_text($in['description'] ?? '');
    $date = trim(is_string($in['closes_on'] ?? null) ? $in['closes_on'] : '');
    $status = $row === null ? 'open' : (($in['status'] ?? '') === 'closed' ? 'closed' : 'open');
    if ($title === '' || mb_strlen($title) > 160) {
        $errors['title'] = 'Give the opening a title (up to 160 characters).';
    }
    if ($desc === '' || mb_strlen($desc) > 4000) {
        $errors['description'] = 'Describe the opening in up to 4,000 characters: what the work is and who you are looking for.';
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $today = partner_today();
    if ($d === false || $d->format('Y-m-d') !== $date) {
        $errors['closes_on'] = 'Enter the closing date.';
    } elseif ($status === 'open' && $date < $today) {
        $errors['closes_on'] = 'The closing date has passed: choose today or a later date, or close the opening.';
    } elseif ($date > (new DateTimeImmutable($today))->modify('+2 years')->format('Y-m-d')) {
        $errors['closes_on'] = 'Choose a closing date within two years.';
    }
    return [['title' => $title, 'description' => $desc, 'closes_on' => $date, 'status' => $status], $errors];
}

/** @return list<array> a group's openings with the number of interested members */
function partner_openings_of_group(int $groupId): array
{
    return q_all('SELECT o.*, (SELECT COUNT(*) FROM partner_interests i JOIN members m ON m.id = i.member_id JOIN users u ON u.id = m.user_id WHERE i.opening_id = o.id AND u.status = \'active\') AS interested
        FROM partner_openings o WHERE o.group_id = ? ORDER BY o.created_at DESC, o.id DESC', [$groupId]);
}

function partner_opening_of_group(int $id, int $groupId): ?array
{
    return q_one('SELECT * FROM partner_openings WHERE id = ? AND group_id = ?', [$id, $groupId]);
}

/** Returns the new id, or null when the group has too many openings. */
function partner_opening_create(array $group, array $data): ?int
{
    return db_tx(static function () use ($group, $data): ?int {
        q('SELECT id FROM groups_orgs WHERE id = ? FOR UPDATE', [(int) $group['id']]);
        if ((int) q_val('SELECT COUNT(*) FROM partner_openings WHERE group_id = ?', [(int) $group['id']]) >= PARTNER_OPENINGS_MAX) {
            return null;
        }
        return db_insert('partner_openings', $data + ['group_id' => (int) $group['id']]);
    });
}

/** The members interested in an opening (active member accounts only): name, email, message. @return list<array> */
function partner_interests_for_opening(int $openingId): array
{
    return q_all("SELECT i.id, i.message, i.created_at, m.first_name, m.last_name, m.member_number, u.email
        FROM partner_interests i JOIN members m ON m.id = i.member_id JOIN users u ON u.id = m.user_id
        WHERE i.opening_id = ? AND u.status = 'active' AND u.role = 'member' ORDER BY i.created_at, i.id", [$openingId]);
}

/** Open openings of listed groups, for members, with this member's own interest (if any). @return list<array> */
function partner_openings_for_member(int $memberId): array
{
    return q_all("SELECT o.*, g.name AS group_name, g.slug AS group_slug, i.id AS interest_id, i.message AS my_message, i.created_at AS interest_at
        FROM partner_openings o JOIN groups_orgs g ON g.id = o.group_id
        LEFT JOIN partner_interests i ON i.opening_id = o.id AND i.member_id = ?
        WHERE g.status = 'active' AND ((o.status = 'open' AND o.closes_on >= ?) OR i.id IS NOT NULL)
        ORDER BY (o.status = 'open' AND o.closes_on >= ?) DESC, o.closes_on, o.id", [$memberId, partner_today(), partner_today()]);
}

/**
 * A member expresses interest in an opening (one per opening). Refused when
 * the opening is closed or past its date, or its group is not listed.
 * Returns an error or null; on success the group is emailed.
 */
function partner_interest_express(array $member, int $openingId, string $message): ?string
{
    $message = partner_text($message);
    if ($message === '' || mb_strlen($message) > PARTNER_MESSAGE_MAX) {
        return 'Write a short message to the group (up to 1,000 characters): why you are interested and what you can offer.';
    }
    $err = db_tx(static function () use ($member, $openingId, $message): ?string {
        $o = q_one("SELECT o.*, g.status AS group_status FROM partner_openings o JOIN groups_orgs g ON g.id = o.group_id WHERE o.id = ? FOR UPDATE", [$openingId]);
        if ($o === null || $o['group_status'] !== 'active') {
            return 'This opening is no longer available.';
        }
        if (!partner_opening_is_open($o)) {
            return 'This opening is closed and takes no new interest.';
        }
        if (q_val('SELECT id FROM partner_interests WHERE opening_id = ? AND member_id = ?', [$openingId, (int) $member['id']]) !== null) {
            return 'You have already expressed interest in this opening.';
        }
        db_insert('partner_interests', ['opening_id' => $openingId, 'member_id' => (int) $member['id'], 'message' => $message]);
        return null;
    });
    if ($err === null) {
        partner_interest_notify($openingId, $member);
    }
    return $err;
}

/** The member withdraws their interest (the row is deleted). False when there was none. */
function partner_interest_withdraw(array $member, int $openingId): bool
{
    return q('DELETE FROM partner_interests WHERE opening_id = ? AND member_id = ?', [$openingId, (int) $member['id']])->rowCount() > 0;
}

/** Email the group's account that a member is interested (the group contacts them itself). */
function partner_interest_notify(int $openingId, array $member): void
{
    $o = q_one('SELECT o.title, g.name AS group_name, u.email, u.status FROM partner_openings o JOIN groups_orgs g ON g.id = o.group_id JOIN users u ON u.id = g.user_id WHERE o.id = ?', [$openingId]);
    if ($o === null || $o['status'] !== 'active') {
        return;
    }
    send_template_mail((string) $o['email'], (string) $o['group_name'], 'partner_interest', [
        'group_name' => (string) $o['group_name'], 'opening' => (string) $o['title'], 'member_name' => member_full_name($member),
        'opening_url' => base_url('/account/partner/openings/' . $openingId),
    ]);
}

// ---- Openings: admin ---------------------------------------------------------------------------------

/** @return array{0:string,1:list<mixed>} */
function partner_opening_filter_sql(array $f): array
{
    $where = ['1=1'];
    $params = [];
    $state = (string) ($f['state'] ?? '');
    $today = partner_today();
    if ($state === 'open') {
        $where[] = "o.status = 'open' AND o.closes_on >= ?";
        $params[] = $today;
    } elseif ($state === 'closed') {
        $where[] = "(o.status = 'closed' OR o.closes_on < ?)";
        $params[] = $today;
    }
    if ((int) ($f['group'] ?? 0) > 0) {
        $where[] = 'o.group_id = ?';
        $params[] = (int) $f['group'];
    }
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(o.title LIKE ? OR g.name LIKE ?)';
        array_push($params, $like, $like);
    }
    return [implode(' AND ', $where), $params];
}

const PARTNER_OPENING_SELECT = "SELECT o.*, g.name AS group_name, g.slug AS group_slug, g.group_number,
        (SELECT COUNT(*) FROM partner_interests i JOIN members m ON m.id = i.member_id JOIN users u ON u.id = m.user_id WHERE i.opening_id = o.id AND u.status = 'active') AS interested
   FROM partner_openings o JOIN groups_orgs g ON g.id = o.group_id";

/** @return array{rows:list<array>, total:int} */
function partner_opening_admin_list(array $f, int $limit = 50, int $offset = 0): array
{
    [$where, $params] = partner_opening_filter_sql($f);
    $total = (int) q_val("SELECT COUNT(*) FROM partner_openings o JOIN groups_orgs g ON g.id = o.group_id WHERE $where", $params);
    $rows = q_all(PARTNER_OPENING_SELECT . " WHERE $where ORDER BY o.created_at DESC, o.id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset), $params);
    return ['rows' => $rows, 'total' => $total];
}

function partner_opening_admin_find(int $id): array
{
    $o = q_one(PARTNER_OPENING_SELECT . ' WHERE o.id = ?', [$id]);
    if ($o === null) {
        abort(404);
    }
    return $o;
}

/** @return list<list<string>> (no member details: the group contacts them) */
function partner_opening_csv_rows(array $f): array
{
    [$where, $params] = partner_opening_filter_sql($f);
    $rows = [['opening_id', 'group', 'group_id', 'title', 'closes_on', 'status', 'interested_members', 'posted_at']];
    foreach (q_all(PARTNER_OPENING_SELECT . " WHERE $where ORDER BY o.created_at DESC, o.id DESC", $params) as $o) {
        $rows[] = [(string) $o['id'], (string) $o['group_name'], (string) ($o['group_number'] ?? ''), (string) $o['title'], (string) $o['closes_on'], partner_opening_state($o), (string) $o['interested'], (string) $o['created_at']];
    }
    return $rows;
}

// ---- Programmes --------------------------------------------------------------------------------------

/** @return list<array> every programme with its number of groups */
function programmes_all(): array
{
    return q_all('SELECT p.*, (SELECT COUNT(*) FROM programme_groups pg WHERE pg.programme_id = p.id) AS groups_count FROM programmes p ORDER BY p.sort, p.name');
}

function programme_find(int $id): ?array
{
    return q_one('SELECT * FROM programmes WHERE id = ?', [$id]);
}

/** A published programme by slug. */
function programme_public(string $slug): ?array
{
    return q_one('SELECT * FROM programmes WHERE slug = ? AND published = 1', [$slug]);
}

/** @return list<array> published programmes */
function programmes_published(): array
{
    return q_all('SELECT p.*, (SELECT COUNT(*) FROM programme_groups pg JOIN groups_orgs g ON g.id = pg.group_id WHERE pg.programme_id = p.id AND g.status = \'active\') AS groups_count
        FROM programmes p WHERE p.published = 1 ORDER BY p.sort, p.name');
}

/** @return list<int> group ids taking part */
function programme_group_ids(int $programmeId): array
{
    return array_map('intval', array_column(q_all('SELECT group_id FROM programme_groups WHERE programme_id = ?', [$programmeId]), 'group_id'));
}

/** Listed groups taking part in a programme. @return list<array> */
function programme_groups_public(int $programmeId): array
{
    return q_all("SELECT g.* FROM programme_groups pg JOIN groups_orgs g ON g.id = pg.group_id WHERE pg.programme_id = ? AND g.status = 'active' ORDER BY g.sort, g.name", [$programmeId]);
}

/** Published programmes a group takes part in. @return list<array> */
function programmes_of_group(int $groupId, bool $publishedOnly = true): array
{
    return q_all('SELECT p.* FROM programme_groups pg JOIN programmes p ON p.id = pg.programme_id WHERE pg.group_id = ?' . ($publishedOnly ? ' AND p.published = 1' : '') . ' ORDER BY p.sort, p.name', [$groupId]);
}

/** Groups admins can pick (not suspended). @return array<string,string> id => name */
function programme_group_options(): array
{
    $out = [];
    foreach (q_all("SELECT id, name, status, group_number FROM groups_orgs WHERE status <> 'suspended' ORDER BY name") as $g) {
        $out[(string) $g['id']] = $g['name'] . ($g['status'] === 'hidden' ? ' (hidden)' : '');
    }
    return $out;
}

/**
 * @return array{0:array{name:string, slug:string, description:string, published:int, sort:int}, 1:array<string,string>, 2:list<int>}
 *         [data, errors, chosen group ids]
 */
function programme_validate(array $in, ?array $row = null): array
{
    $errors = [];
    $name = partner_line($in['name'] ?? '');
    $desc = partner_text($in['description'] ?? '');
    $slugIn = trim(is_string($in['slug'] ?? null) ? $in['slug'] : '');
    $slug = slugify($slugIn !== '' ? $slugIn : $name, 160);
    $sortRaw = trim((string) ($in['sort'] ?? '0'));
    $id = (int) ($row['id'] ?? 0);
    if ($name === '' || mb_strlen($name) > 160) {
        $errors['name'] = 'Enter a name (up to 160 characters).';
    } elseif (q_val('SELECT id FROM programmes WHERE name = ? AND id <> ?', [$name, $id]) !== null) {
        $errors['name'] = 'There is already a programme with this name.';
    }
    if ($slug === '') {
        $errors['slug'] = 'Enter a web address made of letters, numbers and dashes.';
    } elseif (q_val('SELECT id FROM programmes WHERE slug = ? AND id <> ?', [$slug, $id]) !== null) {
        $errors['slug'] = 'Another programme uses this web address.';
    }
    if (mb_strlen($desc) > 4000) {
        $errors['description'] = 'Keep the description under 4,000 characters.';
    }
    if ($sortRaw !== '' && !preg_match('/^-?\d{1,6}$/', $sortRaw)) {
        $errors['sort'] = 'Enter a whole number.';
    }
    $allowed = array_map('intval', array_keys(programme_group_options()));
    $groups = [];
    foreach (is_array($in['groups'] ?? null) ? $in['groups'] : [] as $v) {
        if (is_string($v) && ctype_digit($v) && in_array((int) $v, $allowed, true)) {
            $groups[(int) $v] = true;
        }
    }
    return [['name' => $name, 'slug' => $slug, 'description' => $desc, 'published' => ($in['published'] ?? '') === '1' ? 1 : 0, 'sort' => (int) $sortRaw], $errors, array_keys($groups)];
}

/** Replace a programme's groups (suspended groups already taking part are kept until removed by hand). @param list<int> $groupIds */
function programme_groups_set(int $programmeId, array $groupIds): void
{
    db_tx(static function () use ($programmeId, $groupIds): void {
        $suspended = array_map('intval', array_column(q_all("SELECT pg.group_id FROM programme_groups pg JOIN groups_orgs g ON g.id = pg.group_id WHERE pg.programme_id = ? AND g.status = 'suspended'", [$programmeId]), 'group_id'));
        q('DELETE FROM programme_groups WHERE programme_id = ?', [$programmeId]);
        foreach (array_unique(array_merge($groupIds, $suspended)) as $gid) {
            q('INSERT INTO programme_groups (programme_id, group_id) VALUES (?, ?)', [$programmeId, (int) $gid]);
        }
    });
}

/**
 * Programmes to seed (site packs): [name, description, published]; existing names are kept.
 * @param list<array{0:string,1?:string,2?:bool}> $list
 */
function programmes_seed(array $list): int
{
    $n = 0;
    foreach ($list as $i => $p) {
        if (q_val('SELECT id FROM programmes WHERE name = ?', [$p[0]]) !== null) {
            continue;
        }
        db_insert('programmes', ['name' => mb_substr($p[0], 0, 160), 'slug' => unique_slug('programmes', slugify($p[0], 160) ?: 'programme'),
            'description' => mb_substr($p[1] ?? '', 0, 4000), 'published' => ($p[2] ?? true) ? 1 : 0, 'sort' => ($i + 1) * 10]);
        $n++;
    }
    return $n;
}

// ---- Referrals (DH3) ---------------------------------------------------------------------------------

/** The group's share code (made the first time it is asked for). */
function partner_ref_code(int $groupId): string
{
    $code = q_val('SELECT ref_code FROM groups_orgs WHERE id = ?', [$groupId]);
    if (is_string($code) && $code !== '') {
        return $code;
    }
    for ($i = 0; $i < 5; $i++) {
        $new = substr(strtr(base64_encode(random_bytes(12)), ['+' => '', '/' => '', '=' => '']), 0, 12);
        if (strlen($new) !== 12) {
            continue;
        }
        $new = strtolower($new);
        try {
            q('UPDATE groups_orgs SET ref_code = ? WHERE id = ? AND ref_code IS NULL', [$new, $groupId]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                continue; // taken: try another
            }
            throw $e;
        }
        $code = q_val('SELECT ref_code FROM groups_orgs WHERE id = ?', [$groupId]);
        if (is_string($code) && $code !== '') {
            return $code;
        }
    }
    throw new RuntimeException('Could not make a share code.');
}

/** The share link a group passes on. */
function partner_share_url(int $groupId): string
{
    return base_url('/join/group?ref=' . rawurlencode(partner_ref_code($groupId)));
}

/** A ref code from a link, normalised ('' when it is not one). */
function partner_ref_clean(mixed $ref): string
{
    $ref = strtolower(trim(is_string($ref) ? $ref : ''));
    return preg_match('/^[a-z0-9]{12}$/', $ref) ? $ref : '';
}

/** The referring group for a code: verified and listed (active), so a hidden or suspended group cannot refer (null otherwise, or while the feature is off). */
function partner_ref_group(string $ref): ?array
{
    $ref = partner_ref_clean($ref);
    if ($ref === '' || !feature_on('partner_tools')) {
        return null;
    }
    return q_one("SELECT id, name FROM groups_orgs WHERE ref_code = ? AND status = 'active' AND verified_at IS NOT NULL", [$ref]);
}

/** Verified, not suspended groups each group referred. @param list<int> $groupIds @return array<int,int> */
function partner_referral_counts(array $groupIds): array
{
    if ($groupIds === []) {
        return [];
    }
    $out = [];
    foreach (q_all("SELECT referred_by_group_id AS gid, COUNT(*) AS n FROM groups_orgs WHERE verified_at IS NOT NULL AND status <> 'suspended' AND referred_by_group_id IN (" . db_placeholders(count($groupIds)) . ') GROUP BY referred_by_group_id', array_values($groupIds)) as $r) {
        $out[(int) $r['gid']] = (int) $r['n'];
    }
    return $out;
}

// ---- Privacy -------------------------------------------------------------------------------------------

/** For the data export: a member's expressions of interest, or a group's items and openings. */
function partner_export(int $userId): array
{
    $m = member_for_user($userId);
    $out = [];
    if ($m !== null) {
        $out['interest_in_partner_openings'] = q_all('SELECT o.title AS opening, g.name AS partner, i.message, i.created_at FROM partner_interests i JOIN partner_openings o ON o.id = i.opening_id JOIN groups_orgs g ON g.id = o.group_id WHERE i.member_id = ? ORDER BY i.id', [(int) $m['id']]);
    }
    $g = q_one('SELECT id FROM groups_orgs WHERE user_id = ?', [$userId]);
    if ($g !== null) {
        $out['partner_offers'] = q_all('SELECT name, description, link, status, admin_note AS note_from_us, created_at FROM partner_offers WHERE group_id = ? ORDER BY id', [(int) $g['id']]);
        $out['partner_openings'] = q_all('SELECT title, description, closes_on, status, created_at FROM partner_openings WHERE group_id = ? ORDER BY id', [(int) $g['id']]);
    }
    return $out;
}

/**
 * Inside the transaction that deletes a group row (Admin -> Groups, review of
 * stage 5, L5): its items' history goes, and their images are returned to
 * purge after the commit (the rows go with the group, FK CASCADE).
 * @return list<int> media ids
 */
function partner_group_delete_prepare(int $groupId): array
{
    $offers = q_all('SELECT id, image_media_id FROM partner_offers WHERE group_id = ?', [$groupId]);
    $ids = array_map('intval', array_column($offers, 'id'));
    if ($ids !== []) {
        q("DELETE FROM record_history WHERE record_type = 'partner_offer' AND record_id IN (" . db_placeholders(count($ids)) . ')', $ids);
    }
    return array_map('intval', array_filter(array_column($offers, 'image_media_id')));
}

/**
 * Inside account_delete(): a group account's openings go with it (the
 * interested members' details were for that group only); its offers stay
 * with the group's listing (the group row is kept, as before). Offer
 * history entries lose their owner. A group that never verified goes
 * with its account: its items' history goes too, and the images are
 * returned to delete after the transaction (when nothing else uses them).
 * Call before account_delete() removes or detaches the group row.
 * @return list<int> media ids
 */
function partner_account_purge(int $userId): array
{
    $images = [];
    foreach (q_all('SELECT id, verified_at FROM groups_orgs WHERE user_id = ?', [$userId]) as $g) {
        q('DELETE FROM partner_openings WHERE group_id = ?', [(int) $g['id']]);
        if ($g['verified_at'] === null) {
            $offers = q_all('SELECT id, image_media_id FROM partner_offers WHERE group_id = ?', [(int) $g['id']]);
            $images = [...$images, ...array_map('intval', array_filter(array_column($offers, 'image_media_id')))];
            $ids = array_map('intval', array_column($offers, 'id'));
            if ($ids !== []) {
                q("DELETE FROM record_history WHERE record_type = 'partner_offer' AND record_id IN (" . db_placeholders(count($ids)) . ')', $ids);
                q('DELETE FROM partner_offers WHERE group_id = ?', [(int) $g['id']]);
            }
        }
    }
    q("UPDATE record_history SET owner_user_id = NULL WHERE record_type = 'partner_offer' AND owner_user_id = ?", [$userId]);
    return $images;
}
