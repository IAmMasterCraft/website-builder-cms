<?php
declare(strict_types=1);

// Addendum K: enquiries (K1), businesses and products (K2), case studies (K3), media details (K5).

/** Switch K features on for one test and take everything it made away again. */
function k_with(array $features, callable $fn): void
{
    $saved = [setting('features'), setting('contact.email')];
    $clean = static function (): void {
        q("DELETE FROM record_history WHERE record_type = 'enquiry'");
        foreach (['contact_messages', 'listings', 'portfolio_private', 'email_queue', 'rate_hits'] as $t) {
            if (q_val('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]) !== null) {
                q('DELETE FROM ' . db_ident($t));
            }
        }
        q("DELETE FROM settings WHERE `key` LIKE 'enquiries.%'");
        q("DELETE FROM pages WHERE slug LIKE 'k-%'");
        q("UPDATE users SET status = 'suspended' WHERE role IN ('super_admin','admin')"); // staff of earlier tests get no emails here
        settings_all([]);
        enquiry_form_url(true);
    };
    $staff = array_column(q_all("SELECT id FROM users WHERE role IN ('super_admin','admin') AND status = 'active'"), 'id');
    $clean();
    setting_set('features', array_fill_keys($features, true) + (array) $saved[0]);
    $mail = rec_mailer();
    try {
        $fn($mail);
    } finally {
        mailer(null, true);
        $clean();
        if ($staff !== []) {
            q("UPDATE users SET status = 'active' WHERE id IN (" . db_placeholders(count($staff)) . ')', $staff);
        }
        setting_set('features', $saved[0]);
        setting_set('contact.email', $saved[1]);
        act_as(null);
        $_GET = $_POST = [];
    }
}

/** A published page; returns its id. */
function k_page(string $slug, array $sections): int
{
    $id = db_insert('pages', ['title' => ucfirst(strtr($slug, '-', ' ')), 'slug' => $slug, 'status' => 'published', 'visibility' => 'public', 'sections' => json_encode($sections)]);
    enquiry_form_url(true); // one request asks once; this process is many
    return $id;
}

function k_message(array $set = []): int
{
    return db_insert('contact_messages', $set + ['name' => 'Ama Sender', 'email' => 'ama@example.test', 'subject' => 'Website enquiry', 'body' => 'Please call me.']);
}

function k_row(int $id): array
{
    return q_one('SELECT * FROM contact_messages WHERE id = ?', [$id]) ?? throw new AssertionError("message $id is gone");
}

function k_listing(string $name, array $set = []): array
{
    $id = db_insert('listings', $set + ['name' => $name, 'slug' => slugify($name), 'status' => 'published']);
    return q_one('SELECT * FROM listings WHERE id = ?', [$id]);
}

/** POST to an admin handler with a valid token. */
function k_post(callable $handler, array $post, array $p = []): array
{
    request('POST', '/admin/k', $post + ['_csrf' => csrf_token()]);
    return j_run(static fn () => $handler($p));
}

/** Emails to staff (the copy for the contact address has no dedupe key). @return list<array> */
function k_queue(): array
{
    return q_all("SELECT to_email, subject, text_body FROM email_queue WHERE kind = 'enquiry' AND dedupe_key LIKE 'enq%' ORDER BY to_email, id");
}

// ---- K1: migration, permissions, switch --------------------------------------------------

test('K1 migration: a communications admin keeps the inbox, nobody else gets it, export goes to nobody', function (): void {
    $sql = (string) file_get_contents(BASE . '/migrations/054_enquiry_access.sql');
    $with = fixture_admin('admin', ['communications']);
    $without = fixture_admin('admin', ['content', 'events']);
    preg_match("/INSERT IGNORE INTO admin_permissions.*?;/s", $sql, $m);
    ok(isset($m[0]), 'the copy is in the migration');
    q(rtrim($m[0], ';'));
    q(rtrim($m[0], ';')); // once more changes nothing
    same(['communications', 'enquiries'], array_column(q_all('SELECT permission FROM admin_permissions WHERE user_id = ? ORDER BY permission', [$with]), 'permission'));
    same(['content', 'events'], array_column(q_all('SELECT permission FROM admin_permissions WHERE user_id = ? ORDER BY permission', [$without]), 'permission'));
    same(0, (int) q_val("SELECT COUNT(*) FROM admin_permissions WHERE permission = 'enquiries_export' AND user_id IN (?, ?)", [$with, $without]));
});

test('K1 permissions: enquiries opens the inbox only; communications and content do not open it', function (): void {
    k_with(['enquiries'], function (): void {
        $id = k_message();
        foreach ([['communications'], ['content', 'pages_menus'], ['enquiries_export']] as $perms) {
            act_as(fixture_admin('admin', $perms));
            same(403, j_run(static fn () => \Admin\Inbox::index([]))['status'], implode(',', $perms));
            same(403, j_run(static fn () => \Admin\Inbox::csv([]))['status']);
            same(403, k_post(\Admin\Inbox::work(...), ['stage' => 'closed', 'owner' => '', 'follow_up' => ''], ['id' => $id])['status']);
            same(403, k_post(\Admin\Inbox::note(...), ['note' => 'x'], ['id' => $id])['status']);
        }
        same('new', k_row($id)['stage']);
        act_as(fixture_admin('admin', ['enquiries']));
        same(200, j_run(static fn () => \Admin\Inbox::index([]))['status']);
        foreach ([\Admin\Content::class => 'content', \Admin\Users::class => 'super_admin'] as $class => $perm) {
            ok(!user_can(current_user(), $perm), "no $perm");
        }
        same(403, j_run(static fn () => \Admin\Inbox::csv([]))['status'], 'export needs its own permission');
        act_as(fixture_admin('admin', ['enquiries', 'enquiries_export']));
        same(200, j_run(static fn () => \Admin\Inbox::csv([]))['status']);
    });
});

test('K1 switched off: the inbox is the old one and nothing of the pipeline answers', function (): void {
    k_with(['enquiries'], function (): void {
        setting_set('features', ['enquiries' => false] + (array) setting('features'));
        $id = k_message();
        act_as(fixture_admin());
        $html = g_page(\Admin\Inbox::class, 'index', '/admin/inbox');
        not_contains('name="stage"', $html);
        not_contains('Responsible', $html);
        $show = g_page(\Admin\Inbox::class, 'show', '/admin/inbox/' . $id, ['id' => (string) $id]);
        not_contains('Internal notes', $show);
        same(404, k_post(\Admin\Inbox::work(...), ['stage' => 'closed'], ['id' => $id])['status']);
        same(404, k_post(\Admin\Inbox::note(...), ['note' => 'x'], ['id' => $id])['status']);
        same(403, j_run(static fn () => \Admin\Inbox::csv([]))['status']);
        foreach (['/admin/inbox.csv', '/admin/inbox/preferences'] as $path) {
            ok(!feature_path_on($path), $path);
        }
        ok(feature_path_on('/admin/inbox'), 'the inbox itself stays');
        $row = ['kind' => 'message', 'name' => 'A', 'email' => 'a@example.test', 'subject' => 's', 'body' => 'same'];
        ok(enquiry_store($row)[1] && enquiry_store($row)[1], 'no duplicate check');
        same(0, enquiry_notify($id));
    });
});

test('K1 switching on places old messages by what is known, and leaves concerns alone', function (): void {
    k_with([], function (): void {
        $new = k_message();
        $read = k_message(['read_at' => '2026-01-01 10:00:00']);
        $replied = k_message(['read_at' => '2026-01-01 10:00:00', 'replied_at' => '2026-01-02 10:00:00']);
        $concern = k_message(['kind' => 'concern', 'read_at' => '2026-01-01 10:00:00']);
        features_store(['enquiries' => true] + (array) setting('features'));
        same(['new', 'in_review', 'contacted', 'new'], array_map(static fn (int $i): string => k_row($i)['stage'], [$new, $read, $replied, $concern]));
        q("UPDATE contact_messages SET stage = 'new', last_activity_at = UTC_TIMESTAMP() WHERE id = ?", [$read]);
        features_store(['enquiries' => false] + (array) setting('features'));
        features_store(['enquiries' => true] + (array) setting('features'));
        same('new', k_row($read)['stage'], 'a stage somebody chose is kept');
    });
});

// ---- K1: arriving ------------------------------------------------------------------------

test('K1 form: source page, organisation, topic and record are stored apart; the same message counts once', function (): void {
    k_with(['enquiries', 'listings'], function (RecordingMailer $mail): void {
        setting_set('contact.email', 'office@example.test');
        $l = k_listing('Harbour Training', ['website_url' => 'https://waiting.example.test']);
        k_listing('Secret plan', ['status' => 'draft']);
        $owner = fixture_admin('admin', ['enquiries']);
        $wants = fixture_admin('admin', ['enquiries']);
        fixture_admin('admin', ['enquiries']); // gets nothing: did not ask
        q('UPDATE users SET enquiry_emails = 1 WHERE id = ?', [$wants]);
        q('UPDATE listings SET owner_id = ? WHERE id = ?', [$owner, $l['id']]);
        $sec = cfs_section(['show_organisation' => true, 'questions' => cfs_questions(), 'subject_prefix' => 'Website enquiry', 'ask_listing' => true]);
        $pid = k_page('k-contact', [$sec]);
        $post = ['name' => 'Ama Sender', 'email' => 'ama@example.test', 'message' => 'Please call me.', 'organisation' => 'St Example', 'page_id' => (string) $pid, 'section' => $sec['id'], 'q0' => 'Employer training', 'q1' => '', 'about' => 'harbour-training'];
        cfs_post($post);
        $m = q_one('SELECT * FROM contact_messages ORDER BY id DESC LIMIT 1');
        same(['St Example', 'Employer training', (int) $l['id'], 'Harbour Training', 'K contact', $pid, 'new', $owner],
            [$m['organisation'], $m['topic'], (int) $m['listing_id'], $m['listing_name'], $m['page_title'], (int) $m['page_id'], $m['stage'], (int) $m['owner_id']]);
        contains("About: Harbour Training\n", (string) $m['body']);
        $q = k_queue();
        same(2, count($q), 'the responsible person and the one who asked');
        foreach ($q as $e) {
            contains('/admin/inbox/' . $m['id'], $e['text_body']);
            foreach (['Ama', 'ama@example.test', 'Please call me', 'St Example'] as $private) {
                not_contains($private, $e['subject'] . $e['text_body'], 'the notice never says who or what');
            }
        }
        $before = count($mail->sent);
        cfs_post(['message' => "Please  call me.\n"] + $post);
        ok(isset($_SESSION['contact_sent']), 'the sender sees the usual thank-you');
        same(1, (int) q_val('SELECT COUNT(*) FROM contact_messages'));
        same([2, $before], [count(k_queue()), count($mail->sent)], 'and no second email');
        cfs_post(['message' => 'Something else.', 'about' => 'secret-plan'] + $post);
        $other = q_one('SELECT * FROM contact_messages ORDER BY id DESC LIMIT 1');
        same([null, ''], [$other['listing_id'], $other['listing_name']], 'a draft record is not confirmed');
        q("UPDATE contact_messages SET created_at = UTC_TIMESTAMP() - INTERVAL 25 HOUR");
        cfs_post($post);
        same(3, (int) q_val('SELECT COUNT(*) FROM contact_messages'), 'a day later it is a new enquiry');
    });
});

test('K1 form: the owner’s own texts are used; empty ones keep Gather’s', function (): void {
    k_with(['enquiries'], function (): void {
        $texts = ['required_text' => 'Fill this in.', 'email_error_text' => 'That address looks wrong.', 'failed_text' => 'Not sent.', 'message_hint' => 'No medical details.'];
        $sec = cfs_section($texts);
        $pid = k_page('k-words', [$sec]);
        contains('No medical details.', cfs_render($sec));
        cfs_post(['name' => '', 'email' => 'nope', 'message' => '', 'page_id' => (string) $pid, 'section' => $sec['id']]);
        same(['name' => 'Fill this in.', 'email' => 'That address looks wrong.', 'message' => 'Fill this in.'], $_SESSION['contact_errors']);
        cfs_post(['name' => '', 'email' => 'nope', 'message' => '']);
        same('Enter your name.', $_SESSION['contact_errors']['name']);
    });
});

test('K1 routing: record, then topic, then default; only people who may open it', function (): void {
    k_with(['enquiries', 'listings'], function (): void {
        [$a, $b, $c] = [fixture_admin('admin', ['enquiries']), fixture_admin('admin', ['enquiries']), fixture_admin('admin', ['enquiries'])];
        $l = (int) k_listing('Routed', ['owner_id' => $a])['id'];
        setting_set('enquiries.topic_owners', [['topic' => 'Training', 'owner' => $b]]);
        setting_set('enquiries.default_owner', $c);
        same([$a, $b, $c], [enquiry_route('Training', $l, null), enquiry_route('training', null, null), enquiry_route('Other', null, null)]);
        q("DELETE FROM admin_permissions WHERE user_id = ?", [$a]);
        same($b, enquiry_route('Training', $l, null), 'somebody without access is passed over');
        q("UPDATE users SET status = 'suspended' WHERE id IN (?, ?)", [$b, $c]);
        same(null, enquiry_route('Training', $l, null));
    });
});

// ---- K1: working -------------------------------------------------------------------------

test('K1 work: stage, person and date are saved, logged and audited; the new person is told once', function (): void {
    k_with(['enquiries'], function (): void {
        $id = k_message(['topic' => 'Training']);
        $me = fixture_admin('admin', ['enquiries']);
        $you = fixture_admin('admin', ['enquiries']);
        $none = fixture_admin('admin', ['content']);
        act_as($me);
        $due = (new DateTimeImmutable(enquiry_today()))->modify('+3 days')->format('Y-m-d');
        $r = k_post(\Admin\Inbox::work(...), ['stage' => 'in_review', 'owner' => (string) $you, 'follow_up' => $due], ['id' => $id]);
        same([303, "/admin/inbox/$id"], [$r['status'], $r['location']]);
        $m = k_row($id);
        same(['in_review', $you, $due], [$m['stage'], (int) $m['owner_id'], $m['follow_up_on']]);
        same(['in_review', 'owner', 'follow_up'], array_column(workflow_history('enquiry', $id), 'status_to'));
        same(1, count(k_queue()));
        contains('Training', k_queue()[0]['subject'] . k_queue()[0]['text_body']);
        contains('given to user ' . $you, (string) q_val("SELECT summary FROM audit_log WHERE item_type = 'contact_message' ORDER BY id DESC LIMIT 1"));
        k_post(\Admin\Inbox::work(...), ['stage' => 'in_review', 'owner' => (string) $you, 'follow_up' => $due], ['id' => $id]);
        same([3, 1], [count(workflow_history('enquiry', $id)), count(k_queue())], 'saving the same again does nothing');
        k_post(\Admin\Inbox::work(...), ['stage' => 'won', 'owner' => (string) $none, 'follow_up' => '2020-01-01'], ['id' => $id]);
        same(['stage', 'owner', 'follow_up'], array_keys(take_old_input()['errors']), 'unknown stage, person without access, past date');
        same('in_review', k_row($id)['stage']);
    });
});

test('K1 notes stay inside: shown to staff, not in the export, the reply, or the assistant', function (): void {
    k_with(['enquiries'], function (RecordingMailer $mail): void {
        $id = k_message();
        act_as(fixture_admin());
        same(303, k_post(\Admin\Inbox::note(...), ['note' => 'Budget is <b>40k</b>, be kind'], ['id' => $id])['status']);
        contains('Budget is &lt;b&gt;40k', g_page(\Admin\Inbox::class, 'show', "/admin/inbox/$id", ['id' => (string) $id]));
        not_contains('40k', json_encode(enquiry_csv_rows([], current_user())));
        contact_reply_send(k_row($id), 'Re: hello', 'We will call you.', current_user());
        same('contacted', k_row($id)['stage'], 'answering moves it on');
        foreach ($mail->sent as $e) {
            not_contains('40k', $e->text . $e->html);
        }
        k_post(\Admin\Inbox::note(...), ['note' => str_repeat('x', 1001)], ['id' => $id]);
        ok(isset(take_old_input()['errors']['note']), 'too long is refused, not cut');
        foreach ([...(glob(BASE . '/src/Agent/*.php') ?: []), ...(glob(BASE . '/src/Agent/Tools/*.php') ?: [])] as $f) {
            ok(!preg_match('/workflow_history\(|record_history/', (string) file_get_contents($f)), basename($f) . ' never reads the notes');
        }
    });
});

test('K1 concerns: no stage, person, export, reminder or automatic deletion, and only super admins', function (): void {
    k_with(['enquiries'], function (): void {
        $id = k_message(['kind' => 'concern', 'body' => 'Safeguarding matter', 'created_at' => '2015-01-01 10:00:00', 'follow_up_on' => '2020-01-01']);
        act_as(fixture_admin('admin', ['enquiries', 'enquiries_export']));
        not_contains('Safeguarding matter', g_page(\Admin\Inbox::class, 'index', '/admin/inbox'));
        same(404, j_run(static fn () => \Admin\Inbox::show(['id' => (string) $id]))['status']);
        act_as(fixture_admin());
        same(1, count(enquiry_csv_rows([], current_user())), 'the export has only its header');
        same(404, k_post(\Admin\Inbox::work(...), ['stage' => 'closed'], ['id' => $id])['status']);
        not_contains('name="stage"', g_page(\Admin\Inbox::class, 'show', "/admin/inbox/$id", ['id' => (string) $id]));
        setting_set('enquiries.retention_months', 6);
        same('0 enquiries removed', cron_enquiry_retention());
        same('0 reminder email(s)', cron_enquiry_follow_ups());
        same(0, enquiry_due_count(current_user()));
        ok(enquiry_store(['kind' => 'concern', 'name' => '', 'email' => '', 'subject' => 's', 'body' => 'b'])[1] && enquiry_store(['kind' => 'concern', 'name' => '', 'email' => '', 'subject' => 's', 'body' => 'b'])[1], 'two concerns with the same words are two concerns');
    });
});

test('K1 list: search and filters; the export has the same rows and is safe to open', function (): void {
    k_with(['enquiries'], function (): void {
        $me = fixture_admin();
        act_as($me);
        $a = k_message(['name' => '=HYPERLINK("http://x")', 'organisation' => 'Alpha Ltd', 'topic' => 'Training', 'stage' => 'qualified', 'owner_id' => $me, 'created_at' => '2026-03-10 23:30:00']);
        $b = k_message(['name' => 'Ben', 'topic' => 'Care', 'stage' => 'closed', 'created_at' => '2026-03-12 09:00:00']);
        $gone = fixture_admin('admin', ['enquiries']);
        $c = k_message(['name' => 'Cy 100%', 'owner_id' => $gone, 'created_at' => '2026-04-01 09:00:00']);
        q("UPDATE users SET status = 'suspended' WHERE id = ?", [$gone]);
        $find = static function (array $get): array {
            request('GET', '/admin/inbox', [], $get);
            [$w, $p] = enquiry_where(enquiry_filters(), current_user());
            return array_map('intval', array_column(q_all("SELECT id FROM contact_messages WHERE $w ORDER BY id", $p), 'id'));
        };
        same([$a, $b, $c], $find(['stage' => 'nonsense', 'owner' => "1' OR 1", 'from' => '2026-99-99']), 'unknown values are dropped');
        same([$a], $find(['q' => 'alpha']));
        same([$c], $find(['q' => '100%']), 'a percent sign is a percent sign');
        same([$a], $find(['owner' => 'me']));
        same([$b, $c], $find(['owner' => 'none']), 'somebody suspended is nobody');
        same([$a, $c], $find(['stage' => 'open']));
        same([$b], $find(['topic' => 'Care']));
        same([$b], $find(['from' => '2026-03-11', 'to' => '2026-03-12']));
        request('GET', '/admin/inbox.csv', [], ['topic' => 'Training']);
        $csv = j_run(static fn () => \Admin\Inbox::csv([]))['html'];
        contains("'=HYPERLINK", $csv, 'formulas are text');
        not_contains('Ben', $csv);
        contains('filtered by topic', (string) q_val("SELECT summary FROM audit_log WHERE action = 'export' ORDER BY id DESC LIMIT 1"));
    });
});

test('K1 follow-ups: one email per person and date, again after the date changes, none for closed', function (): void {
    k_with(['enquiries'], function (): void {
        $owner = fixture_admin('admin', ['enquiries']);
        $now = time();
        $today = enquiry_today($now);
        $a = k_message(['owner_id' => $owner, 'follow_up_on' => $today]);
        $b = k_message(['owner_id' => $owner, 'follow_up_on' => '2026-01-05']);
        k_message(['owner_id' => $owner, 'follow_up_on' => $today, 'stage' => 'closed']);
        k_message(['owner_id' => $owner, 'follow_up_on' => (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d')]);
        $lost = k_message(['follow_up_on' => $today]);
        same('1 reminder email(s)', cron_enquiry_follow_ups($now));
        $text = k_queue()[0]['text_body'];
        contains("/admin/inbox/$a", $text);
        contains("/admin/inbox/$b", $text);
        not_contains('Ama', $text);
        same('0 reminder email(s)', cron_enquiry_follow_ups($now), 'not twice');
        same(null, k_row($lost)['reminded_on'], 'with nobody to tell it waits');
        act_as($owner);
        same(3, enquiry_due_count(current_user()));
        enquiry_work_save(k_row($a), ['stage' => 'new', 'owner' => (string) $owner, 'follow_up' => (new DateTimeImmutable($today))->modify('+2 days')->format('Y-m-d')], $owner);
        same('1 reminder email(s)', cron_enquiry_follow_ups($now + 2 * 86400 + 60), 'a new date reminds again');
    });
});

test('K1 retention: old enquiries go with notes and replies; active, followed-up and unlimited ones stay', function (): void {
    k_with(['enquiries'], function (): void {
        $old = k_message(['created_at' => '2020-01-01 10:00:00']);
        $active = k_message(['created_at' => '2020-01-01 10:00:00', 'last_activity_at' => gmdate('Y-m-d H:i:s')]);
        $planned = k_message(['created_at' => '2020-01-01 10:00:00', 'follow_up_on' => '2099-01-01']);
        workflow_log('enquiry', $old, null, null, 'note', 'n', null, false);
        db_insert('contact_replies', ['message_id' => $old, 'subject' => 's', 'body' => 'b']);
        same('kept (no limit)', cron_enquiry_retention());
        setting_set('enquiries.retention_months', 12);
        same(1, enquiry_expired_count(12));
        same('1 enquiry removed', cron_enquiry_retention());
        same([$active, $planned], array_map('intval', array_column(q_all('SELECT id FROM contact_messages ORDER BY id'), 'id')));
        same([0, 0], [(int) q_val("SELECT COUNT(*) FROM record_history WHERE record_type = 'enquiry'"), (int) q_val('SELECT COUNT(*) FROM contact_replies WHERE message_id = ?', [$old])]);
    });
});

test('K1 settings: super admins only; people, pages and months are checked', function (): void {
    k_with(['enquiries'], function (): void {
        $pid = k_page('k-form', [cfs_section(['questions' => cfs_questions()])]);
        $staff = fixture_admin('admin', ['enquiries']);
        $key = 'topic_' . substr(hash('sha256', 'employer training'), 0, 16);
        act_as($staff);
        same(403, k_post(\Admin\Enquiries::saveSettings(...), ['retention_months' => '12'])['status']);
        act_as(fixture_admin());
        contains('Employer training', g_page(\Admin\Enquiries::class, 'settings', '/admin/settings/enquiries'));
        k_post(\Admin\Enquiries::saveSettings(...), ['retention_months' => '3', 'default_owner' => '999999', 'page_id' => '999999']);
        $errors = array_keys(take_old_input()['errors']);
        sort($errors);
        same(['default_owner', 'page_id', 'retention_months'], $errors);
        k_post(\Admin\Enquiries::saveSettings(...), ['retention_months' => '12', 'default_owner' => (string) $staff, $key => (string) $staff, 'page_id' => (string) $pid]);
        same([12, $staff, ['employer training' => $staff], $pid], [enquiry_retention_months(), (int) setting('enquiries.default_owner'), enquiry_topic_owners(), (int) setting('enquiries.page_id')]);
    });
});

// ---- K2: businesses and products ---------------------------------------------------------

test('K2 address: what an editor types reaches nobody until a super admin approves exactly that', function (): void {
    k_with(['enquiries', 'listings'], function (): void {
        k_page('k-ask', [cfs_section([])]);
        $editor = fixture_admin('admin', ['content']);
        $id = fixture_content('listings', ['name' => 'Harbour Care', 'summary' => 'Care at home.', 'website_url' => 'https://typed.example.test/', 'without_url' => 'enquiry', 'status' => 'published'], $editor);
        $l = listing_public('harbour-care');
        ok($l !== null && !array_key_exists('website_url', $l), 'public code never holds the typed address');
        same('/k-ask?about=harbour-care#cf-name', listing_href($l));
        act_as($editor);
        same(403, k_post(\Admin\Listings::approve(...), ['address' => 'https://typed.example.test/'], ['id' => $id])['status']);
        same(403, k_post(\Admin\Listings::withdraw(...), [], ['id' => $id])['status']);
        $form = j_run(static fn () => \Admin\Content::edit(['type' => 'listings', 'id' => (string) $id]));
        contains('Waiting for approval', $form['html']);
        not_contains('/approve"', $form['html']);
        same(0, listings_waiting_count(current_user()));
        $super = fixture_admin();
        act_as($super);
        same(1, listings_waiting_count(current_user()));
        contains('/approve"', j_run(static fn () => \Admin\Content::edit(['type' => 'listings', 'id' => (string) $id]))['html']);
        k_post(\Admin\Listings::approve(...), ['address' => 'https://seen-earlier.example.test/'], ['id' => $id]);
        same(null, q_val('SELECT approved_url FROM listings WHERE id = ?', [$id]), 'changed since the screen was opened');
        k_post(\Admin\Listings::approve(...), ['address' => 'https://typed.example.test/'], ['id' => $id]);
        same('https://typed.example.test/', listing_href(listing_public('harbour-care')));
        contains('https://typed.example.test/', (string) q_val("SELECT summary FROM audit_log WHERE action = 'approve' ORDER BY id DESC LIMIT 1"));
        q("UPDATE listings SET website_url = 'https://next.example.test/' WHERE id = ?", [$id]);
        same('https://typed.example.test/', listing_href(listing_public('harbour-care')), 'the last approved one stays');
        k_post(\Admin\Listings::withdraw(...), [], ['id' => $id]);
        same('/k-ask?about=harbour-care#cf-name', listing_href(listing_public('harbour-care')));
    });
});

test('K2 address: only complete https websites', function (): void {
    foreach (['http://a.example', 'https://', 'https://localhost', 'javascript:alert(1)', 'https://user:pw@a.example', 'https://a.example/"x', '//a.example', 'https://a.example\\@b.example', ''] as $bad) {
        ok(listing_url_problem($bad) !== null, $bad);
    }
    foreach (['https://a.example', 'https://www.a.example/path?q=1#x'] as $good) {
        same(null, listing_url_problem($good));
    }
});

test('K2 one record, every place: cards, menu, buttons, header and /go follow it; drafts show nothing', function (): void {
    k_with(['enquiries', 'listings'], function (): void {
        k_page('k-ask', [cfs_section([])]);
        $l = k_listing('Harbour Care', ['website_url' => 'https://draft.example.test/', 'approved_url' => 'https://one.example.test/', 'readiness' => 'pilot', 'summary' => 'Care at home.']);
        $item = ['target_type' => 'item', 'target_ref' => 'listing', 'target_id' => (int) $l['id'], 'url' => '', 'is_broken' => 0];
        $sections = [
            builder_make('listings', ['link_label' => 'More', 'link_url' => '/go/harbour-care']),
            builder_make('features', ['cards' => [['icon' => '', 'title' => 'T', 'text' => 'x', 'link_label' => 'Go', 'link_url' => '/go/harbour-care']]]),
        ];
        $page = static fn (): string => builder_render($sections, ['viewer' => null, 'page' => null, 'preview' => false]);
        $header = [setting('header.cta_label', ''), setting('header.cta_url', '')];
        setting_set('header.cta_label', 'Care');
        setting_set('header.cta_url', '/go/harbour-care');
        $all = static fn (): string => $page() . json_encode([menu_item_href($item), owner_cta()], JSON_UNESCAPED_SLASHES);
        try {
            $html = $all();
            same(5, substr_count($html, 'https://one.example.test/'), 'card, head link, feature card, menu, header');
            contains('Pilot', $html);
            not_contains('draft.example.test', $html);
            q("UPDATE listings SET approved_url = 'https://two.example.test/' WHERE id = ?", [$l['id']]);
            $html = $all();
            same([0, 5], [substr_count($html, 'one.example.test'), substr_count($html, 'https://two.example.test/')], 'one change reaches them all');
            q("UPDATE listings SET approved_url = NULL, without_url = 'none' WHERE id = ?", [$l['id']]);
            $html = $all();
            not_contains('example.test', $html);
            not_contains('/go/', $html);
            same(null, menu_item_href($item));
            foreach (['draft', 'archived'] as $status) {
                q("UPDATE listings SET approved_url = 'https://two.example.test/', status = ? WHERE id = ?", [$status, $l['id']]);
                $html = $all();
                not_contains('example.test', $html, $status);
                not_contains('Harbour Care', $html, $status);
            }
            q("UPDATE listings SET status = 'published' WHERE id = ?", [$l['id']]);
            setting_set('features', ['listings' => false] + (array) setting('features'));
            not_contains('example.test', $all(), 'switched off');
        } finally {
            setting_set('header.cta_label', $header[0]);
            setting_set('header.cta_url', $header[1]);
        }
    });
});

test('K2 content form: short name stays, a person without access is cleared, categories and waiting filter', function (): void {
    k_with(['enquiries', 'listings'], function (): void {
        $who = fixture_admin('admin', ['enquiries']);
        $id = fixture_content('listings', ['name' => 'One', 'category' => 'Companies', 'owner_id' => (string) $who, 'website_url' => 'https://one.example.test', 'status' => 'draft']);
        $row = q_one('SELECT * FROM listings WHERE id = ?', [$id]);
        same([$who, 'draft'], [(int) $row['owner_id'], $row['status']]);
        q('DELETE FROM admin_permissions WHERE user_id = ?', [$who]);
        [$data, $errors] = content_validate(content_type('listings'), ['name' => 'One more', 'slug' => 'other', 'owner_id' => (string) $who, 'status' => 'draft'], $row);
        same([[], 'one', null], [$errors, $data['slug'], $data['owner_id']]);
        [, $errors] = content_validate(content_type('listings'), ['name' => 'Two', 'website_url' => 'http://two.example.test', 'status' => 'draft']);
        ok(isset($errors['website_url']));
        same(['' => 'All categories', 'Companies' => 'Companies'], listing_category_any_options());
        act_as(fixture_admin());
        contains('waiting for approval', g_page(\Admin\Content::class, 'index', '/admin/listings', ['type' => 'listings'], ['waiting' => '1']));
        contains('One', g_page(\Admin\Content::class, 'index', '/admin/listings', ['type' => 'listings'], ['waiting' => '1']));
        q("UPDATE listings SET approved_url = website_url WHERE id = ?", [$id]);
        not_contains('/admin/listings/' . $id . '/edit', g_page(\Admin\Content::class, 'index', '/admin/listings', ['type' => 'listings'], ['waiting' => '1']));
    });
});

test('K2 the form offers published records; a link chooses one; a form that does not ask still says it', function (): void {
    k_with(['enquiries', 'listings'], function (): void {
        k_listing('Open one');
        k_listing('Hidden one', ['status' => 'draft']);
        $html = cfs_render(cfs_section(['ask_listing' => true]), ['about' => 'open-one']);
        contains('<option value="open-one" selected', $html);
        not_contains('Hidden one', $html);
        $html = cfs_render(cfs_section([]), ['about' => 'open-one']);
        contains('type="hidden" name="about" value="open-one"', $html);
        contains('About: ', $html);
        not_contains('name="about"', cfs_render(cfs_section([]), ['about' => 'hidden-one']));
        not_contains('name="about"', cfs_render(cfs_section([])));
    });
});

// ---- K3: case studies ----------------------------------------------------------------------

/** What a case study needs to be published. */
function k_case(array $set = []): array
{
    return $set + ['title' => 'Case ' . bin2hex(random_bytes(3)), 'status' => 'published', 'case_type' => 'client', 'challenge' => "First part.\n\nSecond part.", 'case_private' => '1',
        'permission_status' => 'given', 'approver' => 'Zora Approver', 'reviewed_on' => '2026-05-01', 'evidence' => 'Shared drive, folder Q7', 'image_consent' => 'Signed form 12'];
}

test('K3 publishing needs the type, a permission, an approver and a review date; drafts need nothing', function (): void {
    k_with(['portfolio', 'case_studies'], function (): void {
        $type = content_type('portfolio');
        $errors = static fn (array $in, ?array $old = null): array => array_keys(content_validate($type, $in, $old)[1]);
        same([], $errors(k_case()));
        same([], $errors(['title' => 'Draft', 'status' => 'draft', 'case_private' => '1', 'permission_status' => 'not_asked']));
        same(['case_type', 'permission_status', 'approver', 'reviewed_on'], $errors(['title' => 'Bare', 'status' => 'published', 'case_private' => '1', 'permission_status' => 'asked']));
        same([], $errors(k_case(['permission_status' => 'anonymised'])));
        same(['permission_status'], $errors(k_case(['permission_status' => 'refused'])));
        same(['reviewed_on'], $errors(k_case(['reviewed_on' => '2999-01-01'])));
        same(['related_url'], $errors(k_case(['related_url' => 'javascript:alert(1)'])));
        same('draft', portfolio_default_status());
        // Without the private fields in the form (the assistant, a pack) the stored ones count.
        same(['permission_status', 'approver', 'reviewed_on'], $errors(['title' => 'No form', 'status' => 'published', 'case_type' => 'client']));
    });
});

test('K3 projects published before the switch stay published and can still be edited', function (): void {
    k_with(['portfolio'], function (): void {
        $id = fixture_content('portfolio', ['title' => 'Older work', 'status' => 'published']);
        setting_set('features', ['case_studies' => true] + (array) setting('features'));
        $row = q_one('SELECT * FROM portfolio_projects WHERE id = ?', [$id]);
        $in = ['title' => 'Older work, edited', 'status' => 'published', 'case_private' => '1', 'permission_status' => 'not_asked'];
        same([], content_validate(content_type('portfolio'), $in, $row)[1]);
        same(['permission_status'], array_keys(content_validate(content_type('portfolio'), ['permission_status' => 'refused'] + $in, $row)[1]));
        q('DELETE FROM portfolio_projects WHERE id = ?', [$id]);
    });
});

test('K3 page: the case study is shown, what is private is nowhere', function (): void {
    k_with(['portfolio', 'case_studies', 'listings'], function (): void {
        k_listing('Harbour Care', ['approved_url' => 'https://care.example.test/']);
        $id = fixture_content('portfolio', k_case(['title' => 'Quiet ward', 'sector' => 'Health', 'outcome' => 'Waiting time <halved>', 'related_name' => 'Harbour Care', 'related_label' => 'See it', 'related_url' => '/go/harbour-care']));
        $slug = (string) q_val('SELECT slug FROM portfolio_projects WHERE id = ?', [$id]);
        act_as(null);
        $html = g_page(\Site\Portfolio::class, 'show', "/portfolio/$slug", ['slug' => $slug]);
        foreach (['Client delivery', 'Health', '<p>First part.</p>', '<p>Second part.</p>', 'Waiting time &lt;halved&gt;', 'href="https://care.example.test/"', 'See it'] as $s) {
            contains($s, $html . '', $s);
        }
        $list = g_page(\Site\Portfolio::class, 'index', '/portfolio');
        contains('Client delivery', $list);
        $found = json_encode([site_search('Approver'), site_search('Q7')]);
        foreach (['Zora Approver', 'folder Q7', 'Signed form 12', '2026-05-01'] as $secret) {
            not_contains($secret, $html . $list . $found, $secret);
        }
        ok(!array_key_exists('evidence', portfolio_published()[0]), 'the private notes are not loaded with a project');
        act_as(fixture_admin('admin', ['content']));
        contains('folder Q7', g_page(\Admin\Content::class, 'edit', "/admin/portfolio/$id/edit", ['type' => 'portfolio', 'id' => (string) $id]));
        same(['given', 'Zora Approver'], array_slice(array_values(array_intersect_key(portfolio_private($id), ['permission_status' => 1, 'approver' => 1])), 0, 2));
        setting_set('features', ['case_studies' => false] + (array) setting('features'));
        not_contains('Client delivery', g_page(\Site\Portfolio::class, 'show', "/portfolio/$slug", ['slug' => $slug]), 'switched off');
        not_contains('folder Q7', g_page(\Admin\Content::class, 'edit', "/admin/portfolio/$id/edit", ['type' => 'portfolio', 'id' => (string) $id]));
        q('DELETE FROM portfolio_projects WHERE id = ?', [$id]);
        same(0, (int) q_val('SELECT COUNT(*) FROM portfolio_private WHERE project_id = ?', [$id]), 'the private notes go with the project');
    });
});

test('K3 the assistant neither sees nor writes the private fields', function (): void {
    k_with(['portfolio', 'case_studies'], function (): void {
        $fields = (new ReflectionMethod(\Agent\Tools\Content::class, 'fields'))->invoke(null, content_type('portfolio'));
        ok(isset($fields['challenge']));
        same([], array_values(array_intersect(array_keys($fields), CASE_PRIVATE)));
        ok(!in_array('listings', \Agent\Tools\Content::TYPES, true), 'and has no tool for businesses and products');
    });
});

// ---- K5: media ---------------------------------------------------------------------------------

test('K5 media: a caption is public, the permission note is only in the admin; both survive a replacement', function (): void {
    k_with(['portfolio'], function (): void {
        $me = fixture_admin();
        act_as($me);
        $mid = fixture_image_media($me);
        $r = k_post(\Admin\Media::update(...), ['title' => 'Ward', 'alt' => 'A ward', 'caption' => 'The new ward', 'permission_note' => 'Letter of 3 May', 'focal_x' => '50', 'focal_y' => '50', 'folder' => ''], ['id' => $mid]);
        same(303, $r['status']);
        $id = fixture_content('portfolio', ['title' => 'With photo', 'status' => 'published', 'cover_media_id' => (string) $mid]);
        $slug = (string) q_val('SELECT slug FROM portfolio_projects WHERE id = ?', [$id]);
        $html = g_page(\Site\Portfolio::class, 'show', "/portfolio/$slug", ['slug' => $slug]);
        contains('The new ward', $html);
        not_contains('Letter of 3 May', $html);
        $f = fixture_jpeg(500, 400);
        media_replace($mid, $f, 'new.jpg', (int) filesize($f), false, $me);
        same(['The new ward', 'Letter of 3 May'], array_values((array) q_one('SELECT caption, permission_note FROM media WHERE id = ?', [$mid])));
        q('DELETE FROM portfolio_projects WHERE id = ?', [$id]);
    });
});

// ---- K4: site packs ------------------------------------------------------------------------------

test('K4 a site pack makes records with approved addresses, menu items, buttons and the form; a preview takes them away again', function (): void {
    k_with([], function (): void {
        if (demo_present()) {
            demo_remove();
        }
        $dir = sys_get_temp_dir() . '/k-pack-' . bin2hex(random_bytes(4));
        mkdir($dir);
        // The recipe of README.md, "Site packs".
        file_put_contents($dir . '/pack.php', <<<'PACK'
            <?php
            declare(strict_types=1);
            return static function (int $adminId, string $packDir): string {
                features_store(['enquiries' => true, 'listings' => true, 'portfolio' => true, 'case_studies' => true] + feature_switches());
                $id = demo_save('listings', ['name' => 'Harbour Care', 'slug' => 'harbour-care', 'category' => 'Companies', 'website_url' => 'https://care.example.org/', 'button_label' => 'Visit Harbour Care',
                    'readiness' => 'available', 'without_url' => 'enquiry', 'status' => 'published', 'sort' => '1'], $adminId);
                if (listing_approve(q_one('SELECT * FROM listings WHERE id = ?', [$id]), 'https://care.example.org/', $adminId) !== null) {
                    throw new RuntimeException('not approved');
                }
                demo_save('listings', ['name' => 'Unconfirmed', 'website_url' => 'https://unconfirmed.example.org/', 'without_url' => 'enquiry', 'status' => 'published'], $adminId);
                $menu = db_insert('menus', ['name' => 'K pack menu']);
                db_insert('menu_items', ['menu_id' => $menu, 'label' => 'Harbour Care', 'target_type' => 'item', 'target_ref' => 'listing', 'target_id' => $id, 'open_new_tab' => 1, 'sort' => 1]);
                $sections = [builder_make('listings', ['category' => '']), builder_make('cta', ['button1_label' => 'Go', 'button1_url' => '/go/harbour-care']),
                    builder_make('contact', ['show_map' => false, 'ask_listing' => true, 'questions' => [['label' => 'Topic', 'options' => "Training\nCare", 'required' => true]], 'failed_text' => 'Not sent.'])];
                $page = db_insert('pages', ['title' => 'K pack', 'slug' => 'k-pack', 'status' => 'published', 'visibility' => 'public', 'sections' => json_encode($sections)]);
                setting_set('enquiries.page_id', $page);
                setting_set('enquiries.retention_months', 24);
                setting_set('enquiries.topic_owners', [['topic' => 'Training', 'owner' => $adminId]]);
                demo_save('portfolio', ['title' => 'K pack case', 'slug' => 'k-pack-case', 'status' => 'published', 'case_type' => 'client', 'case_private' => '1', 'permission_status' => 'given', 'approver' => 'A', 'reviewed_on' => '2026-01-01'], $adminId);
                return 'k pack';
            };
            PACK);
        try {
            $admin = fixture_admin();
            same('k pack', site_pack_apply($dir, $admin, true, false));
            settings_all([]);
            enquiry_form_url(true);
            $sections = builder_decode((string) q_val("SELECT sections FROM pages WHERE slug = 'k-pack'"));
            $html = builder_render($sections, ['viewer' => null, 'page' => null, 'preview' => false]);
            same(2, substr_count($html, 'href="https://care.example.org/"'), 'card and button');
            contains('/k-pack?about=unconfirmed', $html);
            not_contains('unconfirmed.example.org', $html);
            same('https://care.example.org/', menu_item_href(q_one("SELECT * FROM menu_items WHERE target_ref = 'listing'")));
            same($admin, enquiry_route('Training', null, null));
            same('given', portfolio_private((int) q_val("SELECT id FROM portfolio_projects WHERE slug = 'k-pack-case'"))['permission_status']);
            demo_remove();
            settings_all([]);
            same([0, 0, 0, 0], [(int) q_val('SELECT COUNT(*) FROM listings'), (int) q_val("SELECT COUNT(*) FROM menu_items WHERE target_ref = 'listing'"), (int) q_val("SELECT COUNT(*) FROM portfolio_projects WHERE slug = 'k-pack-case'"), (int) q_val('SELECT COUNT(*) FROM portfolio_private')]);
            ok(!feature_on('listings') && enquiry_retention_months() === 0, 'switches and settings are back');
        } finally {
            unlink($dir . '/pack.php');
            rmdir($dir);
        }
    });
});

// ---- Found by the reviews -------------------------------------------------------------------------

test('K review: every migration makes one structural change, so an update that failed half-way can be run again', function (): void {
    foreach (glob(BASE . '/migrations/05[2-9]_*.sql') as $file) {
        $changes = array_filter(migration_statements((string) file_get_contents($file)), static fn (string $s): bool => (bool) preg_match('/^\s*(--[^\n]*\n\s*)*(ALTER|CREATE|DROP)\b/i', $s));
        ok(count($changes) <= 1, basename($file) . ' has ' . count($changes));
        ok($changes === [] || count($changes) === count(migration_statements((string) file_get_contents($file))), basename($file) . ' mixes structure and data');
    }
});

test('K review: emails about a concern are in the delivery log for super admins only, old ones too', function (): void {
    k_with(['enquiries'], function (): void {
        $super = fixture_admin();
        $id = k_message(['kind' => 'concern', 'email' => 'reporter@example.test', 'subject' => 'Confidential concern: night staff']);
        $open = k_message(['email' => 'open@example.test', 'subject' => 'Opening times']);
        contact_reply_send(k_row($id), 'About what you told us', 'Thank you.', q_one('SELECT * FROM users WHERE id = ?', [$super]));
        contact_reply_send(k_row($open), 'Re: Opening times', 'Nine.', q_one('SELECT * FROM users WHERE id = ?', [$super]));
        send_template_mail('safe@example.test', '', 'concern_received', ['inbox_url' => 'https://x.example.test/']);
        $log = static fn (): string => g_page(\Admin\EmailLog::class, 'index', '/admin/email-log');
        $hidden = static function () use ($log, $super): void {
            act_as(fixture_admin('admin', ['communications', 'enquiries']));
            $html = $log();
            not_contains('reporter@example.test', $html);
            not_contains('safe@example.test', $html);
            contains('open@example.test', $html);
            act_as(fixture_admin('admin', ['communications']));
            not_contains('open@example.test', $log());
            act_as($super);
            contains('reporter@example.test', $log());
        };
        $hidden();
        // As v1.2.0 stored them, then the migration.
        q("UPDATE email_queue SET kind = IF(to_email = 'safe@example.test', 'transactional', 'reply')");
        foreach (migration_statements((string) file_get_contents(BASE . '/migrations/054_enquiry_access.sql')) as $sql) {
            q($sql);
        }
        $hidden();
    });
});

test('K review: leaving the newsletter does not stop emails about enquiries; a bounced address does, and another person is told', function (): void {
    k_with(['enquiries'], function (): void {
        $owner = fixture_admin('admin', ['enquiries']);
        $other = fixture_admin('admin', ['enquiries']);
        q('UPDATE users SET enquiry_emails = 1 WHERE id = ?', [$other]);
        $email = static fn (int $id): string => (string) q_val('SELECT email FROM users WHERE id = ?', [$id]);
        $today = enquiry_today();
        q("INSERT INTO email_suppressions (email, reason) VALUES (?, 'unsubscribe')", [$email($owner)]);
        $id = k_message(['owner_id' => $owner, 'follow_up_on' => $today]);
        same(2, enquiry_notify($id));
        same(2, mail_queue_run(time() + 120, 100)['sent'], 'and the queue sends it');
        q("UPDATE email_suppressions SET reason = 'hard_bounce' WHERE email = ?", [$email($owner)]);
        same('1 reminder email(s)', cron_enquiry_follow_ups());
        same($email($other), (string) q_val('SELECT to_email FROM email_queue ORDER BY id DESC LIMIT 1'));
        q('UPDATE users SET enquiry_emails = 0 WHERE id = ?', [$other]);
        $late = k_message(['owner_id' => $owner, 'follow_up_on' => $today]);
        cron_enquiry_follow_ups();
        same(null, k_row($late)['reminded_on'], 'nobody can be told, so it is not marked as told');
        q('DELETE FROM email_suppressions WHERE email = ?', [$email($owner)]);
    });
});

test('K review: saving progress keeps what a colleague changed since the screen was opened', function (): void {
    k_with(['enquiries'], function (): void {
        $id = k_message();
        $me = fixture_admin('admin', ['enquiries']);
        $you = fixture_admin('admin', ['enquiries']);
        act_as($me);
        $html = g_page(\Admin\Inbox::class, 'show', "/admin/inbox/$id", ['id' => (string) $id]);
        contains('name="seen_stage" value="new"', $html);
        contains('name="seen_owner" value=""', $html);
        enquiry_work_save(k_row($id), ['stage' => 'contacted', 'owner' => (string) $you, 'follow_up' => ''], $you);
        $due = (new DateTimeImmutable(enquiry_today()))->modify('+3 days')->format('Y-m-d');
        $seen = ['seen_stage' => 'new', 'seen_owner' => '', 'seen_follow_up' => ''];
        k_post(\Admin\Inbox::work(...), ['stage' => 'new', 'owner' => '', 'follow_up' => $due] + $seen, ['id' => $id]);
        $m = k_row($id);
        same(['contacted', $you, $due], [$m['stage'], (int) $m['owner_id'], $m['follow_up_on']]);
        k_post(\Admin\Inbox::work(...), ['stage' => 'closed', 'owner' => '', 'follow_up' => ''] + $seen, ['id' => $id]);
        same(['closed', $you, $due], [k_row($id)['stage'], (int) k_row($id)['owner_id'], k_row($id)['follow_up_on']], 'what was changed on the screen counts');
        k_post(\Admin\Inbox::work(...), ['stage' => 'new', 'owner' => '', 'follow_up' => '2020-01-01'] + $seen, ['id' => $id]);
        same('new', take_old_input()['values']['seen_stage'], 'kept when the form comes back with an error');
    });
});

test('K review: a chapter admin’s name is in the list, the filter and the export', function (): void {
    k_with(['enquiries'], function (): void {
        $chapter = db_insert('branches', ['name' => 'K chapter', 'slug' => 'k-chapter-' . bin2hex(random_bytes(3))]);
        $who = fixture_admin('admin', ['enquiries']);
        q("UPDATE users SET scoped = 1, display_name = 'Chapter Person' WHERE id = ?", [$who]);
        db_insert('admin_chapters', ['user_id' => $who, 'chapter_id' => $chapter]);
        chapters_all(true);
        k_message(['chapter_id' => $chapter, 'owner_id' => $who]);
        k_message(['owner_id' => $who, 'subject' => 'Not theirs']);
        act_as(fixture_admin());
        same(['Chapter Person', ''], (static function (): array {
            $names = array_column(array_slice(enquiry_csv_rows([], current_user()), 1), 3);
            rsort($names);
            return $names;
        })());
        contains('<option value="' . $who . '">Chapter Person</option>', g_page(\Admin\Inbox::class, 'index', '/admin/inbox'));
        q('DELETE FROM contact_messages');
        q('DELETE FROM admin_chapters WHERE user_id = ?', [$who]);
        q('DELETE FROM branches WHERE id = ?', [$chapter]);
        chapters_all(true);
    });
});

test('K review: links under /go/ that are not records stay as they were', function (): void {
    k_with([], function (): void {
        same('/go/donate', listing_resolve_link('/go/donate'), 'switched off: as before');
        setting_set('features', ['listings' => true] + (array) setting('features'));
        same('', listing_resolve_link('/go/donate'), 'leads nowhere');
        q("INSERT INTO redirects (from_path, from_hash, to_path, code, is_auto) VALUES ('/go/donate', ?, 'https://give.example.test/', 301, 0)", [hash('sha256', '/go/donate')]);
        same('/go/donate', listing_resolve_link('/go/donate'), 'a redirect of the site’s own');
        q("DELETE FROM redirects WHERE from_path = '/go/donate'");
        k_listing('Donate', ['status' => 'draft']);
        same('', listing_resolve_link('/go/donate'), 'a draft record');
        ok(!menu_is_active('/ask?about=donate#cf-name', '/ask') && menu_is_active('/ask', '/ask'), 'the form is the current page, not each record that leads to it');
    });
});

test('K review: the button text belongs to the website; an address that differs in case only waits too', function (): void {
    k_with(['listings'], function (): void {
        $l = k_listing('Shop', ['button_label' => 'Visit the shop', 'approved_url' => 'https://x.example.test/Shop', 'website_url' => 'https://x.example.test/shop']);
        same('Visit the shop', listing_button_label($l));
        same('Make an enquiry', listing_button_label(['approved_url' => null] + $l));
        act_as(fixture_admin());
        same([true, 1], [listing_waits($l), listings_waiting_count(current_user())]);
    });
});

test('K review: the assistant is not told what the private part of a case study holds or lacks', function (): void {
    k_with(['portfolio', 'case_studies'], function (): void {
        $type = content_type('portfolio');
        $e = (new ReflectionMethod(\Agent\Tools\Content::class, 'invalid'))->invoke(null, $type, ['title' => 'is required', 'permission_status' => 'Permission was refused', 'approver' => 'Name who approved it']);
        contains('title: is required', $e->getMessage());
        contains('status: cannot be published from here', $e->getMessage());
        not_contains('ermission', $e->getMessage());
        not_contains('approve', $e->getMessage());
        same([], array_diff(CASE_PRIVATE, (new ReflectionClassConstant(\Agent\Tools\Content::class, 'PRIVATE'))->getValue()['portfolio']), 'left out of what it reads');
    });
});

test('K review: an exported cell stays one cell where semicolons separate', function (): void {
    same("\"x;=1+1\",plain,\"say \"\"hi\"\"\",\"two\nlines\",'=2\n", workflow_csv_line(['x;=1+1', 'plain', 'say "hi"', "two\nlines", '=2']));
});

test('K review: the portfolio demo loads with case studies on', function (): void {
    k_with(['portfolio', 'case_studies'], function (): void {
        $row = ['title' => 'Demo case', 'status' => 'published', 'case_type' => 'programme', 'case_private' => '1', 'permission_status' => 'anonymised', 'approver' => 'Demo content', 'reviewed_on' => enquiry_today()];
        $id = demo_save('portfolio', $row, fixture_admin());
        same('published', (string) q_val('SELECT status FROM portfolio_projects WHERE id = ?', [$id]));
        contains("'permission_status' => 'anonymised', 'approver' => 'Demo content'", (string) file_get_contents(BASE . '/src/lib/demo_kinds.php'));
        q('DELETE FROM portfolio_projects WHERE id = ?', [$id]);
    });
});
