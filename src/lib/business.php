<?php
declare(strict_types=1);

/*
 * Addendum E2: businesses and services.
 *
 * - Services: prices in the one site currency (minor units), durations, categories.
 * - Opening hours per location: weekly periods (up to two a day) and exceptions
 *   (holidays, special hours), "Open now" in the site time zone, and the
 *   schema.org LocalBusiness + OpeningHoursSpecification data.
 * - Bookings and enquiries (DE1): requests the business confirms by email.
 *   No customer account; replies, confirmations (with an .ics file) and
 *   declines go out from the bookings inbox; admins hear about new requests
 *   from the bell and a batched email (as D2); a retention job removes old ones.
 * - Testimonials: content with a required permission tick; sample entries
 *   (demo content) are never shown to visitors.
 */

const BOOKING_STATUSES = ['new' => 'New', 'replied' => 'Replied', 'confirmed' => 'Confirmed', 'declined' => 'Declined', 'completed' => 'Completed'];
/** A request in one of these can be answered, confirmed or declined. */
const BOOKING_OPEN = ['new', 'replied', 'confirmed'];
const BOOKING_TIMES = ['' => 'Any time', 'morning' => 'Morning', 'afternoon' => 'Afternoon', 'evening' => 'Evening'];
const BOOKING_ADMIN_EMAIL_MINUTES = 15;
const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

// ---- Services ---------------------------------------------------------------------

/** "£45", "From £45", "£45 to £90", "Price on request", or '' when no price is shown. */
function service_price_label(array $s): string
{
    $p = isset($s['price_minor']) ? (int) $s['price_minor'] : null;
    $max = isset($s['price_max_minor']) ? (int) $s['price_max_minor'] : null;
    return match ((string) ($s['price_type'] ?? 'none')) {
        'fixed' => $p !== null ? money($p) : '',
        'from' => $p !== null ? 'From ' . money($p) : '',
        'range' => $p !== null && $max !== null ? money($p) . ' to ' . money($max) : ($p !== null ? 'From ' . money($p) : ''),
        'request' => 'Price on request',
        default => '',
    };
}

/** "45 min", "1 hr", "1 hr 30 min" ('' when not set). */
function service_duration_label(?int $minutes): string
{
    if ($minutes === null || $minutes <= 0) {
        return '';
    }
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return trim(($h > 0 ? $h . ' hr' : '') . ($m > 0 ? ' ' . $m . ' min' : ''));
}

function service_validate(array $data, array $input, array &$errors, ?array $existing): array
{
    $type = (string) ($data['price_type'] ?? 'none');
    if (in_array($type, ['fixed', 'from', 'range'], true) && ($data['price_minor'] ?? null) === null && !isset($errors['price_minor'])) {
        $errors['price_minor'] = 'Enter the price, or choose “Price on request” or “No price”.';
    }
    if ($type === 'range') {
        if (($data['price_max_minor'] ?? null) === null) {
            $errors['price_max_minor'] ??= 'Enter the highest price of the range.';
        } elseif (($data['price_minor'] ?? null) !== null && $data['price_max_minor'] <= $data['price_minor']) {
            $errors['price_max_minor'] = 'The highest price must be more than the lowest.';
        }
    } else {
        $data['price_max_minor'] = null;
    }
    if (in_array($type, ['request', 'none'], true)) {
        $data['price_minor'] = null;
    }
    return $data;
}

/** Service id => name, for pickers (all services, drafts included). */
function service_options(): array
{
    $o = [];
    foreach (q_all('SELECT id, name, status FROM services ORDER BY sort, name') as $r) {
        $o[(string) $r['id']] = $r['name'] . ($r['status'] === 'draft' ? ' (draft)' : '');
    }
    return $o;
}

/** @return list<string> */
function service_categories(): array
{
    return array_map('strval', array_column(q_all("SELECT DISTINCT category FROM services WHERE category IS NOT NULL AND category <> '' ORDER BY category"), 'category'));
}

/** Published services, featured first when asked, optionally of one category. */
function services_published(string $category = '', int $limit = 0, bool $featuredFirst = false): array
{
    $params = [];
    $where = "status = 'published'";
    if ($category !== '') {
        $where .= ' AND category = ?';
        $params[] = $category;
    }
    $rows = q_all('SELECT * FROM services WHERE ' . $where . ' ORDER BY ' . ($featuredFirst ? 'featured DESC, ' : '') . 'sort, name' . ($limit > 0 ? ' LIMIT ' . $limit : ''), $params);
    media_preload(array_column($rows, 'cover_media_id'));
    return $rows;
}

/** Categories in list order with their published services. @return array<string, list<array>> */
function services_by_category(string $only = ''): array
{
    $out = [];
    foreach (services_published($only) as $s) {
        $out[(string) ($s['category'] ?? '')][] = $s;
    }
    // Uncategorised services come last, under a plain heading.
    if (isset($out['']) && count($out) > 1) {
        $rest = $out[''];
        unset($out['']);
        $out[''] = $rest;
    }
    return $out;
}

/** Can visitors ask to book this service right now? */
function service_bookable(array $s): bool
{
    return feature_on('bookings') && (int) $s['bookable'] === 1 && $s['status'] === 'published';
}

function leader_save_services(int $leaderId, array $input): void
{
    if (!feature_on('services') || !isset($input['services_present'])) {
        return; // the field was not on the form: keep what is stored
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', is_array($input['services'] ?? null) ? $input['services'] : []), static fn (int $i): bool => $i > 0)));
    q('DELETE FROM leader_services WHERE leader_id = ?', [$leaderId]);
    if ($ids) {
        $known = array_map('intval', array_column(q_all('SELECT id FROM services WHERE id IN (' . db_placeholders(count($ids)) . ')', $ids), 'id'));
        foreach ($known as $sid) {
            q('INSERT INTO leader_services (leader_id, service_id) VALUES (?, ?)', [$leaderId, $sid]);
        }
    }
}

function leader_load_extra(array $row): array
{
    $row['services'] = array_map('strval', array_column(q_all('SELECT service_id FROM leader_services WHERE leader_id = ?', [(int) $row['id']]), 'service_id'));
    return $row;
}

/** Published services a team member offers. */
function services_for_leader(int $leaderId): array
{
    if (!feature_on('services')) {
        return [];
    }
    return q_all("SELECT s.* FROM services s JOIN leader_services ls ON ls.service_id = s.id WHERE ls.leader_id = ? AND s.status = 'published' ORDER BY s.sort, s.name", [$leaderId]);
}

/** Current, published team members who offer a service (with their group slug for links). */
function leaders_for_service(int $serviceId): array
{
    if (!feature_on('team')) {
        return [];
    }
    $today = (new DateTimeImmutable('now', site_tz()))->format('Y-m-d');
    $rows = q_all('SELECT l.*, g.slug AS group_slug FROM leaders l JOIN leader_groups g ON g.id = l.group_id JOIN leader_services ls ON ls.leader_id = l.id
        WHERE ls.service_id = ? AND ' . published_sql('l') . ' AND (l.term_end IS NULL OR l.term_end >= ?) ORDER BY g.sort, l.sort, l.name', [$serviceId, $today]);
    media_preload(array_column($rows, 'photo_media_id'));
    return $rows;
}

// ---- Opening hours ------------------------------------------------------------------

/**
 * Per-request cache for the hours data (locations, weekly periods, exceptions
 * per week). Pass $reset to empty it (after saving hours, and in tests).
 */
function hours_cache(string $key, ?callable $load = null, bool $reset = false): mixed
{
    static $c = [];
    if ($reset) {
        $c = [];
        return null;
    }
    if (!array_key_exists($key, $c)) {
        $c[$key] = $load !== null ? $load() : null;
    }
    return $c[$key];
}

function business_locations(): array
{
    return hours_cache('locations', static fn (): array => q_all('SELECT * FROM business_locations ORDER BY sort, id'));
}

function business_location(int $id): ?array
{
    foreach (business_locations() as $l) {
        if ((int) $l['id'] === $id) {
            return $l;
        }
    }
    return null;
}

/** "09:00:00" => "9:00". */
function hours_time(string $t): string
{
    [$h, $m] = array_map('intval', explode(':', $t) + [0, 0]);
    return $h . ':' . str_pad((string) $m, 2, '0', STR_PAD_LEFT);
}

/** Weekly periods of a location. @return array<int, list<array{0:string,1:string}>> weekday => [[opens, closes]] ("HH:MM:SS") */
function location_week(int $locationId): array
{
    return hours_cache('week:' . $locationId, static function () use ($locationId): array {
        $week = array_fill_keys(array_keys(WEEKDAYS), []);
        foreach (q_all('SELECT weekday, opens, closes FROM opening_hours WHERE location_id = ? ORDER BY weekday, opens', [$locationId]) as $r) {
            $week[(int) $r['weekday']][] = [(string) $r['opens'], (string) $r['closes']];
        }
        return $week;
    });
}

/** Exceptions overlapping a date range (Y-m-d), newest first. */
function location_exceptions(int $locationId, string $from, string $to): array
{
    return q_all('SELECT * FROM hours_exceptions WHERE location_id = ? AND end_date >= ? AND start_date <= ? ORDER BY start_date, id DESC', [$locationId, $from, $to]);
}

/**
 * What a location does on one local date: the periods (an exception wins
 * over the weekly hours) and the exception's label.
 * @return array{periods: list<array{0:string,1:string}>, label: string, exception: bool}
 */
function hours_on(int $locationId, DateTimeImmutable $date): array
{
    $d = $date->format('Y-m-d');
    // One query per location and week covers every day the status line looks at.
    $monday = $date->modify('monday this week');
    $weekExc = hours_cache('exc:' . $locationId . ':' . $date->format('o-W'), static fn (): array => location_exceptions($locationId, $monday->format('Y-m-d'), $monday->modify('+6 days')->format('Y-m-d')));
    foreach (array_reverse($weekExc) as $e) {
        if ($e['start_date'] <= $d && $e['end_date'] >= $d) {
            $periods = (int) $e['closed'] === 1 || $e['opens'] === null || $e['closes'] === null ? [] : [[(string) $e['opens'], (string) $e['closes']]];
            return ['periods' => $periods, 'label' => (string) $e['label'], 'exception' => true];
        }
    }
    return ['periods' => location_week($locationId)[(int) $date->format('N')] ?? [], 'label' => '', 'exception' => false];
}

/** Opening intervals as local DateTimes (a period that closes at or before it opens runs past midnight). */
function hours_intervals(int $locationId, DateTimeImmutable $day): array
{
    $out = [];
    foreach (hours_on($locationId, $day)['periods'] as [$o, $c]) {
        $start = new DateTimeImmutable($day->format('Y-m-d') . ' ' . $o, $day->getTimezone());
        $end = new DateTimeImmutable($day->format('Y-m-d') . ' ' . $c, $day->getTimezone());
        if ($end <= $start) {
            $end = $end->modify('+1 day');
        }
        $out[] = [$start, $end];
    }
    return $out;
}

/**
 * "Open now, closes at 17:00" / "Closed, opens at 9:00" / "Closed, opens
 * tomorrow at 9:00" / "Closed, opens Monday at 9:00", in the site time zone.
 * Null when the location has no hours at all.
 * @return array{open:bool, text:string}|null
 */
function location_status(int $locationId, ?DateTimeImmutable $now = null): ?array
{
    $now = ($now ?? new DateTimeImmutable('now'))->setTimezone(site_tz());
    $today = $now->setTime(0, 0);
    $hasWeekly = array_filter(location_week($locationId)) !== [];
    $next = null;
    for ($i = -1; $i <= 14; $i++) {
        foreach (hours_intervals($locationId, $today->modify(($i >= 0 ? '+' : '') . $i . ' days')) as [$start, $end]) {
            if ($start <= $now && $now < $end) {
                return ['open' => true, 'text' => 'Open now, closes at ' . $end->format('G:i') . ($end->format('Y-m-d') !== $now->format('Y-m-d') ? ' tomorrow' : '')];
            }
            if ($start > $now && ($next === null || $start < $next)) {
                $next = $start;
            }
        }
    }
    if ($next === null) {
        return $hasWeekly ? ['open' => false, 'text' => 'Closed'] : null;
    }
    $days = (int) $today->diff($next->setTime(0, 0))->days;
    $when = match (true) {
        $days === 0 => 'at ' . $next->format('G:i'),
        $days === 1 => 'tomorrow at ' . $next->format('G:i'),
        $days < 7 => $next->format('l') . ' at ' . $next->format('G:i'),
        default => $next->format('j M') . ' at ' . $next->format('G:i'),
    };
    return ['open' => false, 'text' => 'Closed, opens ' . $when];
}

/**
 * The weekly table for display: one row per weekday with its periods text
 * ("9:00 to 17:00", "9:00 to 12:30, 13:30 to 17:00", "Closed").
 * @return list<array{day:string, weekday:int, text:string}>
 */
function location_week_rows(int $locationId): array
{
    $rows = [];
    foreach (location_week($locationId) as $wd => $periods) {
        $rows[] = ['day' => WEEKDAYS[$wd], 'weekday' => $wd, 'text' => $periods ? implode(', ', array_map(static fn (array $p): string => hours_time($p[0]) . ' to ' . hours_time($p[1]), $periods)) : 'Closed'];
    }
    return $rows;
}

/** Exceptions from today for the next $days days, as display rows. */
function location_upcoming_exceptions(int $locationId, int $days = 60, ?DateTimeImmutable $now = null): array
{
    $today = ($now ?? new DateTimeImmutable('now'))->setTimezone(site_tz());
    $rows = [];
    foreach (location_exceptions($locationId, $today->format('Y-m-d'), $today->modify('+' . $days . ' days')->format('Y-m-d')) as $e) {
        $from = new DateTimeImmutable((string) $e['start_date']);
        $to = new DateTimeImmutable((string) $e['end_date']);
        $dates = $e['start_date'] === $e['end_date'] ? $from->format('D j M') : $from->format('j M') . ' to ' . $to->format('j M');
        $rows[] = [
            'dates' => $dates,
            'label' => (string) $e['label'],
            'text' => (int) $e['closed'] === 1 || $e['opens'] === null ? 'Closed' : hours_time((string) $e['opens']) . ' to ' . hours_time((string) $e['closes']),
        ];
    }
    return $rows;
}

/** The schema.org data for every location with hours (LocalBusiness + OpeningHoursSpecification). */
function business_jsonld(?DateTimeImmutable $now = null): ?array
{
    $locations = business_locations();
    if ($locations === []) {
        return null;
    }
    $site = (string) setting('site.name', 'Gather');
    $today = ($now ?? new DateTimeImmutable('now'))->setTimezone(site_tz());
    $graph = [];
    foreach ($locations as $l) {
        $id = (int) $l['id'];
        $spec = [];
        foreach (location_week($id) as $wd => $periods) {
            foreach ($periods as [$o, $c]) {
                $spec[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/' . WEEKDAYS[$wd], 'opens' => substr($o, 0, 5), 'closes' => substr($c, 0, 5)];
            }
        }
        foreach (location_exceptions($id, $today->format('Y-m-d'), $today->modify('+90 days')->format('Y-m-d')) as $e) {
            $closed = (int) $e['closed'] === 1 || $e['opens'] === null;
            $spec[] = ['@type' => 'OpeningHoursSpecification', 'validFrom' => (string) $e['start_date'], 'validThrough' => (string) $e['end_date'],
                'opens' => $closed ? '00:00' : substr((string) $e['opens'], 0, 5), 'closes' => $closed ? '00:00' : substr((string) $e['closes'], 0, 5)];
        }
        $node = ['@type' => 'LocalBusiness', 'name' => count($locations) > 1 ? $site . ' (' . $l['name'] . ')' : $site, 'url' => base_url('/')];
        if ($l['address'] !== '') {
            $node['address'] = ['@type' => 'PostalAddress', 'streetAddress' => trim((string) preg_replace('/\s*\n\s*/', ', ', (string) $l['address']))];
        }
        $phone = $l['phone'] !== '' ? (string) $l['phone'] : (string) setting('contact.phone', '');
        if ($phone !== '') {
            $node['telephone'] = $phone;
        }
        if ($l['email'] !== '') {
            $node['email'] = (string) $l['email'];
        }
        if ($l['map_url'] !== '') {
            $node['hasMap'] = (string) $l['map_url'];
        }
        if ($spec) {
            $node['openingHoursSpecification'] = $spec;
        }
        $graph[] = $node;
    }
    return count($graph) === 1 ? ['@context' => 'https://schema.org'] + $graph[0] : ['@context' => 'https://schema.org', '@graph' => $graph];
}

/** Ask the layout to print the LocalBusiness data in the page head (once per page). */
function business_jsonld_request(?bool $set = null): bool
{
    static $wanted = false;
    if ($set !== null) {
        $wanted = $set;
    }
    return $wanted;
}

/** The <script type="application/ld+json"> block (data, never executed; JSON escaped for HTML). */
function business_jsonld_html(): string
{
    if (!business_jsonld_request() || !feature_on('services') || ($data = business_jsonld()) === null) {
        return '';
    }
    return '<script type="application/ld+json">' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . '</script>';
}

/**
 * Save a location's weekly hours from the form (opens_<day>_<n>, closes_<day>_<n>,
 * n = 1 or 2; closed_<day> = 1 for a closed day).
 * @return array{0:array<string,string>, 1:list<array{0:int,1:string,2:string}>} errors by field, and the rows to store
 */
function location_hours_from_input(array $input): array
{
    $errors = [];
    $rows = [];
    foreach (WEEKDAYS as $wd => $day) {
        if (($input['closed_' . $wd] ?? '') === '1') {
            continue;
        }
        foreach ([1, 2] as $n) {
            $o = trim((string) ($input['opens_' . $wd . '_' . $n] ?? ''));
            $c = trim((string) ($input['closes_' . $wd . '_' . $n] ?? ''));
            if ($o === '' && $c === '') {
                continue;
            }
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $o) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $c)) {
                $errors['hours_' . $wd] = $day . ': enter both times as HH:MM, for example 09:00 and 17:30.';
                continue;
            }
            if ($o === $c) {
                $errors['hours_' . $wd] = $day . ': the closing time must differ from the opening time.';
                continue;
            }
            $rows[] = [$wd, $o . ':00', $c . ':00'];
        }
    }
    return [$errors, $rows];
}

// ---- Bookings and enquiries --------------------------------------------------------------

/** A short, unambiguous reference: "BK-7Q4M9C". */
function booking_new_ref(): string
{
    $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    do {
        $ref = 'BK-';
        for ($i = 0; $i < 6; $i++) {
            $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
    } while (q_val('SELECT id FROM bookings WHERE ref = ?', [$ref]) !== null);
    return $ref;
}

/**
 * Validate the public request form. Returns [values, errors]; values hold the
 * cleaned fields, the service row (or null) and up to three preferred slots.
 * @return array{0:array,1:array<string,string>}
 */
function booking_validate(array $in, ?DateTimeImmutable $now = null): array
{
    $now = ($now ?? new DateTimeImmutable('now'))->setTimezone(site_tz());
    $v = [
        'kind' => ($in['kind'] ?? '') === 'enquiry' ? 'enquiry' : 'booking',
        'service' => trim((string) ($in['service'] ?? '')),
        // L8: one-line fields lose CR, LF and tabs here, so they can never break a mail header or a CSV row.
        'name' => trim(preg_replace('/[\r\n\t]+/', ' ', (string) ($in['name'] ?? '')) ?? ''),
        'email' => strtolower(trim((string) ($in['email'] ?? ''))),
        'phone' => trim(preg_replace('/[\r\n\t]+/', ' ', (string) ($in['phone'] ?? '')) ?? ''),
        'message' => trim(str_replace("\r\n", "\n", (string) ($in['message'] ?? ''))),
        'consent' => ($in['consent'] ?? '') === '1',
        'send_copy' => ($in['send_copy'] ?? '') === '1',
        'preferred' => [],
    ];
    $errors = [];
    $service = null;
    if ($v['service'] !== '') {
        $service = q_one("SELECT * FROM services WHERE slug = ? AND status = 'published' AND bookable = 1", [$v['service']]);
        if ($service === null) {
            $errors['service'] = 'Choose one of the services in the list.';
        }
    }
    if ($v['name'] === '' || mb_strlen($v['name']) > 120) {
        $errors['name'] = 'Enter your name.';
    }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['email']) > 190) {
        $errors['email'] = 'Enter a valid email address so we can reply.';
    }
    if (mb_strlen($v['phone']) > 40) {
        $errors['phone'] = 'Keep the phone number under 40 characters.';
    }
    if (mb_strlen($v['message']) > 5000) {
        $errors['message'] = 'Keep your message under 5,000 characters.';
    }
    $today = $now->format('Y-m-d');
    $limit = $now->modify('+2 years')->format('Y-m-d');
    for ($i = 1; $i <= 3; $i++) {
        $d = trim((string) ($in['date_' . $i] ?? ''));
        $t = (string) ($in['time_' . $i] ?? '');
        if ($d === '') {
            continue;
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $d, site_tz());
        if ($dt === false || $dt->format('Y-m-d') !== $d) {
            $errors['date_' . $i] = 'Enter a date such as ' . $now->modify('+3 days')->format('Y-m-d') . '.';
            continue;
        }
        if ($d < $today || $d > $limit) {
            $errors['date_' . $i] = 'Choose a date from today onwards.';
            continue;
        }
        if (!array_key_exists($t, BOOKING_TIMES)) {
            $t = '';
        }
        $v['preferred'][] = ['date' => $d, 'time' => $t];
    }
    if ($v['kind'] === 'booking' && $v['preferred'] === [] && !isset($errors['date_1'])) {
        $errors['date_1'] = 'Give at least one day that suits you, or choose “Ask a question” instead.';
    }
    if ($v['kind'] === 'enquiry' && $v['message'] === '') {
        $errors['message'] = 'Write your question.';
    }
    if (!$v['consent']) {
        $errors['consent'] = 'Tick the box so we may use your details to answer your request.';
    }
    $v['service_row'] = $service;
    return [$v, $errors];
}

/** "Tue 14 Jan, morning; Wed 15 Jan, any time" */
function booking_preferred_text(?string $json): string
{
    $list = $json !== null && $json !== '' ? json_decode($json, true) : [];
    $parts = [];
    foreach (is_array($list) ? $list : [] as $p) {
        if (!is_array($p) || !is_string($p['date'] ?? null)) {
            continue;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $p['date']);
        if ($d === false) {
            continue;
        }
        $parts[] = $d->format('D j M Y') . ', ' . strtolower(BOOKING_TIMES[(string) ($p['time'] ?? '')] ?? 'any time');
    }
    return implode('; ', $parts);
}

/** Store a request. @return array the new booking row */
function booking_create(array $v, ?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable('now');
    $service = $v['service_row'] ?? null;
    $id = db_tx(static function () use ($v, $service, $now): int {
        $id = db_insert('bookings', [
            'ref' => booking_new_ref(), 'kind' => $v['kind'], 'service_id' => $service['id'] ?? null, 'service_name' => (string) ($service['name'] ?? ''),
            'name' => $v['name'], 'email' => $v['email'], 'phone' => $v['phone'],
            'preferred' => $v['preferred'] ? json_encode($v['preferred'], JSON_THROW_ON_ERROR) : null,
            'message' => $v['message'] !== '' ? $v['message'] : null,
            'consent_at' => $now->setTimezone(utc())->format('Y-m-d H:i:s'), 'ip' => client_ip(),
        ]);
        db_insert('booking_events', ['booking_id' => $id, 'event_type' => 'received', 'subject' => '', 'body' => null]);
        return $id;
    });
    return booking_find($id) ?? throw new RuntimeException('Booking not stored');
}

function booking_find(int $id): ?array
{
    return q_one('SELECT * FROM bookings WHERE id = ?', [$id]);
}

/** New requests waiting for a first answer (the bell and the sidebar badge). */
function bookings_new_count(): int
{
    return (int) q_val("SELECT COUNT(*) FROM bookings WHERE status = 'new'");
}

/** Values every booking email can use. */
function booking_mail_vars(array $b): array
{
    $loc = business_locations()[0] ?? null;
    return [
        'first_name' => (string) $b['name'], 'ref' => (string) $b['ref'],
        'service' => $b['service_name'] !== '' ? (string) $b['service_name'] : ($b['kind'] === 'enquiry' ? 'your question' : 'your booking'),
        'preferred_list' => booking_preferred_text($b['preferred']) ?: 'none given',
        'location' => $loc !== null ? trim($loc['name'] . ($loc['address'] !== '' ? ', ' . preg_replace('/\s*\n\s*/', ', ', (string) $loc['address']) : '')) : (string) setting('contact.address', ''),
    ];
}

/** The calendar file for a confirmed booking (RFC 5545, times in UTC). */
function booking_ics(array $b): string
{
    $start = (string) $b['confirmed_start'];
    $end = gmdate('Y-m-d H:i:s', strtotime($start . ' UTC') + 60 * max(15, (int) ($b['confirmed_minutes'] ?? 60)));
    $host = (string) (parse_url(base_url('/'), PHP_URL_HOST) ?: 'localhost');
    $site = (string) setting('site.name', 'Gather');
    $vars = booking_mail_vars($b);
    $lines = [
        'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Gather//Bookings//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        'UID:booking-' . (int) $b['id'] . '@' . $host,
        'DTSTAMP:' . ics_utc(gmdate('Y-m-d H:i:s')),
        'DTSTART:' . ics_utc($start),
        'DTEND:' . ics_utc($end),
        'SUMMARY:' . ics_escape(($b['service_name'] !== '' ? $b['service_name'] . ', ' : '') . $site),
        'DESCRIPTION:' . ics_escape('Booking ' . $b['ref'] . ' with ' . $site . '. ' . base_url('/')),
    ];
    if ($vars['location'] !== '') {
        $lines[] = 'LOCATION:' . ics_escape($vars['location']);
    }
    $lines[] = 'END:VEVENT';
    $lines[] = 'END:VCALENDAR';
    return implode("\r\n", array_map('ics_fold', $lines)) . "\r\n";
}

/**
 * Send an email from the bookings inbox and record it. $action: reply,
 * confirmed or declined. The template wraps the admin's message; a
 * confirmation carries the .ics file. Returns whether it went out now.
 */
/** Send a reply, confirmation or decline. Returns 'sent', 'queued' (will be retried) or 'not_sent'. */
function booking_send(array $b, string $action, string $message, array $user, string $subject = ''): string
{
    $template = ['reply' => 'booking_reply', 'confirmed' => 'booking_confirmed', 'declined' => 'booking_declined'][$action] ?? throw new InvalidArgumentException('Unknown action');
    $vars = booking_mail_vars($b) + ['message' => $message, 'reply' => $message, 'sender' => (string) $user['display_name'], 'subject' => $subject !== '' ? $subject : 'Your request ' . $b['ref']];
    if ($action === 'confirmed') {
        $start = utc_to_local((string) $b['confirmed_start']);
        $vars['when'] = $start !== null ? $start->format('l j F Y \a\t G:i') : '';
        $vars['duration'] = service_duration_label((int) ($b['confirmed_minutes'] ?? 0)) ?: 'not set';
    }
    $parts = email_template_render($template, $vars);
    if ($action === 'reply' && $subject !== '') {
        $parts['subject'] = $subject;
    }
    $orgEmail = (string) setting('contact.email', '');
    $attachments = $action === 'confirmed' ? [['name' => 'booking-' . strtolower((string) $b['ref']) . '.ics', 'type' => 'text/calendar; charset=utf-8; method=PUBLISH', 'content' => booking_ics($b)]] : [];
    $ok = false;
    if (mail_undeliverable_reason((string) $b['email']) === null) {
        try {
            $msg = new \Core\Mail\Message((string) $b['email'], (string) $b['name'], $parts['subject'], $parts['text'], $parts['html'], filter_var($orgEmail, FILTER_VALIDATE_EMAIL) ? $orgEmail : null, [], null, $attachments);
            $ok = mail_send_now($msg, 'reply');
        } catch (InvalidArgumentException) {
            $ok = false;
        }
    }
    db_insert('booking_events', ['booking_id' => (int) $b['id'], 'user_id' => (int) $user['id'], 'event_type' => $action, 'subject' => mb_substr($parts['subject'], 0, 250), 'body' => $message !== '' ? $message : null]);
    if ($ok) {
        return 'sent';
    }
    // L8: say what really happens. A temporary failure waits in the queue for a retry; a refused or undeliverable address does not.
    $last = q_one("SELECT status FROM email_queue WHERE to_email = ? AND kind = 'reply' ORDER BY id DESC LIMIT 1", [strtolower((string) $b['email'])]);
    return isset($msg) && $last !== null && $last['status'] === 'queued' ? 'queued' : 'not_sent';
}

/** Answer a request by email. @return string as booking_send() */
function booking_reply(array $b, string $subject, string $message, array $user): string
{
    $ok = booking_send($b, 'reply', $message, $user, $subject);
    q("UPDATE bookings SET replied_at = UTC_TIMESTAMP(), status = IF(status = 'new', 'replied', status) WHERE id = ?", [(int) $b['id']]);
    return $ok;
}

/** May this request be confirmed for this local time? @return array{0:?string, 1:array<string,string>} the start in UTC, and errors */
function booking_confirm_check(array $b, string $startIn, string $minutes): array
{
    $errors = [];
    $start = local_to_utc($startIn);
    if ($start === null || strlen($startIn) < 16) { // a date alone is not enough
        $errors['start'] = local_time_problem($startIn) ?? 'Enter the date and time of the booking.';
        $start = null;
    } elseif ($start < gmdate('Y-m-d H:i:s', time() - 86400)) {
        $errors['start'] = 'Choose a time from today onwards.';
    }
    if (!preg_match('/^\d{1,4}$/', $minutes) || (int) $minutes < 5 || (int) $minutes > 1440) {
        $errors['minutes'] = 'Enter how long it takes in minutes (5 to 1,440).';
    }
    if (!in_array($b['status'], BOOKING_OPEN, true)) {
        $errors['start'] = 'Reopen the request before confirming it.';
    }
    return [$start, $errors];
}

/** Confirm a request for a time that passed booking_confirm_check(), and email it. @return string as booking_send() */
function booking_confirm(array $b, string $start, int $minutes, string $message, array $user): string
{
    q("UPDATE bookings SET status = 'confirmed', confirmed_start = ?, confirmed_minutes = ?, replied_at = COALESCE(replied_at, UTC_TIMESTAMP()), closed_at = NULL WHERE id = ?", [$start, $minutes, (int) $b['id']]);
    return booking_send(booking_find((int) $b['id']) ?? $b, 'confirmed', $message, $user);
}

/** Decline an open request and email it. @return string as booking_send() */
function booking_decline(array $b, string $message, array $user): string
{
    q("UPDATE bookings SET status = 'declined', closed_at = UTC_TIMESTAMP(), replied_at = COALESCE(replied_at, UTC_TIMESTAMP()) WHERE id = ?", [(int) $b['id']]);
    return booking_send($b, 'declined', $message, $user);
}

/** Admins who answer bookings (super admins and admins with the permission), optionally only those who want the emails. */
function booking_admins(bool $emailOnly = false): array
{
    return q_all("SELECT u.id, u.email, u.display_name FROM users u WHERE u.status = 'active' AND (u.role = 'super_admin' OR (u.role = 'admin' AND EXISTS (SELECT 1 FROM admin_permissions p WHERE p.user_id = u.id AND p.permission = 'bookings') AND u.scoped = 0))"
        . ($emailOnly ? ' AND u.booking_emails = 1' : '') . ' ORDER BY u.id');
}

/** Cron: email admins about new requests, at most one email per admin per 15 minutes (template booking_new_admin). */
function cron_booking_notices(?int $now = null): string
{
    $now ??= time();
    $max = (int) q_val('SELECT COALESCE(MAX(id), 0) FROM bookings');
    if ($max === 0) {
        return '0 email(s)';
    }
    $sent = 0;
    $since = gmdate('Y-m-d H:i:s', $now - 7 * 86400);
    foreach (booking_admins(true) as $a) {
        $mark = q_one('SELECT * FROM booking_admin_notices WHERE user_id = ?', [(int) $a['id']]);
        $last = (int) ($mark['last_booking_id'] ?? 0);
        if ($last >= $max || ($mark !== null && $mark['last_sent_at'] !== null && strtotime($mark['last_sent_at'] . ' UTC') > $now - BOOKING_ADMIN_EMAIL_MINUTES * 60)) {
            continue;
        }
        $rows = q_all("SELECT * FROM bookings WHERE id > ? AND id <= ? AND created_at > ? AND status = 'new' ORDER BY id LIMIT 50", [$last, $max, $since]);
        $mark === null
            ? q('INSERT INTO booking_admin_notices (user_id, last_booking_id, last_sent_at) VALUES (?, ?, ?)', [(int) $a['id'], $max, $rows ? gmdate('Y-m-d H:i:s', $now) : null])
            : q('UPDATE booking_admin_notices SET last_booking_id = ?, last_sent_at = ' . ($rows ? '?' : 'last_sent_at') . ' WHERE user_id = ?', $rows ? [$max, gmdate('Y-m-d H:i:s', $now), (int) $a['id']] : [$max, (int) $a['id']]);
        if ($rows === [] || email_suppression((string) $a['email']) !== null) {
            continue;
        }
        $lines = [];
        foreach ($rows as $r) {
            // Customer-typed values are flattened to one line each, so nothing typed can add lines to the email.
            $flat = static fn (string $t): string => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $t)), 0, 120);
            $lines[] = '- ' . $r['ref'] . ': ' . $flat((string) $r['name']) . ', ' . ($r['service_name'] !== '' ? $flat((string) $r['service_name']) : ($r['kind'] === 'enquiry' ? 'question' : 'general booking'))
                . (($p = booking_preferred_text($r['preferred'])) !== '' ? ' (' . $p . ')' : '') . "\n  Open: " . base_url('/admin/bookings/' . (int) $r['id']);
        }
        $parts = email_template_render('booking_new_admin', [
            'first_name' => explode(' ', (string) $a['display_name'])[0], 'count' => (string) count($lines), 'booking_list' => implode("\n", $lines),
            'inbox_url' => base_url('/admin/bookings'), 'preferences_url' => base_url('/admin/bookings#booking-emails'),
        ]);
        try {
            if (mail_queue_message(new \Core\Mail\Message((string) $a['email'], (string) $a['display_name'], $parts['subject'], $parts['text'], $parts['html']), 'essential', 'bookrep:' . $a['id'] . ':' . $max, 0, '', $now)) {
                $sent++;
            }
        } catch (InvalidArgumentException) {
            continue;
        }
    }
    return $sent . ' email(s)';
}

/** Months to keep requests after they end (0 = keep until deleted by hand). */
function booking_retention_months(): int
{
    return max(0, min(120, (int) setting('bookings.retention_months', 24)));
}

/**
 * Cron: delete requests (and their history) the retention setting no longer
 * covers: declined or completed ones after their end, unanswered or open ones
 * after their last change, confirmed ones after the appointment.
 */
function cron_booking_retention(?int $now = null): string
{
    $months = booking_retention_months();
    if ($months === 0) {
        return 'kept (no limit)';
    }
    $cut = (new DateTimeImmutable('@' . ($now ?? time())))->modify('-' . $months . ' months')->format('Y-m-d H:i:s');
    $n = q("DELETE FROM bookings WHERE (status IN ('declined','completed') AND COALESCE(closed_at, updated_at) < ?)
        OR (status IN ('new','replied') AND updated_at < ?)
        OR (status = 'confirmed' AND COALESCE(confirmed_start, updated_at) < ?)", [$cut, $cut, $cut])->rowCount();
    return $n . ' request(s) removed';
}

/** CSV export rows (header first). Customer text is exported as typed; cells that look like formulas are neutralised. */
function bookings_csv_rows(string $status = ''): array
{
    $params = [];
    $where = '';
    if (isset(BOOKING_STATUSES[$status])) {
        $where = 'WHERE status = ?';
        $params[] = $status;
    }
    $out = [['Reference', 'Received', 'Type', 'Service', 'Name', 'Email', 'Phone', 'Preferred', 'Message', 'Status', 'Confirmed for', 'Duration (min)']];
    foreach (q_all("SELECT * FROM bookings $where ORDER BY created_at DESC, id DESC", $params) as $b) {
        $out[] = array_map(static fn (mixed $c): string => csv_safe((string) $c), [
            $b['ref'], fmt_datetime((string) $b['created_at']), $b['kind'] === 'enquiry' ? 'Question' : 'Booking', $b['service_name'], $b['name'], $b['email'], $b['phone'],
            booking_preferred_text($b['preferred']), (string) $b['message'], BOOKING_STATUSES[$b['status']] ?? $b['status'],
            $b['confirmed_start'] ? fmt_datetime((string) $b['confirmed_start']) : '', $b['confirmed_minutes'] !== null ? (string) $b['confirmed_minutes'] : '',
        ]);
    }
    return $out;
}

// ---- Testimonials -------------------------------------------------------------------

function testimonial_validate(array $data, array $input, array &$errors, ?array $existing): array
{
    if (($data['status'] ?? '') === 'published' && (int) ($data['permission'] ?? 0) !== 1) {
        $errors['permission'] = 'Tick “I have permission to publish this testimonial” before publishing it, or save it as a draft.';
    }
    $data['rating'] = in_array((string) ($data['rating'] ?? ''), ['3', '4', '5'], true) ? (int) $data['rating'] : null;
    return $data;
}

/**
 * Testimonials a section shows: published, with permission. Sample entries
 * (demo content) only for staff previews, where they are labelled.
 */
function testimonials_for_section(int $count, bool $includeSamples = false): array
{
    $rows = q_all("SELECT * FROM testimonials WHERE status = 'published' AND permission = 1" . ($includeSamples ? '' : ' AND is_sample = 0') . ' ORDER BY sort, id DESC LIMIT ' . max(1, min(24, $count)));
    media_preload(array_column($rows, 'photo_media_id'));
    return $rows;
}
