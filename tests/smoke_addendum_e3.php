<?php
declare(strict_types=1);

// Addendum E3 smoke checks through php -S: portfolio with discipline filters
// (no JavaScript), author pages and feeds, issues, newsletter double opt-in
// by email link, the preference centre and one-click unsubscribe, the podcast
// feed, reader sign-in by email link on a site without memberships, the new
// admin screens, and 404s while the features are off.
// Included by tests/smoke.php after smoke_addendum_e2.php (uses Browser,
// check(), $admin (super admin), $visitor, $base, guard_tokens(), status_is(),
// last_mail_link(), login_as()).

$e3Features = setting_fresh('features');
$e3Base = is_array($e3Features) ? $e3Features : [];
setting_set('features', ['portfolio' => true, 'publishing' => true, 'podcast' => true, 'campaigns' => true, 'comments' => true] + $e3Base);

$e3Disc = db_insert('portfolio_disciplines', ['name' => 'Smoke craft', 'slug' => 'smoke-craft']);
$e3Proj = db_insert('portfolio_projects', ['title' => 'Smoke signal', 'slug' => 'smoke-signal', 'client' => 'Smoke Client', 'year' => 2026, 'role' => 'Smoke role', 'summary' => 'A smoke project.', 'body' => '<p>Case study text.</p>', 'status' => 'published']);
$e3Hidden = db_insert('portfolio_projects', ['title' => 'Smoke other', 'slug' => 'smoke-other', 'status' => 'published']);
db_insert('portfolio_project_disciplines', ['project_id' => $e3Proj, 'discipline_id' => $e3Disc]);
// Filters show once there are two disciplines with work in them.
$e3Disc2 = db_insert('portfolio_disciplines', ['name' => 'Smoke print', 'slug' => 'smoke-print']);
db_insert('portfolio_project_disciplines', ['project_id' => $e3Hidden, 'discipline_id' => $e3Disc2]);
db_insert('portfolio_items', ['project_id' => $e3Proj, 'kind' => 'video', 'video_url' => 'https://vimeo.com/76979871', 'caption' => 'Smoke film', 'sort' => 0]);

$h = $visitor->get('/portfolio?discipline=smoke-craft');
check('E3: /portfolio filters by discipline with plain links (no JavaScript)', $h['status'] === 200 && str_contains($h['body'], 'Smoke signal') && !str_contains($h['body'], 'Smoke other')
    && str_contains($h['body'], 'href="/portfolio?discipline=smoke-craft"'));
$h = $visitor->get('/portfolio/smoke-signal');
check('E3: a project page shows facts, case study and the Vimeo player (allowed by the CSP)', $h['status'] === 200 && str_contains($h['body'], 'Smoke Client') && str_contains($h['body'], 'Case study text.')
    && str_contains($h['body'], 'https://player.vimeo.com/video/76979871?dnt=1') && (bool) preg_match('/^Content-Security-Policy:.*frame-src[^;]*player\.vimeo\.com/mi', $h['headers']));
status_is($visitor, '/portfolio/no-such-project', 404);

// Publishing.
$e3Author = db_insert('authors', ['name' => 'Smoke Author', 'slug' => 'smoke-author', 'role_title' => 'Smoke editor', 'bio' => '<p>Smoke bio.</p>', 'status' => 'published']);
$e3Cat = (int) q_val("SELECT id FROM categories WHERE base = 'blog' AND is_base = 1");
$e3Issue = db_insert('issues', ['number' => 901, 'title' => 'Smoke issue', 'slug' => 'smoke-issue', 'editor_note' => '<p>Smoke note.</p>', 'status' => 'published']);
$e3Post = db_insert('posts', ['title' => 'Smoke byline post', 'slug' => 'smoke-byline-post', 'category_id' => $e3Cat, 'body' => '<p>' . str_repeat('smoke ', 500) . '</p>', 'status' => 'published',
    'publish_at' => gmdate('Y-m-d H:i:s', time() - 60), 'visibility' => 'public', 'allow_comments' => 1, 'allow_likes' => 1, 'issue_id' => $e3Issue, 'issue_order' => 1]);
db_insert('post_authors', ['post_id' => $e3Post, 'author_id' => $e3Author, 'sort' => 0]);
$h = $visitor->get('/blog/smoke-byline-post');
check('E3: the post shows its byline, reading time, issue and the end-of-post subscribe box', $h['status'] === 200 && str_contains($h['body'], 'href="/authors/smoke-author" rel="author"')
    && str_contains($h['body'], '3 min read') && str_contains($h['body'], 'href="/issues/smoke-issue"') && str_contains($h['body'], 'Get new posts by email'));
status_is($visitor, '/authors/smoke-author', 200, 'Smoke byline post');
$r = $visitor->get('/authors/smoke-author/feed.xml');
check('E3: the author feed is RSS with the post', $r['status'] === 200 && str_contains($r['type'], 'application/rss+xml') && simplexml_load_string($r['body']) !== false && str_contains($r['body'], 'Smoke byline post'));
$catSlug = (string) q_val('SELECT slug FROM categories WHERE id = ?', [$e3Cat]);
$r = $visitor->get('/feed/category/' . $catSlug . '.xml');
check('E3: the category feed is RSS', $r['status'] === 200 && simplexml_load_string($r['body']) !== false && str_contains($r['body'], 'Smoke byline post'));
status_is($visitor, '/issues', 200, 'Smoke issue');
status_is($visitor, '/issues/smoke-issue', 200, 'Smoke note.');

// Newsletter: double opt-in through the email link, without JavaScript.
$nl = new Browser($base);
$tokens = guard_tokens($nl, '/newsletter');
sleep(FORM_MIN_SECONDS + 1);
$r = $nl->post('/newsletter', $tokens + ['email' => 'smoke.sub@example.test', 'first_name' => 'Smoky', 'source' => 'smoke']);
check('E3: newsletter sign-up redirects (PRG 303) to "Check your inbox"', $r['status'] === 303 && $r['location'] === '/newsletter' && str_contains($nl->get('/newsletter')['body'], 'Check your inbox'));
$confirm = last_mail_link('#(/newsletter/confirm/[a-f0-9]{64})#');
check('E3: … the confirmation email carries the link; the subscriber waits', $confirm !== '' && q_val("SELECT status FROM subscribers WHERE email = 'smoke.sub@example.test'") === 'pending');
$h = $nl->get($confirm);
check('E3: opening the link shows a button, and does not confirm by itself', $h['status'] === 200 && str_contains($h['body'], 'Yes, subscribe me') && q_val("SELECT status FROM subscribers WHERE email = 'smoke.sub@example.test'") === 'pending');
$r = $nl->submit($confirm, $confirm, []);
check('E3: confirming makes the subscriber active and opens the preference centre', $r['status'] === 303 && str_starts_with($r['location'], '/newsletter/preferences/')
    && q_val("SELECT status FROM subscribers WHERE email = 'smoke.sub@example.test'") === 'active');
$prefs = $r['location'];
status_is($nl, $prefs, 200, 'Save preferences');
$r = $nl->submit($prefs, $prefs . '/export', []);
check('E3: the subscriber can download their data (a POST with CSRF)', $r['status'] === 200 && str_contains($r['type'], 'application/json') && str_contains($r['body'], 'smoke.sub@example.test'));
check('Security E M1: export is not a GET link', in_array($nl->get($prefs . '/export')['status'], [404, 405], true));
$unsubPage = (new Browser($base))->get('/unsubscribe/' . unsubscribe_token('smoke.sub@example.test'));
check('Security E M1: the unsubscribe page offers to email the preference link and never shows it', $unsubPage['status'] === 200 && str_contains($unsubPage['body'], '/manage-link') && !str_contains($unsubPage['body'], '/newsletter/preferences/'));
$r = $nl->post('/newsletter', ['email' => 'x@example.test', '_csrf' => 'forged']);
check('E3: a sign-up without the CSRF token is refused (419)', $r['status'] === 419);
$token = unsubscribe_token('smoke.sub@example.test');
$r = (new Browser($base))->post('/unsubscribe/' . $token, ['List-Unsubscribe' => 'One-Click']);
check('E3: RFC 8058 one-click unsubscribe works for a subscriber', $r['status'] === 200 && q_val("SELECT status FROM subscribers WHERE email = 'smoke.sub@example.test'") === 'unsubscribed');
$h = $admin->get('/admin/subscribers?status=unsubscribed');
check('E3: the subscribers screen lists them as unsubscribed', $h['status'] === 200 && str_contains($h['body'], 'smoke.sub@example.test'));
$r = $admin->get('/admin/subscribers.csv');
check('E3: subscribers CSV export', $r['status'] === 200 && str_contains($r['type'], 'text/csv') && str_contains($r['body'], 'smoke.sub@example.test'));
$e3Sub = (int) q_val("SELECT id FROM subscribers WHERE email = 'smoke.sub@example.test'");
$r = $admin->submit('/admin/subscribers', '/admin/subscribers/' . $e3Sub . '/delete', []);
check('E3: deleting a subscriber (303, audited)', $r['status'] === 303 && q_val('SELECT id FROM subscribers WHERE id = ?', [$e3Sub]) === null
    && (int) q_val("SELECT COUNT(*) FROM audit_log WHERE item_type = 'subscriber' AND item_id = ? AND action = 'delete'", [$e3Sub]) === 1);

// Podcast.
$e3Show = db_insert('podcast_shows', ['title' => 'Smoke Talks', 'slug' => 'smoke-talks', 'summary' => 'Smoke show.', 'status' => 'published']);
db_insert('podcast_episodes', ['show_id' => $e3Show, 'title' => 'Smoke episode', 'slug' => 'smoke-episode', 'guid' => 'gather-episode-smoke', 'audio_url' => 'https://cdn.example.test/smoke.mp3',
    'audio_length' => 4321, 'audio_type' => 'audio/mpeg', 'duration_seconds' => 125, 'episode_type' => 'full', 'transcript' => 'Smoke transcript.', 'status' => 'published', 'publish_at' => gmdate('Y-m-d H:i:s', time() - 60)]);
$r = $visitor->get('/podcast/smoke-talks/feed.xml');
check('E3: the podcast feed is RSS 2.0 with the iTunes namespace, enclosure and duration', $r['status'] === 200 && str_contains($r['type'], 'application/rss+xml') && simplexml_load_string($r['body']) !== false
    && str_contains($r['body'], 'xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd"') && str_contains($r['body'], '<enclosure url="https://cdn.example.test/smoke.mp3" length="4321" type="audio/mpeg"/>')
    && str_contains($r['body'], '<itunes:duration>125</itunes:duration>') && str_contains($r['body'], '<guid isPermaLink="false">gather-episode-smoke</guid>'));
$h = $visitor->get('/podcast/smoke-talks/smoke-episode');
check('E3: the episode page has the audio player and the transcript (allowed media source)', $h['status'] === 200 && str_contains($h['body'], '<audio controls preload="none" src="https://cdn.example.test/smoke.mp3"')
    && str_contains($h['body'], 'Smoke transcript.'));
status_is($visitor, '/podcast/smoke-talks', 200, 'Follow the show');

// Reader sign-in: only while membership is off.
setting_set('features', ['membership' => false, 'portfolio' => true, 'publishing' => true, 'podcast' => true, 'campaigns' => true, 'comments' => true] + $e3Base);
$reader = new Browser($base);
$h = $reader->get('/blog/smoke-byline-post');
check('E3: without memberships, the comment box offers email sign-in', str_contains($h['body'], '/comments/sign-in?return='));
$tokens = guard_tokens($reader, '/comments/sign-in?return=%2Fblog%2Fsmoke-byline-post');
sleep(FORM_MIN_SECONDS + 1);
$r = $reader->post('/comments/sign-in', $tokens + ['name' => 'Smoke Reader', 'email' => 'smoke.reader@example.test', 'return' => '/blog/smoke-byline-post']);
check('E3: asking for a sign-in link redirects (303) to "Check your inbox"', $r['status'] === 303 && str_contains($reader->get($r['location'])['body'], 'Check your inbox'));
$link = last_mail_link('#(/comments/sign-in/[a-f0-9]{64})#');
check('E3: … the email carries a one-time link', $link !== '');
$h = $reader->get($link . '?return=%2Fblog%2Fsmoke-byline-post');
check('E3: the link page asks for a button press', $h['status'] === 200 && str_contains($h['body'], '>Sign in</button>'));
$r = $reader->submit($link . '?return=%2Fblog%2Fsmoke-byline-post', $link, ['return' => '/blog/smoke-byline-post']);
check('E3: signing in returns to the post', $r['status'] === 303 && $r['location'] === '/blog/smoke-byline-post#comments');
$h = $reader->get('/blog/smoke-byline-post');
check('E3: the reader now sees the comment form', str_contains($h['body'], 'name="body"'));
$r = $reader->submit('/blog/smoke-byline-post', '/comments', ['item_type' => 'post', 'item_id' => (string) $e3Post, 'body' => 'Smoke reader comment', 'return' => '/blog/smoke-byline-post']);
check('E3: a reader can comment', $r['status'] === 303 && (int) q_val("SELECT COUNT(*) FROM comments WHERE body = 'Smoke reader comment'") === 1);
check('E3: readers are sent from member pages to their own page', $reader->get('/account')['location'] === '/comments/account');
status_is($reader, '/comments/account', 200, 'Your reader account');
setting_set('features', ['portfolio' => true, 'publishing' => true, 'podcast' => true, 'campaigns' => true, 'comments' => true] + $e3Base);

// Admin screens.
foreach (['/admin/portfolio' => 'Smoke signal', '/admin/portfolio/' . $e3Proj . '/gallery' => 'Smoke film', '/admin/disciplines' => 'Smoke craft', '/admin/authors' => 'Smoke Author',
    '/admin/series' => 'Series', '/admin/issues' => 'Smoke issue', '/admin/issues/' . $e3Issue . '/edit' => 'Smoke byline post', '/admin/podcast-shows' => 'Smoke Talks',
    '/admin/episodes' => 'Smoke episode', '/admin/subscribers' => 'Subscribers', '/admin/newsletter-topics' => 'Newsletter topics', '/admin/campaigns/' . (int) q_val("SELECT MAX(id) FROM campaigns WHERE status = 'draft'") => 'Newsletter subscribers'] as $p => $text) {
    status_is($admin, $p, 200, $text);
}

// Off: 404 everywhere.
setting_set('features', ['portfolio' => false, 'publishing' => false, 'podcast' => false] + $e3Base);
check('E3: with the features off, their pages, feeds and admin screens answer 404', $visitor->get('/portfolio')['status'] === 404 && $visitor->get('/authors/smoke-author')['status'] === 404
    && $visitor->get('/podcast/smoke-talks/feed.xml')['status'] === 404 && $visitor->get('/issues')['status'] === 404 && $admin->get('/admin/episodes')['status'] === 404
    && $admin->get('/admin/portfolio/' . $e3Proj . '/gallery')['status'] === 404);
check('E3: … and the byline leaves the post', !str_contains($visitor->get('/blog/smoke-byline-post')['body'], 'rel="author"'));

setting_set('features', $e3Features);
q('DELETE FROM comments WHERE item_type = ? AND item_id = ?', ['post', $e3Post]);
q("DELETE FROM users WHERE email = 'smoke.reader@example.test'");
q('DELETE FROM posts WHERE id = ?', [$e3Post]);
q('DELETE FROM issues WHERE id = ?', [$e3Issue]);
q('DELETE FROM authors WHERE id = ?', [$e3Author]);
q('DELETE FROM podcast_episodes WHERE show_id = ?', [$e3Show]);
q('DELETE FROM podcast_shows WHERE id = ?', [$e3Show]);
q('DELETE FROM portfolio_projects WHERE id IN (?, ?)', [$e3Proj, $e3Hidden]);
q('DELETE FROM portfolio_disciplines WHERE id IN (?, ?)', [$e3Disc, $e3Disc2]);
