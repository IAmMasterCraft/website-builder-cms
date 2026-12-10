<?php
declare(strict_types=1);

// Addendum G stage 4 smoke checks through php -S: G6 "Choose your country"
// (Design setting, cookie attributes, PRG, ordering, clearing, never a gate,
// works without JavaScript because it is a plain form), G7 the public member
// check (off by default, opt-in, same answer for unknown and not opted in,
// CSRF, 422, rate limit 429) and the G8 demo chapters. Included by
// tests/smoke.php (uses Browser, check(), status_is(), $admin, $visitor,
// $base) before E5 removes the demo.

// ---- G8: the charity demo's chapters ------------------------------------------
status_is($visitor, '/chapters', 200, 'Harbourside Ireland');
check('G8: the demo has two national chapters and Cork Harbour', (int) q_val("SELECT COUNT(*) FROM branches WHERE level = 'national'") >= 2
    && str_contains($visitor->last['body'], '/chapters/cork-harbour'));
status_is($visitor, '/chapters/cork-harbour', 200, 'A local branch in');
check('G8: Cork Harbour shows its tagged post and event', str_contains($visitor->last['body'], 'Letter from Cork Harbour') && str_contains($visitor->last['body'], 'Twin-town harbour walk'));
status_is($visitor, '/chapters/harbourside-ireland', 200, 'Coordinator’s desk');

// ---- G6: choose your country ----------------------------------------------------
check('G6: off by default, no chooser in the header', !str_contains($visitor->get('/')['body'], 'data-country-pick'));
$r = $visitor->submit('/contact', '/country', ['country' => 'IE', 'back' => '/news']);
check('G6: /country answers 404 while the chooser is off', $r['status'] === 404);
$r = $admin->post('/admin/design/country', ['country_chooser' => '1']);
check('G6: the Design switch needs the CSRF token (419)', $r['status'] === 419);
$r = $admin->submit('/admin/design', '/admin/design/country', ['country_chooser' => '1']);
check('G6: switching it on redirects (303)', $r['status'] === 303 && str_ends_with($r['location'], '/admin/design#country'));
$home = $visitor->get('/')['body'];
check('G6: the header has a labelled country select in a form', str_contains($home, '<label for="hdr-country">Choose your country</label>') && str_contains($home, '<option value="IE">Ireland</option>')
    && str_contains($home, 'action="/country"'));
check('G6: never a gate: the home page is complete with no choice made', str_contains($home, '<main') && str_contains($home, 'site-footer'));
$r = $visitor->post('/country', ['country' => 'IE', 'back' => '/news']);
check('G6: choosing needs the CSRF token (419)', $r['status'] === 419);
$r = $visitor->submit('/', '/country', ['country' => 'IE', 'back' => '/news']);
check('G6: choosing a country redirects back (303 PRG)', $r['status'] === 303 && str_ends_with($r['location'], '/news'));
check('G6: the cookie is first-party, HttpOnly, SameSite=Lax, a year, the code only',
    (bool) preg_match('/^Set-Cookie: gather_country=IE; expires=[^;]+; Max-Age=31536000; path=\/; HttpOnly; SameSite=Lax/mi', $r['headers']));
$news = $visitor->get('/news')['body'];
$cork = strpos($news, 'Letter from Cork Harbour');
$fest = strpos($news, 'Harbour festival returns this summer');
check('G6: /news puts Ireland\'s post first and still lists the rest', $cork !== false && $fest !== false && $cork < $fest && str_contains($news, 'Posts from Ireland come first.'));
$events = $visitor->get('/events')['body'];
$walk = strpos($events, 'Twin-town harbour walk');
$clean = strpos($events, 'Park and beach clean-up morning');
check('G6: /events puts Ireland\'s event first and still lists the rest', $walk !== false && $clean !== false && $walk < $clean);
check('G6: the header shows the choice', str_contains($visitor->get('/')['body'], '(now Ireland)'));
$r = $visitor->submit('/news', '/country', ['clear' => '1', 'back' => '/news']);
check('G6: clearing deletes the cookie and redirects (303)', $r['status'] === 303 && (bool) preg_match('/^Set-Cookie: gather_country=deleted;/mi', $r['headers']));
$news = $visitor->get('/news')['body'];
check('G6: after clearing, /news is in date order again', strpos($news, 'Harbour festival returns this summer') < strpos($news, 'Letter from Cork Harbour') && !str_contains($news, 'Posts from Ireland come first.'));
$r = $visitor->submit('/', '/country', ['country' => 'IE', 'back' => 'https://evil.example/']);
check('G6: an off-site return address goes home instead', $r['status'] === 303 && !str_contains($r['location'], 'evil'));
$visitor->submit('/', '/country', ['clear' => '1', 'back' => '/']);
$admin->submit('/admin/design', '/admin/design/country', []);

// ---- G7: the public member check ---------------------------------------------------
status_is($visitor, '/verify', 404);
$gMs = member_settings();
$gOrigin = geo_origin_settings();
$gFields = ['public_check' => '1', 'origin_enabled' => $gOrigin['enabled'] ? '1' : '', 'newsletter_default' => $gMs['newsletter_default'] ? '1' : '',
    'genders' => implode("\n", $gMs['genders']), 'types' => implode("\n", $gMs['types']),
    'card_location_1' => $gMs['card_locations'][0] ?? '', 'card_location_2' => $gMs['card_locations'][1] ?? ''];
foreach (['prefix', 'group_prefix', 'number_format', 'card_months', 'free_first_n', 'terms_url', 'signatory'] as $k) {
    $gFields[$k] = (string) $gMs[$k];
}
foreach (['levels', 'required', 'country', 'country_label', 'l1_label', 'l2_label', 'legend'] as $k) {
    $gFields['origin_' . $k] = (string) $gOrigin[$k];
}
$r = $admin->submit('/admin/settings/membership', '/admin/settings/membership', $gFields);
settings_all([]);
check('G7: the membership setting switches the check on (303)', $r['status'] === 303 && member_settings()['public_check'] === true);
status_is($visitor, '/verify', 200, '<label for="mc-number">Member number</label>');
$amara = q_one("SELECT m.member_number, b.name AS chapter FROM members m LEFT JOIN branches b ON b.id = m.chapter_id WHERE m.first_name = 'Amara'");
$tom = q_one("SELECT member_number FROM members WHERE first_name = 'Tom'");
q("DELETE FROM rate_hits WHERE bucket LIKE 'member-check:%'");
$r = $visitor->post('/verify', ['number' => (string) $amara['member_number']]);
check('G7: the check needs the CSRF token (419)', $r['status'] === 419);
$r = $visitor->submit('/verify', '/verify', ['number' => strtolower((string) $amara['member_number'])]);
$shown = $visitor->get('/verify')['body'];
check('G7: an opted-in member: name, current, chapter (PRG)', $r['status'] === 303 && str_contains($shown, 'Amara Okafor') && str_contains($shown, 'Current') && ($amara['chapter'] === null || str_contains($shown, e((string) $amara['chapter']))));
$visitor->submit('/verify', '/verify', ['number' => (string) $tom['member_number']]);
$notOpted = str_replace((string) $tom['member_number'], 'N', preg_replace('/value="[a-f0-9]{64}"/', '', $visitor->get('/verify')['body']));
$visitor->submit('/verify', '/verify', ['number' => 'HCA-00-9999']);
$unknown = str_replace('HCA-00-9999', 'N', preg_replace('/value="[a-f0-9]{64}"/', '', $visitor->get('/verify')['body']));
check('G7: unknown and not-opted-in numbers get the identical page', $notOpted === $unknown && str_contains($unknown, 'No public record') && !str_contains($unknown, 'Tom Brennan'));
$r = $visitor->submit('/verify', '/verify', ['number' => '']);
check('G7: an empty number is refused (422)', $r['status'] === 422 && str_contains($r['body'], 'Enter a member number'));
for ($i = 0; $i < 10; $i++) {
    $r = $visitor->submit('/verify', '/verify', ['number' => 'HCA-00-' . $i]);
}
check('G7: the 11th check within the hour is refused (429), with no result', $r['status'] === 429 && str_contains($r['body'], 'Too many checks') && !str_contains($r['body'], 'No public record'));
q("DELETE FROM rate_hits WHERE bucket LIKE 'member-check:%'");
check('G7: card checks still need the QR code: /verify/{number}/{wrong code} is not valid', $visitor->get('/verify/' . rawurlencode((string) $amara['member_number']) . '/abcdef123')['status'] === 404);
