<?php
declare(strict_types=1);

// Addendum E stage 4 (E3): creators and publishers. Portfolio with discipline
// filters and galleries (images and YouTube/Vimeo), publishing (authors and
// bylines, series, magazine issues, reading time, related posts, author and
// category feeds), newsletter subscribers separate from members (double
// opt-in, topics, preference centre, unsubscribe, export and deletion, the
// campaign audience), the podcast (shows, episodes, RSS + iTunes feed) and
// reader accounts for comments on sites without memberships.

use Core\HttpException;
use Core\Redirect;

/** A creator site with every E3 feature on and empty E3 tables. */
function e3_reset(): void
{
    foreach (['portfolio_items', 'portfolio_project_disciplines', 'portfolio_projects', 'portfolio_disciplines', 'post_authors', 'authors',
        'subscriber_topics', 'subscribers', 'newsletter_topics', 'podcast_episodes', 'podcast_shows', 'email_suppressions'] as $t) {
        q("DELETE FROM $t");
    }
    q('UPDATE posts SET series_id = NULL, issue_id = NULL');
    q('DELETE FROM series');
    q('DELETE FROM issues');
    q("DELETE FROM users WHERE role = 'reader'");
    q("DELETE FROM rate_hits WHERE bucket LIKE 'form:%' OR bucket LIKE 'mailto:%'");
    site_kind_apply('creator', true);
}

function e3_guard(string $form): array
{
    preg_match('/name="form_ts" value="([^"]+)"/', form_guard_fields($form, time() - 10), $m);
    return ['form_ts' => html_entity_decode($m[1])];
}

function e3_post(string $class, string $method, array $post, array $params = [], string $uri = '/'): string
{
    request('POST', $uri, $post + ['_csrf' => csrf_token()]);
    try {
        $class::$method($params);
    } catch (Redirect $r) {
        return $r->location;
    }
    throw new AssertionError('expected a redirect');
}

function e3_get(string $class, string $method, array $params = [], array $get = [], string $uri = '/'): string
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

function e3_post_row(array $over = [], ?int $userId = null): int
{
    static $n = 0;
    $n++;
    $cat = (int) q_val("SELECT id FROM categories WHERE base = 'blog' AND is_base = 1");
    return fixture_content('posts', $over + ['title' => "E3 post $n", 'slug' => "e3-post-$n", 'category_id' => (string) $cat, 'body' => '<p>Words here.</p>',
        'status' => 'published', 'publish_at' => utc_now(), 'visibility' => 'public', 'allow_comments' => '1', 'allow_likes' => '1'], $userId);
}

function e3_audio_media(int $size = 12_345_678): int
{
    static $n = 0;
    $n++;
    return db_insert('media', ['kind' => 'audio', 'path' => "podcast/e3-$n.mp3", 'original_name' => "episode-$n.mp3", 'mime' => 'audio/mpeg', 'size' => $size, 'visibility' => 'public', 'duration' => 1810.4]);
}

// ---- Registry ---------------------------------------------------------------------

test('E3 registry: creator turns on portfolio, publishing, podcast, campaigns, gallery and comments; header action is Subscribe', function (): void {
    e3_reset();
    foreach (['portfolio', 'publishing', 'podcast', 'campaigns', 'gallery', 'comments'] as $k) {
        ok(feature_on($k), "$k on for a creator");
    }
    ok(!feature_on('membership') && !feature_on('events'), 'membership-type features off');
    same(['label' => 'Subscribe', 'href' => '/newsletter', 'long' => 'Get the newsletter'], kind_cta());
    setting_set('features', ['campaigns' => false] + kind_default_features('creator'));
    same(null, kind_cta(), 'no Subscribe button while the newsletter is off');
    ok(!feature_path_on('/newsletter') && !feature_path_on('/admin/subscribers'), 'newsletter pages off with campaigns');
    setting_set('features', ['podcast' => false, 'portfolio' => false, 'publishing' => false] + kind_default_features('creator'));
    foreach (['/podcast/x/feed.xml', '/portfolio', '/authors/x', '/issues', '/feed/category/news.xml', '/admin/episodes', '/admin/disciplines'] as $p) {
        ok(!feature_path_on($p), "$p off with its feature");
    }
    $types = array_keys(builder_section_types());
    foreach (['portfolio', 'subscribe', 'latest_episodes'] as $k) {
        ok(in_array($k, $types, true), "$k section registered");
    }
    ok(!section_available('portfolio') && !section_available('latest_episodes'), 'creator sections follow their features');
    e_reset();
});

test('E3 migration: tables, posts placement columns and the reader role exist', function (): void {
    foreach (['portfolio_projects', 'portfolio_items', 'authors', 'post_authors', 'series', 'issues', 'subscribers', 'newsletter_topics', 'subscriber_topics', 'podcast_shows', 'podcast_episodes'] as $t) {
        ok(q_val('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$t]) === 1 || (int) q_val('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$t]) === 1, "$t exists");
    }
    foreach (['series_id', 'series_order', 'issue_id', 'issue_order'] as $c) {
        same(1, (int) q_val("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'posts' AND column_name = ?", [$c]), "posts.$c");
    }
    contains("'reader'", (string) q_val("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'role'"));
});

// ---- Portfolio ----------------------------------------------------------------------

test('E3 portfolio: projects, disciplines, filter links without JS, project page with facts, gallery and neighbours', function (): void {
    e3_reset();
    act_as(fixture_admin());
    $brand = fixture_content('disciplines', ['name' => 'Branding', 'slug' => 'branding']);
    $photo = fixture_content('disciplines', ['name' => 'Photography', 'slug' => 'photography']);
    fixture_content('disciplines', ['name' => 'Unused', 'slug' => 'unused']);
    $a = fixture_content('portfolio', ['title' => 'River rebrand', 'slug' => 'river-rebrand', 'client' => 'River Co', 'year' => '2025', 'role' => 'Art direction',
        'summary' => 'A new identity.', 'body' => '<p>The story.</p>', 'disciplines' => [(string) $brand], 'disciplines_present' => '1',
        'external_url' => 'https://river.example', 'featured' => '1', 'status' => 'published']);
    $b = fixture_content('portfolio', ['title' => 'Harbour portraits', 'slug' => 'harbour-portraits', 'year' => '2024', 'disciplines' => [(string) $photo, (string) $brand], 'disciplines_present' => '1', 'status' => 'published']);
    fixture_content('portfolio', ['title' => 'Secret draft', 'slug' => 'secret-draft', 'status' => 'draft']);
    same(['branding', 'photography'], array_column(portfolio_disciplines(true), 'slug'), 'only used disciplines are offered as filters');
    same([$a, $b], array_map('intval', array_column(portfolio_published(), 'id')), 'featured first, drafts hidden');
    same([$b], array_map('intval', array_column(portfolio_published('photography'), 'id')));
    same([$a], array_map('intval', array_column(portfolio_published('', 0, true), 'id')));
    same(['1'], array_values(array_map('strval', [count(portfolio_load_extra(['id' => $a])['disciplines'])])));

    act_as(null);
    $html = e3_get(\Site\Portfolio::class, 'index', [], ['discipline' => 'photography'], '/portfolio?discipline=photography');
    contains('href="/portfolio?discipline=branding"', $html, 'filters are plain links');
    contains('Harbour portraits', $html);
    not_contains('River rebrand', $html, 'filtered out');
    not_contains('Secret draft', e3_get(\Site\Portfolio::class, 'index', [], [], '/portfolio'));
    $html = e3_get(\Site\Portfolio::class, 'index', [], ['discipline' => 'nope'], '/portfolio?discipline=nope');
    contains('River rebrand', $html, 'an unknown discipline shows everything');

    same(null, portfolio_add_video($a, 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'Launch film'));
    same(null, portfolio_add_video($a, 'https://vimeo.com/76979871', ''));
    ok(portfolio_add_video($a, 'https://evil.example/video.mp4', '') !== null, 'only YouTube and Vimeo');
    ok(portfolio_add_video($a, 'https://www.google.com/maps?q=London', '') !== null, 'maps are not videos');
    $html = e3_get(\Site\Portfolio::class, 'show', ['slug' => 'river-rebrand'], [], '/portfolio/river-rebrand');
    foreach (['River Co', '2025', 'Art direction', 'href="/portfolio?discipline=branding"', 'https://river.example', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'https://player.vimeo.com/video/76979871?dnt=1', 'Launch film', 'The story.', 'rel="next"'] as $s) {
        contains($s, $html);
    }
    same(404, throws(HttpException::class, fn () => e3_get(\Site\Portfolio::class, 'show', ['slug' => 'secret-draft']))->status, 'drafts are private');
    act_as(fixture_admin());
    contains('Preview: this project is not published yet', e3_get(\Site\Portfolio::class, 'show', ['slug' => 'secret-draft']));
    e_reset();
});

test('E3 portfolio gallery admin: permission, CSRF, video, captions, order, removal and audit', function (): void {
    e3_reset();
    $pid = fixture_content('portfolio', ['title' => 'Gallery test', 'slug' => 'gallery-test', 'status' => 'published']);
    act_as(fixture_admin('admin', ['events']));
    same(403, throws(HttpException::class, fn () => e3_get(\Admin\Portfolio::class, 'gallery', ['id' => (string) $pid]))->status);
    act_as(fixture_admin('admin', ['content']));
    request('POST', '/', ['video_url' => 'https://youtu.be/dQw4w9WgXcQ']);
    same(419, throws(HttpException::class, fn () => \Admin\Portfolio::video(['id' => (string) $pid]))->status, 'CSRF');
    $before = (int) q_val('SELECT COUNT(*) FROM audit_log');
    same("/admin/portfolio/$pid/gallery", e3_post(\Admin\Portfolio::class, 'video', ['video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'caption' => 'One'], ['id' => (string) $pid]));
    e3_post(\Admin\Portfolio::class, 'video', ['video_url' => 'https://vimeo.com/76979871', 'caption' => 'Two'], ['id' => (string) $pid]);
    ok((int) q_val('SELECT COUNT(*) FROM audit_log') > $before, 'audited');
    $ids = array_map('intval', array_column(portfolio_items($pid), 'id'));
    same(2, count($ids));
    e3_post(\Admin\Portfolio::class, 'move', ['dir' => 'up'], ['id' => (string) $pid, 'item' => (string) $ids[1]]);
    same([$ids[1], $ids[0]], array_map('intval', array_column(portfolio_items($pid), 'id')));
    e3_post(\Admin\Portfolio::class, 'save', ['caption' => [(string) $ids[0] => 'Renamed'], 'alt' => [(string) $ids[0] => '']], ['id' => (string) $pid]);
    same('Renamed', q_val('SELECT caption FROM portfolio_items WHERE id = ?', [$ids[0]]));
    e3_post(\Admin\Portfolio::class, 'remove', [], ['id' => (string) $pid, 'item' => (string) $ids[0]]);
    same(1, count(portfolio_items($pid)));
    $other = fixture_content('portfolio', ['title' => 'Other', 'slug' => 'other-project', 'status' => 'draft']);
    same(404, throws(HttpException::class, fn () => e3_post(\Admin\Portfolio::class, 'remove', [], ['id' => (string) $other, 'item' => (string) $ids[1]]))->status, 'items belong to their project');
    contains('Gallery', e3_get(\Admin\Portfolio::class, 'gallery', ['id' => (string) $pid]));
    e_reset();
});

// ---- Publishing --------------------------------------------------------------------

test('E3 publishing: bylines in order, author pages and feeds, reading time', function (): void {
    e3_reset();
    $staff = fixture_admin('admin', ['content']);
    $ada = fixture_content('authors', ['name' => 'Ada Obi', 'slug' => 'ada-obi', 'role_title' => 'Editor', 'bio' => '<p>Writes about water.</p>', 'user_id' => (string) $staff, 'status' => 'published', 'social_website' => 'https://ada.example']);
    $ben = fixture_content('authors', ['name' => 'Ben Lee', 'slug' => 'ben-lee', 'status' => 'published']);
    $draft = fixture_content('authors', ['name' => 'Hidden Author', 'slug' => 'hidden-author', 'status' => 'draft']);
    $p1 = e3_post_row(['authors' => [(string) $ben, (string) $ada, (string) $draft], 'authors_present' => '1', 'body' => '<p>' . str_repeat('word ', 700) . '</p>']);
    same(['Ben Lee', 'Ada Obi'], array_column(post_authors_map([$p1])[$p1], 'name'), 'ticked order, draft authors hidden');
    same('Ben Lee and Ada Obi', byline_names(post_authors_map([$p1])[$p1]));
    same('A, B and C', byline_names([['name' => 'A'], ['name' => 'B'], ['name' => 'C']]));
    same(4, reading_minutes(str_repeat('word ', 700)), '700 words at 220 a minute');
    same(1, reading_minutes(''));
    same('4 min read', reading_label(str_repeat('word ', 700)));

    // A staff account linked to an author gets the byline on new posts.
    $p2 = e3_post_row([], $staff);
    same(['Ada Obi'], array_column(post_authors_map([$p2])[$p2] ?? [], 'name'));

    $members = e3_post_row(['authors' => [(string) $ada], 'authors_present' => '1', 'visibility' => 'members', 'title' => 'Members only piece']);
    act_as(null);
    $html = e3_get(\Site\Publishing::class, 'author', ['slug' => 'ada-obi'], [], '/authors/ada-obi');
    contains('Writes about water.', $html);
    contains('https://ada.example', $html);
    contains('href="/authors/ada-obi/feed.xml"', $html, 'feed linked and announced');
    not_contains('Members only piece', $html, 'members-only posts stay hidden from visitors');
    same(404, throws(HttpException::class, fn () => e3_get(\Site\Publishing::class, 'author', ['slug' => 'hidden-author']))->status);
    $xml = e3_get(\Site\Publishing::class, 'authorFeed', ['slug' => 'ada-obi']);
    $doc = simplexml_load_string($xml);
    ok($doc !== false, 'author feed is valid XML');
    same(2, count($doc->channel->item), 'public posts only');
    contains('/authors/ada-obi/feed.xml" rel="self"', $xml);
    contains('<dc:creator>', $xml);
    contains('Ada Obi', e3_get(\Site\Publishing::class, 'authors', [], [], '/authors'));

    $post = q_one(POST_ROW_SQL . ' WHERE p.id = ?', [$p1]);
    $html = e3_get(\Site\Posts::class, 'show_blog', ['slug' => $post['slug']], [], post_url($post));
    contains('href="/authors/ben-lee" rel="author"', $html);
    contains('4 min read', $html);
    unset($members);
    e_reset();
});

test('E3 publishing: series order, issues with ordered contents, related posts and category feeds', function (): void {
    e3_reset();
    $series = fixture_content('series', ['name' => 'Water guide', 'slug' => 'water-guide']);
    $s2 = e3_post_row(['series_id' => (string) $series, 'series_order' => '2', 'title' => 'Part two']);
    $s1 = e3_post_row(['series_id' => (string) $series, 'series_order' => '1', 'title' => 'Part one']);
    same([$s1, $s2], array_map('intval', array_column(series_posts($series), 'id')));
    $issue = fixture_content('issues', ['number' => '12', 'title' => 'The water issue', 'slug' => 'the-water-issue', 'editor_note' => '<p>Welcome to twelve.</p>', 'status' => 'published']);
    $i3 = e3_post_row(['issue_id' => (string) $issue, 'issue_order' => '3', 'title' => 'Closing essay']);
    $i1 = e3_post_row(['issue_id' => (string) $issue, 'issue_order' => '1', 'title' => 'Opening letter']);
    same([$i1, $i3], array_map('intval', array_column(issue_contents($issue), 'id')), 'issue order');
    [$data, $errors] = content_validate(content_type('issues'), ['number' => '12', 'title' => 'Duplicate', 'status' => 'draft']);
    ok(isset($errors['number']), 'issue numbers are unique');
    $html = e3_get(\Site\Publishing::class, 'issue', ['slug' => 'the-water-issue'], [], '/issues/the-water-issue');
    ok(strpos($html, 'Opening letter') < strpos($html, 'Closing essay'), 'contents in order');
    contains('Welcome to twelve.', $html);
    contains('The water issue', e3_get(\Site\Publishing::class, 'issues', [], [], '/issues'));
    $draftIssue = fixture_content('issues', ['number' => '13', 'title' => 'Next', 'slug' => 'next-issue', 'status' => 'draft']);
    act_as(null);
    same(404, throws(HttpException::class, fn () => e3_get(\Site\Publishing::class, 'issue', ['slug' => 'next-issue']))->status, 'draft issues are private');
    unset($draftIssue);

    $html = e3_get(\Site\Publishing::class, 'series', ['slug' => 'water-guide'], [], '/series/water-guide');
    ok(strpos($html, 'Part one') < strpos($html, 'Part two'));
    $post = q_one(POST_ROW_SQL . ' WHERE p.id = ?', [$s2]);
    $html = e3_get(\Site\Posts::class, 'show_blog', ['slug' => $post['slug']], [], post_url($post));
    contains('Part 2 of 2', $html, 'series box');
    contains('Related reading', $html);
    $related = array_map('intval', array_column(related_posts($post), 'id'));
    same($s1, $related[0], 'the same series ranks first');

    // Placement fields are virtual and only saved while publishing is on.
    setting_set('features', ['publishing' => false] + kind_default_features('creator'));
    $type = content_type('posts');
    $row = content_find($type, $s2);
    [$data] = content_validate($type, ['series_id' => '', 'series_order' => ''] + $row, $row);
    content_save($type, $data, ['series_id' => '', 'series_order' => ''] + $row, $s2, null);
    same($series, (int) q_val('SELECT series_id FROM posts WHERE id = ?', [$s2]), 'switched off: placement kept');
    site_kind_apply('creator', true);

    $cat = q_one("SELECT slug FROM categories WHERE base = 'blog' AND is_base = 1");
    $xml = e3_get(\Site\Publishing::class, 'categoryFeed', ['slug' => $cat['slug']]);
    ok(simplexml_load_string($xml) !== false, 'category feed is valid XML');
    contains('/feed/category/' . $cat['slug'] . '.xml" rel="self"', $xml);
    same(404, throws(HttpException::class, fn () => e3_get(\Site\Publishing::class, 'categoryFeed', ['slug' => 'no-such-category']))->status);
    ok(simplexml_load_string(rss_feed([], 'T', 'D')) !== false, 'main feed still valid');
    e_reset();
});

// ---- Newsletter --------------------------------------------------------------------

test('E3 newsletter: double opt-in, same answer for every address, topics, confirm, preferences', function (): void {
    e3_reset();
    $rec = rec_mailer();
    $news = fixture_content('newsletter-topics', ['name' => 'New writing', 'slug' => 'writing', 'is_default' => '1']);
    $pod = fixture_content('newsletter-topics', ['name' => 'Podcast', 'slug' => 'podcast']);
    act_as(null);
    same('/newsletter', e3_post(\Site\Newsletter::class, 'subscribe', ['email' => 'Reader@Example.test', 'first_name' => 'Rita', 'topics' => [(string) $pod], 'topics_present' => '1', 'source' => 'page: home'] + e3_guard('newsletter')));
    contains('Check your inbox', e3_get(\Site\Newsletter::class, 'form', [], [], '/newsletter'));
    $sub = subscriber_find_by_email('reader@example.test');
    same('pending', $sub['status']);
    same([$pod], subscriber_topic_ids((int) $sub['id']));
    same(1, count($rec->sent));
    same('reader@example.test', $rec->sent[0]->toEmail);
    ok(preg_match('#/newsletter/confirm/([a-f0-9]{64})#', (string) $rec->sent[0]->text, $m) === 1, 'confirmation link');
    $token = $m[1];
    ok(!str_contains((string) $sub['confirm_hash'], $token), 'only the hash is stored');

    // Pending subscribers get no campaign mail.
    same([], audience_resolve(['type' => 'subscribers', 'value' => ''])['recipients'], 'pending subscribers are not in the audience');

    // Confirm needs a POST (link scanners only GET).
    contains('Yes, subscribe me', e3_get(\Site\Newsletter::class, 'confirmForm', ['token' => $token]));
    same('pending', subscriber_find_by_email('reader@example.test')['status']);
    $loc = e3_post(\Site\Newsletter::class, 'confirm', [], ['token' => $token]);
    same('/newsletter/preferences/' . newsletter_prefs_token('reader@example.test'), $loc);
    same('active', subscriber_find_by_email('reader@example.test')['status']);
    same(404, throws(HttpException::class, fn () => e3_post(\Site\Newsletter::class, 'confirm', [], ['token' => $token]))->status, 'links work once');

    // Signing up again while active: a "manage" email, the same screen.
    $rec->sent = [];
    same('/newsletter', e3_post(\Site\Newsletter::class, 'subscribe', ['email' => 'reader@example.test'] + e3_guard('newsletter')));
    contains('/newsletter/preferences/', (string) $rec->sent[0]->text);
    same(1, (int) q_val('SELECT COUNT(*) FROM subscribers'), 'no duplicates');

    // Defaults when no topics are offered (end-of-post box).
    e3_post(\Site\Newsletter::class, 'subscribe', ['email' => 'box@example.test', 'source' => 'post: x'] + e3_guard('newsletter'));
    same([$news], subscriber_topic_ids((int) subscriber_find_by_email('box@example.test')['id']));
    same('post: x', subscriber_find_by_email('box@example.test')['source']);

    // Validation and the honeypot.
    e3_post(\Site\Newsletter::class, 'subscribe', ['email' => 'not-an-email'] + e3_guard('newsletter'));
    ok(isset($_SESSION['newsletter_errors']['email']));
    unset($_SESSION['newsletter_errors']);
    e3_post(\Site\Newsletter::class, 'subscribe', ['email' => 'x@example.test', 'topics_present' => '1'] + e3_guard('newsletter'));
    ok(isset($_SESSION['newsletter_errors']['topics']), 'at least one topic when topics are shown');
    unset($_SESSION['newsletter_errors']);
    e3_post(\Site\Newsletter::class, 'subscribe', ['email' => 'bot@example.test', 'website_url' => 'http://spam'] + e3_guard('newsletter'));
    same(null, subscriber_find_by_email('bot@example.test'), 'honeypot');
    unset($_SESSION['newsletter_errors']);

    // Preference centre: signed link, topics and name.
    $ptoken = newsletter_prefs_token('reader@example.test');
    same(404, throws(HttpException::class, fn () => e3_get(\Site\Newsletter::class, 'preferences', ['token' => substr($ptoken, 0, -1) . (str_ends_with($ptoken, '0') ? '1' : '0')]))->status, 'tampered links fail');
    contains('Save preferences', e3_get(\Site\Newsletter::class, 'preferences', ['token' => $ptoken]));
    e3_post(\Site\Newsletter::class, 'savePreferences', ['first_name' => 'Rita B', 'topics' => [(string) $news, (string) $pod]], ['token' => $ptoken]);
    same([$news, $pod], subscriber_topic_ids((int) subscriber_find_by_email('reader@example.test')['id']));
    same('Rita B', subscriber_find_by_email('reader@example.test')['first_name']);
    e_reset();
});

test('E3 newsletter: rate limit, expiry cleanup, unsubscribe and resubscribe, export and deletion', function (): void {
    e3_reset();
    $rec = rec_mailer();
    act_as(null);
    for ($i = 0; $i < 6; $i++) {
        e3_post(\Site\Newsletter::class, 'subscribe', ['email' => "burst$i@example.test"] + e3_guard('newsletter'));
    }
    e3_post(\Site\Newsletter::class, 'subscribe', ['email' => 'burst7@example.test'] + e3_guard('newsletter'));
    contains('short time', (string) ($_SESSION['newsletter_errors']['form'] ?? ''), 'per-connection limit');
    same(null, subscriber_find_by_email('burst7@example.test'));
    unset($_SESSION['newsletter_errors']);
    q("DELETE FROM rate_hits WHERE bucket LIKE 'form:%'");
    // Per-address limit on confirmation emails: two a day.
    for ($i = 0; $i < 3; $i++) {
        e3_post(\Site\Newsletter::class, 'subscribe', ['email' => 'same@example.test'] + e3_guard('newsletter'));
    }
    same(2, count(array_filter($rec->to(), static fn (string $t): bool => $t === 'same@example.test')));

    // Unconfirmed sign-ups are removed after the link expires.
    q("UPDATE subscribers SET confirm_sent_at = UTC_TIMESTAMP() - INTERVAL 9 DAY, created_at = UTC_TIMESTAMP() - INTERVAL 9 DAY WHERE email = 'burst0@example.test'");
    same(1, newsletter_cleanup());
    same(null, subscriber_find_by_email('burst0@example.test'));

    // Unsubscribe from the preference centre suppresses the address; confirming again lifts it.
    $sid = db_insert('subscribers', ['email' => 'leaver@example.test', 'first_name' => 'Lee', 'status' => 'active', 'source' => 'test', 'confirmed_at' => utc_now()]);
    $ptoken = newsletter_prefs_token('leaver@example.test');
    e3_post(\Site\Newsletter::class, 'unsubscribe', [], ['token' => $ptoken]);
    same('unsubscribed', subscriber_find_by_email('leaver@example.test')['status']);
    ok(email_suppression('leaver@example.test') !== null, 'suppressed for bulk mail');
    q("DELETE FROM rate_hits WHERE bucket LIKE 'form:%' OR bucket LIKE 'mailto:%'");
    $rec->sent = [];
    e3_post(\Site\Newsletter::class, 'subscribe', ['email' => 'leaver@example.test'] + e3_guard('newsletter'));
    // Security review L6: nothing on the record changes until the new link is opened.
    same('unsubscribed', subscriber_find_by_email('leaver@example.test')['status'], 'signing up again needs a new confirmation');
    preg_match('#/newsletter/confirm/([a-f0-9]{64})#', (string) $rec->sent[0]->text, $m);
    newsletter_confirm($m[1]);
    same('active', subscriber_find_by_email('leaver@example.test')['status']);
    same(null, email_suppression('leaver@example.test'), 'their own opt-out is lifted by the new confirmation');
    // M1: confirming again replaces the address's secret, so links sent before stop working.
    same(null, newsletter_prefs_verify($ptoken), 'an old preference link is revoked');
    $ptoken = newsletter_prefs_token('leaver@example.test');

    // Export and deletion (visitor side and admin side). Export is a POST with CSRF (M1).
    request('POST', '/', ['_csrf' => csrf_token()]);
    ob_start();
    try {
        \Site\Newsletter::export(['token' => $ptoken]);
    } finally {
        $json = (string) ob_get_clean();
    }
    $data = json_decode($json, true);
    same('leaver@example.test', $data['email']);
    ok(array_key_exists('consent_ip', $data) && array_key_exists('emails_sent', $data));
    e3_post(\Site\Newsletter::class, 'delete', [], ['token' => $ptoken]);
    same(null, subscriber_find_by_email('leaver@example.test'));
    unset($sid);

    $sid = db_insert('subscribers', ['email' => 'admin-del@example.test', 'status' => 'active', 'source' => 'test']);
    act_as(fixture_admin('admin', ['content']));
    same(403, throws(HttpException::class, fn () => e3_get(\Admin\Subscribers::class, 'index'))->status, 'communications permission');
    act_as(fixture_admin('admin', ['communications']));
    contains('admin-del@example.test', e3_get(\Admin\Subscribers::class, 'index', [], [], '/admin/subscribers'));
    ob_start();
    request('GET', '/admin/subscribers.csv');
    \Admin\Subscribers::csv([]);
    contains('admin-del@example.test', (string) ob_get_clean());
    $before = (int) q_val('SELECT COUNT(*) FROM audit_log');
    e3_post(\Admin\Subscribers::class, 'unsubscribe', [], ['id' => (string) $sid]);
    same('unsubscribed', subscriber_find_by_email('admin-del@example.test')['status']);
    e3_post(\Admin\Subscribers::class, 'delete', [], ['id' => (string) $sid]);
    same(null, subscriber_find_by_email('admin-del@example.test'));
    ok(email_suppression('admin-del@example.test') !== null, 'an unsubscribed address stays suppressed after deletion');
    ok((int) q_val('SELECT COUNT(*) FROM audit_log') >= $before + 2, 'admin actions audited');
    e_reset();
});

test('E3 newsletter campaigns: subscribers audience by topic, List-Unsubscribe headers, one-click, bounce suppression, block at send time', function (): void {
    e3_reset();
    q('DELETE FROM campaign_recipients');
    q('DELETE FROM email_queue');
    q('DELETE FROM campaigns');
    $rec = rec_mailer();
    $t1 = fixture_content('newsletter-topics', ['name' => 'Writing', 'slug' => 'writing']);
    $t2 = fixture_content('newsletter-topics', ['name' => 'Events', 'slug' => 'events-topic']);
    $a = db_insert('subscribers', ['email' => 'a@example.test', 'first_name' => 'Ann', 'status' => 'active', 'source' => 't']);
    $b = db_insert('subscribers', ['email' => 'b@example.test', 'first_name' => 'Bo', 'status' => 'active', 'source' => 't']);
    db_insert('subscribers', ['email' => 'p@example.test', 'status' => 'pending', 'source' => 't']);
    db_insert('subscribers', ['email' => 'bounced@example.test', 'status' => 'active', 'source' => 't']);
    email_suppress('bounced@example.test', 'hard_bounce');
    subscriber_set_topics($a, [$t1]);
    subscriber_set_topics($b, [$t1, $t2]);

    [$aud, $errors] = audience_validate(['audience_type' => 'subscribers', 'audience_topic' => (string) $t2]);
    same([], $errors);
    same('Newsletter subscribers: Events', audience_label($aud));
    [, $errors] = audience_validate(['audience_type' => 'subscribers', 'audience_topic' => '99999']);
    ok($errors !== [], 'unknown topic refused');
    ok(isset(audience_choices()['types']['subscribers']), 'campaigns offer subscribers');
    ok(!isset(audience_choices(false)['types']['subscribers']), 'notices do not');

    $id = fixture_campaign(['type' => 'subscribers', 'value' => '']);
    same(2, campaign_queue($id, time()), 'confirmed and not suppressed only');
    $id2 = fixture_campaign(['type' => 'subscribers', 'value' => (string) $t2]);
    same(1, campaign_queue($id2, time()), 'one topic');
    // b leaves after the campaign was queued: skipped at send time.
    subscriber_unsubscribe('b@example.test');
    mail_queue_run(time() + 1, 100);
    $to = $rec->to();
    same(['a@example.test'], array_values(array_unique($to)));
    $msg = $rec->sent[0];
    same('Hello Ann', $msg->subject);
    contains('One-Click', $msg->headers['List-Unsubscribe-Post']);
    contains('/unsubscribe/', $msg->headers['List-Unsubscribe']);
    ok(mail_bulk_block_reason('b@example.test') !== null, 'an unsubscribed subscriber is blocked at send time');
    same(2, (int) q_val("SELECT COUNT(*) FROM campaign_recipients WHERE email = 'b@example.test' AND status <> 'sent'"), 'b was queued in both campaigns and sent neither');

    // RFC 8058 one-click POST for a subscriber.
    $token = unsubscribe_token('a@example.test');
    request('POST', '/unsubscribe/' . $token, ['List-Unsubscribe' => 'One-Click']);
    ob_start();
    \Site\Unsubscribe::confirm(['token' => $token]);
    ob_end_clean();
    same('unsubscribed', subscriber_find_by_email('a@example.test')['status']);
    // The unsubscribe page offers subscribers a link to their preference centre by email (M1: never the link itself).
    db_insert('subscribers', ['email' => 'c@example.test', 'status' => 'active', 'source' => 't']);
    $page = e3_get(\Site\Unsubscribe::class, 'show', ['token' => unsubscribe_token('c@example.test')]);
    not_contains('/newsletter/preferences/', $page);
    contains('/manage-link', $page);
    e_reset();
});

test('E3 newsletter: Subscribe section and end-of-post box carry the guard; hidden while the newsletter is off', function (): void {
    e3_reset();
    fixture_content('newsletter-topics', ['name' => 'One', 'slug' => 'one']);
    fixture_content('newsletter-topics', ['name' => 'Two', 'slug' => 'two']);
    $html = builder_render([['type' => 'subscribe', 'settings' => []] + ['id' => 'e3s']], ['viewer' => null, 'page' => null, 'preview' => false]);
    contains('action="/newsletter"', $html);
    contains('name="website_url"', $html, 'honeypot');
    contains('name="form_ts"', $html, 'time check');
    contains('name="topics[]"', $html, 'topic choice with two topics');
    $post = q_one(POST_ROW_SQL . ' WHERE p.id = ?', [e3_post_row()]);
    act_as(null);
    $page = e3_get(\Site\Posts::class, 'show_blog', ['slug' => $post['slug']], [], post_url($post));
    contains('Get new posts by email', $page);
    setting_set('features', ['campaigns' => false] + kind_default_features('creator'));
    not_contains('Get new posts by email', e3_get(\Site\Posts::class, 'show_blog', ['slug' => $post['slug']], [], post_url($post)));
    same('', trim(builder_render([['type' => 'subscribe', 'settings' => []] + ['id' => 'e3s']], ['viewer' => null, 'page' => null, 'preview' => false])));
    e_reset();
});

// ---- Podcast -----------------------------------------------------------------------

test('E3 podcast: episode validation, feed structure (enclosure, itunes:duration, guid stable across edits)', function (): void {
    e3_reset();
    $cover = db_insert('media', ['kind' => 'image', 'path' => 'podcast/cover.jpg', 'original_name' => 'cover.jpg', 'mime' => 'image/jpeg', 'size' => 1000, 'visibility' => 'public', 'width' => 3000, 'height' => 3000]);
    $show = fixture_content('podcast-shows', ['title' => 'Harbour Talks', 'slug' => 'harbour-talks', 'summary' => 'Conversations.', 'owner_email' => 'pod@example.test', 'category' => 'Arts', 'language' => 'EN-GB', 'cover_media_id' => (string) $cover, 'status' => 'published']);
    same('en-gb', q_val('SELECT language FROM podcast_shows WHERE id = ?', [$show]));
    [, $errors] = content_validate(content_type('podcast-shows'), ['title' => 'Bad', 'language' => 'english!', 'status' => 'draft']);
    ok(isset($errors['language']));

    [, $errors] = content_validate(content_type('episodes'), ['show_id' => (string) $show, 'title' => 'No audio', 'status' => 'published', 'episode_type' => 'full']);
    ok(isset($errors['audio_media_id']), 'audio needed to publish');
    [, $errors] = content_validate(content_type('episodes'), ['show_id' => (string) $show, 'title' => 'Bad length', 'status' => 'draft', 'duration' => '99:99', 'episode_type' => 'full']);
    ok(isset($errors['duration']));
    same(3723, podcast_parse_duration('1:02:03'));
    same(2530, podcast_parse_duration('42:10'));
    same(90, podcast_parse_duration('90'));
    same('1:02:03', podcast_duration_label(3723));

    $media = e3_audio_media(12_345_678);
    $e1 = fixture_content('episodes', ['show_id' => (string) $show, 'title' => 'First light', 'slug' => 'first-light', 'audio_media_id' => (string) $media, 'season' => '1', 'episode_number' => '1',
        'episode_type' => 'full', 'show_notes' => '<p>Notes & links</p>', 'transcript' => "Hello.\n\nSecond para.", 'status' => 'published', 'publish_at' => utc_now()]);
    $e2 = fixture_content('episodes', ['show_id' => (string) $show, 'title' => 'Elsewhere', 'slug' => 'elsewhere', 'audio_url' => 'https://cdn.example.test/ep2.m4a', 'audio_length' => '5000', 'audio_type' => 'audio/mp4',
        'duration' => '42:10', 'episode_type' => 'bonus', 'explicit' => '1', 'status' => 'published', 'publish_at' => utc_now()]);
    fixture_content('episodes', ['show_id' => (string) $show, 'title' => 'Not yet', 'slug' => 'not-yet', 'audio_url' => 'https://cdn.example.test/x.mp3', 'episode_type' => 'full', 'status' => 'draft']);
    $guid = (string) q_val('SELECT guid FROM podcast_episodes WHERE id = ?', [$e1]);
    ok(str_starts_with($guid, 'gather-episode-'));
    same(1810, (int) q_val('SELECT duration_seconds FROM podcast_episodes WHERE id = ?', [$e1]), 'length read from the upload');
    same(12_345_678, (int) q_val('SELECT audio_length FROM podcast_episodes WHERE id = ?', [$e1]));

    // Editing keeps the guid.
    $type = content_type('episodes');
    $row = content_find($type, $e1);
    $input = ['title' => 'First light (remastered)'] + $row;
    [$data, $errors] = content_validate($type, $input, $row);
    same([], $errors);
    content_save($type, $data, $input, $e1, null);
    same($guid, (string) q_val('SELECT guid FROM podcast_episodes WHERE id = ?', [$e1]), 'guid stable across edits');

    act_as(null);
    $xml = e3_get(\Site\Podcast::class, 'feed', ['show' => 'harbour-talks']);
    $doc = simplexml_load_string($xml);
    ok($doc !== false, 'feed is valid XML');
    same('2.0', (string) $doc['version']);
    $ns = $doc->getNamespaces(true);
    same('http://www.itunes.com/dtds/podcast-1.0.dtd', $ns['itunes']);
    $ch = $doc->channel;
    $it = $ch->children($ns['itunes']);
    same('Harbour Talks', (string) $ch->title);
    same('en-gb', (string) $ch->language);
    same('false', (string) $it->explicit);
    same('Arts', (string) $it->category->attributes()['text']);
    same('pod@example.test', (string) $it->owner->email);
    contains('/media/', (string) $it->image->attributes()['href']);
    same(2, count($ch->item), 'drafts and episodes without audio are left out');
    $items = [];
    foreach ($ch->item as $item) {
        $items[(string) $item->title] = $item;
    }
    $first = $items['First light (remastered)'];
    same($guid, (string) $first->guid);
    same('false', (string) $first->guid['isPermaLink']);
    same('12345678', (string) $first->enclosure['length']);
    same('audio/mpeg', (string) $first->enclosure['type']);
    ok(str_starts_with((string) $first->enclosure['url'], 'http'), 'absolute enclosure URL');
    same('1810', (string) $first->children($ns['itunes'])->duration);
    same('1', (string) $first->children($ns['itunes'])->season);
    same('1', (string) $first->children($ns['itunes'])->episode);
    contains('Notes &amp; links', (string) $first->children($ns['content'])->encoded);
    $second = $items['Elsewhere'];
    same('https://cdn.example.test/ep2.m4a', (string) $second->enclosure['url']);
    same('5000', (string) $second->enclosure['length']);
    same('audio/mp4', (string) $second->enclosure['type']);
    same('2530', (string) $second->children($ns['itunes'])->duration);
    same('bonus', (string) $second->children($ns['itunes'])->episodeType);
    same('true', (string) $second->children($ns['itunes'])->explicit);
    same(base_url('/podcast/harbour-talks/feed.xml'), (string) $ch->children($ns['atom'])->link->attributes()['href']);
    $again = e3_get(\Site\Podcast::class, 'feed', ['show' => 'harbour-talks']);
    same($xml, $again, 'the feed is stable between requests');
    unset($e2);
    e_reset();
});

test('E3 podcast pages: show, episode with player, notes and transcript; Latest episodes section; scheduled episodes wait', function (): void {
    e3_reset();
    $show = fixture_content('podcast-shows', ['title' => 'Harbour Talks', 'slug' => 'harbour-talks', 'status' => 'published']);
    fixture_content('podcast-shows', ['title' => 'Second Show', 'slug' => 'second-show', 'status' => 'published']);
    fixture_content('episodes', ['show_id' => (string) $show, 'title' => 'First light', 'slug' => 'first-light', 'audio_media_id' => (string) e3_audio_media(), 'episode_type' => 'full',
        'show_notes' => '<p>Visit the harbour.</p>', 'transcript' => "Line one.\n\nLine two.", 'status' => 'published', 'publish_at' => utc_now()]);
    fixture_content('episodes', ['show_id' => (string) $show, 'title' => 'Tomorrow', 'slug' => 'tomorrow', 'audio_url' => 'https://cdn.example.test/t.mp3', 'episode_type' => 'full',
        'status' => 'scheduled', 'publish_at' => gmdate('Y-m-d H:i:s', time() + 86400)]);
    act_as(null);
    $html = e3_get(\Site\Podcast::class, 'showPage', ['show' => 'harbour-talks'], [], '/podcast/harbour-talks');
    contains('First light', $html);
    not_contains('Tomorrow', $html, 'scheduled episodes wait');
    contains(base_url('/podcast/harbour-talks/feed.xml'), $html, 'feed address shown');
    $html = e3_get(\Site\Podcast::class, 'episode', ['show' => 'harbour-talks', 'slug' => 'first-light'], [], '/podcast/harbour-talks/first-light');
    contains('<audio controls preload="none"', $html);
    contains('Visit the harbour.', $html);
    contains('<details class="transcript">', $html);
    contains('Line two.', $html);
    same(404, throws(HttpException::class, fn () => e3_get(\Site\Podcast::class, 'episode', ['show' => 'harbour-talks', 'slug' => 'tomorrow']))->status);
    same(404, throws(HttpException::class, fn () => e3_get(\Site\Podcast::class, 'episode', ['show' => 'second-show', 'slug' => 'first-light']))->status, 'episodes belong to their show');
    $html = builder_render([['type' => 'latest_episodes', 'settings' => []] + ['id' => 'e3s']], ['viewer' => null, 'page' => null, 'preview' => false]);
    contains('First light', $html);
    contains('href="/podcast/harbour-talks/first-light"', $html);
    $results = array_column(site_search('harbour'), 'type');
    ok(in_array('Episode', $results, true), 'episodes are searchable');
    $locs = array_column(sitemap_urls(), 'loc');
    ok(in_array('/podcast/harbour-talks/first-light', $locs, true) && !in_array('/podcast/harbour-talks/tomorrow', $locs, true), 'sitemap');
    e_reset();
});

// ---- Reader accounts ----------------------------------------------------------------

test('E3 reader accounts: email link sign-in for comments on sites without memberships; existing accounts are never entered', function (): void {
    e3_reset();
    $rec = rec_mailer();
    ok(reader_signin_on(), 'creator: comments on, membership off');
    $post = q_one(POST_ROW_SQL . ' WHERE p.id = ?', [e3_post_row()]);
    act_as(null);
    $page = e3_get(\Site\Posts::class, 'show_blog', ['slug' => $post['slug']], [], post_url($post));
    contains('/comments/sign-in?return=', $page);
    not_contains('Become a member', $page, 'no membership pitch while membership is off');

    $ret = post_url($post);
    same('/comments/sign-in?return=' . rawurlencode($ret), e3_post(\Site\Readers::class, 'request', ['name' => 'Rae Reader', 'email' => 'rae@example.test', 'return' => $ret] + e3_guard('reader')));
    // L5: no account until the link is opened; the name and address wait in reader_requests.
    same(null, q_one('SELECT * FROM users WHERE email = ?', ['rae@example.test']));
    same('Rae Reader', q_val('SELECT display_name FROM reader_requests WHERE email = ?', ['rae@example.test']));
    ok(preg_match('#/comments/sign-in/([a-f0-9]{64})#', (string) $rec->sent[0]->text, $m) === 1);
    $token = $m[1];
    contains('>Sign in</button>', e3_get(\Site\Readers::class, 'linkForm', ['token' => $token]));
    contains('Rae Reader', e3_get(\Site\Readers::class, 'linkForm', ['token' => $token]));
    same(null, current_user(true), 'GET does not sign in');
    $loc = e3_post(\Site\Readers::class, 'link', ['return' => $ret], ['token' => $token]);
    same($ret . '#comments', $loc);
    $u = q_one('SELECT * FROM users WHERE email = ?', ['rae@example.test']);
    same('reader', $u['role']);
    same('Rae Reader', $u['display_name']);
    $me = current_user(true);
    same((int) $u['id'], (int) $me['id']);
    same('active', $me['status']);
    ok(viewer_can_engage($me), 'readers can comment');
    ok(!viewer_is_member($me), 'readers are not members');
    same('/comments/sign-in', e3_post(\Site\Readers::class, 'link', ['return' => $ret], ['token' => $token]), 'links work once');
    same('/comments/account', home_for($me));

    // Comment as a reader: the first waits for a moderator (L5), later ones are published once one was.
    act_as((int) $u['id']);
    [$cid, $err] = comment_add(current_user(true), 'post', (int) $post['id'], 'Lovely piece.');
    same(null, $err);
    ok($cid > 0);
    same(['hidden', 'first'], array_values(q_one('SELECT status, hidden_reason FROM comments WHERE id = ?', [$cid])));
    ok(comments_reported_count() >= 1, 'counted in the moderation queue');
    comment_moderate($cid, 'unhide', fixture_admin());
    [$cid2] = comment_add(current_user(true), 'post', (int) $post['id'], 'And another thought.');
    same('approved', q_val('SELECT status FROM comments WHERE id = ?', [$cid2]));
    // Members-only content stays hidden from readers.
    $locked = q_one(POST_ROW_SQL . ' WHERE p.id = ?', [e3_post_row(['visibility' => 'members'])]);
    contains(t('members.only'), e3_get(\Site\Posts::class, 'show_blog', ['slug' => $locked['slug']], [], post_url($locked)));
    // Member account pages send readers to their own page.
    request('GET', '/account');
    try {
        \Account\Account::home([]);
        throw new AssertionError('expected a redirect');
    } catch (Redirect $r) {
        same('/comments/account', $r->location);
    }
    contains('Your reader account', e3_get(\Site\Readers::class, 'account', [], [], '/comments/account'));

    // An address with a member or staff account gets a password reminder, never a link.
    $rec->sent = [];
    act_as(null);
    $admin = fixture_admin();
    $adminEmail = (string) q_val('SELECT email FROM users WHERE id = ?', [$admin]);
    q("DELETE FROM rate_hits WHERE bucket LIKE 'form:%'");
    e3_post(\Site\Readers::class, 'request', ['name' => 'Imposter', 'email' => $adminEmail, 'return' => '/'] + e3_guard('reader'));
    same(1, count($rec->sent));
    not_contains('/comments/sign-in/', (string) $rec->sent[0]->text, 'no sign-in link for staff addresses');
    same(0, (int) q_val("SELECT COUNT(*) FROM user_tokens WHERE user_id = ? AND purpose = 'reader'", [$admin]));
    same($_SESSION['reader_sent'] ?? null, true, 'the same answer on screen');

    // Open redirect is refused.
    unset($_SESSION['reader_sent']);
    same('/comments/sign-in?return=%2F', e3_post(\Site\Readers::class, 'request', ['name' => 'X', 'email' => 'x@example.test', 'return' => '//evil.example'] + e3_guard('reader')));

    // Honeypot.
    e3_post(\Site\Readers::class, 'request', ['name' => 'Bot', 'email' => 'bot@example.test', 'return' => '/', 'website_url' => 'x'] + e3_guard('reader'));
    same(null, q_val('SELECT id FROM users WHERE email = ?', ['bot@example.test']));

    // Unopened sign-in requests are removed (L5: no account was ever made); deletion removes the account and comment text.
    same(null, q_val('SELECT id FROM users WHERE email = ?', ['x@example.test']));
    q("UPDATE reader_requests SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE email = 'x@example.test'");
    ok(readers_cleanup() >= 1);
    same(null, q_val('SELECT id FROM reader_requests WHERE email = ?', ['x@example.test']));
    act_as((int) $u['id']);
    request('POST', '/comments/account/delete', ['_csrf' => csrf_token()]);
    try {
        \Site\Readers::delete([]);
    } catch (Redirect) {
    }
    same(null, q_val('SELECT id FROM users WHERE id = ?', [$u['id']]));
    same('', (string) q_val('SELECT body FROM comments WHERE id = ?', [$cid]));

    // With membership on, reader sign-in is not offered.
    setting_set('features', ['membership' => true] + kind_default_features('creator'));
    ok(!reader_signin_on());
    same(404, throws(HttpException::class, fn () => e3_get(\Site\Readers::class, 'form'))->status);
    e_reset();
});

test('E3 admin: content types, nav, help pages and media references for the new tables', function (): void {
    e3_reset();
    act_as(fixture_admin());
    foreach (['portfolio', 'disciplines', 'authors', 'series', 'issues', 'podcast-shows', 'episodes', 'newsletter-topics'] as $type) {
        ok(content_type($type) !== null, "$type registered");
        ok(help_slug_for_admin_path('/admin/' . $type) !== null, "$type has a help page");
    }
    $nav = json_encode(admin_nav(current_user()), JSON_THROW_ON_ERROR);
    foreach (['/admin/portfolio', '/admin/authors', '/admin/issues', '/admin/podcast-shows', '/admin/subscribers'] as $href) {
        contains(str_replace('/', '\/', $href), $nav);
    }
    $media = e3_audio_media();
    $show = fixture_content('podcast-shows', ['title' => 'Refs', 'slug' => 'refs', 'status' => 'published']);
    fixture_content('episodes', ['show_id' => (string) $show, 'title' => 'Ref ep', 'slug' => 'ref-ep', 'audio_media_id' => (string) $media, 'episode_type' => 'full', 'status' => 'draft']);
    ok(media_usage($media) !== [], 'episode audio counts as in use');
    e_reset();
});
