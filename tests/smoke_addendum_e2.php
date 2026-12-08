<?php
declare(strict_types=1);

// Addendum E2 smoke checks through php -S: services, price list and hours
// sections, the LocalBusiness data, the booking form (no JavaScript, PRG),
// the bookings inbox with a confirmation carrying an .ics file, the CSV
// export, the opening hours screens and the 404s while the features are off.
// Included by tests/smoke.php after smoke_addendum_d.php (uses Browser,
// check(), $admin (super admin), $visitor, $base, guard_tokens(), status_is()).

$e2Features = setting_fresh('features');
setting_set('features', ['services' => true, 'bookings' => true] + (is_array($e2Features) ? $e2Features : []));
$e2Svc = db_insert('services', ['name' => 'Smoke garden visit', 'slug' => 'smoke-garden-visit', 'summary' => 'A visit to plan your garden.', 'category' => 'Design',
    'price_type' => 'fixed', 'price_minor' => 9500, 'duration_minutes' => 90, 'bookable' => 1, 'status' => 'published']);
$e2Loc = db_insert('business_locations', ['name' => 'Smoke studio', 'address' => '1 Smoke Lane', 'phone' => '01632 960999', 'map_url' => 'https://maps.example.test/smoke']);
foreach ([1, 2, 3, 4, 5, 6, 7] as $wd) {
    db_insert('opening_hours', ['location_id' => $e2Loc, 'weekday' => $wd, 'opens' => '00:00:00', 'closes' => '23:59:00']);
}

$h = $visitor->get('/services');
check('E2: /services lists published services with price, duration and a Book link', $h['status'] === 200 && str_contains($h['body'], 'Smoke garden visit')
    && str_contains($h['body'], money(9500, site_currency())) && str_contains($h['body'], '1 hr 30 min') && str_contains($h['body'], 'href="/book?service=smoke-garden-visit"'));
check('E2: … with the LocalBusiness data for search engines', str_contains($h['body'], '<script type="application/ld+json">') && str_contains($h['body'], '"@type":"LocalBusiness"')
    && str_contains($h['body'], 'OpeningHoursSpecification'));
status_is($visitor, '/services/smoke-garden-visit', 200, 'Ask to book');
status_is($visitor, '/services/no-such-service', 404);
check('E2: services are in the sitemap', str_contains($visitor->get('/sitemap.xml')['body'], '/services/smoke-garden-visit'));

// The three sections on a page.
$e2Page = db_insert('pages', ['title' => 'Smoke prices', 'slug' => 'smoke-prices', 'body' => '', 'status' => 'published', 'visibility' => 'public', 'sections' => builder_encode([
    builder_make('services', ['heading' => 'What we do']), builder_make('price_list', ['heading' => 'Prices']), builder_make('hours', ['heading' => 'Opening hours']),
])]);
$h = $visitor->get('/smoke-prices');
check('E2: Services, Price list and Hours sections render, with "Open now"', $h['status'] === 200 && str_contains($h['body'], 'svc-card') && str_contains($h['body'], 'class="price-row"')
    && str_contains($h['body'], 'Open now') && str_contains($h['body'], 'href="https://maps.example.test/smoke"') && str_contains($h['body'], '"@type":"LocalBusiness"'));

// The booking form without JavaScript.
$book = new Browser($base);
$h = $book->get('/book?service=smoke-garden-visit');
check('E2: /book preselects the service and has the guard fields', $h['status'] === 200 && str_contains($h['body'], '<option value="smoke-garden-visit" selected>') && str_contains($h['body'], 'name="form_ts"'));
$fields = ['kind' => 'booking', 'service' => 'smoke-garden-visit', 'name' => 'Sid Smoke', 'email' => 'sid.smoke@example.test', 'phone' => '', 'message' => 'Hello',
    'date_1' => (new DateTimeImmutable('now', site_tz()))->modify('+4 days')->format('Y-m-d'), 'time_1' => 'morning', 'consent' => '1', 'send_copy' => '1'];
$r = $book->post('/book', ['consent' => ''] + guard_tokens($book, '/book') + $fields);
check('E2: a request sent too fast or without consent goes back to the form (303)', $r['status'] === 303 && str_starts_with($r['location'], '/book'));
$tokens = guard_tokens($book, '/book');
sleep(FORM_MIN_SECONDS + 1);
$mailBefore = count(glob(BASE . '/storage/mail/*.eml') ?: []);
$r = $book->post('/book', $tokens + $fields);
$e2Ref = (string) q_val("SELECT ref FROM bookings WHERE email = 'sid.smoke@example.test'");
check('E2: a valid request is stored and redirects to the thank-you (PRG 303)', $r['status'] === 303 && $r['location'] === '/book?sent=1' && $e2Ref !== '');
check('E2: … which shows the reference', str_contains($book->get('/book?sent=1')['body'], $e2Ref));
check('E2: … and the opt-in copy was emailed', count(glob(BASE . '/storage/mail/*.eml') ?: []) === $mailBefore + 1 && last_mail_link('/' . preg_quote($e2Ref, '/') . '/') !== '');
$r = $book->post('/book', $fields + ['_csrf' => 'forged']);
check('E2: a POST without the CSRF token is refused (419)', $r['status'] === 419);

// The inbox.
$e2Id = (int) q_val('SELECT id FROM bookings WHERE ref = ?', [$e2Ref]);
$h = $admin->get('/admin/bookings');
check('E2: the bookings inbox lists the new request; the bell counts it', $h['status'] === 200 && str_contains($h['body'], 'Sid Smoke') && str_contains($h['body'], $e2Ref)
    && (bool) preg_match('/booking requests? to answer/', $h['body']));
status_is($admin, '/admin/bookings/' . $e2Id, 200, 'Confirm a time');
$start = (new DateTimeImmutable('now', site_tz()))->modify('+6 days')->setTime(14, 0);
$mailBefore = count(glob(BASE . '/storage/mail/*.eml') ?: []);
$r = $admin->submit('/admin/bookings/' . $e2Id, '/admin/bookings/' . $e2Id . '/confirm', ['start' => $start->format('Y-m-d\TH:i'), 'minutes' => '90', 'message' => 'See you.']);
$files = glob(BASE . '/storage/mail/*.eml') ?: [];
rsort($files);
$eml = $files ? (string) file_get_contents($files[0]) : '';
check('E2: confirming redirects (303), marks it confirmed and emails a calendar file', $r['status'] === 303 && q_val('SELECT status FROM bookings WHERE id = ?', [$e2Id]) === 'confirmed'
    && count($files) === $mailBefore + 1 && str_contains($eml, 'Content-Type: text/calendar') && str_contains($eml, 'filename="booking-' . strtolower($e2Ref) . '.ics"'));
check('E2: … and is audited', (int) q_val("SELECT COUNT(*) FROM audit_log WHERE item_type = 'booking' AND item_id = ? AND action = 'confirm'", [$e2Id]) === 1);
$r = $admin->get('/admin/bookings.csv');
check('E2: CSV export', $r['status'] === 200 && str_contains($r['type'], 'text/csv') && str_contains($r['body'], $e2Ref));
status_is($admin, '/admin/hours', 200, 'Smoke studio');
status_is($admin, '/admin/hours/' . $e2Loc, 200, 'Holidays and special hours');
status_is($admin, '/admin/settings/bookings', 200, 'Delete requests this many months');
status_is($admin, '/admin/testimonials', 200, 'Testimonials');
$r = $admin->submit('/admin/hours/' . $e2Loc, '/admin/hours/' . $e2Loc . '/exceptions', ['start_date' => (new DateTimeImmutable('now', site_tz()))->format('Y-m-d'), 'end_date' => '', 'label' => 'Smoke day', 'closed' => '1']);
check('E2: a holiday today closes the location ("Closed")', $r['status'] === 303 && str_contains($visitor->get('/smoke-prices')['body'], 'Smoke day') && !str_contains($visitor->get('/smoke-prices')['body'], 'Open now'));
create_user('content-only.e2@example.test', 'content-only-password', 'admin', 'Content Only', 'active', ['content']);
$contentOnly = login_as($base, 'content-only.e2@example.test', 'content-only-password');
check('E2: an admin without the bookings permission gets 403 on the inbox, but can edit hours', $contentOnly->get('/admin/bookings')['status'] === 403 && $contentOnly->get('/admin/hours')['status'] === 200);

// Off again: 404 everywhere, and the header falls back.
setting_set('features', ['services' => false, 'bookings' => false] + (is_array($e2Features) ? $e2Features : []));
check('E2: with the features off, services, the form and the inbox answer 404', $visitor->get('/services')['status'] === 404 && $visitor->get('/book')['status'] === 404
    && $admin->get('/admin/bookings')['status'] === 404 && $admin->get('/admin/hours')['status'] === 404);
check('E2: … and the sections and LocalBusiness data disappear', !str_contains($visitor->get('/smoke-prices')['body'], 'svc-card') && !str_contains($visitor->get('/')['body'], 'application/ld+json'));
setting_set('features', $e2Features);
q('DELETE FROM pages WHERE id = ?', [$e2Page]);
q('DELETE FROM bookings WHERE id = ?', [$e2Id]);
q('DELETE FROM business_locations WHERE id = ?', [$e2Loc]);
q('DELETE FROM services WHERE id = ?', [$e2Svc]);
