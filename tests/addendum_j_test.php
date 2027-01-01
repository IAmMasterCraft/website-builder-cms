<?php
declare(strict_types=1);

// Addendum J: forms (J1), hidden from search engines (J2), event and post details (J3), the audit log's limit (J5).

function j_question(string $type, string $label, bool $required = false, array $options = [], ?string $id = null): array
{
    return ['id' => $id ?? form_question_id(), 'type' => $type, 'label' => $label, 'hint' => '', 'required' => $required, 'options' => $options];
}

function j_form(array $questions, array $set = []): array
{
    $id = db_insert('forms', $set + ['title' => 'Fair feedback', 'slug' => 'fair-' . bin2hex(random_bytes(3)), 'intro' => '', 'fields' => json_encode($questions)]);
    return form_find($id);
}

/** One request to a handler: where it redirected, what it printed, or the HTTP status it refused with. */
function j_run(callable $fn): array
{
    $level = ob_get_level();
    ob_start();
    try {
        $fn();
        return ['location' => '', 'html' => (string) ob_get_contents(), 'status' => 200];
    } catch (Core\Redirect $r) {
        return ['location' => $r->location, 'html' => '', 'status' => $r->status];
    } catch (Core\HttpException $e) {
        return ['location' => '', 'html' => '', 'status' => $e->status];
    } finally {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    }
}

function j_send(array $form, array $post, array $files = [], int $age = 10): array
{
    $ts = time() - $age;
    request('POST', form_url($form), $post + ['_csrf' => csrf_token(), 'form_ts' => $ts . '.' . substr(app_sign('form-' . $form['id'] . '|' . $ts), 0, 32)]);
    $_FILES = $files;
    return j_run(static fn () => \Site\Forms::send(['slug' => $form['slug']]));
}

function j_partial(array $form): string
{
    request('GET', '/some-page');
    return view('partials/form_builder_form', ['form' => $form, 'preview' => false, 'sub' => 'h3']);
}

// ---- J1: building ------------------------------------------------------------------------

test('J1 editor rows become questions: order, ids, choices; empty and removed rows are left out', function (): void {
    [$q, $errors] = form_questions_from_input([
        ['id' => 'qaaaaaaaa', 'type' => 'text', 'label' => 'Name', 'required' => '1', 'pos' => '2'],
        ['id' => 'qbbbbbbbb', 'type' => 'select', 'label' => 'Day', 'options' => " Monday \r\n\r\nTuesday\nMonday", 'pos' => '1'],
        ['id' => 'qaaaaaaaa', 'type' => 'info', 'label' => 'Thanks', 'required' => '1', 'pos' => '3'],
        ['id' => 'qcccccccc', 'type' => 'text', 'label' => 'Gone', 'remove' => '1'],
        ['type' => 'text', 'label' => '', 'pos' => '9'],
        'not a row',
    ]);
    same([], $errors);
    same(['Day', 'Name', 'Thanks'], array_column($q, 'label'));
    same(['Monday', 'Tuesday'], $q[0]['options']);
    same('qaaaaaaaa', $q[1]['id'], 'an id stays with its question');
    ok($q[2]['id'] !== 'qaaaaaaaa' && preg_match('/^q[a-f0-9]{8}$/', $q[2]['id']) === 1, 'a repeated id is replaced');
    same(false, $q[2]['required'], 'a heading is never required');
});

test('J1 editor rows that cannot work are refused', function (): void {
    $e = static fn (array $rows): array => array_keys(form_questions_from_input($rows)[1]);
    same(['0.options'], $e([['type' => 'radio', 'label' => 'Pick', 'options' => 'Only one']]));
    same(['0.label'], $e([['type' => 'text', 'label' => str_repeat('a', 201)]]));
    same(['0.type'], $e([['type' => 'script', 'label' => 'x']]));
    same(['questions'], $e([]));
    same(['questions'], $e([['type' => 'info', 'label' => 'Only words']]));
    same(['questions'], $e(array_fill(0, 4, ['type' => 'file', 'label' => 'File'])));
    same(['questions'], $e(array_fill(0, 41, ['type' => 'text', 'label' => 'Q'])));
});

test('J1 a form is made, renamed and deleted in the admin area; its old address leads to the new one', function (): void {
    act_as(fixture_admin('admin', ['communications']));
    $post = ['title' => 'Volunteer day', 'status' => 'open', 'access' => 'public', 'retention_months' => '12', 'q' => [['type' => 'text', 'label' => 'Name']]];
    request('POST', '/admin/forms', $post + ['_csrf' => csrf_token()]);
    $r = j_run(static fn () => \Admin\Forms::store([]));
    ok(preg_match('#^/admin/forms/(\d+)$#', $r['location'], $m) === 1, 'saved');
    $form = form_find((int) $m[1]);
    same(['volunteer-day', 12, 0], [$form['slug'], (int) $form['retention_months'], (int) $form['notify']]);
    request('POST', '/admin/forms/' . $form['id'], ['slug' => 'helpers'] + $post + ['_csrf' => csrf_token()]);
    j_run(static fn () => \Admin\Forms::update(['id' => $form['id']]));
    same('/forms/helpers', redirect_for_request('/forms/volunteer-day')[0] ?? null);
    act_as(fixture_admin('admin', ['content']));
    request('GET', '/admin/forms');
    same(403, j_run(static fn () => \Admin\Forms::index([]))['status'], 'another permission is not enough');
});

test('J1 without JavaScript: after a mistake the new questions, and the ones to remove, are still there', function (): void {
    act_as(fixture_admin('admin', ['communications']));
    $post = ['title' => '', 'status' => 'open', 'access' => 'public', 'retention_months' => '12', 'q' => [
        '0' => ['id' => 'q0000000d', 'type' => 'text', 'label' => 'Old one', 'remove' => '1'], 's1' => ['type' => 'text', 'label' => 'Town'], 's2' => ['type' => 'text', 'label' => '']]];
    request('POST', '/admin/forms', $post + ['_csrf' => csrf_token()]);
    $html = j_run(static fn () => \Admin\Forms::store([]))['html'];
    http_response_code(200);
    preg_match('#<main.*</main>#s', preg_replace('#<template.*?</template>#s', '', $html), $m);
    preg_match_all('/name="(q\[[^"]+\[label\])" value="([^"]*)"/', $m[0], $n);
    same(array_unique($n[1]), $n[1], 'no name twice');
    same(['Old one', 'Town', '', '', ''], $n[2]);
    same(1, preg_match_all('/\[remove\]" value="1" checked/', $m[0]));
});

// ---- J1: answering -----------------------------------------------------------------------

test('J1 answers are checked against the saved questions, never against the post', function (): void {
    $q = [j_question('text', 'Name', true, [], 'q00000001'), j_question('email', 'Email', false, [], 'q00000002'), j_question('number', 'Seats', false, [], 'q00000003'),
        j_question('date', 'Day', false, [], 'q00000004'), j_question('select', 'Size', true, ['S', 'M'], 'q00000005'), j_question('checks', 'Topics', false, ['Art', 'Sport'], 'q00000006'),
        j_question('tick', 'I agree', true, [], 'q00000007'), j_question('tel', 'Phone', false, [], 'q00000008'), j_question('info', 'Part two')];
    $good = ['q00000001' => ' Ada ', 'q00000002' => 'ada@example.org', 'q00000003' => '2,5', 'q00000004' => '2027-02-28', 'q00000005' => 'M', 'q00000006' => ['Sport'], 'q00000007' => '1', 'q00000008' => '+44 (0)20 7946 0000', 'q99999999' => 'extra'];
    $r = form_check_answers($q, $good, []);
    same([], $r['errors']);
    same(['Ada', 'ada@example.org', '2,5', '2027-02-28', 'M', ['Sport'], 'Yes', '+44 (0)20 7946 0000'], array_column($r['answers'], 'value'));
    $bad = ['q00000002' => 'nope', 'q00000003' => 'two', 'q00000004' => '2027-02-30', 'q00000005' => 'XL', 'q00000006' => ['Art', 'Other'], 'q00000007' => 'yes', 'q00000008' => 'call me'];
    same(['q00000001', 'q00000002', 'q00000003', 'q00000004', 'q00000005', 'q00000006', 'q00000007', 'q00000008'], array_keys(form_check_answers($q, $bad, [])['errors']));
    $odd = ['q00000001' => ['array'], 'q00000005' => 'S', 'q00000006' => 'Art', 'q00000007' => '1'];
    same(['q00000001'], array_keys(form_check_answers($q, $odd, [])['errors']), 'arrays where text belongs count as empty');
});

test('J1 sending: stored with the wording of that day, emailed without the answers, shown once', function (): void {
    act_as(null);
    $q = [j_question('text', 'Your name', true), j_question('textarea', 'Comments')];
    $form = j_form($q, ['success_message' => 'Thanks a lot!', 'notify_email' => 'desk@example.org']);
    $box = rec_mailer();
    try {
        $r = j_send($form, [$q[0]['id'] => '<b>Ada</b>', $q[1]['id'] => 'Secret text', 'return' => '/some-page']);
    } finally {
        mailer(null, true);
    }
    same('/some-page#form-' . $form['id'], $r['location']);
    $entry = q_one('SELECT * FROM form_entries WHERE form_id = ?', [$form['id']]);
    same('<b>Ada</b>, Secret text', form_entry_summary($entry));
    same(1, count($box->sent), 'one email');
    $mail = $box->sent[0]->text . $box->sent[0]->html;
    contains('/admin/forms/' . $form['id'] . '/answers/' . $entry['id'], $mail);
    not_contains('Secret text', $mail);
    contains('Thanks a lot!', j_partial($form));
    not_contains('Thanks a lot!', j_partial($form), 'only once');
    q('UPDATE forms SET fields = ? WHERE id = ?', [json_encode([['label' => 'Full name'] + $q[0]]), $form['id']]);
    same('Your name', form_entry_answers($entry)[0]['label'], 'the old wording stays');
    same([['Sent', 'Full name', 'Comments (removed question)'], [fmt_date($entry['created_at'], 'Y-m-d H:i'), '<b>Ada</b>', 'Secret text']], iterator_to_array(form_csv_rows(form_find((int) $form['id'])), false));
});

test('J1 mistakes come back with what was typed; robots, a closed form and other people’s forms are refused', function (): void {
    act_as(null);
    $q = [j_question('email', 'Email', true), j_question('text', 'Town')];
    $form = j_form($q);
    $count = static fn (): int => (int) q_val('SELECT COUNT(*) FROM form_entries WHERE form_id = ?', [$form['id']]);
    j_send($form, [$q[0]['id'] => 'x"y', $q[1]['id'] => 'Leeds']);
    $html = j_partial($form);
    contains('Enter a valid email address.', $html);
    contains('value="x&quot;y"', $html);
    contains('value="Leeds"', $html);
    $good = [$q[0]['id'] => 'a@example.org'];
    j_send($form, $good, [], 1);
    j_send($form, $good + ['website_url' => 'http://spam.example']);
    same(0, $count(), 'too fast, trap field');
    same(419, (static function () use ($form, $good): int { request('POST', form_url($form), $good); return j_run(static fn () => \Site\Forms::send(['slug' => $form['slug']]))['status']; })(), 'no token');
    q("UPDATE forms SET closes_on = '2020-01-01', closed_message = 'Too late' WHERE id = ?", [$form['id']]);
    j_send($form, $good);
    same(0, $count(), 'closed');
    contains('Too late', j_partial(form_find((int) $form['id'])));
    q("UPDATE forms SET closes_on = ?, access = 'members' WHERE id = ?", [(new DateTimeImmutable('now', site_tz()))->format('Y-m-d'), $form['id']]);
    j_send($form, $good);
    same(0, $count(), 'members only');
    contains('/login?next=%2Fsome-page', j_partial(form_find((int) $form['id'])));
    act_as(fixture_member());
    j_send($form, $good);
    same(1, $count(), 'a member, on the last day');
    setting_set('features', ['forms' => false]);
    same(404, j_send($form, $good)['status'], 'switched off');
    setting_set('features', []);
});

test('J1 the hourly limit per network address', function (): void {
    act_as(null);
    $q = [j_question('text', 'Name', true)];
    $form = j_form($q, ['notify' => 0]);
    for ($i = 0; $i < FORM_ANSWERS_PER_HOUR + 2; $i++) {
        j_send($form, [$q[0]['id'] => 'n' . $i]);
    }
    same(FORM_ANSWERS_PER_HOUR, (int) q_val('SELECT COUNT(*) FROM form_entries WHERE form_id = ?', [$form['id']]));
});

test('J1 files: checked by content, private to those who read answers, erased with the answer, the form and the account', function (): void {
    $member = fixture_member();
    act_as($member);
    $q = [j_question('file', 'CV', true, [], 'q0000000f')];
    $form = j_form($q);
    $bad = form_check_answers($q, [], ['q0000000f' => h2_file('php')], false);
    ok(isset($bad['errors']['q0000000f']) && $bad['uploads'] === [], 'a script named .pdf');
    $store = static fn (): int => form_entry_store($form, form_check_answers($q, [], ['q0000000f' => h2_file('pdf')], false), $member, false);
    $id = $store();
    $a = attachments_for('form_entry', $id)[0];
    $entry = q_one('SELECT * FROM form_entries WHERE id = ?', [$id]);
    same((int) $a['media_id'], form_entry_answers($entry)[0]['media']);
    $media = media_find((int) $a['media_id']);
    same(false, media_can_view($media, null));
    $user = static function (?int $uid): ?array { act_as($uid); return current_user(); };
    same(false, attachment_can_view($a, $user(null)));
    same(false, attachment_can_view($a, $user($member)), 'not even the sender');
    same(false, attachment_can_view($a, $user(fixture_admin('admin', ['content']))));
    same(true, attachment_can_view($a, $user(fixture_admin('admin', ['communications']))));
    $scoped = fixture_admin('admin', ['communications']);
    q('UPDATE users SET scoped = 1 WHERE id = ?', [$scoped]);
    same(false, attachment_can_view($a, $user($scoped)), 'not a chapter admin');
    $gone = static fn (array $m): bool => q_val('SELECT 1 FROM media WHERE id = ?', [$m['id']]) === null && !is_file(BASE . '/storage/originals/' . $m['path']);
    form_entries_delete([$id]);
    ok($gone($media), 'with the answer');
    $m2 = media_find((int) attachments_for('form_entry', $store())[0]['media_id']);
    same(1, count(form_entries_export($member)));
    account_delete($member);
    ok($gone($m2), 'with the account');
    act_as(null);
    $id3 = form_entry_store($form, form_check_answers($q, [], ['q0000000f' => h2_file('png')], false), null, false);
    $m3 = media_find((int) attachments_for('form_entry', $id3)[0]['media_id']);
    same(1, form_delete((int) $form['id']));
    ok($gone($m3), 'with the form');
});

test('J1 answers past the limit are erased, files included, also with the feature off', function (): void {
    $q = [j_question('file', 'Photo', false, [], 'q0000000a')];
    $form = j_form($q, ['retention_months' => 6]);
    $forever = j_form($q, ['retention_months' => 0]);
    $add = static function (array $f, string $when) use ($q): int {
        $id = form_entry_store($f, form_check_answers($q, [], ['q0000000a' => h2_file('png')], false), null, false);
        q('UPDATE form_entries SET created_at = ? WHERE id = ?', [$when, $id]);
        return $id;
    };
    $now = strtotime('2027-07-01 12:00 UTC');
    $old = $add($form, '2026-12-31 00:00:00');
    $new = $add($form, '2027-01-02 00:00:00');
    $kept = $add($forever, '2001-01-01 00:00:00');
    setting_set('features', ['forms' => false]);
    ok(isset(cron_jobs()['form_retention']), 'the job stays');
    same('1 answer removed', cron_form_retention($now));
    setting_set('features', []);
    same([], attachments_for('form_entry', $old));
    same(2, (int) q_val('SELECT COUNT(*) FROM form_entries WHERE id IN (?, ?)', [$new, $kept]));
});

test('J1 the page section shows the form, and a page with the same form twice keeps its ids apart', function (): void {
    act_as(null);
    $q = [j_question('radio', 'Lunch', false, ['Fish & chips', 'None'], 'q0000000b'), j_question('info', 'Last part')];
    $form = j_form($q, ['intro' => "Two\nlines"]);
    $s = builder_new_section('form');
    $s['settings']['form_id'] = (string) $form['id'];
    request('GET', '/lunch');
    $html = builder_render([$s, ['id' => 'other'] + $s], ['viewer' => null, 'page' => ['id' => 1], 'preview' => false]);
    contains('action="/forms/' . $form['slug'] . '"', $html);
    contains('value="Fish &amp; chips"', $html);
    contains('<h3>Last part</h3>', $html);
    contains("Two<br />\nlines", $html);
    preg_match_all('/ id="([^"]+)"/', $html, $m);
    same(array_unique($m[1]), $m[1], 'unique ids');
    $s['settings']['form_id'] = '999999';
    not_contains('<form', builder_render([$s], ['viewer' => null, 'page' => ['id' => 1], 'preview' => false]), 'a deleted form leaves nothing');
});

test('J1 files have a daily limit per network address and for the site; refused ones claim nothing', function (): void {
    q("DELETE FROM rate_hits WHERE bucket LIKE 'form-files%'");
    same([], form_files_take(0, '192.0.2.1'));
    for ($i = 0; $i < intdiv(FORM_FILES_PER_ADDRESS, 3); $i++) {
        ok(form_files_take(3, '192.0.2.1') !== null);
    }
    same(null, form_files_take(1, '192.0.2.1'));
    for ($i = FORM_FILES_PER_ADDRESS; $i + 3 <= FORM_FILES_PER_DAY; $i += 3) {
        ok(form_files_take(3, '192.0.2.' . (2 + intdiv($i, 30))) !== null);
    }
    same(null, form_files_take(3, '198.51.100.7'));
    same(0, (int) q_val("SELECT COUNT(*) FROM rate_hits WHERE bucket = 'form-files:198.51.100.7'"));
    q("DELETE FROM rate_hits WHERE bucket LIKE 'form-files%'");
});

test('J1 a blog reader who closes their account takes their answers and files along', function (): void {
    $uid = db_insert('users', ['email' => 'j-reader@example.org', 'password_hash' => '', 'role' => 'reader', 'display_name' => 'Rea', 'status' => 'active']);
    $q = [j_question('file', 'Photo', false, [], 'q0000000c')];
    $id = form_entry_store(j_form($q), form_check_answers($q, [], ['q0000000c' => h2_file('png')], false), $uid, false);
    $m = media_find((int) attachments_for('form_entry', $id)[0]['media_id']);
    reader_delete_account($uid);
    same(null, q_val('SELECT id FROM form_entries WHERE id = ?', [$id]));
    ok(!is_file(BASE . '/storage/originals/' . $m['path']));
});

test('J1 an address typed by a visitor cannot add a hidden copy to a mail link', function (): void {
    same('mailto:jo+x@example.org', str_replace('%2B', '+', mailto_url('jo+x@example.org')));
    not_contains('?', mailto_url('x?bcc=evil%40example.org&y@example.com'));
});

// ---- J2: hidden from search engines -------------------------------------------------------

test('J2 off by default; on, pages ask not to be listed and the sitemap is gone, while crawling stays open', function (): void {
    act_as(null);
    same(false, search_hidden());
    $robots = static fn (): string => j_run(static fn () => \Site\Feeds::robots([]))['html'];
    contains('Sitemap: ', $robots());
    setting_set('site.hide_from_search', true);
    not_contains('Sitemap', $robots());
    not_contains("Disallow: /\n", $robots());
    same(404, j_run(static fn () => \Site\Feeds::sitemap([]))['status']);
    request('GET', '/news');
    $html = j_run(static fn () => \Site\Posts::index_news([]))['html'];
    contains('<meta name="robots" content="noindex, nofollow">', $html);
    not_contains('/sitemap.xml', $html);
    $site = array_column(health_checks()['Mail and site'], null, 'label')['Search engines'];
    same('warn', $site['status']);
    setting_set('site.hide_from_search', false);
    not_contains('name="robots"', j_run(static fn () => \Site\Posts::index_news([]))['html']);
});

// ---- J3: events and posts --------------------------------------------------------------------

test('J3 an event describes itself: times with offset, place and online, without the joining link', function (): void {
    $e = ['id' => 1, 'title' => 'Open day </script>', 'slug' => 'open-day', 'summary' => 'Come along', 'body' => '', 'start_at' => '2027-07-01 09:00:00', 'end_at' => '2027-07-01 11:00:00', 'timezone' => 'Europe/London',
        'venue_name' => 'Town Hall', 'venue_address' => "1 High Street\nLeeds", 'online_url' => 'https://meet.example/secret', 'visibility' => 'public', 'status' => 'published', 'publish_at' => null];
    $d = event_jsonld($e, '/uploads/x.jpg');
    same(['2027-07-01T10:00:00+01:00', '2027-07-01T12:00:00+01:00'], [$d['startDate'], $d['endDate']]);
    same('https://schema.org/MixedEventAttendanceMode', $d['eventAttendanceMode']);
    same(['@type' => 'Place', 'name' => 'Town Hall', 'address' => '1 High Street, Leeds'], $d['location'][0]);
    same([base_url('/uploads/x.jpg')], $d['image']);
    $html = jsonld_html($d);
    not_contains('meet.example', $html);
    same(1, substr_count($html, '</script>'), 'a title cannot close the block');
    $bare = event_jsonld(['venue_name' => '', 'venue_address' => '', 'online_url' => '', 'end_at' => null, 'summary' => '', 'body' => ''] + $e);
    same(['@context', '@type', 'name', 'url', 'startDate', 'organizer'], array_keys($bare), 'nothing is made up');
    foreach ([['visibility' => 'members'], ['status' => 'draft'], ['status' => 'scheduled', 'publish_at' => '2099-01-01 00:00:00']] as $hidden) {
        same(null, event_jsonld($hidden + $e));
    }
});

test('J3 a post describes itself by its list, with authors or the organisation; its page carries it', function (): void {
    $p = ['id' => 1, 'title' => 'News', 'slug' => 'news-item', 'base' => 'news', 'summary' => 'Short', 'body' => '', 'visibility' => 'public', 'status' => 'published', 'publish_at' => '2027-01-01 08:00:00', 'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-31 00:00:00'];
    $d = post_jsonld($p, [['name' => 'Ada', 'slug' => 'ada']]);
    same('NewsArticle', $d['@type']);
    same('Ada', $d['author'][0]['name']);
    same($d['datePublished'], $d['dateModified'], 'never changed before it was published');
    same(['BlogPosting', 'Article'], [post_jsonld(['base' => 'blog'] + $p)['@type'], post_jsonld(['base' => 'projects'] + $p)['@type']]);
    same('Organization', post_jsonld($p)['author']['@type']);
    same(null, post_jsonld(['visibility' => 'members'] + $p));
});

// ---- J5: the audit log's limit --------------------------------------------------------------------

test('J5 the log is kept for ever until a super admin sets a limit; then older entries go at night, and that is logged', function (): void {
    $super = fixture_admin();
    act_as($super);
    $now = strtotime('2027-07-01 12:00 UTC');
    $add = static fn (string $when): int => (int) tap_id(static fn () => q("INSERT INTO audit_log (action, item_type, created_at) VALUES ('j5', 'x', ?)", [$when]));
    $old = $add('2024-01-01 00:00:00');
    $edge = $add('2026-07-01 12:00:01');
    same('kept (no limit)', cron_audit_retention($now));
    request('POST', '/admin/audit/retention', ['months' => '5', '_csrf' => csrf_token()]);
    j_run(static fn () => \Admin\Audit::retention([]));
    same(0, audit_retention_months(), 'only the offered limits');
    request('POST', '/admin/audit/retention', ['months' => '12', '_csrf' => csrf_token()]);
    j_run(static fn () => \Admin\Audit::retention([]));
    same(12, audit_retention_months());
    ok(q_val('SELECT 1 FROM audit_log WHERE id = ?', [$old]) !== null, 'saving removes nothing yet');
    cron_audit_retention($now);
    same(null, q_val('SELECT 1 FROM audit_log WHERE id = ?', [$old]));
    ok(q_val('SELECT 1 FROM audit_log WHERE id = ?', [$edge]) !== null);
    contains('older than 1 year removed', (string) q_val("SELECT summary FROM audit_log WHERE action = 'prune' ORDER BY id DESC LIMIT 1"));
    act_as(fixture_admin('admin', ['communications', 'content']));
    request('POST', '/admin/audit/retention', ['months' => '0', '_csrf' => csrf_token()]);
    same(403, j_run(static fn () => \Admin\Audit::retention([]))['status']);
    setting_set('audit.retention_months', 7);
    same(0, audit_retention_months(), 'an unknown value deletes nothing');
    setting_set('audit.retention_months', 0);
});

/** Run an insert and return its id. */
function tap_id(callable $insert): int
{
    $insert();
    return (int) db()->lastInsertId();
}
