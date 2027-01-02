<?php
declare(strict_types=1);

/*
 * Addendum H4: certificates (feature `certificates`, needs membership).
 *
 * Two kinds share one table (migration 042) and one print design:
 *  - Membership certificate: every active member with a number has one in
 *    their account, beside the card. The row (number + verification code) is
 *    created the first time it is opened; what it shows (name, number, type,
 *    chapter, join date) is read from the member each time. The signatory
 *    and signature image are the card's (Membership settings).
 *  - Inauguration certificate: issued to a chapter by an unscoped admin with
 *    the members permission (level wording, date, one or two signatories).
 *    A chapter has at most one current certificate; reissuing replaces it,
 *    and /verify then says the old one was replaced.
 *
 * Output is an A4 landscape print page (no PDF library, DH4): the browser's
 * "Save as PDF". The QR code (drawn by card.js, as on the card) opens
 * /verify/certificate/{number}/{code}, which shows no more than the card
 * check shows.
 */

const CERT_KINDS = ['membership' => 'Membership certificate', 'inauguration' => 'Inauguration certificate'];
/** CSS-only frames drawn with the theme's colours. */
const CERT_BORDERS = [
    'classic' => 'Classic (double rule)',
    'ribbon' => 'Ribbon (bold frame with corner marks)',
    'guilloche' => 'Engraved (fine patterned band)',
    'simple' => 'Simple (one thin line)',
];
const CERT_DEFAULT_LEVELS = ['National', 'Zonal', 'State or province', 'Cell or local'];
const CERT_WORDING_MAX = 600;
const CERT_TITLE_MAX = 80;
/** Placeholders each wording may use (anything else is refused when saving). */
const CERT_PLACEHOLDERS = [
    'membership' => ['name', 'member_number', 'membership_type', 'chapter', 'join_date', 'date', 'site'],
    'inauguration' => ['chapter', 'level', 'date', 'site', 'chapter_word'],
];

/** Certificate settings (super admin), with defaults. */
function certificate_settings(): array
{
    $d = [
        'membership_title' => 'Certificate of Membership',
        'membership_wording' => "This is to certify that\n{name}\nis a {membership_type} member of {site}, admitted on {join_date}.",
        'inauguration_title' => 'Certificate of Inauguration',
        'inauguration_wording' => "This is to certify that\n{chapter}\nwas inaugurated as a {level} {chapter_word} of {site} on {date}.",
        'levels' => CERT_DEFAULT_LEVELS,
        'border' => 'classic',
        'seal_media_id' => 0,
        'sig1_name' => '', 'sig1_title' => 'President', 'sig1_media_id' => 0,
        'sig2_name' => '', 'sig2_title' => 'Secretary', 'sig2_media_id' => 0,
    ];
    $saved = setting('certificates', []);
    $out = $d;
    foreach ($d as $k => $v) {
        if (is_array($saved) && array_key_exists($k, $saved) && gettype($saved[$k]) === gettype($v)) {
            $out[$k] = $saved[$k];
        }
    }
    if (!isset(CERT_BORDERS[$out['border']])) {
        $out['border'] = 'classic';
    }
    $out['levels'] = array_values(array_filter($out['levels'], 'is_string')) ?: CERT_DEFAULT_LEVELS;
    return $out;
}

/** Problem with a wording (unknown placeholder, length), or null. */
function certificate_wording_problem(string $kind, string $text): ?string
{
    if (trim($text) === '') {
        return 'Write the wording of the certificate.';
    }
    if (mb_strlen($text) > CERT_WORDING_MAX) {
        return 'Keep the wording under ' . CERT_WORDING_MAX . ' characters.';
    }
    preg_match_all('/\{([a-z_]+)\}/', $text, $m);
    foreach ($m[1] as $name) {
        if (!in_array($name, CERT_PLACEHOLDERS[$kind], true)) {
            return 'Unknown placeholder {' . $name . '}. You can use: ' . implode(', ', array_map(static fn (string $p): string => '{' . $p . '}', CERT_PLACEHOLDERS[$kind])) . '.';
        }
    }
    return null;
}

/**
 * The wording as HTML lines. Everything is escaped: the owner's text first,
 * then each placeholder is replaced by its escaped value (member and chapter
 * names can never add markup). A line that is only one placeholder (the
 * default "{name}" line) is a feature line, printed large.
 * @param array<string,string> $values
 * @return list<array{html:string, feature:bool}>
 */
function certificate_wording_html(string $text, array $values): array
{
    $out = [];
    foreach (preg_split('/\R/', $text) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $feature = (bool) preg_match('/^\{[a-z_]+\}$/', $line);
        $html = (string) preg_replace_callback('/\{([a-z_]+)\}/', static function (array $m) use ($values, $feature): string {
            if (!array_key_exists($m[1], $values)) {
                return e($m[0]);
            }
            return $feature ? e($values[$m[1]]) : '<span class="cert-fill">' . e($values[$m[1]]) . '</span>';
        }, e($line));
        $out[] = ['html' => $html, 'feature' => $feature];
    }
    return $out;
}

// ---- Numbers and codes --------------------------------------------------------------------------

/** Next certificate number, e.g. ORG-MC-2026-00001 (membership) or ORG-IC-2026-00001 (inauguration). Call inside a transaction. */
function certificate_number_new(string $kind): string
{
    if (!db()->inTransaction()) {
        throw new LogicException('certificate_number_new() must run inside a transaction');
    }
    $scope = $kind === 'membership' ? 'cert_m' : 'cert_i';
    $year = (new DateTimeImmutable('now', site_tz()))->format('Y');
    $seq = db_counter_lock('number_sequences', ['scope' => $scope, 'period' => $year], '`last_value`');
    $prefix = member_settings()['prefix'];
    for ($i = 0; $i < 1000; $i++) {
        $seq++;
        $number = $prefix . '-' . ($kind === 'membership' ? 'MC' : 'IC') . '-' . $year . '-' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
        if (q_val('SELECT id FROM certificates WHERE number = ?', [$number]) === null) {
            q('UPDATE number_sequences SET `last_value` = ? WHERE scope = ? AND period = ?', [$seq, $scope, $year]);
            return $number;
        }
    }
    throw new RuntimeException('Could not find a free certificate number.');
}

function certificate_verify_url(array $cert): string
{
    return base_url('/verify/certificate/' . rawurlencode((string) $cert['number']) . '/' . rawurlencode((string) $cert['code']));
}

// ---- Membership certificates --------------------------------------------------------------------

/** Does this member have (or may get) a membership certificate: an active member account with a number. */
function certificate_member_eligible(array $member): bool
{
    if ($member['member_number'] === null || (string) $member['member_number'] === '') {
        return false;
    }
    $u = q_one('SELECT role, status FROM users WHERE id = ?', [(int) $member['user_id']]);
    return $u !== null && $u['role'] === 'member' && $u['status'] === 'active';
}

/** The member's certificate row, created on first use (null when not eligible). */
function certificate_for_member(array $member): ?array
{
    if (!certificate_member_eligible($member)) {
        return null;
    }
    $existing = q_one("SELECT * FROM certificates WHERE kind = 'membership' AND member_id = ?", [(int) $member['id']]);
    if ($existing !== null) {
        return $existing;
    }
    // Review of stage 3: created on first page view, so a burst of members may arrive at once; retried on a deadlock.
    $id = db_tx_retry(static function () use ($member): int {
        q('SELECT id FROM members WHERE id = ? FOR UPDATE', [(int) $member['id']]);
        $again = q_val("SELECT id FROM certificates WHERE kind = 'membership' AND member_id = ?", [(int) $member['id']]);
        if ($again !== null) {
            return (int) $again;
        }
        return db_insert('certificates', [
            'kind' => 'membership', 'number' => certificate_number_new('membership'), 'code' => card_code_new(),
            'member_id' => (int) $member['id'], 'issued_on' => (new DateTimeImmutable('now', site_tz()))->format('Y-m-d'),
        ]);
    });
    return q_one('SELECT * FROM certificates WHERE id = ?', [$id]);
}

/** The date a member joined (verification, else account creation), as Y-m-d. */
function certificate_join_date(array $member): string
{
    $at = ($member['verified_at'] ?? null) ?: ($member['created_at'] ?? null);
    return $at ? (string) utc_to_local((string) $at)?->format('Y-m-d') : '';
}

function certificate_date_words(string $ymd): string
{
    // Non-breaking spaces: a date never wraps across lines on the certificate.
    return $ymd !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd) ? str_replace(' ', "\u{00A0}", (new DateTimeImmutable($ymd))->format('j F Y')) : '';
}

/** The seal: the Certificate settings image, else the site logo. */
function certificate_seal_url(): ?string
{
    $m = media_find((int) certificate_settings()['seal_media_id'] ?: null) ?? media_find((int) setting('site.logo_media_id', 0) ?: null);
    return $m !== null ? media_url($m, 400) : null;
}

/** Shared parts of every certificate's print data. */
function certificate_base_data(array $cert): array
{
    $s = certificate_settings();
    return [
        'id' => (int) $cert['id'],
        'kind' => (string) $cert['kind'],
        'border' => $s['border'],
        'org' => (string) setting('site.name', 'Gather'),
        'initial' => mb_strtoupper(mb_substr((string) setting('site.name', 'G'), 0, 1)),
        'seal' => certificate_seal_url(),
        'number' => (string) $cert['number'],
        'verify_url' => certificate_verify_url($cert),
        'replaced' => $cert['status'] === 'replaced',
    ];
}

/** Everything printed on a member's certificate. */
function certificate_member_data(array $member, array $cert): array
{
    $s = certificate_settings();
    $chapter = feature_on('branches') ? member_chapter($member) : null;
    $join = certificate_join_date($member);
    $issued = (string) $cert['issued_on'];
    $values = [
        'name' => member_full_name($member), 'member_number' => (string) $member['member_number'], 'membership_type' => (string) $member['membership_type'],
        'chapter' => $chapter !== null ? (string) $chapter['name'] : '', 'join_date' => certificate_date_words($join),
        'date' => certificate_date_words($issued), 'site' => (string) setting('site.name', 'Gather'),
    ];
    $sig = media_find((int) setting('card.signature_media_id', 0) ?: null);
    $details = [['Member number', $values['member_number']], ['Membership type', $values['membership_type']]];
    if ($chapter !== null) {
        $details[] = [chapter_word(false), $values['chapter']];
    }
    $details[] = ['Member since', $values['join_date']];
    return certificate_base_data($cert) + [
        'title' => $s['membership_title'],
        'lines' => certificate_wording_html($s['membership_wording'], $values),
        'details' => $details,
        'artwork' => artwork_fill('membership', $values + ['certificate_number' => (string) $cert['number']], certificate_verify_url($cert)),
        'signatories' => [['name' => '', 'title' => (string) member_settings()['signatory'], 'image' => $sig !== null ? media_url($sig, 400) : null]],
        'issued' => $values['date'],
        'holder' => $values['name'],
    ];
}

/** Everything printed on an inauguration certificate (as issued). */
function certificate_inauguration_data(array $cert): array
{
    $s = certificate_settings();
    $values = [
        'chapter' => (string) $cert['chapter_name'], 'level' => (string) $cert['level'], 'date' => certificate_date_words((string) $cert['issued_on']),
        'site' => (string) setting('site.name', 'Gather'), 'chapter_word' => chapter_word(false, true),
    ];
    $people = [];
    foreach (certificate_people($cert) as $n => $name) {
        $people['person_' . ($n + 1)] = $name;
    }
    $sigs = [];
    foreach (certificate_signatories($cert) as $sg) {
        $m = $sg['media_id'] !== null ? media_find($sg['media_id']) : null;
        $sigs[] = ['name' => $sg['name'], 'title' => $sg['title'], 'image' => $m !== null ? media_url($m, 400) : null];
    }
    return certificate_base_data($cert) + [
        'title' => $s['inauguration_title'],
        'lines' => certificate_wording_html($s['inauguration_wording'], $values),
        'details' => [['Level', $values['level']], ['Date of inauguration', $values['date']]],
        'artwork' => artwork_fill('inauguration', $values + $people + ['certificate_number' => (string) $cert['number']], certificate_verify_url($cert)),
        'signatories' => $sigs,
        'issued' => $values['date'],
        'holder' => $values['chapter'],
    ];
}

/** @return list<array{name:string,title:string,media_id:?int}> */
function certificate_signatories(array $cert): array
{
    $list = json_decode((string) ($cert['signatories'] ?? ''), true);
    $out = [];
    foreach (is_array($list) ? $list : [] as $sg) {
        if (is_array($sg) && is_string($sg['name'] ?? null) && is_string($sg['title'] ?? null)) {
            $out[] = ['name' => $sg['name'], 'title' => $sg['title'], 'media_id' => is_int($sg['media_id'] ?? null) && $sg['media_id'] > 0 ? $sg['media_id'] : null];
        }
    }
    return array_slice($out, 0, 2);
}

/** Names printed on the owner's inauguration artwork, as issued. @return list<string> */
function certificate_people(array $cert): array
{
    $list = json_decode((string) ($cert['people'] ?? ''), true);
    return array_slice(array_values(array_filter(is_array($list) ? $list : [], 'is_string')), 0, ARTWORK_PEOPLE);
}

// ---- Inauguration certificates ------------------------------------------------------------------

/** The chapter's current inauguration certificate, if any. */
function certificate_current_for_chapter(int $chapterId): ?array
{
    return q_one("SELECT * FROM certificates WHERE kind = 'inauguration' AND chapter_id = ? AND status = 'current' ORDER BY id DESC LIMIT 1", [$chapterId]);
}

/** @return list<array> a chapter's inauguration certificates, newest first */
function certificates_for_chapter(int $chapterId): array
{
    return q_all("SELECT * FROM certificates WHERE kind = 'inauguration' AND chapter_id = ? ORDER BY id DESC", [$chapterId]);
}

/** The signatory defaults of the issue form (from Certificate settings). */
function certificate_issue_defaults(?array $from = null): array
{
    $s = certificate_settings();
    $v = [
        'chapter_id' => '', 'level' => $s['levels'][0] ?? '', 'issued_on' => (new DateTimeImmutable('now', site_tz()))->format('Y-m-d'),
        'sig1_name' => $s['sig1_name'], 'sig1_title' => $s['sig1_title'], 'sig1_image' => $s['sig1_media_id'] > 0 ? '1' : '',
        'sig2_name' => $s['sig2_name'], 'sig2_title' => $s['sig2_title'], 'sig2_image' => $s['sig2_media_id'] > 0 ? '1' : '', 'people' => '',
    ];
    if ($from !== null) {
        $v['chapter_id'] = (string) (int) $from['chapter_id'];
        $v['level'] = (string) $from['level'];
        $v['issued_on'] = (string) $from['issued_on'];
        $v['people'] = implode("\n", certificate_people($from));
        foreach ([1, 2] as $i) {
            $sg = certificate_signatories($from)[$i - 1] ?? ['name' => '', 'title' => '', 'media_id' => null];
            $v["sig{$i}_name"] = $sg['name'];
            $v["sig{$i}_title"] = $sg['title'];
            $v["sig{$i}_image"] = $sg['media_id'] !== null ? '1' : '';
        }
    }
    return $v;
}

/**
 * Validate the issue / reissue form. A reissue keeps the chapter.
 * @return array{0:array, 1:array<string,string>}
 */
function certificate_issue_validate(array $in, ?array $replacing = null): array
{
    $s = certificate_settings();
    $str = static fn (string $k): string => trim(is_string($in[$k] ?? null) ? $in[$k] : '');
    $errors = [];
    $chapterId = $replacing !== null ? (int) $replacing['chapter_id'] : (ctype_digit($str('chapter_id')) ? (int) $str('chapter_id') : 0);
    $chapter = $chapterId > 0 ? chapter_find($chapterId) : null;
    if ($chapter === null) {
        $errors['chapter_id'] = 'Choose the ' . chapter_word(false, true) . '.';
    } elseif ($replacing === null && certificate_current_for_chapter($chapterId) !== null) {
        $errors['chapter_id'] = 'This ' . chapter_word(false, true) . ' already has a certificate. Open it and choose Reissue to replace it.';
    }
    $level = $str('level');
    if (!in_array($level, $s['levels'], true) && !($replacing !== null && $level === (string) $replacing['level'])) {
        $errors['level'] = 'Choose a level.';
    }
    $date = $str('issued_on');
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if ($d === false || $d->format('Y-m-d') !== $date || $date < '1900-01-01' || $date > '2100-12-31') {
        $errors['issued_on'] = 'Enter the date of the inauguration.';
    }
    $sigs = [];
    foreach ([1, 2] as $i) {
        $name = $str("sig{$i}_name");
        $title = $str("sig{$i}_title");
        foreach (["sig{$i}_name" => $name, "sig{$i}_title" => $title] as $k => $val) {
            if (mb_strlen($val) > 80) {
                $errors[$k] = 'Keep this under 80 characters.';
            }
        }
        if ($name === '' && $title === '') {
            continue;
        }
        if ($name === '') {
            $errors["sig{$i}_name"] = 'Enter the signatory’s name (or clear the title to leave this signatory out).';
        }
        if ($title === '') {
            $errors["sig{$i}_title"] = 'Enter the signatory’s title, for example President.';
        }
        // The image is the one in Certificate settings for this place; a reissue may keep the old one.
        $media = null;
        if (($in["sig{$i}_image"] ?? '') === '1') {
            $media = (int) $s["sig{$i}_media_id"] ?: null;
            if ($media === null && $replacing !== null) {
                $media = certificate_signatories($replacing)[$i - 1]['media_id'] ?? null;
            }
        }
        $sigs[] = ['name' => $name, 'title' => $title, 'media_id' => $media];
    }
    $people = lines_to_list($str('people'), 100, 1000);
    if (count($people) > ARTWORK_PEOPLE) {
        $errors['people'] = 'Give up to ' . ARTWORK_PEOPLE . ' names, one per line.';
    } elseif (array_filter($people, static fn (string $n): bool => mb_strlen($n) > 80) !== []) {
        $errors['people'] = 'Keep each name under 80 characters.';
    }
    if ($sigs === [] && artwork_picture('inauguration') === null) { // the owner's artwork carries its own signatures
        $errors['sig1_name'] = 'Name at least one signatory.';
    }
    return [['chapter_id' => $chapterId, 'chapter_name' => $chapter !== null ? (string) $chapter['name'] : '', 'level' => $level, 'issued_on' => $date, 'signatories' => $sigs, 'people' => $people], $errors];
}

/**
 * Issue an inauguration certificate (or reissue: the old one becomes
 * "replaced"). Returns the new id, or null when the old one was already
 * replaced (two admins at once) or the chapter got a certificate meanwhile.
 */
function certificate_issue(array $data, int $issuerId, ?int $replaceId = null): ?int
{
    return db_tx(static function () use ($data, $issuerId, $replaceId): ?int {
        q('SELECT id FROM branches WHERE id = ? FOR UPDATE', [$data['chapter_id']]);
        $current = certificate_current_for_chapter((int) $data['chapter_id']);
        if ($replaceId === null ? $current !== null : ($current === null || (int) $current['id'] !== $replaceId)) {
            return null;
        }
        $id = db_insert('certificates', [
            'kind' => 'inauguration', 'number' => certificate_number_new('inauguration'), 'code' => card_code_new(),
            'chapter_id' => (int) $data['chapter_id'], 'chapter_name' => mb_substr($data['chapter_name'], 0, 160), 'level' => mb_substr($data['level'], 0, 80),
            'issued_on' => $data['issued_on'], 'signatories' => json_encode($data['signatories'], JSON_THROW_ON_ERROR), 'people' => json_encode($data['people'] ?? [], JSON_THROW_ON_ERROR), 'issued_by' => $issuerId,
        ]);
        if ($replaceId !== null) {
            q("UPDATE certificates SET status = 'replaced', replaced_by = ?, replaced_at = ? WHERE id = ?", [$id, utc_now(), $replaceId]);
        }
        return $id;
    });
}

/** An inauguration certificate for the admin screens: 404 when missing or outside a chapter admin's scope. */
function certificate_admin_find(int $id): array
{
    $c = q_one("SELECT c.*, u.display_name AS issuer_name FROM certificates c LEFT JOIN users u ON u.id = c.issued_by WHERE c.id = ? AND c.kind = 'inauguration'", [$id]);
    if ($c === null) {
        abort(404);
    }
    scope_require_chapter($c['chapter_id'] !== null ? (int) $c['chapter_id'] : null);
    return $c;
}

/** @return array{0:string,1:list<mixed>} WHERE for the admin list */
function certificate_filter_sql(array $f): array
{
    [$scope, $params] = scope_sql('c.chapter_id');
    $where = ["c.kind = 'inauguration'", $scope];
    if (($f['status'] ?? '') !== '' && in_array($f['status'], ['current', 'replaced'], true)) {
        $where[] = 'c.status = ?';
        $params[] = $f['status'];
    }
    if ((int) ($f['chapter'] ?? 0) > 0) {
        $where[] = 'c.chapter_id = ?';
        $params[] = (int) $f['chapter'];
    }
    if (($f['q'] ?? '') !== '') {
        $where[] = '(c.chapter_name LIKE ? OR c.number LIKE ?)';
        $like = '%' . addcslashes((string) $f['q'], '%_\\') . '%';
        array_push($params, $like, $like);
    }
    return [implode(' AND ', $where), $params];
}

/** @return array{rows:list<array>, total:int} */
function certificate_admin_list(array $f, int $limit, int $offset): array
{
    [$where, $params] = certificate_filter_sql($f);
    return [
        'rows' => q_all("SELECT c.*, u.display_name AS issuer_name FROM certificates c LEFT JOIN users u ON u.id = c.issued_by WHERE $where ORDER BY c.issued_on DESC, c.id DESC LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset, $params),
        'total' => (int) q_val("SELECT COUNT(*) FROM certificates c WHERE $where", $params),
    ];
}

/** @return array<string,int> current / replaced counts for the tabs */
function certificate_status_counts(array $f): array
{
    $out = ['current' => 0, 'replaced' => 0];
    [$where, $params] = certificate_filter_sql(['status' => ''] + $f);
    foreach (q_all("SELECT c.status, COUNT(*) AS n FROM certificates c WHERE $where GROUP BY c.status", $params) as $r) {
        $out[$r['status']] = (int) $r['n'];
    }
    return $out;
}

/** @return list<list<string>> CSV rows (header first) */
function certificate_csv_rows(array $f): array
{
    [$where, $params] = certificate_filter_sql($f);
    $rows = [['Number', chapter_word(false), 'Level', 'Date', 'Signatories', 'Status', 'Replaced by', 'Issued by', 'Issued at']];
    foreach (q_all("SELECT c.*, u.display_name AS issuer_name, n.number AS newer FROM certificates c LEFT JOIN users u ON u.id = c.issued_by LEFT JOIN certificates n ON n.id = c.replaced_by WHERE $where ORDER BY c.issued_on DESC, c.id DESC", $params) as $c) {
        $rows[] = [
            (string) $c['number'], (string) $c['chapter_name'] . ($c['chapter_id'] === null ? ' (deleted)' : ''), (string) $c['level'], (string) $c['issued_on'],
            implode('; ', array_map(static fn (array $s): string => $s['name'] . ', ' . $s['title'], certificate_signatories($c))),
            $c['status'] === 'current' ? 'Current' : 'Replaced', (string) ($c['newer'] ?? ''), (string) ($c['issuer_name'] ?? ''), (string) $c['created_at'],
        ];
    }
    return $rows;
}

// ---- Public check -------------------------------------------------------------------------------

/**
 * /verify/certificate/{number}/{code}.
 * States: valid, expired (membership no longer current), replaced (a newer
 * inauguration certificate exists), withdrawn (its chapter was deleted),
 * invalid (unknown number, wrong code, or a member account that is not
 * active: the same answer as the card check, so nothing leaks).
 * @return array{state:string, cert:?array, member:?array, newer_date:?string}
 */
function certificate_lookup(string $number, string $code, ?string $today = null): array
{
    $none = ['state' => 'invalid', 'cert' => null, 'member' => null, 'newer_date' => null];
    $c = q_one('SELECT * FROM certificates WHERE number = ?', [$number]);
    if ($c === null || !hash_equals((string) $c['code'], $code)) {
        return $none;
    }
    if ($c['kind'] === 'membership') {
        $m = q_one('SELECT m.*, u.status AS user_status, u.role AS user_role FROM members m JOIN users u ON u.id = m.user_id WHERE m.id = ?', [(int) $c['member_id']]);
        if ($m === null || $m['user_status'] !== 'active' || $m['user_role'] !== 'member' || $m['member_number'] === null) {
            return $none;
        }
        $today ??= (new DateTimeImmutable('now', site_tz()))->format('Y-m-d');
        $expired = $m['card_valid_until'] !== null && (string) $m['card_valid_until'] < $today;
        return ['state' => $expired ? 'expired' : 'valid', 'cert' => $c, 'member' => $m, 'newer_date' => null];
    }
    if ($c['status'] === 'replaced') {
        $newer = $c['replaced_by'] !== null ? q_val('SELECT created_at FROM certificates WHERE id = ?', [(int) $c['replaced_by']]) : null;
        return ['state' => 'replaced', 'cert' => $c, 'member' => null, 'newer_date' => $newer !== null ? (string) $newer : (string) $c['replaced_at']];
    }
    if ($c['chapter_id'] === null) {
        return ['state' => 'withdrawn', 'cert' => $c, 'member' => null, 'newer_date' => null];
    }
    return ['state' => 'valid', 'cert' => $c, 'member' => null, 'newer_date' => null];
}

// ---- Privacy ------------------------------------------------------------------------------------

/** For the member data export: their certificate number (and date), or null. */
function certificate_export(int $memberId): ?array
{
    $c = q_one("SELECT number, issued_on FROM certificates WHERE kind = 'membership' AND member_id = ?", [$memberId]);
    return $c !== null ? ['number' => (string) $c['number'], 'issued_on' => (string) $c['issued_on']] : null;
}
