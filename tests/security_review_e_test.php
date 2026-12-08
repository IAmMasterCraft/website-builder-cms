<?php
declare(strict_types=1);

// Security review of Addendum E: M1, M2, L3 to L9 and the podcast https note.

use Core\Redirect;

function sre_post(string $class, string $method, array $post, array $params = []): string
{
    request('POST', '/', $post + ['_csrf' => csrf_token()]);
    try {
        $class::$method($params);
    } catch (Redirect $r) {
        return $r->location;
    }
    throw new AssertionError('expected a redirect');
}

function sre_get(string $class, string $method, array $params = []): string
{
    request('GET', '/');
    ob_start();
    try {
        $class::$method($params);
    } finally {
        $html = (string) ob_get_clean();
    }
    return $html;
}

/** error_log() output written while $fn runs. */
function sre_log(callable $fn): string
{
    $file = tempnam(sys_get_temp_dir(), 'sre');
    $old = ini_set('error_log', $file);
    try {
        $fn();
    } finally {
        ini_set('error_log', (string) $old);
    }
    $log = (string) file_get_contents($file);
    unlink($file);
    return $log;
}

function sre_clear_caps(): void
{
    q("DELETE FROM rate_hits WHERE bucket LIKE 'mailto%' OR bucket LIKE 'form:%'");
}

// ---- M1 ------------------------------------------------------------------------------

test('Security E M1: the unsubscribe page never shows the preference link; it emails it on request (CSRF)', function (): void {
    $rec = rec_mailer();
    sre_clear_caps();
    $email = 'm1-' . bin2hex(random_bytes(3)) . '@example.test';
    db_insert('subscribers', ['email' => $email, 'first_name' => 'Mo', 'status' => 'active', 'source' => 't']);
    $token = unsubscribe_token($email);
    $page = sre_get(Site\Unsubscribe::class, 'show', ['token' => $token]);
    not_contains('/newsletter/preferences/', $page);
    contains('/unsubscribe/' . $token . '/manage-link', $page);
    request('POST', '/unsubscribe/' . $token . '/manage-link', []);
    throws(Throwable::class, fn () => Site\Unsubscribe::manageLink(['token' => $token]));
    same([], $rec->sent, 'nothing sent without the CSRF token');
    same('/newsletter', sre_post(Site\Unsubscribe::class, 'manageLink', [], ['token' => $token]));
    same([$email], $rec->to());
    contains('/newsletter/preferences/', (string) $rec->sent[0]->text);
    // After unsubscribing the "done" page does not show it either.
    request('POST', '/unsubscribe/' . $token, ['_csrf' => csrf_token()]);
    ob_start();
    Site\Unsubscribe::confirm(['token' => $token]);
    not_contains('/newsletter/preferences/', (string) ob_get_clean());
    // An address that is not a subscriber gets the same answer and no email.
    $rec->sent = [];
    $other = unsubscribe_token('nobody-' . bin2hex(random_bytes(3)) . '@example.test');
    same('/newsletter', sre_post(Site\Unsubscribe::class, 'manageLink', [], ['token' => $other]));
    same([], $rec->sent);
});

test('Security E M1: link tokens use a per-address secret; deleting or re-confirming revokes them; old unsubscribe links work until then', function (): void {
    $email = 'm1b-' . bin2hex(random_bytes(3)) . '@example.test';
    $sid = db_insert('subscribers', ['email' => $email, 'status' => 'active', 'source' => 't']);
    $prefs = newsletter_prefs_token($email);
    $unsub = unsubscribe_token($email);
    same($email, newsletter_prefs_verify($prefs));
    same($email, unsubscribe_verify($unsub));
    // The old deterministic form (HMAC of the address alone) no longer opens the preference centre.
    $plain = b64url($email) . '.' . substr(app_sign('newsletter-prefs|' . $email), 0, 32);
    same(null, newsletter_prefs_verify($plain));
    // ...but an unsubscribe link from an email sent before the change still unsubscribes.
    $legacy = b64url($email) . '.' . substr(app_sign('unsubscribe|' . $email), 0, 32);
    same($email, unsubscribe_verify($legacy));
    // The secrets table never holds the address in clear.
    same(0, (int) q_val('SELECT COUNT(*) FROM email_token_secrets WHERE email_hash = ?', [$email]));
    // Deleting the subscriber revokes every link sent before, legacy ones included.
    subscriber_delete($sid);
    same(null, newsletter_prefs_verify($prefs));
    same(null, unsubscribe_verify($unsub));
    same(null, unsubscribe_verify($legacy));
    // New links work again.
    same($email, unsubscribe_verify(unsubscribe_token($email)));
});

test('Security E M1: data export is a POST with CSRF, not a GET link', function (): void {
    $email = 'm1c-' . bin2hex(random_bytes(3)) . '@example.test';
    db_insert('subscribers', ['email' => $email, 'status' => 'active', 'source' => 't']);
    $token = newsletter_prefs_token($email);
    $routes = (string) file_get_contents(BASE . '/src/routes.php');
    not_contains("get(\$prefs . '/export'", $routes);
    contains("post(\$prefs . '/export'", $routes);
    request('POST', '/', []);
    throws(Throwable::class, fn () => Site\Newsletter::export(['token' => $token]));
    request('POST', '/', ['_csrf' => csrf_token()]);
    ob_start();
    try {
        Site\Newsletter::export(['token' => $token]);
    } finally {
        $json = (string) ob_get_clean();
    }
    same($email, json_decode($json, true)['email']);
    $page = sre_get(Site\Newsletter::class, 'preferences', ['token' => $token]);
    contains('action="/newsletter/preferences/' . $token . '/export"', $page);
});

// ---- M2 ------------------------------------------------------------------------------

test('Security E M2: per address and visitor, per address, per kind and overall caps; only sends count; the cap that refused is logged', function (): void {
    sre_clear_caps();
    $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
    $email = 'm2-' . bin2hex(random_bytes(3)) . '@example.test';
    ok(unsolicited_mail_allowed('contact_copy', $email));
    ok(unsolicited_mail_allowed('contact_copy', $email));
    $log = sre_log(fn () => ok(!unsolicited_mail_allowed('contact_copy', $email), 'third from the same visitor refused'));
    contains('per address and visitor', $log);
    // Someone else's burned bucket does not silence the address for a different visitor.
    $_SERVER['REMOTE_ADDR'] = '203.0.113.11';
    ok(unsolicited_mail_allowed('contact_copy', $email), 'another visitor can still trigger a copy');
    // The looser per-address ceiling across kinds and visitors.
    q("DELETE FROM rate_hits WHERE bucket LIKE 'mailto-addr:%'");
    for ($i = 0; $i < UNSOLICITED_ADDRESS_DAY_ALL; $i++) {
        rate_hit('mailto-addr:' . hash('sha256', $email));
    }
    $_SERVER['REMOTE_ADDR'] = '203.0.113.12';
    $log = sre_log(fn () => ok(!unsolicited_mail_allowed('event_guest', $email)));
    contains('per address limit', $log);
    // A refused request burned nothing: the kind and overall counts did not move.
    $kindBefore = (int) q_val("SELECT COUNT(*) FROM rate_hits WHERE bucket = 'mailto-kind:event_guest'");
    ok(!unsolicited_mail_allowed('event_guest', $email));
    same($kindBefore, (int) q_val("SELECT COUNT(*) FROM rate_hits WHERE bucket = 'mailto-kind:event_guest'"));

    // One kind's hourly cap does not stop the others.
    sre_clear_caps();
    for ($i = 0; $i < UNSOLICITED_KIND_PER_HOUR; $i++) {
        rate_hit('mailto-kind:newsletter_confirm');
    }
    $log = sre_log(fn () => ok(!unsolicited_mail_allowed('newsletter_confirm', 'fresh-' . bin2hex(random_bytes(3)) . '@example.test')));
    contains('per kind', $log);
    ok(unsolicited_mail_allowed('booking_received', 'fresh-' . bin2hex(random_bytes(3)) . '@example.test'), 'bookings still send');
    // The overall cap is higher than one kind's.
    ok(UNSOLICITED_PER_HOUR > UNSOLICITED_KIND_PER_HOUR * 3);
    sre_clear_caps();
    for ($i = 0; $i < UNSOLICITED_PER_HOUR; $i++) {
        rate_hit('mailto-all');
    }
    $log = sre_log(fn () => ok(!unsolicited_mail_allowed('booking_received', 'fresh-' . bin2hex(random_bytes(3)) . '@example.test')));
    contains('overall', $log);
    sre_clear_caps();
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
});

// ---- L3 ------------------------------------------------------------------------------

test('Security E L3: one-time links are spent by one conditional update (reader, verify, password reset, newsletter confirm)', function (): void {
    $uid = fixture_member('unverified');
    $t = user_token_create($uid, 'verify');
    ok(user_token_spend($t, 'verify'));
    ok(!user_token_spend($t, 'verify'), 'a second spend of the same token fails');
    same(null, account_verify($t), 'and the verify link does nothing');
    $t2 = user_token_create($uid, 'verify');
    q("UPDATE user_tokens SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE token_hash = ?", [hash('sha256', $t2)]);
    ok(!user_token_spend($t2, 'verify'), 'expired tokens are not spent');

    // Reader links.
    $rec = rec_mailer();
    sre_clear_caps();
    $email = 'l3-' . bin2hex(random_bytes(3)) . '@example.test';
    reader_request_link('Lee', $email, '/');
    preg_match('#/comments/sign-in/([a-f0-9]{64})#', (string) $rec->sent[0]->text, $m);
    $id = reader_consume($m[1]);
    ok($id !== null);
    same(null, reader_consume($m[1]), 'the second use fails');
    same(1, (int) q_val('SELECT COUNT(*) FROM users WHERE email = ?', [$email]), 'one account');

    // Password reset: the second completion with the same link fails.
    $member = fixture_member();
    $reset = create_password_reset($member);
    ok(complete_password_reset($reset, 'a-long-new-passphrase-1'));
    ok(!complete_password_reset($reset, 'another-long-passphrase-2'));

    // Newsletter confirmation.
    sre_clear_caps();
    $nl = 'l3n-' . bin2hex(random_bytes(3)) . '@example.test';
    $rec->sent = [];
    newsletter_subscribe(['email' => $nl, 'first_name' => 'N', 'topics' => []], 'test');
    preg_match('#/newsletter/confirm/([a-f0-9]{64})#', (string) $rec->sent[0]->text, $m);
    ok(newsletter_confirm($m[1]) !== null);
    same(null, newsletter_confirm($m[1]));
    $src = (string) file_get_contents(BASE . '/src/lib/readers.php') . file_get_contents(BASE . '/src/lib/members.php') . file_get_contents(BASE . '/src/lib/auth.php');
    not_contains("SET used_at = UTC_TIMESTAMP() WHERE token_hash = ?', [hash", $src, 'no unconditional spends left');
});

// ---- L4 and L5 -----------------------------------------------------------------------

test('Security E L4/L5: asking for a reader link creates no account and hashes no password; a suspended reader gets nothing', function (): void {
    $rec = rec_mailer();
    sre_clear_caps();
    $email = 'l5-' . bin2hex(random_bytes(3)) . '@example.test';
    $users = (int) q_val('SELECT COUNT(*) FROM users');
    same('link', reader_request_link('Pat', $email, '/'));
    same($users, (int) q_val('SELECT COUNT(*) FROM users'), 'no user row until the link is used');
    same(1, (int) q_val('SELECT COUNT(*) FROM reader_requests WHERE email = ?', [$email]));
    // Asking again replaces the request: one open link per address.
    sre_clear_caps();
    reader_request_link('Pat', $email, '/');
    same(1, (int) q_val('SELECT COUNT(*) FROM reader_requests WHERE email = ?', [$email]));
    $src = (string) file_get_contents(BASE . '/src/lib/readers.php');
    $fn = substr($src, (int) strpos($src, 'function reader_request_link'), 2500);
    not_contains('create_user(', substr($fn, 0, (int) strpos($fn, "\n}\n")), 'no account (and no password hash) on request');
    // Suspended reader.
    $sus = create_user('sus-' . bin2hex(random_bytes(3)) . '@example.test', bin2hex(random_bytes(8)), 'reader', 'Sus', 'suspended');
    $susEmail = (string) q_val('SELECT email FROM users WHERE id = ?', [$sus]);
    $rec->sent = [];
    sre_clear_caps();
    same('limited', reader_request_link('Sus', $susEmail, '/'));
    same([], $rec->sent);
    same(0, (int) q_val('SELECT COUNT(*) FROM reader_requests WHERE email = ?', [$susEmail]));
});

test('Security E L5: a reader\'s comments wait for a moderator until one is published; members are never held', function (): void {
    $post = (int) q_val("SELECT id FROM posts WHERE status = 'published' AND allow_comments = 1 LIMIT 1");
    if ($post === 0) {
        $cat = (int) q_val("SELECT id FROM categories WHERE is_base = 1 LIMIT 1");
        $post = fixture_content('posts', ['title' => 'L5 post', 'category_id' => (string) $cat, 'body' => '<p>x</p>', 'status' => 'published', 'publish_at' => utc_now(), 'visibility' => 'public', 'allow_comments' => '1']);
    }
    $saved = setting('features');
    setting_set('features', ['comments' => true, 'membership' => false] + kind_default_features('charity'));
    try {
        $reader = create_user('l5r-' . bin2hex(random_bytes(3)) . '@example.test', bin2hex(random_bytes(8)), 'reader', 'Rita', 'active');
        $r = q_one('SELECT * FROM users WHERE id = ?', [$reader]);
        ok(reader_is_new($r));
        [$c1] = comment_add($r, 'post', $post, 'First words');
        same('first', q_val('SELECT hidden_reason FROM comments WHERE id = ?', [$c1]));
        [$c2] = comment_add($r, 'post', $post, 'Second words before review');
        same('hidden', q_val('SELECT status FROM comments WHERE id = ?', [$c2]), 'still held until a moderator publishes one');
        // Admin queue shows it with a Publish button.
        act_as(fixture_admin());
        $html = sre_get(Admin\Comments::class, 'index');
        contains('First words', $html);
        contains('first comment: waiting', $html);
        comment_moderate($c1, 'keep', fixture_admin());
        same('approved', q_val('SELECT status FROM comments WHERE id = ?', [$c1]));
        [$c3] = comment_add($r, 'post', $post, 'Third words');
        same('approved', q_val('SELECT status FROM comments WHERE id = ?', [$c3]));
        $m = q_one('SELECT * FROM users WHERE id = ?', [fixture_member()]);
        [$c4] = comment_add($m, 'post', $post, 'Member words');
        same('approved', q_val('SELECT status FROM comments WHERE id = ?', [$c4]));
        q('DELETE FROM comments WHERE id IN (?, ?, ?, ?)', [$c1, $c2, $c3, $c4]);
    } finally {
        setting_set('features', $saved);
        act_as(null);
    }
});

// ---- L6 ------------------------------------------------------------------------------

test('Security E L6: signing up again does not change a pending or unsubscribed record until confirmed', function (): void {
    $rec = rec_mailer();
    sre_clear_caps();
    $topics = array_map('intval', array_column(q_all('SELECT id FROM newsletter_topics ORDER BY id'), 'id'));
    if (count($topics) < 2) {
        $topics[] = db_insert('newsletter_topics', ['name' => 'L6 one', 'slug' => 'l6-one-' . bin2hex(random_bytes(2))]);
        $topics[] = db_insert('newsletter_topics', ['name' => 'L6 two', 'slug' => 'l6-two-' . bin2hex(random_bytes(2))]);
    }
    $email = 'l6-' . bin2hex(random_bytes(3)) . '@example.test';
    $sid = db_insert('subscribers', ['email' => $email, 'first_name' => 'Original', 'status' => 'unsubscribed', 'source' => 'first form', 'consent_ip' => '198.51.100.1', 'unsubscribed_at' => utc_now()]);
    subscriber_set_topics($sid, [$topics[0]]);
    newsletter_subscribe(['email' => $email, 'first_name' => 'Mallory', 'topics' => [$topics[1]]], 'attacker form');
    $row = subscriber_find_by_email($email);
    same('Original', $row['first_name']);
    same('unsubscribed', $row['status']);
    same('first form', $row['source']);
    same([$topics[0]], subscriber_topic_ids($sid));
    preg_match('#/newsletter/confirm/([a-f0-9]{64})#', (string) $rec->sent[0]->text, $m);
    ok(newsletter_confirm($m[1]) !== null);
    $row = subscriber_find_by_email($email);
    same('Mallory', $row['first_name'], 'applied by the confirmation');
    same('active', $row['status']);
    same('attacker form', $row['source']);
    same([$topics[1]], subscriber_topic_ids($sid));
    same(null, $row['pending_changes']);
    // A re-sign-up never confirmed lapses with the cleanup.
    sre_clear_caps();
    q("UPDATE subscribers SET status = 'unsubscribed' WHERE id = ?", [$sid]);
    newsletter_subscribe(['email' => $email, 'first_name' => 'Later', 'topics' => []], 'x');
    q('UPDATE subscribers SET confirm_sent_at = UTC_TIMESTAMP() - INTERVAL 30 DAY WHERE id = ?', [$sid]);
    newsletter_cleanup();
    $row = subscriber_find_by_email($email);
    ok($row !== null && $row['pending_changes'] === null && $row['confirm_hash'] === null, 'kept, with its waiting changes dropped');
});

// ---- L7 ------------------------------------------------------------------------------

test('Security E L7: retention and cleanup jobs run even while their feature is off', function (): void {
    $saved = setting('features');
    setting_set('features', ['comments' => false, 'campaigns' => false, 'bookings' => false] + kind_default_features('charity'));
    try {
        $jobs = array_keys(cron_jobs());
        foreach (['readers_cleanup', 'newsletter_cleanup', 'booking_retention'] as $job) {
            ok(in_array($job, $jobs, true), "$job runs");
        }
        ok(!in_array('booking_notices', $jobs, true) && !in_array('campaigns_due', $jobs, true), 'sending jobs still follow their feature');
    } finally {
        setting_set('features', $saved);
    }
});

// ---- L8 ------------------------------------------------------------------------------

test('Security E L8: booking name and phone lose CR, LF and tabs; the admin message matches what happened to the email', function (): void {
    [$v] = booking_validate(['kind' => 'enquiry', 'name' => "Eve\r\nBcc: x@example.test", 'email' => 'eve@example.test', 'phone' => "0123\t456\n789", 'message' => 'Hi', 'consent' => '1']);
    same('Eve Bcc: x@example.test', $v['name']);
    same('0123 456 789', $v['phone']);

    $saved = setting('features');
    site_kind_apply('business', true);
    try {
        $admin = fixture_admin();
        act_as($admin);
        $user = current_user(true);
        $make = static function (string $email): array {
            [$v] = booking_validate(['kind' => 'enquiry', 'name' => 'Pat', 'email' => $email, 'phone' => '', 'message' => 'Hello', 'consent' => '1']);
            return booking_create($v);
        };
        $rec = rec_mailer();
        same('sent', booking_send($make('ok-' . bin2hex(random_bytes(3)) . '@example.test'), 'reply', 'Thanks', $user, 'Re'));
        $rec->failNext = 1;
        same('queued', booking_send($make('later-' . bin2hex(random_bytes(3)) . '@example.test'), 'reply', 'Thanks', $user, 'Re'));
        $bounced = 'gone-' . bin2hex(random_bytes(3)) . '@example.test';
        email_suppress($bounced, 'hard_bounce');
        same('not_sent', booking_send($make($bounced), 'reply', 'Thanks', $user, 'Re'));
        // The admin screen says so.
        $b = $make($bounced);
        sre_post(Admin\Bookings::class, 'reply', ['subject' => 'Re', 'message' => 'Thanks'], ['id' => (string) $b['id']]);
        $flash = json_encode($_SESSION['flash'] ?? [], JSON_UNESCAPED_UNICODE);
        contains('could not be sent', $flash);
        not_contains('retried', $flash);
    } finally {
        setting_set('features', $saved);
        site_kind_apply('charity', false);
        act_as(null);
    }
});

// ---- L9 and the podcast note ---------------------------------------------------------------

test('Security E L9: XML output and CDATA drop characters XML forbids; INFO: podcast audio links must be https', function (): void {
    same('ab', xml_e("a\x01b"));
    same("a\tb\nc", xml_e("a\tb\nc"));
    same('<![CDATA[xy]]>', xml_cdata("x\x0By"));
    same('<![CDATA[a]]]]><![CDATA[>b]]>', xml_cdata('a]]>b'));
    $show = ['title' => "Show\x02", 'slug' => 'l9-show', 'description' => "D\x1F", 'language' => 'en', 'author' => 'A', 'category' => 'Arts', 'explicit' => 0,
        'show_type' => 'episodic', 'owner_email' => '', 'cover_media_id' => null, 'id' => 0, 'summary' => '', 'author_name' => ''];
    $ep = ['title' => "Ep\x07", 'guid' => 'g-1', 'slug' => 'ep', 'summary' => '', 'show_notes' => "<p>Notes\x08 here</p>", 'publish_at' => utc_now(), 'created_at' => utc_now(),
        'audio_media_id' => null, 'audio_url' => 'https://cdn.example.test/ep.mp3', 'audio_length' => 10, 'audio_type' => 'audio/mpeg', 'duration_seconds' => 60,
        'season' => null, 'episode_number' => null, 'episode_type' => 'full', 'explicit' => 0, 'cover_media_id' => null, 'show_id' => 0];
    $xml = podcast_feed_xml($show, [$ep]);
    $prev = libxml_use_internal_errors(true);
    ok(simplexml_load_string($xml) !== false, 'the feed parses');
    libxml_use_internal_errors($prev);

    // INFO: https only.
    same(null, episode_audio(['audio_media_id' => null, 'audio_url' => 'http://cdn.example.test/ep.mp3']));
    ok(episode_audio(['audio_media_id' => null, 'audio_url' => 'https://cdn.example.test/ep.mp3', 'audio_length' => 1, 'audio_type' => 'audio/mpeg']) !== null);
    $errors = [];
    episode_validate(['audio_url' => 'http://cdn.example.test/ep.mp3', 'status' => 'draft'], [], $errors, null);
    ok(isset($errors['audio_url']), 'http refused');
    $errors = [];
    episode_validate(['audio_url' => 'https://cdn.example.test/ep.mp3', 'status' => 'draft'], [], $errors, null);
    ok(!isset($errors['audio_url']), 'https accepted');
});
