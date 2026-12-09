<?php
declare(strict_types=1);

// Addendum G stage 1 smoke checks through php -S: chapters replace branches
// (old address redirects), chapter pages, the chapter contact form (CSRF,
// form guard, sent to the chapter's own address), the admin chapter form with
// its place, and the chapter settings screen. Included by tests/smoke.php
// (uses Browser, check(), status_is(), $admin, $visitor, $base) before E5
// removes the demo.

$r = $visitor->get('/branches');
check('G: /branches redirects permanently to /chapters', $r['status'] === 301 && str_ends_with($r['location'], '/chapters'));
status_is($visitor, '/chapters', 200, 'id="north-shore"');
status_is($visitor, '/chapters/north-shore', 200, 'Contact this branch');
check('G: a chapter page offers "Join this branch"', str_contains($visitor->last['body'], 'href="/join"'));
status_is($visitor, '/chapters/no-such-chapter', 404);
status_is($visitor, '/chapters?q=river', 200, 'Riverside');
check('G: the sitemap lists chapter pages', str_contains($visitor->get('/sitemap.xml')['body'], '/chapters/north-shore'));

// Admin: give North Shore a place (England) and make it the UK's national chapter.
$gNorth = (int) q_val("SELECT id FROM branches WHERE slug = 'north-shore'");
status_is($admin, '/admin/branches/' . $gNorth . '/edit', 200, 'name="place_country"');
$r = $admin->submit('/admin/branches/' . $gNorth . '/edit', '/admin/branches/' . $gNorth, ['name' => 'North Shore', 'slug' => 'north-shore', 'level' => 'national',
    'place_country' => 'GB', 'place_state' => 'ENG', 'email' => 'northshore@example.org', 'status' => 'published', 'sort' => '1']);
check('G: a national chapter with a state is refused (422)', $r['status'] === 422 && str_contains($r['body'], 'covers a whole country'));
$r = $admin->submit('/admin/branches/' . $gNorth . '/edit', '/admin/branches/' . $gNorth, ['name' => 'North Shore', 'slug' => 'north-shore', 'level' => 'national',
    'place_country' => 'GB', 'email' => 'northshore@example.org', 'status' => 'published', 'sort' => '1']);
settings_all([]);
check('G: saving a chapter with a place redirects (303), audits and asks for a members’ recalculation', $r['status'] === 303
    && q_val('SELECT country_code FROM branches WHERE id = ?', [$gNorth]) === 'GB'
    && (int) q_val("SELECT COUNT(*) FROM audit_log WHERE item_type = 'branch' AND item_id = ?", [$gNorth]) >= 1
    && chapters_recalc_pending());
check('G: the chapter page shows its place', str_contains($visitor->get('/chapters/north-shore')['body'], 'United Kingdom'));
check('G: … and Join opens the form with the country chosen', str_contains($visitor->last['body'], 'href="/join?country=GB"'));

// The chapter contact form: CSRF, then a real message to the chapter's address only.
$r = $visitor->post('/contact', ['name' => 'X', 'email' => 'x@example.test', 'message' => 'Hi', 'chapter' => (string) $gNorth]);
check('G: the chapter contact form needs the CSRF token (419)', $r['status'] === 419);
q("DELETE FROM rate_hits WHERE bucket LIKE 'form:contact:%'");
$token = $visitor->csrf('/chapters/north-shore');
$ts = preg_match('/name="form_ts" value="([^"]+)"/', $visitor->last['body'], $m) ? html_entity_decode($m[1]) : '';
sleep(3);
$before = glob(BASE . '/storage/mail/*.eml') ?: [];
$r = $visitor->post('/contact', ['_csrf' => $token, 'form_ts' => $ts, 'website_url' => '', 'name' => 'Gina Chapter', 'email' => 'gina@example.test',
    'message' => 'Hello North Shore', 'return' => '/chapters/north-shore', 'chapter' => (string) $gNorth, 'to' => 'someone-else@example.test']);
$new = array_values(array_diff(glob(BASE . '/storage/mail/*.eml') ?: [], $before));
$text = $new ? quoted_printable_decode((string) file_get_contents($new[0])) : '';
check('G: the message is stored with its chapter and emailed to the chapter only', $r['status'] === 303 && $r['location'] === '/chapters/north-shore#cf-name'
    && (string) q_val("SELECT chapter_id FROM contact_messages WHERE email = 'gina@example.test'") === (string) $gNorth
    && count($new) === 1 && (bool) preg_match('/^To: .*northshore@example\.org/m', $text) && !str_contains($text, 'someone-else@example.test'));
check('G: thank-you message on the chapter page', str_contains($visitor->get('/chapters/north-shore')['body'], 'your message has been sent'));

// Settings: the owner's word, then back.
status_is($admin, '/admin/settings/chapters', 200, 'What the website calls them');
$r = $admin->post('/admin/settings/chapters', ['word' => 'chapters']);
check('G: chapter settings need the CSRF token (419)', $r['status'] === 419);
$r = $admin->submit('/admin/settings/chapters', '/admin/settings/chapters', ['word' => 'chapters', 'member_count' => '1']);
settings_all([]);
check('G: the owner switches the word to Chapters (303)', $r['status'] === 303 && chapter_settings()['word'] === 'chapters');
status_is($visitor, '/chapters', 200, '>Chapters</span></h1>');
check('G: … and the chapter page counts members', str_contains($visitor->get('/chapters/north-shore')['body'], '<strong>Members</strong>'));
$admin->submit('/admin/settings/chapters', '/admin/settings/chapters', ['word' => 'branches']);
$r = $admin->submit('/admin/settings/chapters', '/admin/settings/chapters/recalculate', []);
check('G: Recalculate now is a POST that redirects (303)', $r['status'] === 303);
settings_all([]);
