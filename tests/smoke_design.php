<?php
declare(strict_types=1);

// Addendum A6 smoke checks (design system): new sections on the demo pages,
// hero preload and overlay header, icon sprite and fonts, focal points,
// builder validation of the new sections, footer call to action, strict CSP.
// Included by tests/smoke.php after smoke_addendum.php.

// ---- Public pages ------------------------------------------------------------------
$homeId = (int) setting('home.page_id');
$homePage = q_one('SELECT * FROM pages WHERE id = ?', [$homeId]);
builder_publish($homeId, (int) $homePage['revision'], null); // publish whatever the builder checks left as a draft
$r = (new Browser($base))->get('/');
$h = $r['body'];
check('A6: home opens with a full-height photo hero and a transparent header over it', str_contains($h, 'hero-full') && str_contains($h, 'data-hero-stage') && str_contains($h, 'site-header sticky is-overlay'));
check('A6: the first hero photo and the two fonts are preloaded', (bool) preg_match('/<link rel="preload" as="image" imagesrcset="[^"]+400w/', $h) && substr_count($h, 'as="font" type="font/woff2" crossorigin') === 2);
// E5: the charity starter home has nine sections; the split metrics, about band, process and showcase are no longer on it.
foreach (['blk-stats', 'blk-logos', 'blk-features', 'blk-upcoming-events', 'blk-latest-posts', 'blk-gallery', 'blk-cta'] as $cls) {
    check("A6: demo home shows $cls", str_contains($h, $cls));
}
check('A6: hero slider controls and floating card are rendered (E5: no invented proof count, so no avatar stack)', str_contains($h, 'class="hero-dots"') && !str_contains($h, 'avatar-stack') && str_contains($h, 'class="hero-float"'));
check('A6: feature cards reveal on scroll', str_contains($h, 'reveal-card'));
check('A6: stats band uses icon tiles; counters count up from their text', str_contains($h, 'stats is-band') && str_contains($h, 'class="icon-tile"') && str_contains($h, 'data-count'));
check('A6: logo marquee duplicates its track for screen readers only once', substr_count($h, 'class="marquee-track"') === 2 && str_contains($h, 'aria-hidden="true" inert'));
// E2: the demo's quotes are sample testimonials, never shown to visitors; real ones with permission are.
check('E2: the demo home hides its sample testimonials from visitors', !str_contains($h, 'blk-testimonials') && !str_contains($h, 'Sample: hidden from visitors'));
$realQuotes = [db_insert('testimonials', ['quote' => 'A real quote for the smoke test.', 'name' => 'Real One', 'permission' => 1, 'status' => 'published']),
    db_insert('testimonials', ['quote' => 'Another real quote.', 'name' => 'Real Two', 'permission' => 1, 'status' => 'published'])];
$h2 = (new Browser($base))->get('/')['body'];
check('A6/E2: with real testimonials the home shows the slider (and still no samples)', str_contains($h2, 'blk-testimonials') && str_contains($h2, 'data-carousel') && str_contains($h2, 'A real quote for the smoke test.') && !str_contains($h2, 'Sample: hidden'));
q('DELETE FROM testimonials WHERE id IN (?, ?)', $realQuotes);
check('A6: rich footer (columns, bottom bar with back-to-top)', str_contains($h, 'class="footer-grid"') && str_contains($h, 'data-to-top'));
check('A6: no inline style attributes or inline scripts in the page', !preg_match('/\sstyle="/', $h) && !preg_match('#<script(?![^>]*\bsrc=)(?![^>]*application/(ld\+)?json)[^>]*>#', $h));
check('A6: strict CSP kept (no unsafe-inline)', str_contains($r['headers'], 'Content-Security-Policy') && !str_contains($r['headers'], 'unsafe-inline'));
check('A6: photos carry focal point classes', (bool) preg_match('/class="[^"]*fx-\d+ fy-\d+/', $h));
$mem = (new Browser($base))->get('/membership')['body'];
check('A6: membership page has tiers with a featured dark card and an FAQ', str_contains($mem, 'blk-tiers') && str_contains($mem, 'tier is-featured') && str_contains($mem, 'class="faq-body"'));
status_is($visitor, '/events', 200, 'event-card');
$r = $admin->submit('/admin/events', '/admin/events/introduction', ['introduction' => 'Come and see what is on.']);
check('the owner can change the introduction of the events page', $r['status'] === 303 && str_contains($visitor->get('/events')['body'], '<p>Come and see what is on.</p>'));
$r = $admin->submit('/admin/events', '/admin/events/introduction', ['introduction' => '']);
check('and empty it', $r['status'] === 303 && !str_contains($visitor->get('/events')['body'], 'Come and see what is on.') && !str_contains($visitor->get('/events')['body'], e(list_intro_defaults()['events'][1])));
status_is($visitor, '/gallery', 200, 'album-tile');
status_is($visitor, '/leaders', 200, 'person-card');
status_is($visitor, '/login', 200, 'auth-wrap');

// ---- Assets ---------------------------------------------------------------------------
$sprite = $visitor->get('/assets/img/icons.svg')['body'];
check('A6: Lucide sprite has the old names and the new icons', str_contains($sprite, 'Lucide v1.61.0') && str_contains($sprite, 'id="pin"') && str_contains($sprite, 'id="hand-heart"') && str_contains($sprite, 'id="whatsapp"'));
status_is($visitor, '/assets/img/LICENSE-lucide.txt', 200, 'ISC License');
foreach (['bricolage-grotesque', 'instrument-sans', 'newsreader'] as $font) {
    status_is($visitor, "/assets/fonts/$font-wght-normal.woff2", 200);
    status_is($visitor, "/assets/fonts/LICENSE-$font.txt", 200, 'License');
}
$civicHome = $visitor->get('/')['body'];
preg_match_all('/rel="preload" href="([^"]+\.woff2)"/', $civicHome, $pre);
check('E4: the home page preloads only the active theme fonts (heading and body)', count($pre[1]) >= 1 && count($pre[1]) <= 2);
$civicCss = $visitor->get('/theme.css')['body'];
check('E4: the site stylesheet declares only the active design faces', substr_count($civicCss, '@font-face') <= 4 && !str_contains($civicCss, 'Bungee'));
status_is($admin, '/theme-preview/riso.webp', 200);
status_is($visitor, '/theme-preview/nope.webp', 404);

// ---- E1 feature switches and E4 gallery over HTTP ---------------------------------------
$fields = [];
foreach (array_keys(array_filter(feature_registry(), static fn (array $f): bool => $f['built'])) as $i => $k) {
    if ($k !== 'events') {
        $fields["features[$i]"] = $k;
    }
}
status_is($admin, '/admin/settings/features', 200, 'Site kind and features');
$r = $admin->submit('/admin/settings/features', '/admin/settings/features', $fields);
check('E1: saving the feature switches redirects (303)', $r['status'] === 303 && $r['location'] === '/admin/settings/features');
check('E1: a switched-off feature answers 404 to visitors and staff', $visitor->get('/events')['status'] === 404 && $admin->get('/admin/events')['status'] === 404 && $visitor->get('/events.ics')['status'] === 404);
$home = $visitor->get('/')['body'];
check('E1: and leaves the site menus', !str_contains($home, 'href="/events"'), (string) (preg_match('/.{160}href="\/events".{40}/s', $home, $m) ? $m[0] : ''));
$dash = $admin->get('/admin')['body'];
check('E1: and the admin sidebar and dashboard', !str_contains($dash, 'href="/admin/events'), (string) (preg_match('/.{160}href="\/admin\/events.{40}/s', $dash, $m) ? $m[0] : ''));
check('E1: and the sitemap', !str_contains($visitor->get('/sitemap.xml')['body'], '/events'));
check('E1: the audit log records the switch', (int) q_val("SELECT COUNT(*) FROM audit_log WHERE summary LIKE 'features off: events%' OR summary LIKE 'features%off: events%'") >= 1);
$r = $admin->submit('/admin/settings/features', '/admin/settings/features', ['reset' => '1']);
check('E1: reset to the kind defaults brings the feature back', $r['status'] === 303 && $visitor->get('/events')['status'] === 200);
$r = $admin->submit('/admin/design', '/admin/design/apply', ['theme' => 'riso']);
check('E4: one-click apply from the gallery', $r['status'] === 303 && str_contains($visitor->get('/')['body'], 't=riso'));
check('E4: the Design screen then offers Revert', str_contains($admin->get('/admin/design')['body'], 'Revert to the previous Civic theme'));
$r = $admin->submit('/admin/design', '/admin/design/revert', []);
check('E4: Revert brings the previous theme back', $r['status'] === 303 && str_contains($visitor->get('/')['body'], 't=civic'));
$try = $admin->get('/admin/design?try=darkroom&genre=atmospheric')['body'];
check('E4: trying a theme previews it on the site without applying it', str_contains($try, 'src="/?theme_preview=darkroom"') && str_contains($visitor->get('/')['body'], 't=civic'));
check('E4: the preview frame shows the tried theme to staff only', str_contains($admin->get('/?theme_preview=darkroom')['body'], 't=darkroom') && !str_contains($visitor->get('/?theme_preview=darkroom')['body'], 't=darkroom'));
$bold = $visitor->get('/theme.css?t=bold&plain=1')['body'];
check('A6: theme CSS has the shared scale and the Bold font pairing', str_contains($bold, '--step-6') && str_contains($bold, '"Bricolage Grotesque Variable"') && str_contains($bold, '--shadow-4'));
check('A6: the Design screen offers the Bold theme', str_contains($admin->get('/admin/design')['body'], 'Bold'));

// ---- Demo photos and focal points ------------------------------------------------------
$photo = q_one("SELECT * FROM media WHERE folder = 'demo' AND original_name = 'elder-portrait-3.jpg'");
check('A6: demo photos went through the media pipeline (WebP variants, focal point)', $photo !== null && (int) $photo['focal_x'] === 45
    && array_keys(json_decode((string) $photo['variants'], true)) === [400, 800, 1600] && (int) $photo['width'] === 2000);
$pid = (int) $photo['id'];
status_is($admin, "/admin/media/$pid", 200, 'Focal point');
$r = $admin->submit("/admin/media/$pid", "/admin/media/$pid", ['title' => 'Elder portrait', 'alt' => 'Portrait', 'folder' => 'demo', 'focal_x' => '101', 'focal_y' => '20']);
check('A6: an out-of-range focal point is refused (422)', $r['status'] === 422 && str_contains($r['body'], 'from 0 to 100'));
$r = $admin->submit("/admin/media/$pid", "/admin/media/$pid", ['title' => 'Elder portrait', 'alt' => 'Portrait', 'folder' => 'demo', 'focal_x' => '30', 'focal_y' => '20']);
check('A6: the focal point is saved and used by img tags', $r['status'] === 303 && (int) q_val('SELECT focal_x FROM media WHERE id = ?', [$pid]) === 30
    && str_contains($visitor->get('/leaders')['body'], 'fx-30 fy-20'));

// ---- Builder: new sections validated on the server --------------------------------------
$r = $admin->get("/admin/pages/$homeId/builder");
$token = preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $r['body'], $m) ? $m[1] : '';
$cfg = preg_match('#<script type="application/json" id="builder-config">(.*?)</script>#s', $r['body'], $m) ? json_decode($m[1], true) : [];
check('A6: picker shows thumbnails for the new sections', str_contains($r['body'], '#sec-tiers') && str_contains($r['body'], '#sec-showcase') && isset($cfg['types']['testimonials']['schema']));
$json = ['Content-Type: application/json', 'Accept: application/json', 'X-CSRF-Token: ' . $token];
$tiers = builder_new_section('tiers');
$tiers['settings']['items'][0]['button_url'] = 'javascript:alert(1)';
$tiers['settings']['items'][1]['price'] = '';
$hero = builder_new_section('hero');
$hero['settings']['video_media_id'] = $pid; // an image, not a video
$logos = builder_new_section('logos');
$logos['settings']['speed'] = 'warp';
$r = $admin->post("/admin/pages/$homeId/builder", json_encode(['revision' => (int) q_val('SELECT revision FROM pages WHERE id = ?', [$homeId]), 'sections' => [$hero, $tiers, $logos]]), $json);
$res = json_decode($r['body'], true) ?? [];
$errs = array_merge(...array_values(array_map(static fn ($e): array => (array) $e, (array) ($res['errors'] ?? []))));
check('A6: unsafe tier link, empty price, wrong media kind and unknown option are all reported', $r['status'] === 200
    && isset($errs['items.0.button_url'], $errs['items.1.price'], $errs['video_media_id'], $errs['speed']), $r['body']);
$draft = builder_draft_sections(q_one('SELECT * FROM pages WHERE id = ?', [$homeId]));
check('A6: the cleaned draft keeps no unsafe values', ($draft[1]['settings']['items'][0]['button_url'] ?? 'x') === '' && $draft[0]['settings']['video_media_id'] === null && $draft[2]['settings']['speed'] === 'normal');

// ---- Header and footer: footer call to action -------------------------------------------
$r = $admin->submit('/admin/layout', '/admin/layout', ['topbar' => '1', 'show_auth' => '1', 'sticky' => '1', 'listen_live' => '1', 'footer_cta' => '1', 'footer_word' => '1', 'footer_cta_heading' => str_repeat('x', 121), 'footer_cta_text' => '']);
check('A6: an over-long footer heading is refused (422)', $r['status'] === 422);
$r = $admin->submit('/admin/layout', '/admin/layout', ['topbar' => '1', 'show_auth' => '1', 'sticky' => '1', 'listen_live' => '1', 'footer_cta' => '1', 'footer_cta_heading' => 'Come and say hello', 'footer_cta_text' => 'Every Saturday.']);
check('A6: the footer call to action is editable and the wordmark can be switched off', $r['status'] === 303 && str_contains(($f = $visitor->get('/events')['body']), 'class="footer-cta"') && str_contains($f, 'Come and say hello') && !str_contains($f, 'class="footer-word"'));
$admin->submit('/admin/layout', '/admin/layout', ['topbar' => '1', 'show_auth' => '1', 'sticky' => '1', 'listen_live' => '1', 'footer_cta' => '1', 'footer_word' => '1', 'footer_cta_heading' => 'Come and say hello', 'footer_cta_text' => '']);
check('A6: the outlined wordmark returns when switched on', str_contains($visitor->get('/events')['body'], 'class="footer-word"'));
