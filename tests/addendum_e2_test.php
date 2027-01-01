<?php
declare(strict_types=1);

// Addendum E stage 3 (E2): services and prices, opening hours with
// exceptions and "Open now", the LocalBusiness data, booking and enquiry
// requests with the admin inbox, testimonials as content with a permission
// tick, team members' services and the Logos permission tick.

use Core\HttpException;
use Core\Redirect;

/** A business site with services and bookings on, and empty E2 tables. */
function e2_reset(): void
{
    foreach (['bookings', 'booking_admin_notices', 'leader_services', 'hours_exceptions', 'opening_hours', 'business_locations', 'testimonials', 'services'] as $t) {
        q("DELETE FROM $t");
    }
    q("DELETE FROM rate_hits WHERE bucket LIKE 'form:booking:%' OR bucket LIKE 'mailto:%'");
    site_kind_apply('business', true);
    hours_cache('', null, true);
}

function e2_service(array $over = []): int
{
    static $n = 0;
    $n++;
    return fixture_content('services', $over + ['name' => "Service $n", 'slug' => "service-$n", 'summary' => 'A short summary.', 'price_type' => 'fixed', 'price_minor' => '45', 'duration_minutes' => '60', 'bookable' => '1', 'status' => 'published', 'sort' => (string) $n]);
}

/** Monday to Friday 9:00-17:00, Saturday 22:00-02:00 (overnight). Returns the location id. */
function e2_location(): int
{
    $id = db_insert('business_locations', ['name' => 'Main studio', 'address' => "1 High Street\nTown", 'phone' => '01632 960000', 'email' => '', 'map_url' => 'https://maps.example.test/x', 'sort' => 0]);
    foreach ([1, 2, 3, 4, 5] as $wd) {
        db_insert('opening_hours', ['location_id' => $id, 'weekday' => $wd, 'opens' => '09:00:00', 'closes' => '17:00:00']);
    }
    db_insert('opening_hours', ['location_id' => $id, 'weekday' => 6, 'opens' => '22:00:00', 'closes' => '02:00:00']);
    hours_cache('', null, true);
    return $id;
}

/** A local time on a fixed week: 2027-01-04 is a Monday. */
function e2_at(string $day, string $time): DateTimeImmutable
{
    $days = ['mon' => '2027-01-04', 'tue' => '2027-01-05', 'wed' => '2027-01-06', 'thu' => '2027-01-07', 'fri' => '2027-01-08', 'sat' => '2027-01-09', 'sun' => '2027-01-10'];
    return new DateTimeImmutable($days[$day] . ' ' . $time, site_tz());
}

/** Signed form fields that pass the time check. */
function e2_guard(): array
{
    preg_match('/name="form_ts" value="([^"]+)"/', form_guard_fields('booking', time() - 10), $m);
    return ['form_ts' => html_entity_decode($m[1])];
}

function e2_post(string $class, string $method, array $post, array $params = [], string $uri = '/'): string
{
    request('POST', $uri, $post + ['_csrf' => csrf_token()]);
    try {
        $class::$method($params);
    } catch (Redirect $r) {
        return $r->location;
    }
    throw new AssertionError('expected a redirect');
}

function e2_get(string $class, string $method, array $params = [], array $get = [], string $uri = '/'): string
{
    request('GET', $uri, [], $get);
    ob_start();
    try {
        $class::$method($params);
    } finally {
        $html = (string) ob_get_clean();
    }
    return $html;
}

function e2_booking_input(array $over = []): array
{
    return $over + ['kind' => 'booking', 'service' => '', 'name' => 'Priya Shah', 'email' => 'priya@example.test', 'phone' => '', 'message' => '', 'consent' => '1',
        'date_1' => (new DateTimeImmutable('now', site_tz()))->modify('+5 days')->format('Y-m-d'), 'time_1' => 'morning'];
}

// ---- Registry, defaults, routes ----------------------------------------------------------

test('E2 services and bookings are built, on for a business, off for a charity (its defaults unchanged)', function (): void {
    $reg = feature_registry();
    ok($reg['services']['built'] && $reg['bookings']['built'], 'built');
    same(['services', 'price_list', 'hours'], $reg['services']['sections']);
    same(['bookings'], $reg['bookings']['permissions']);
    $biz = kind_default_features('business');
    ok($biz['services'] && $biz['bookings'], 'business defaults');
    $charity = kind_default_features('charity');
    ok(!$charity['services'] && !$charity['bookings'], 'charity keeps them off');
    same(['awards', 'birthdays', 'branches', 'campaigns', 'comments', 'donations', 'downloads', 'events', 'forms', 'gallery', 'jobs', 'membership', 'messages', 'payments', 'radio', 'team'],
        (static function (array $c): array { $on = array_keys(array_filter($c)); sort($on); return $on; })($charity), 'charity defaults are the pre-E features and forms (J1)');
    e_reset();
    foreach (['/services', '/services/x', '/book', '/admin/bookings', '/admin/hours', '/admin/services', '/admin/settings/bookings', '/admin/bookings.csv'] as $p) {
        throws(HttpException::class, fn () => feature_guard($p));
    }
    feature_guard('/admin/testimonials'); // testimonials are always on
    e2_reset();
    foreach (['/services', '/book', '/admin/bookings', '/admin/hours'] as $p) {
        feature_guard($p);
    }
    e_reset();
});

test('E2 business header action: Book points at the booking form, the contact page when bookings are off', function (): void {
    e2_reset();
    same('/book', kind_cta()['href']);
    $f = feature_switches();
    $f['bookings'] = false;
    setting_set('features', $f);
    $cta = kind_cta();
    ok($cta === null || $cta['href'] === '/contact', 'falls back to contact');
    e_reset();
});

// ---- Services --------------------------------------------------------------------------------

test('E2 service prices and durations read naturally', function (): void {
    $code = site_currency();
    $m = static fn (int $minor): string => money($minor, $code);
    same($m(4500), service_price_label(['price_type' => 'fixed', 'price_minor' => 4500, 'price_max_minor' => null]));
    same('From ' . $m(4500), service_price_label(['price_type' => 'from', 'price_minor' => 4500, 'price_max_minor' => null]));
    same($m(4500) . ' to ' . $m(9000), service_price_label(['price_type' => 'range', 'price_minor' => 4500, 'price_max_minor' => 9000]));
    same('Price on request', service_price_label(['price_type' => 'request', 'price_minor' => null, 'price_max_minor' => null]));
    same('', service_price_label(['price_type' => 'none', 'price_minor' => 100, 'price_max_minor' => null]));
    same('45 min', service_duration_label(45));
    same('1 hr', service_duration_label(60));
    same('1 hr 30 min', service_duration_label(90));
    same('', service_duration_label(null));
});

test('E2 service validation: a priced service needs a price, a range needs a higher top', function (): void {
    e2_reset();
    $type = content_type('services');
    [, $errors] = content_validate($type, ['name' => 'A', 'price_type' => 'fixed', 'price_minor' => '', 'status' => 'published']);
    ok(isset($errors['price_minor']), 'fixed without price');
    [, $errors] = content_validate($type, ['name' => 'A', 'price_type' => 'range', 'price_minor' => '50', 'price_max_minor' => '40', 'status' => 'published']);
    ok(isset($errors['price_max_minor']), 'range top below bottom');
    [$data, $errors] = content_validate($type, ['name' => 'A', 'price_type' => 'request', 'price_minor' => '50', 'status' => 'published']);
    same([], $errors);
    same(null, $data['price_minor'], 'request clears the price');
    [$data] = content_validate($type, ['name' => 'A', 'price_type' => 'fixed', 'price_minor' => '12.50', 'status' => 'published']);
    same(1250, $data['price_minor'], 'stored in minor units');
    e_reset();
});

test('E2 services list, service page, team who offer it, search and sitemap', function (): void {
    e2_reset();
    $a = e2_service(['name' => 'Garden design', 'slug' => 'garden-design', 'category' => 'Design', 'featured' => '1']);
    e2_service(['name' => 'Hidden draft', 'slug' => 'hidden-draft', 'status' => 'draft']);
    $g = (int) q_val('SELECT id FROM leader_groups ORDER BY id LIMIT 1') ?: db_insert('leader_groups', ['name' => 'Team', 'slug' => 'team', 'sort' => 0]);
    $gslug = (string) q_val('SELECT slug FROM leader_groups WHERE id = ?', [$g]);
    $lid = fixture_content('leaders', ['name' => 'Ada Gardener', 'slug' => 'ada-gardener', 'group_id' => (string) $g, 'role_title' => 'Designer', 'status' => 'published', 'services_present' => '1', 'services' => [(string) $a]]);
    same([(string) $a], leader_load_extra(['id' => $lid])['services'], 'leader services saved');
    act_as(null);
    $html = e2_get(Site\Services::class, 'index', [], [], '/services');
    contains('Garden design', $html);
    not_contains('Hidden draft', $html);
    contains('href="/book?service=garden-design"', $html);
    $html = e2_get(Site\Services::class, 'show', ['slug' => 'garden-design'], [], '/services/garden-design');
    contains('Ada Gardener', $html, 'team who offer it');
    contains('/leaders/' . $gslug . '/ada-gardener', $html);
    contains('Ask to book', $html);
    throws(HttpException::class, fn () => e2_get(Site\Services::class, 'show', ['slug' => 'hidden-draft']));
    same(1, count(array_filter(site_search('garden'), static fn (array $r): bool => $r['url'] === '/services/garden-design')), 'found by search');
    $locs = array_column(sitemap_urls(), 'loc');
    ok(in_array('/services/garden-design', $locs, true) && in_array('/book', $locs, true), 'in the sitemap');
    not_contains('hidden-draft', implode(' ', $locs));
    same('Garden design', services_for_leader($lid)[0]['name'] ?? null);
    // A leader form without the services field keeps the stored ones.
    leader_save_services($lid, []);
    same(1, (int) q_val('SELECT COUNT(*) FROM leader_services WHERE leader_id = ?', [$lid]));
    // Bookings off: no Book buttons, services still listed.
    $f = feature_switches();
    $f['bookings'] = false;
    setting_set('features', $f);
    $html = e2_get(Site\Services::class, 'index', [], [], '/services');
    not_contains('/book?service=', $html);
    e_reset();
    same([], services_for_leader($lid), 'services off: none shown for the leader');
});

test('E2 Services and Price list sections: published only, grouped by category, hidden when empty', function (): void {
    e2_reset();
    $render = static fn (string $class, array $s, array $ctx = []): string => $class::render(array_merge($class::defaults(), $s), $ctx + ['heading_tag' => 'h2']);
    same('', trim($render(Sections\Services::class, [])), 'empty: nothing for visitors');
    contains('blk-empty', $render(Sections\Services::class, [], ['preview' => true]));
    e2_service(['name' => 'Lawn care', 'category' => 'Care', 'price_type' => 'from', 'price_minor' => '30']);
    e2_service(['name' => 'Planting plan', 'category' => 'Design']);
    e2_service(['name' => 'Unsorted']);
    $html = $render(Sections\Services::class, ['category' => 'Care']);
    contains('Lawn care', $html);
    not_contains('Planting plan', $html);
    $html = $render(Sections\PriceList::class, []);
    contains('class="price-cat">Care<', $html);
    contains('Other services', $html, 'uncategorised last');
    ok(strpos($html, 'Other services') > strpos($html, 'Design'), 'uncategorised after the named groups');
    contains('From ' . money(3000, site_currency()), $html);
    ok(isset(service_category_any_options()['Care']), 'category options');
    e_reset();
});

// ---- Opening hours -------------------------------------------------------------------------

test('E2 "Open now" in the site time zone, with overnight periods', function (): void {
    e2_reset();
    $id = e2_location();
    same(['open' => true, 'text' => 'Open now, closes at 17:00'], location_status($id, e2_at('mon', '10:00')));
    same(['open' => false, 'text' => 'Closed, opens at 9:00'], location_status($id, e2_at('mon', '07:30')));
    same(['open' => false, 'text' => 'Closed, opens tomorrow at 9:00'], location_status($id, e2_at('mon', '17:00')));
    same(['open' => false, 'text' => 'Closed, opens at 22:00'], location_status($id, e2_at('sat', '12:00')));
    same(['open' => true, 'text' => 'Open now, closes at 2:00 tomorrow'], location_status($id, e2_at('sat', '23:00')));
    same(['open' => true, 'text' => 'Open now, closes at 2:00'], location_status($id, e2_at('sun', '01:00')), 'Saturday night runs into Sunday');
    same(['open' => false, 'text' => 'Closed, opens tomorrow at 9:00'], location_status($id, e2_at('sun', '03:00')));
    // A UTC "now" is read in the site time zone.
    $utc = e2_at('mon', '10:00')->setTimezone(new DateTimeZone('UTC'));
    same(true, location_status($id, $utc)['open']);
    same('9:00 to 17:00', location_week_rows($id)[0]['text']);
    same('Closed', location_week_rows($id)[6]['text']);
    $empty = db_insert('business_locations', ['name' => 'No hours', 'sort' => 1]);
    hours_cache('', null, true);
    same(null, location_status($empty, e2_at('mon', '10:00')), 'no hours: no status line');
    e_reset();
});

test('E2 exceptions: holidays close, special hours replace the day, the next opening skips them', function (): void {
    e2_reset();
    $id = e2_location();
    db_insert('hours_exceptions', ['location_id' => $id, 'start_date' => '2027-01-05', 'end_date' => '2027-01-06', 'label' => 'Staff training', 'closed' => 1]);
    db_insert('hours_exceptions', ['location_id' => $id, 'start_date' => '2027-01-08', 'end_date' => '2027-01-08', 'label' => 'Late opening', 'closed' => 0, 'opens' => '12:00:00', 'closes' => '20:00:00']);
    hours_cache('', null, true);
    same(['open' => false, 'text' => 'Closed, opens Thursday at 9:00'], location_status($id, e2_at('mon', '18:00')), 'holiday Tuesday and Wednesday skipped');
    same(false, location_status($id, e2_at('tue', '10:00'))['open']);
    same(['open' => true, 'text' => 'Open now, closes at 20:00'], location_status($id, e2_at('fri', '19:00')));
    same(false, location_status($id, e2_at('fri', '10:00'))['open'], 'special hours replace the weekly ones');
    $rows = location_upcoming_exceptions($id, 60, e2_at('mon', '09:00'));
    same(2, count($rows));
    same('Staff training', $rows[0]['label']);
    same('12:00 to 20:00', $rows[1]['text']);
    e_reset();
});

test('E2 weekly hours from the admin form: two periods, closed days, errors per day', function (): void {
    [$errors, $rows] = location_hours_from_input(['opens_1_1' => '09:00', 'closes_1_1' => '12:30', 'opens_1_2' => '13:30', 'closes_1_2' => '17:00', 'closed_2' => '1', 'opens_2_1' => '09:00', 'closes_2_1' => '17:00', 'opens_6_1' => '22:00', 'closes_6_1' => '02:00']);
    same([], $errors);
    same([[1, '09:00:00', '12:30:00'], [1, '13:30:00', '17:00:00'], [6, '22:00:00', '02:00:00']], $rows);
    [$errors] = location_hours_from_input(['opens_3_1' => '9am', 'closes_3_1' => '17:00', 'opens_4_1' => '10:00', 'closes_4_1' => '10:00']);
    ok(isset($errors['hours_3'], $errors['hours_4']), 'bad format and zero-length period');
});

test('E2 LocalBusiness JSON-LD: hours, exceptions, address; escaped for HTML; only when asked and services are on', function (): void {
    e2_reset();
    $id = e2_location();
    $today = new DateTimeImmutable('now', site_tz());
    db_insert('hours_exceptions', ['location_id' => $id, 'start_date' => $today->modify('+3 days')->format('Y-m-d'), 'end_date' => $today->modify('+3 days')->format('Y-m-d'), 'label' => 'Holiday', 'closed' => 1]);
    hours_cache('', null, true);
    setting_set('site.name', 'Bloom </script><script>alert(1)</script> & Co');
    $data = business_jsonld();
    same('LocalBusiness', $data['@type']);
    same('https://schema.org', $data['@context']);
    same('1 High Street, Town', $data['address']['streetAddress']);
    same(7, count($data['openingHoursSpecification']), '5 weekdays + Saturday + 1 exception');
    same('https://schema.org/Monday', $data['openingHoursSpecification'][0]['dayOfWeek']);
    $exc = $data['openingHoursSpecification'][6];
    ok(isset($exc['validFrom'], $exc['validThrough']) && $exc['opens'] === '00:00' && $exc['closes'] === '00:00', 'closed exception');
    business_jsonld_request(false);
    same('', business_jsonld_html(), 'not printed unless a page asks');
    business_jsonld_request(true);
    $html = business_jsonld_html();
    contains('<script type="application/ld+json">', $html);
    same(1, substr_count(strtolower($html), '</script>'), 'the name cannot close the script element');
    not_contains('&', substr($html, 30, -9), 'ampersands escaped');
    $f = feature_switches();
    $f['services'] = false;
    setting_set('features', $f);
    same('', business_jsonld_html(), 'services off: none');
    business_jsonld_request(false);
    setting_set('site.name', 'Gather Test');
    e_reset();
});

test('E2 Hours section: status, week, exceptions, map link; asks for the JSON-LD', function (): void {
    e2_reset();
    business_jsonld_request(false);
    same('', trim(Sections\Hours::render(Sections\Hours::defaults(), ['heading_tag' => 'h2'])), 'no locations: hidden');
    $id = e2_location();
    $html = Sections\Hours::render(Sections\Hours::defaults(), ['heading_tag' => 'h2', 'now' => e2_at('mon', '10:00')]);
    contains('Open now, closes at 17:00', $html);
    contains('<caption class="sr-only">Opening hours</caption>', $html);
    contains('class="is-today"', $html);
    contains('href="https://maps.example.test/x"', $html);
    ok(business_jsonld_request(), 'section asked for the data');
    business_jsonld_request(false);
    e_reset();
});

test('E2 admin opening hours: create with weekly hours, edit, exceptions, content permission, CSRF', function (): void {
    e2_reset();
    act_as(fixture_admin('admin', ['content']));
    $to = e2_post(Admin\Hours::class, 'store', ['name' => 'Shop', 'address' => 'Somewhere', 'phone' => '', 'email' => '', 'map_url' => 'javascript:alert(1)', 'sort' => '0', 'opens_1_1' => '09:00', 'closes_1_1' => '17:00']);
    same('/admin/hours/new', $to, 'bad map link refused');
    $to = e2_post(Admin\Hours::class, 'store', ['name' => 'Shop', 'address' => 'Somewhere', 'phone' => '', 'email' => '', 'map_url' => '', 'sort' => '0', 'opens_1_1' => '09:00', 'closes_1_1' => '17:00']);
    $id = (int) q_val("SELECT id FROM business_locations WHERE name = 'Shop'");
    same('/admin/hours/' . $id, $to);
    same(1, (int) q_val('SELECT COUNT(*) FROM opening_hours WHERE location_id = ?', [$id]));
    same('create', q_val("SELECT action FROM audit_log WHERE item_type = 'location' ORDER BY id DESC LIMIT 1"));
    e2_post(Admin\Hours::class, 'update', ['name' => 'Shop', 'address' => '', 'phone' => '', 'email' => '', 'map_url' => '', 'sort' => '0', 'opens_2_1' => '10:00', 'closes_2_1' => '16:00', 'closed_1' => '1'], ['id' => (string) $id]);
    same([[2]], array_map(static fn (array $r): array => [(int) $r['weekday']], q_all('SELECT weekday FROM opening_hours WHERE location_id = ?', [$id])), 'week replaced');
    $d = (new DateTimeImmutable('now', site_tz()))->modify('+2 days')->format('Y-m-d');
    e2_post(Admin\Hours::class, 'addException', ['start_date' => $d, 'end_date' => '', 'label' => 'Holiday', 'closed' => '1'], ['id' => (string) $id]);
    $x = q_one('SELECT * FROM hours_exceptions WHERE location_id = ?', [$id]);
    same($d, $x['end_date'], 'one day when the last day is empty');
    e2_post(Admin\Hours::class, 'addException', ['start_date' => $d, 'end_date' => '', 'label' => '', 'closed' => '0', 'exc_opens' => '', 'exc_closes' => ''], ['id' => (string) $id]);
    same(1, (int) q_val('SELECT COUNT(*) FROM hours_exceptions WHERE location_id = ?', [$id]), 'special hours need times');
    e2_post(Admin\Hours::class, 'deleteException', [], ['id' => (string) $id, 'eid' => (string) $x['id']]);
    same(0, (int) q_val('SELECT COUNT(*) FROM hours_exceptions WHERE location_id = ?', [$id]));
    contains('Shop', e2_get(Admin\Hours::class, 'index', [], [], '/admin/hours'));
    request('POST', '/admin/hours/' . $id . '/delete', ['_csrf' => 'wrong']);
    throws(Throwable::class, fn () => Admin\Hours::delete(['id' => (string) $id]));
    act_as(fixture_admin('admin', ['bookings']));
    throws(HttpException::class, fn () => e2_get(Admin\Hours::class, 'index'));
    e_reset();
});

// ---- Bookings --------------------------------------------------------------------------------

test('E2 booking validation: consent, a day for bookings, a message for questions, dates from today', function (): void {
    e2_reset();
    e2_service(['name' => 'Lawn', 'slug' => 'lawn']);
    e2_service(['name' => 'Not bookable', 'slug' => 'nb', 'bookable' => '0']);
    [$v, $errors] = booking_validate(e2_booking_input(['service' => 'lawn']));
    same([], $errors);
    same('Lawn', $v['service_row']['name']);
    [, $errors] = booking_validate(e2_booking_input(['consent' => '', 'date_1' => '', 'email' => 'nope']));
    ok(isset($errors['consent'], $errors['date_1'], $errors['email']), 'consent, day, email');
    [, $errors] = booking_validate(e2_booking_input(['kind' => 'enquiry', 'date_1' => '']));
    ok(isset($errors['message']) && !isset($errors['date_1']), 'a question needs a message, not a day');
    [, $errors] = booking_validate(e2_booking_input(['date_1' => '2020-01-01']));
    ok(isset($errors['date_1']), 'past date');
    [, $errors] = booking_validate(e2_booking_input(['date_2' => '2027-02-30']));
    ok(isset($errors['date_2']), 'impossible date');
    [, $errors] = booking_validate(e2_booking_input(['service' => 'nb']));
    ok(isset($errors['service']), 'a service that cannot be booked');
    [$v] = booking_validate(e2_booking_input(['time_1' => 'midnight']));
    same('', $v['preferred'][0]['time'], 'unknown time of day becomes any time');
    e_reset();
});

test('E2 the public form: guard, PRG with the reference, opt-in copy, rate limit; no account needed', function (): void {
    e2_reset();
    e2_service(['name' => 'Lawn', 'slug' => 'lawn']);
    $mail = rec_mailer();
    act_as(null);
    $html = e2_get(Site\Bookings::class, 'form', [], ['service' => 'lawn'], '/book');
    contains('name="form_ts"', $html);
    contains('<option value="lawn" selected>', $html);
    contains('name="_csrf"', $html);
    same('/book#book-form', e2_post(Site\Bookings::class, 'send', e2_booking_input()), 'no guard fields: refused');
    same(0, (int) q_val('SELECT COUNT(*) FROM bookings'));
    same('/book?sent=1', e2_post(Site\Bookings::class, 'send', e2_guard() + e2_booking_input(['service' => 'lawn', 'send_copy' => '1'])));
    $b = q_one('SELECT * FROM bookings');
    same('new', $b['status']);
    same('Lawn', $b['service_name']);
    ok((bool) preg_match('/^BK-[2-9A-HJ-NP-Z]{6}$/', $b['ref']), 'reference format');
    same(['priya@example.test'], $mail->to(), 'copy sent because it was asked for');
    contains($b['ref'], $mail->sent[0]->text);
    same('received', q_val('SELECT event_type FROM booking_events WHERE booking_id = ?', [(int) $b['id']]));
    contains($b['ref'], e2_get(Site\Bookings::class, 'form', [], ['sent' => '1'], '/book?sent=1'), 'thank-you shows the reference');
    $mail->sent = [];
    e2_post(Site\Bookings::class, 'send', e2_guard() + e2_booking_input(['name' => 'No copy']));
    same([], $mail->sent, 'no copy unless asked');
    for ($i = 0; $i < 5; $i++) {
        e2_post(Site\Bookings::class, 'send', e2_guard() + e2_booking_input());
    }
    same(5, (int) q_val('SELECT COUNT(*) FROM bookings'), 'five an hour per address');
    same([], array_filter(q_all('SELECT id FROM users WHERE email = ?', ['priya@example.test'])), 'no account created');
    // An array where a string is expected is treated as empty, not as an error.
    same('/book#book-form', e2_post(Site\Bookings::class, 'send', e2_guard() + e2_booking_input(['name' => ['x']])));
    e_reset();
});

test('E2 bookings inbox: reply, confirm with an .ics, decline, complete, reopen, notes, delete; history and audit', function (): void {
    e2_reset();
    $sid = e2_service(['name' => 'Garden visit', 'slug' => 'garden-visit', 'duration_minutes' => '90']);
    e2_location();
    [$v] = booking_validate(e2_booking_input(['service' => 'garden-visit', 'message' => 'Walled garden']));
    $b = booking_create($v);
    $mail = rec_mailer();
    $admin = fixture_admin('admin', ['bookings']);
    act_as($admin);
    $html = e2_get(Admin\Bookings::class, 'index', [], [], '/admin/bookings');
    contains($b['ref'], $html);
    contains('Priya Shah', $html);
    $html = e2_get(Admin\Bookings::class, 'show', ['id' => (string) $b['id']], [], '/admin/bookings/' . $b['id']);
    contains('Walled garden', $html);
    contains('value="90"', $html, 'duration suggested from the service');
    e2_post(Admin\Bookings::class, 'reply', ['subject' => 'Re: your request', 'message' => 'Does Tuesday suit?'], ['id' => (string) $b['id']]);
    same('replied', q_val('SELECT status FROM bookings WHERE id = ?', [(int) $b['id']]));
    same('Re: your request', $mail->sent[0]->subject);
    contains('Does Tuesday suit?', $mail->sent[0]->text);
    // Confirm: needs a date and time; sends the .ics.
    same('/admin/bookings/' . $b['id'] . '#confirm', e2_post(Admin\Bookings::class, 'confirm', ['start' => '2027-03-01', 'minutes' => '90'], ['id' => (string) $b['id']]));
    $start = (new DateTimeImmutable('now', site_tz()))->modify('+7 days')->setTime(10, 30);
    e2_post(Admin\Bookings::class, 'confirm', ['start' => $start->format('Y-m-d\TH:i'), 'minutes' => '90', 'message' => 'See you then.'], ['id' => (string) $b['id']]);
    $row = booking_find((int) $b['id']);
    same('confirmed', $row['status']);
    same($start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), $row['confirmed_start'], 'stored in UTC');
    $msg = end($mail->sent);
    same(1, count($msg->attachments));
    same('booking-' . strtolower($b['ref']) . '.ics', $msg->attachments[0]['name']);
    $ics = $msg->attachments[0]['content'];
    contains("BEGIN:VEVENT\r\n", $ics);
    contains('DTSTART:' . $start->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z'), $ics);
    contains('DTEND:' . $start->modify('+90 minutes')->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z'), $ics);
    contains('LOCATION:Main studio\, 1 High Street\, Town', $ics);
    contains('See you then.', $msg->text);
    // The .eml written by the file transport carries it as an attachment.
    $dir = sys_get_temp_dir() . '/gather-e2-mail-' . bin2hex(random_bytes(3));
    mailer(new Core\Mail\FileMailer($dir, 'no-reply@example.test', 'Gather'));
    booking_send(booking_find((int) $b['id']), 'confirmed', '', current_user());
    $eml = (string) file_get_contents((glob($dir . '/*.eml') ?: [''])[0]);
    contains('Content-Type: multipart/mixed', $eml);
    contains('Content-Disposition: attachment; filename="booking-' . strtolower($b['ref']) . '.ics"', $eml);
    contains('Content-Type: text/calendar; charset=utf-8; method=PUBLISH', $eml);
    array_map('unlink', glob($dir . '/*') ?: []);
    rmdir($dir);
    $mail = rec_mailer();
    e2_post(Admin\Bookings::class, 'complete', [], ['id' => (string) $b['id']]);
    same('completed', q_val('SELECT status FROM bookings WHERE id = ?', [(int) $b['id']]));
    ok(q_val('SELECT closed_at FROM bookings WHERE id = ?', [(int) $b['id']]) !== null, 'closed_at set');
    e2_post(Admin\Bookings::class, 'reopen', [], ['id' => (string) $b['id']]);
    same('replied', q_val('SELECT status FROM bookings WHERE id = ?', [(int) $b['id']]), 'reopened as answered');
    e2_post(Admin\Bookings::class, 'decline', ['message' => 'Fully booked.'], ['id' => (string) $b['id']]);
    same('declined', q_val('SELECT status FROM bookings WHERE id = ?', [(int) $b['id']]));
    contains('Fully booked.', end($mail->sent)->text);
    e2_post(Admin\Bookings::class, 'notes', ['notes' => 'Called back.'], ['id' => (string) $b['id']]);
    same('Called back.', q_val('SELECT notes FROM bookings WHERE id = ?', [(int) $b['id']]));
    same(['received', 'reply', 'confirmed', 'confirmed', 'completed', 'reopened', 'declined'], array_column(q_all('SELECT event_type FROM booking_events WHERE booking_id = ? ORDER BY id', [(int) $b['id']]), 'event_type'));
    $audit = array_column(q_all("SELECT action FROM audit_log WHERE item_type = 'booking' AND item_id = ? ORDER BY id", [(int) $b['id']]), 'action');
    same(['reply', 'confirm', 'complete', 'reopen', 'decline', 'update'], $audit);
    e2_post(Admin\Bookings::class, 'delete', [], ['id' => (string) $b['id']]);
    same(null, booking_find((int) $b['id']));
    same(0, (int) q_val('SELECT COUNT(*) FROM booking_events WHERE booking_id = ?', [(int) $b['id']]), 'history goes with it');
    same($sid, (int) q_val('SELECT id FROM services WHERE id = ?', [$sid]), 'the service stays');
    e_reset();
});

test('E2 bookings permission and CSRF: only super admins and admins with Bookings; tokens required', function (): void {
    e2_reset();
    [$v] = booking_validate(e2_booking_input());
    $b = booking_create($v);
    foreach ([fixture_admin('admin', ['content', 'communications']), fixture_member()] as $who) {
        act_as($who);
        throws(HttpException::class, fn () => e2_get(Admin\Bookings::class, 'index'));
        throws(HttpException::class, fn () => e2_get(Admin\Bookings::class, 'show', ['id' => (string) $b['id']]));
        throws(HttpException::class, fn () => e2_post(Admin\Bookings::class, 'delete', [], ['id' => (string) $b['id']]));
    }
    act_as(fixture_admin('admin', ['bookings']));
    throws(HttpException::class, fn () => e2_get(Admin\Bookings::class, 'settings'));
    request('POST', '/admin/bookings/' . $b['id'] . '/delete', ['_csrf' => 'forged']);
    throws(Throwable::class, fn () => Admin\Bookings::delete(['id' => (string) $b['id']]));
    ok(booking_find((int) $b['id']) !== null, 'not deleted without a token');
    act_as(null);
    request('POST', '/book', e2_guard() + e2_booking_input() + ['_csrf' => 'forged']);
    throws(Throwable::class, fn () => Site\Bookings::send([]));
    act_as(fixture_admin());
    contains('Delete requests this many months', e2_get(Admin\Bookings::class, 'settings', [], [], '/admin/settings/bookings'));
    e2_post(Admin\Bookings::class, 'saveSettings', ['retention_months' => '6']);
    same(6, booking_retention_months());
    e2_post(Admin\Bookings::class, 'saveSettings', ['retention_months' => '999']);
    same(6, booking_retention_months(), 'out of range refused');
    setting_set('bookings.retention_months', '24');
    e_reset();
});

test('E2 admin notices are batched (at most one email per admin every 15 minutes) and respect the switch', function (): void {
    e2_reset();
    q("DELETE FROM email_queue WHERE dedupe_key LIKE 'bookrep:%'");
    $on = fixture_admin('admin', ['bookings']);
    $off = fixture_admin('admin', ['bookings']);
    $other = fixture_admin('admin', ['content']);
    q('UPDATE users SET booking_emails = 0 WHERE id = ?', [$off]);
    $now = time();
    // Earlier requests (before these admins existed) should not flood them: every super admin also counts.
    [$v] = booking_validate(e2_booking_input());
    booking_create($v);
    booking_create($v);
    cron_booking_notices($now);
    $to = array_column(q_all("SELECT to_email FROM email_queue WHERE dedupe_key LIKE 'bookrep:%'"), 'to_email');
    $emailOf = static fn (int $id): string => (string) q_val('SELECT email FROM users WHERE id = ?', [$id]);
    ok(in_array($emailOf($on), $to, true), 'admin with the permission told');
    ok(!in_array($emailOf($off), $to, true), 'switched off');
    ok(!in_array($emailOf($other), $to, true), 'no permission');
    $q = q_one('SELECT * FROM email_queue WHERE to_email = ? AND dedupe_key LIKE ?', [$emailOf($on), 'bookrep:%']);
    contains('(2)', $q['subject'], 'one email listing both');
    booking_create($v);
    cron_booking_notices($now + 60);
    same(1, (int) q_val('SELECT COUNT(*) FROM email_queue WHERE to_email = ? AND dedupe_key LIKE ?', [$emailOf($on), 'bookrep:%']), 'not again within 15 minutes');
    cron_booking_notices($now + 16 * 60);
    same(2, (int) q_val('SELECT COUNT(*) FROM email_queue WHERE to_email = ? AND dedupe_key LIKE ?', [$emailOf($on), 'bookrep:%']), 'the next batch after 15 minutes');
    cron_booking_notices($now + 40 * 60);
    same(2, (int) q_val('SELECT COUNT(*) FROM email_queue WHERE to_email = ? AND dedupe_key LIKE ?', [$emailOf($on), 'bookrep:%']), 'nothing new, no email');
    act_as($on);
    e2_post(Admin\Bookings::class, 'preferences', ['booking_emails' => '']);
    same(0, (int) q_val('SELECT booking_emails FROM users WHERE id = ?', [$on]));
    same(3, bookings_new_count());
    e_reset();
});

test('E2 retention removes old requests by their end; CSV export neutralises formulas and is audited', function (): void {
    e2_reset();
    [$v] = booking_validate(e2_booking_input(['name' => '=HYPERLINK("http://x")', 'message' => '+SUM(A1)']));
    $old = booking_create($v);
    $recent = booking_create($v);
    $openOld = booking_create($v);
    $now = time();
    q("UPDATE bookings SET status = 'completed', closed_at = ?, updated_at = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', $now - 800 * 86400), gmdate('Y-m-d H:i:s', $now - 800 * 86400), (int) $old['id']]);
    q("UPDATE bookings SET status = 'completed', closed_at = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', $now - 30 * 86400), (int) $recent['id']]);
    q('UPDATE bookings SET updated_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', $now - 800 * 86400), (int) $openOld['id']]);
    contains('2 request(s) removed', cron_booking_retention($now));
    ok(booking_find((int) $recent['id']) !== null, 'recent kept');
    setting_set('bookings.retention_months', '0');
    same('kept (no limit)', cron_booking_retention($now));
    setting_set('bookings.retention_months', '24');
    $rows = bookings_csv_rows();
    same('Reference', $rows[0][0]);
    same("'=HYPERLINK(\"http://x\")", $rows[1][4]);
    same("'+SUM(A1)", $rows[1][8]);
    act_as(fixture_admin('admin', ['bookings']));
    $csv = e2_get(Admin\Bookings::class, 'csv', [], ['status' => 'completed'], '/admin/bookings.csv');
    contains($recent['ref'], $csv);
    same('export', q_val("SELECT action FROM audit_log WHERE item_type = 'bookings' ORDER BY id DESC LIMIT 1"));
    e_reset();
});

test('E2 queued emails keep their attachments for the retry', function (): void {
    $m = new Core\Mail\Message('a@example.test', 'A', 'S', 'T', null, null, [], null, [['name' => 'x.ics', 'type' => 'text/calendar; charset=utf-8', 'content' => "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n"]]);
    $back = mail_attachments_from_json(mail_attachments_json($m));
    same($m->attachments, $back);
    same([], mail_attachments_from_json(null));
    throws(InvalidArgumentException::class, fn () => new Core\Mail\Message('a@example.test', 'A', 'S', 'T', null, null, [], null, [['name' => '../evil.sh', 'type' => 'text/plain', 'content' => 'x']]));
    throws(InvalidArgumentException::class, fn () => new Core\Mail\Message('a@example.test', 'A', 'S', 'T', null, null, [], null, [['name' => 'big.txt', 'type' => 'text/plain', 'content' => str_repeat('x', 300 * 1024)]]));
});

// ---- Testimonials, logos, team -------------------------------------------------------------

test('E2 testimonials: publishing needs the permission tick; the section shows real entries; samples only in the preview', function (): void {
    e2_reset();
    $type = content_type('testimonials');
    [, $errors] = content_validate($type, ['quote' => 'Great.', 'name' => 'Sam', 'status' => 'published', 'permission' => '']);
    ok(isset($errors['permission']), 'no tick, no publishing');
    [, $errors] = content_validate($type, ['quote' => 'Great.', 'name' => 'Sam', 'status' => 'draft', 'permission' => '']);
    same([], $errors, 'a draft can wait for permission');
    fixture_content('testimonials', ['quote' => 'Real and allowed.', 'name' => 'Sam', 'status' => 'published', 'permission' => '1']);
    db_insert('testimonials', ['quote' => 'Demo quote.', 'name' => 'Demo', 'permission' => 1, 'is_sample' => 1, 'status' => 'published']);
    db_insert('testimonials', ['quote' => 'Migrated, no tick.', 'name' => 'Old', 'permission' => 0, 'is_sample' => 0, 'status' => 'published']);
    $render = static fn (array $ctx): string => Sections\Testimonials::render(Sections\Testimonials::defaults(), $ctx + ['heading_tag' => 'h2']);
    $public = $render([]);
    contains('Real and allowed.', $public);
    not_contains('Demo quote.', $public);
    not_contains('Migrated, no tick.', $public);
    $preview = $render(['preview' => true]);
    contains('Demo quote.', $preview);
    contains('Sample: hidden from visitors', $preview);
    q('DELETE FROM testimonials WHERE is_sample = 0');
    same('', trim($render([])), 'only samples: nothing for visitors');
    e_reset();
});

test('E2 migration 027: section quotes become entries (demo ones samples, others waiting for permission), once each', function (): void {
    q('DELETE FROM testimonials');
    $mig = require BASE . '/migrations/027_testimonials_content.php';
    $footer = setting('site.footer_about', '');
    setting_set('site.footer_about', 'A real association.');
    $pid = db_insert('pages', ['title' => 'T', 'slug' => 'mig-027-' . bin2hex(random_bytes(3)), 'body' => '', 'status' => 'published', 'sections' => json_encode([
        ['id' => 'a', 'type' => 'testimonials', 'settings' => ['items' => [
            ['quote' => 'Professional, warm and always ready to help. Working with the association is a pleasure.', 'name' => 'Default'],
            ['quote' => 'Our own words.', 'name' => 'Real Person', 'role' => 'Member', 'rating' => '5'],
            ['quote' => 'Our own words.', 'name' => 'Real Person'],
        ]]],
    ])]);
    $mig(db());
    $rows = q_all('SELECT quote, name, role, rating, permission, is_sample, status FROM testimonials ORDER BY sort');
    same(2, count($rows), 'deduplicated');
    same(['1', '1'], [(string) $rows[0]['permission'], (string) $rows[0]['is_sample']], 'the old default quote is a sample');
    same(['0', '0', 'Member', '5'], [(string) $rows[1]['permission'], (string) $rows[1]['is_sample'], $rows[1]['role'], (string) $rows[1]['rating']], 'a real quote waits for permission');
    q('DELETE FROM pages WHERE id = ?', [$pid]);
    q('DELETE FROM testimonials');
    setting_set('site.footer_about', $footer);
});

test('E2 Logos section shows nothing until the permission box is ticked', function (): void {
    $s = array_merge(Sections\Logos::defaults(), ['heading' => 'Our partners', 'items' => [['name' => 'Acme Ltd', 'media_id' => null, 'url' => '', 'icon' => '']]]);
    same(false, $s['permission'], 'off by default');
    same('', trim(Sections\Logos::render($s, ['heading_tag' => 'h2'])));
    contains('blk-empty', Sections\Logos::render($s, ['heading_tag' => 'h2', 'preview' => true]));
    $s['permission'] = true;
    contains('Acme Ltd', Sections\Logos::render($s, ['heading_tag' => 'h2']));
});

test('E2 migration 028: Logos are ticked on demo sites only, and idempotently', function (): void {
    $mig = require BASE . '/migrations/028_demo_logos_permission.php';
    $footer = setting('site.footer_about', '');
    $sections = json_encode([
        ['id' => 'l', 'type' => 'logos', 'settings' => ['heading' => 'Partners', 'items' => []]],
        ['id' => 't', 'type' => 'text', 'settings' => ['body' => 'Hello']],
    ]);
    $pid = db_insert('pages', ['title' => 'T', 'slug' => 'mig-028-' . bin2hex(random_bytes(3)), 'body' => '', 'status' => 'published', 'sections' => $sections]);
    $read = static fn (): array => json_decode((string) q('SELECT sections FROM pages WHERE id = ?', [$pid])->fetchColumn(), true);

    setting_set('site.footer_about', 'A real association.');
    $mig(db());
    same(false, isset($read()[0]['settings']['permission']), 'a real site is left alone');

    setting_set('site.footer_about', 'Harbourside (Demo content, made up).');
    $mig(db());
    $mig(db());
    $after = $read();
    same(true, $after[0]['settings']['permission'], 'demo logos ticked');
    same(['type' => 'text', 'body' => 'Hello'], ['type' => $after[1]['type'], 'body' => $after[1]['settings']['body']], 'other sections untouched');
    q('DELETE FROM pages WHERE id = ?', [$pid]);
    setting_set('site.footer_about', $footer);
});

test('E2 team: services checklist on the leader form only while services are on', function (): void {
    e2_reset();
    e2_service(['name' => 'Consultation']);
    act_as(fixture_admin());
    $html = e2_get(Admin\Content::class, 'create', ['type' => 'leaders'], [], '/admin/leaders/new');
    contains('name="services[]"', $html);
    contains('Consultation', $html);
    contains('name="services_present"', $html);
    e_reset();
    $html = e2_get(Admin\Content::class, 'create', ['type' => 'leaders'], [], '/admin/leaders/new');
    not_contains('name="services[]"', $html);
});

test('E2 booking emails are editable templates in their own group', function (): void {
    $defs = email_template_defs();
    foreach (['booking_received', 'booking_reply', 'booking_confirmed', 'booking_declined', 'booking_new_admin'] as $k) {
        same('Bookings', $defs[$k]['group'] ?? null, $k);
    }
    $parts = email_template_render('booking_confirmed', ['first_name' => 'Priya', 'service' => 'Lawn', 'when' => 'Monday', 'duration' => '1 hr', 'location' => 'Studio', 'message' => '', 'ref' => 'BK-AAAAAA', 'sender' => 'Ann']);
    contains('Booking confirmed: Lawn, Monday', $parts['subject']);
});
