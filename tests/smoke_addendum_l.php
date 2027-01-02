<?php
declare(strict_types=1);

// Addendum L smoke checks through php -S: page markup, robots and llms.txt, the settings,
// an item kept out, counting visits, the check-up screen.

$lVisitor = new Browser($base);
$lHome = $lVisitor->get('/')['body'];
preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $lHome, $m);
$lGraph = json_decode($m[1][0] ?? '', true)['@graph'] ?? [];
check('L2: the home page has one graph with the organisation, the site and the page', count($m[1]) === 1 && array_intersect(['WebSite'], array_column($lGraph, '@type')) !== [] && str_ends_with((string) ($lGraph[0]['@id'] ?? ''), '#organization'));
check('L1: pages allow large previews', str_contains($lHome, 'max-image-preview:large'));
// The preview picture must open for WhatsApp and others, and not depend on server rules for uploads/.
$lShare = preg_match('~<meta property="og:image" content="([^"]+)">~', $lHome, $m) ? (string) parse_url($m[1], PHP_URL_PATH) : '';
$r = $lShare !== '' ? $lVisitor->get($lShare) : ['status' => 0, 'headers' => '', 'body' => ''];
check('L1: the picture for shared links is a JPEG that PHP sends', str_starts_with($lShare, '/share-image/') && $r['status'] === 200 && str_contains(strtolower($r['headers']), 'content-type: image/jpeg') && str_starts_with($r['body'], "\xFF\xD8"), $lShare . ' ' . $r['status']);
check('L1: preview services may keep it', str_contains(strtolower($r['headers']), 'cache-control: public') && !str_contains(strtolower($r['headers']), 'set-cookie'), $r['headers']);
status_is($lVisitor, '/share-image/999999999-00000000.jpg', 404);
$r = $lVisitor->get('/llms.txt');
check('L4: llms.txt is plain text and stays out of search results', $r['status'] === 200 && str_contains(strtolower($r['headers']), 'content-type: text/plain') && str_contains(strtolower($r['headers']), 'x-robots-tag: noindex') && str_starts_with($r['body'], '# '));
status_is($lVisitor, '/indexnow-key.txt', 404);
$r = $lVisitor->get('/sitemap.xml');
check('L7: the sitemap is well formed', $r['status'] === 200 && simplexml_load_string($r['body']) !== false && str_contains($r['body'], 'sitemap-image'));

status_is($admin, '/admin/visibility', 200);
status_is($admin, '/admin/settings/visibility', 200);
status_is($limited, '/admin/settings/visibility', 403);
$r = $lVisitor->get('/admin/visibility');
check('L5: visitors are sent to the log-in page', in_array($r['status'], [302, 303], true));
$r = $admin->post('/admin/settings/visibility', ['ai_answers' => '1']);
check('L4: saving needs the form’s token', $r['status'] === 403 || $r['status'] === 419 || $r['status'] === 400);
$r = $admin->submit('/admin/settings/visibility', '/admin/settings/visibility', ['about' => 'Smoke tests for harbours.', 'org_type' => 'NGO', 'founded' => '1998', 'ai_answers' => '1', 'llms_txt' => '1', 'indexnow' => '1', 'count_visits' => '1',
    'verify_google' => '<meta name="google-site-verification" content="smoke_code-1">']);
check('L4: the settings are saved', $r['status'] === 303 && str_contains($admin->get('/admin/settings/visibility')['body'], 'Smoke tests for harbours.'));
$lHome = $lVisitor->get('/')['body'];
check('L4: the home page proves ownership and names the facts', str_contains($lHome, '<meta name="google-site-verification" content="smoke_code-1">') && str_contains($lHome, '"foundingDate":"1998"') && str_contains($lHome, '"@type":"NGO"'));
$lRobots = $lVisitor->get('/robots.txt')['body'];
check('L4: training is refused, answers are not', str_contains($lRobots, 'User-agent: GPTBot') && !str_contains($lRobots, 'OAI-SearchBot') && str_contains($lRobots, 'Sitemap: '));
check('L7: the key file holds the key', preg_match('/^[a-f0-9]{32}$/', $lVisitor->get('/indexnow-key.txt')['body']) === 1);

$lPage = db_insert('pages', ['title' => 'L smoke page', 'slug' => 'l-smoke', 'body' => '<p>Short.</p>', 'status' => 'published', 'visibility' => 'public', 'template' => 'default']);
$lEdit = $admin->get("/admin/pages/$lPage/edit")['body'];
check('L3: the form has the switch and the preview', str_contains($lEdit, 'name="noindex"') && str_contains($lEdit, 'data-seo-preview') && str_contains($lEdit, '/l-smoke'));
$lCheck = $admin->get('/admin/visibility')['body'];
check('L5: the check-up names the page and links to it', str_contains($lCheck, 'L smoke page') && str_contains($lCheck, "/admin/pages/$lPage/edit"));
q('UPDATE pages SET noindex = 1 WHERE id = ?', [$lPage]);
check('L3: kept out: noindex on the page, gone from the sitemap', str_contains($lVisitor->get('/l-smoke')['body'], '<meta name="robots" content="noindex">') && !str_contains($lVisitor->get('/sitemap.xml')['body'], '/l-smoke'));

q('DELETE FROM search_visits');
$lVisitor->get('/?utm_source=chatgpt.com');
$lVisitor->get('/no-such-page?utm_source=chatgpt.com');
$lVisitor->get('/reset/' . str_repeat('ab', 32) . '?utm_source=chatgpt.com');
$admin->get('/?utm_source=chatgpt.com');
check('L6: one visit from ChatGPT is counted, without missing pages, reset links and staff', q_all('SELECT source, path, hits FROM search_visits') == [['source' => 'ChatGPT', 'path' => '/', 'hits' => 1]], json_encode(q_all('SELECT * FROM search_visits')));
check('L6: the screen shows it', str_contains($admin->get('/admin/visibility')['body'], 'ChatGPT'));
q('DELETE FROM search_visits');
q('DELETE FROM pages WHERE id = ?', [$lPage]);
foreach (['org.facts', 'site.verification', 'ai.access', 'indexnow'] as $lKey) {
    setting_set($lKey, []);
}
