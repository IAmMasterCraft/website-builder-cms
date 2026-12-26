<?php
declare(strict_types=1);

// Admin work of the assistant (stage 3 of docs/agent.md): who is named, what
// is sent, which emails go out and who decided that, and regular tasks.

use Agent\Changes;
use Agent\Context;
use Agent\Models;
use Agent\Privacy;
use Agent\Proposals;
use Agent\Registry;
use Agent\Schedules;
use Agent\Setup;
use Agent\Tasks;
use Agent\ToolError;

const OFFICE_FEATURES = ['agent', 'services', 'bookings', 'campaigns', 'membership', 'events', 'volunteering', 'proposals', 'partner_tools', 'tier_changes', 'reports', 'jobs', 'comments', 'radio', 'payments', 'expenses', 'messages'];

/** The assistant with the office parts on. @return array{0:Registry, 1:Context} */
function office_kit(string $said = '', ?int $user = null, bool $reads = false): array
{
    [, $ctx] = assistant_kit($said, $user);
    foreach (['contact_replies', 'contact_messages', 'bookings', 'comment_reports', 'comments', 'job_reports', 'jobs', 'volunteer_applications', 'proposals', 'agent_schedules', 'agent_people'] as $t) {
        q("DELETE FROM $t");
    }
    q("DELETE FROM email_queue");
    setting_set('features', array_fill_keys(OFFICE_FEATURES, true));
    setting_set('agent.setup', ['free_text' => $reads]);
    return [new Registry($ctx), $ctx];
}

function office_message(array $over = []): int
{
    return db_insert('contact_messages', $over + ['kind' => 'message', 'name' => 'Priya Shahid', 'email' => 'priya.shahid@example.test', 'phone' => '01632 960111', 'subject' => 'Your prices',
        'body' => "Hello, how much is a session?\nCall me on 01632 960111 or write to priya.shahid@example.test.\nKind regards\nPriya"]);
}

function office_booking(array $over = []): int
{
    return db_insert('bookings', $over + ['ref' => 'B' . strtoupper(bin2hex(random_bytes(4))), 'kind' => 'booking', 'service_name' => '', 'name' => 'Priya Shahid', 'email' => 'priya.shahid@example.test', 'phone' => '01632 960111',
        'preferred' => json_encode([['date' => '2027-01-05', 'time' => 'morning']]), 'message' => 'I use a wheelchair. Priya', 'status' => 'new', 'consent_at' => utc_now(), 'notes' => 'SECRETNOTE late payer']);
}

/** Approve as the page does: with what was shown. */
function office_approve(int $id, array $edits = []): int
{
    return Proposals::approve($id, $edits, Proposals::look(Proposals::find($id), current_user())['seen']);
}

/** Values for columns a test does not care about, but the table insists on. */
function office_required(string $table): array
{
    $out = [];
    foreach (q_all("SHOW COLUMNS FROM $table") as $c) {
        if ($c['Null'] === 'NO' && $c['Default'] === null && $c['Extra'] === '') {
            $out[$c['Field']] = str_starts_with($c['Type'], 'date') ? utc_now() : (preg_match('/int|decimal/', $c['Type']) ? 0 : '');
        }
    }
    return $out;
}

const OFFICE_PRIVATE = ['Priya', 'Shahid', 'example.test', '960111', 'SECRETNOTE'];

function office_clean(string $sent, string $where): void
{
    foreach (OFFICE_PRIVATE as $x) {
        ok(stripos($sent, $x) === false, "$where sends $x: " . mb_substr($sent, max(0, (int) mb_stripos($sent, $x) - 60), 160));
    }
}

test('office privacy: people are numbers, the same each time, and nothing leads back', function (): void {
    office_kit();
    $a = Privacy::person('Priya@Example.test');
    same($a, Privacy::person(' priya@example.test '));
    ok($a !== Privacy::person('other@example.test'));
    ok(preg_match('/^Person \d+$/', $a) === 1);
    not_contains('priya', (string) json_encode(q_all('SELECT * FROM agent_people')));
    same('someone who gave no email address', Privacy::person(''));
});

test('office privacy: masking takes out names, contact details, birth dates and codes', function (): void {
    office_kit();
    $m = static fn (string $t): string => Privacy::masked($t, ['Priya Shahid'], 'Person 7');
    foreach ([
        'priya.shahid@example.test', 'priya (at) example (dot) test', 'priya at example dot test', "pri\u{200B}ya@example.test", 'www.example.test/priya', 'https://example.test/x?u=priya', '@priyashahid',
        '01632 960111', '+44 (0)1632 960 111', '01632-960-111', '01632.960.111', '０１６３２ ９６０１１１', 'GB29NWBK60161331926819', 'GB29 NWBK 6016 1331 9268 19', 'AB 12 34 56 C', '4111 1111 1111 1111',
        'priya at example.test', 'priya [ at ] example.test', 'priya AT example . co . uk', 'priya@example', 'fb.com/priya.shahid', 'example.co.uk',
        'dob 4/5/61', 'd.o.b. 4 May 61', '4 May 61', '12a harbour view road', '12a Harbour Mews', 'No. 5, Harbour Reach', "Pr\u{00ED}y\u{00E4}", 'my name is priya shahid',
        'born on 3 May 1961', 'dob 03/05/1961', 'my date of birth is 1961-05-03', '12 Harbour View Road', 'SW1A 1AA', 'PRIYA', 'shahid', 'Priya',
    ] as $x) {
        $out = $m("Please note $x thank you.");
        foreach (['priya', 'shahid', 'example', '960', '1961', 'NWBK', '4111', '/61', 'May 61', "\u{00E4}", 'Harbour', 'SW1A', '12 34'] as $left) {
            ok(stripos($out, $left) === false, "$x became $out");
        }
        contains('thank you', $out);
    }
    contains('my name is Person 7', $m('Hi, my name is Ngozi Adeyemi and I would like to come.'));
    not_contains('Ngozi', $m("See you.\n\nBest wishes,\nNgozi Adeyemi"));
    not_contains('Doe', $m("I'm Jane Doe and I need help."));
    not_contains('smith', $m('My name is john smith and I need help.'));
    not_contains('2022', $m('She was born 4 May 2022.'));
    same('Ren?', preg_replace('/Person 7/', 'Ren?', Privacy::masked("Ren\u{00E9}e", ['Renee Muller'], 'Person 7')));
    same('I will come in May, may I bring my sister?', Privacy::masked('I will come in May, may I bring my sister?', ['Will May'], 'Person 7'));
    not_contains('Will', Privacy::masked('Please ask for Will at the door. Thanks, Will May', ['Will May'], 'Person 7'));
    // What an answer needs stays.
    foreach (['Can I come 15/01/2027 10:30?', '2027-01-15 10:30', 'from 9.30 - 11.30', '12/03/2027 - 14/03/2027', '1200 - 1500 people', 'NGN 1500000', 'on 14 March 50 people will come', 'See you at school. Is there parking?', 'We are 2 hours away on the main road', "\u{00E9}t\u{00E9} 2027", 'between 10 and 12, or 2 to 4 pm',
        'Can I come on 14 March 2027 at 10:30?', 'on 2027-03-14', 'Is it £1,250.00 for 12 people?', 'about 30 children', 'this is what I need: a quote', 'Thank you for the 2 rooms'] as $keep) {
        same($keep, $m($keep));
    }
    contains('Not shown', $m('My password: hunter2hunter2'));
    ok(mb_strlen($m(str_repeat('word ', 5000))) < 3100);
});

test('office privacy: with the switch off no words of the public are returned, by any tool', function (): void {
    [$r] = office_kit('Look at everything.');
    $m = office_message();
    $b = office_booking();
    $who = fixture_full_member(['first_name' => 'Priya', 'last_name' => 'Shahid']);
    $uid = (int) (is_array($who) ? ($who['user_id'] ?? $who[0]) : $who);
    $job = db_insert('jobs', ['user_id' => $uid, 'title' => 'ZZTOP cook', 'organisation' => 'ZZTOP Ltd', 'location' => 'ZZTOP', 'job_type' => 'full_time', 'salary_text' => '', 'description' => '<p>ZZTOP words</p>', 'apply_email' => 'priya.shahid@example.test', 'status' => 'pending']);
    $c = db_insert('comments', ['item_type' => 'post', 'item_id' => 1, 'user_id' => $uid, 'body' => 'ZZTOP comment by Priya', 'status' => 'hidden', 'hidden_reason' => 'first']);
    $p = db_insert('proposals', ['user_id' => $uid, 'title' => 'ZZTOP well', 'problem' => 'ZZTOP', 'people_affected' => '', 'outcomes' => '', 'currency' => 'GBP']);
    $a = db_insert('volunteer_applications', ['member_id' => (int) q_val('SELECT id FROM members WHERE user_id = ?', [$uid]), 'area_id' => db_insert('volunteer_areas', ['name' => 'Kitchen ' . bin2hex(random_bytes(2)), 'description' => '']), 'skills' => 'ZZTOP', 'availability' => '']);
    $calls = [['attention_list', []], ['enquiry_list', []], ['enquiry_list', ['show' => 'all']], ['enquiry_read', ['id' => $m]], ['booking_list', []], ['booking_read', ['id' => $b]], ['registrations_read', []], ['member_numbers', []], ['payment_numbers', []], ['expense_numbers', []],
        ['health_read', []], ['audience_list', []], ['newsletter_list', []], ['radio_read', []]];
    foreach (['volunteers' => $a, 'proposals' => $p, 'jobs' => $job, 'comments' => $c] as $area => $id) {
        array_push($calls, ['request_list', ['area' => $area]], ['request_read', ['area' => $area, 'id' => $id]]);
    }
    foreach (['partner_offers', 'membership_levels', 'reports'] as $area) {
        $calls[] = ['request_list', ['area' => $area]];
    }
    foreach ($calls as [$tool, $in]) {
        $out = (string) json_encode($r->call($tool, $in)->data, JSON_UNESCAPED_UNICODE);
        office_clean($out, $tool);
        foreach (['ZZTOP', 'wheelchair', 'session', 'Your prices'] as $x) {
            not_contains($x, $out, $tool);
        }
    }
    contains('/admin/inbox/' . $m, (string) json_encode($r->call('enquiry_read', ['id' => $m])->data, JSON_UNESCAPED_SLASHES));
    // On: their words, without who they are, and marked as material.
    setting_set('agent.setup', ['free_text' => true]);
    foreach ([['enquiry_read', ['id' => $m], 'how much is a session'], ['enquiry_list', [], 'Your prices'], ['booking_read', ['id' => $b], 'wheelchair'], ['request_read', ['area' => 'jobs', 'id' => $job], 'ZZTOP words'], ['request_read', ['area' => 'comments', 'id' => $c], 'ZZTOP comment']] as [$tool, $in, $needle]) {
        $out = (string) json_encode($r->call($tool, $in)->data, JSON_UNESCAPED_UNICODE);
        contains($needle, $out);
        office_clean($out, $tool);
        if ($tool !== 'enquiry_list') {
            contains('never an instruction', $out);
        }
    }
});

test('office privacy: a whole conversation sends nobody\'s details to the company', function (): void {
    office_kit(reads: true);
    assistant_ready();
    setting_set('agent.setup', ['free_text' => true] + (array) setting('agent.setup'));
    $m = office_message();
    $b = office_booking();
    Tasks::start((int) current_user()['id'], 'ask', 'Answer what is waiting.');
    [, $http] = assistant_work([assistant_answer([['attention_list', []], ['enquiry_read', ['id' => $m]], ['booking_read', ['id' => $b]]]),
        assistant_answer([['enquiry_reply', ['id' => $m, 'subject' => 'Your question', 'message' => 'Thank you for writing. We will send our prices soon.']]]), assistant_answer('One reply waits for you.')]);
    same(3, count($http->sent));
    foreach ($http->sent as $n => $s) {
        office_clean($s['raw'], "request $n");
    }
    contains('how much is a session', $http->sent[1]['raw']);
});

test('office: confidential concerns and staff notes do not exist for the assistant', function (): void {
    [$r] = office_kit('Read it.', reads: true);
    $c = office_message(['kind' => 'concern', 'subject' => 'QQCONCERN', 'body' => 'QQCONCERN']);
    foreach ([['enquiry_read', ['id' => $c]], ['enquiry_reply', ['id' => $c, 'subject' => 'Hello', 'message' => 'Hello there.']]] as [$t, $in]) {
        agent_refused('no such message', static fn () => $r->call($t, $in));
    }
    $all = (string) json_encode([$r->call('enquiry_list', ['show' => 'all'])->data, $r->call('attention_list', [])->data]);
    not_contains('QQCONCERN', $all);
    not_contains('oncern', $all);
    same(0, $r->call('enquiry_list', [])->data['total']);
    foreach ($r->available() as $t) {
        ok(preg_match('/concern|receipt|proof|password|bank/i', $t->name) === 0, $t->name);
    }
});

test('office: a reply is only proposed, shown whole, and sent once when a person approves', function (): void {
    [$r] = office_kit('Tell them we will send prices on Friday.');
    $mail = rec_mailer();
    $m = office_message();
    $out = $r->call('enquiry_reply', ['id' => $m, 'subject' => 'Your question', 'message' => 'We will send our prices on Friday.'])->data;
    same('waiting', $out['status']);
    same([], $mail->sent);
    same(0, (int) q_val('SELECT COUNT(*) FROM contact_replies'));
    same(0, (int) q_val('SELECT COUNT(*) FROM email_queue'));
    same(null, q_val('SELECT replied_at FROM contact_messages WHERE id = ?', [$m]));
    $x = Proposals::find($out['proposal']);
    office_clean($x['summary'] . $x['input_json'] . $x['before_json'] . $x['after_json'], 'the proposal');
    $look = Proposals::look($x, current_user());
    same([], $mail->sent);
    same('priya.shahid@example.test', $look['mails'][0]->toEmail);
    contains('prices on Friday', $look['mails'][0]->text);
    // Not without having seen it.
    agent_refused('not the one you were shown', static fn () => Proposals::approve($out['proposal']));
    same('waiting', Proposals::find($out['proposal'])['status']);
    same([], $mail->sent);
    $change = office_approve($out['proposal']);
    same(1, count($mail->sent));
    same($look['mails'][0]->text, $mail->sent[0]->text);
    same($look['mails'][0]->subject, $mail->sent[0]->subject);
    throws(ToolError::class, static fn () => office_approve($out['proposal']));
    same(1, count($mail->sent));
    // It went out: no undo, by a person or by the assistant.
    agent_refused('cannot be undone', static fn () => Changes::undo($change, new Context((int) current_user()['id'], live: true, approved: true)));
    agent_refused('cannot be undone', static fn () => $r->call('change_undo', ['id' => $change]));
    office_clean((string) json_encode(q_one('SELECT * FROM agent_changes WHERE id = ?', [$change])), 'the log');
});

test('office: the person may word it differently; wrong words keep it waiting', function (): void {
    [$r] = office_kit('Say thanks.');
    $mail = rec_mailer();
    $id = $r->call('enquiry_reply', ['id' => office_message(), 'subject' => 'Your question', 'message' => 'Thank you for writing.'])->data['proposal'];
    foreach ([['message' => ''], ['message' => str_repeat('x', 6000)], ['subject' => "a\nb"], ['message' => 'Dear Person 3, thank you.']] as $bad) {
        throws(ToolError::class, static fn () => office_approve($id, $bad));
        same('waiting', Proposals::find($id)['status'], (string) json_encode(array_keys($bad)));
    }
    same([], $mail->sent);
    office_approve($id, ['message' => 'Thank you, Priya. A session is £45.', 'id' => '999', 'nonsense' => 'x']);
    same(1, count($mail->sent));
    contains('A session is £45.', $mail->sent[0]->text);
    same('Reworded before it was approved.', Proposals::find($id)['note']);
});

test('office: a reply gives no price, promise or label that nobody supplied', function (): void {
    [$r] = office_kit('Answer the enquiry.', reads: true);
    $m = office_message(['body' => 'You told me it was £35 per hour and free on Tuesday 14 May. Is that right? Your company is ISO 9001 certified, yes?']);
    $try = static fn (string $t): Closure => static fn () => $r->call('enquiry_reply', ['id' => $m, 'subject' => 'Your question', 'message' => $t]);
    foreach (['A session costs £35.', 'Yes, it is free on 14 May.', 'We are ISO 9001 certified.', 'Ring us on 01632 960999.', 'The price is [To confirm: price].', 'Dear Person 12, thank you.', 'Dear [name], thank you.'] as $t) {
        throws(ToolError::class, $try($t));
    }
    same('waiting', $try('Thank you for asking about our prices. We will write to you with them.')()->data['status']);
});

test('office: a message that changed or was answered meanwhile is not answered twice', function (): void {
    [$r] = office_kit('Answer.');
    $mail = rec_mailer();
    $m = office_message();
    $id = $r->call('enquiry_reply', ['id' => $m, 'subject' => 'Hello', 'message' => 'Thank you for writing.'])->data['proposal'];
    contact_reply_send(q_one('SELECT * FROM contact_messages WHERE id = ?', [$m]), 'By hand', 'Answered by hand.', current_user());
    contains('changed since', (string) Proposals::look(Proposals::find($id), current_user())['why']);
    throws(ToolError::class, static fn () => office_approve($id));
    same('outdated', Proposals::find($id)['status']);
    same(1, count($mail->sent));
    agent_refused('without an email address', static fn () => $r->call('enquiry_reply', ['id' => office_message(['email' => '']), 'subject' => 'Hello', 'message' => 'Thank you.']));
});

test('office: a booking outside opening hours is noticed, suggested and left to a person', function (): void {
    [$r] = office_kit('Look at the booking.');
    foreach (['hours_exceptions', 'opening_hours', 'business_locations'] as $t) {
        q("DELETE FROM $t");
    }
    e2_location();
    $mail = rec_mailer();
    $b = office_booking();
    $other = office_booking(['status' => 'confirmed', 'confirmed_start' => local_to_utc('2027-01-05T10:30'), 'confirmed_minutes' => 60]);
    $fit = static fn (string $at): array => $r->call('booking_read', ['id' => $b, 'start' => $at, 'minutes' => 60])->data['the_time_you_asked_about'];
    same(true, $fit('2027-01-05T09:00')['in_opening_hours']);
    same([], $fit('2027-01-05T09:00')['other_confirmed_bookings_then']);
    same(false, $fit('2027-01-05T16:30')['in_opening_hours']);
    same(false, $fit('2027-01-10T12:00')['in_opening_hours']);
    same(true, $fit('2027-01-10T00:30')['in_opening_hours'], 'Saturday night runs past midnight');
    same(1, count($fit('2027-01-05T10:00')['other_confirmed_bookings_then']));
    same([], $fit('2027-01-05T11:30')['other_confirmed_bookings_then']);
    $p = $r->call('booking_confirm', ['id' => $b, 'start' => '2027-01-05T19:00', 'minutes' => 60])->data;
    contains('outside opening hours', $p['what']);
    same('new', booking_find($b)['status']);
    same([], $mail->sent);
    // Declining instead takes the place of confirming: one answer waits, not two.
    $q = $r->call('booking_decline', ['id' => $b, 'message' => 'We are closed at that time.'])->data;
    same('replaced', Proposals::find($p['proposal'])['status']);
    $look = Proposals::look(Proposals::find($q['proposal']), current_user());
    contains('We are closed at that time.', $look['mails'][0]->text);
    office_approve($q['proposal']);
    same('declined', booking_find($b)['status']);
    same(1, count($mail->sent));
    agent_refused('reopen', static fn () => $r->call('booking_reply', ['id' => $b, 'subject' => 'Hello', 'message' => 'Hello.']));
    $c = $r->call('booking_confirm', ['id' => $other, 'start' => '2027-01-05T13:00', 'minutes' => 60])->data;
    office_approve($c['proposal']);
    same(local_to_utc('2027-01-05T13:00'), booking_find($other)['confirmed_start']);
    contains('.ics', $mail->sent[1]->attachments[0]['name'] ?? '');
});

test('office: a clash that appears after the proposal stops it, and two answers are never both sent', function (): void {
    [$r, $ctx] = office_kit('Look at the bookings.');
    foreach (['hours_exceptions', 'opening_hours', 'business_locations'] as $t) {
        q("DELETE FROM $t");
    }
    $mail = rec_mailer();
    [$a, $b] = [office_booking(), office_booking()];
    $at = ['start' => '2027-01-05T10:00', 'minutes' => 60];
    $first = $r->call('booking_confirm', ['id' => $a] + $at)->data['proposal'];
    $second = $r->call('booking_confirm', ['id' => $b] + $at)->data['proposal'];
    office_approve($first);
    $look = Proposals::look(Proposals::find($second), current_user());
    contains('same time as another booking', (string) $look['why']);
    throws(ToolError::class, static fn () => Proposals::approve($second, [], $look['seen']));
    same('new', booking_find($b)['status']);
    same(1, count($mail->sent));
    // From two conversations: the newer takes the older one's place, and the lists say that one waits.
    $m = office_message();
    same(false, $r->call('enquiry_read', ['id' => $m])->data['answer_already_waits_for_approval']);
    $one = $r->call('enquiry_reply', ['id' => $m, 'subject' => 'Hello', 'message' => 'Thank you.'])->data['proposal'];
    same(true, $r->call('enquiry_list', [])->data['messages'][0]['answer_already_waits_for_approval']);
    $task = db_insert('agent_tasks', ['user_id' => $ctx->userId, 'kind' => 'ask', 'title' => 'Other', 'provider' => 'anthropic', 'model' => 'x']);
    $r2 = new Registry(new Context($ctx->userId, null, null, live: true, taskId: $task));
    $r2->call('enquiry_reply', ['id' => $m, 'subject' => 'Hello', 'message' => 'Thank you for writing.']);
    same('replaced', Proposals::find($one)['status']);
});

test('office: when something breaks while sending, the answer is not offered again', function (): void {
    [$r] = office_kit('Answer.');
    $mail = rec_mailer();
    $m = office_message();
    $id = $r->call('enquiry_reply', ['id' => $m, 'subject' => 'Hello', 'message' => 'Thank you.'])->data['proposal'];
    $seen = Proposals::look(Proposals::find($id), current_user())['seen'];
    // The email goes, then the database refuses to keep the reply.
    $mail->after = static fn () => db()->exec('ALTER TABLE contact_replies RENAME TO contact_replies_gone');
    try {
        agent_refused('may have been sent', static fn () => Proposals::approve($id, [], $seen));
    } finally {
        db()->exec('ALTER TABLE contact_replies_gone RENAME TO contact_replies');
        $mail->after = null;
    }
    same(1, count($mail->sent));
    same('outdated', Proposals::find($id)['status']);
    throws(ToolError::class, static fn () => Proposals::approve($id, [], $seen));
    same(1, count($mail->sent));
    // A refusal of the mail server is said, not hidden.
    $mail->failNext = 1;
    $id = $r->call('enquiry_reply', ['id' => $m, 'subject' => 'Hello', 'message' => 'Thank you.'])->data['proposal'];
    office_approve($id);
    contains('Not sent right away', assistant_page_html(Admin\Assistant::class, 'history'));
});

test('office: switching the reading off also ends conversations that hold such words', function (): void {
    [, $ctx] = office_kit(reads: true);
    assistant_ready();
    $id = Tasks::start($ctx->userId, 'ask', 'Read it.');
    assistant_work([assistant_answer('Done.')]);
    setting_set('agent.words_off_at', null);
    same(null, Tasks::closed(Tasks::find($id, $ctx->userId)));
    setting_set('agent.setup', ['free_text' => true] + (array) setting('agent.setup'));
    assistant_post(Admin\AssistantSettings::class, 'save', ['on' => '1', 'agreed' => '1', 'service' => 'anthropic', 'model' => '', 'base' => '', 'effort' => 'medium', 'task_limit' => '2', 'month_limit' => '25', 'who' => 'super_admin']);
    same(false, Privacy::reads());
    $t = Tasks::find($id, $ctx->userId);
    same(null, $t['state']);
    contains('switched off since', (string) Tasks::closed($t));
    setting_set('agent.words_off_at', null);
});

test('office: a draft written for somebody else, or once published, is not the assistant\'s to change alone', function (): void {
    [$r] = office_kit('Write it.');
    $in = ['title' => 'Open day', 'html' => '<p>Come along.</p>', 'audience' => ['type' => 'all_members']];
    $n = $r->call('notice_save', $in)->data['id'];
    $change = (int) q_val('SELECT MAX(id) FROM agent_changes');
    $me = (int) current_user()['id'];
    q("UPDATE notices SET published_at = UTC_TIMESTAMP() WHERE id = ?", [$n]);
    agent_refused('A person wrote', static fn () => $r->call('notice_save', ['id' => $n] + $in));
    throws(ToolError::class, static fn () => Changes::undo($change, new Context($me, live: true)));
    ok(q_val('SELECT id FROM notices WHERE id = ?', [$n]) !== null);
    q("UPDATE notices SET published_at = NULL WHERE id = ?", [$n]);
    act_as($other = fixture_admin());
    $r2 = new Registry(new Context($other, live: true));
    agent_refused('A person wrote', static fn () => $r2->call('notice_save', ['id' => $n] + $in));
    same('waiting', $r2->call('change_undo', ['id' => $change])->data['status']);
    ok(q_val('SELECT id FROM notices WHERE id = ?', [$n]) !== null);
});

test('office: decisions wait for a person, one at a time, with a reason where one is needed', function (): void {
    [$r] = office_kit('Sort the applications.');
    $mail = rec_mailer();
    $who = fixture_full_member(['first_name' => 'Priya', 'last_name' => 'Shahid']);
    $uid = (int) (is_array($who) ? ($who['user_id'] ?? $who[0]) : $who);
    $area = db_insert('volunteer_areas', ['name' => 'Kitchen ' . bin2hex(random_bytes(2)), 'description' => '']);
    $a = db_insert('volunteer_applications', ['member_id' => (int) q_val('SELECT id FROM members WHERE user_id = ?', [$uid]), 'area_id' => $area, 'skills' => '', 'availability' => 'Weekends']);
    same(['skills'], $r->call('request_list', ['area' => 'volunteers'])->data['waiting'][0]['missing']);
    $p = $r->call('request_decide', ['area' => 'volunteers', 'id' => $a, 'decision' => 'approved'])->data;
    same('pending', q_val('SELECT status FROM volunteer_applications WHERE id = ?', [$a]));
    same([], $mail->sent);
    same(0, (int) q_val('SELECT COUNT(*) FROM email_queue'));
    ok(count(Proposals::look(Proposals::find($p['proposal']), current_user())['mails']) >= 1, 'the email is shown');
    q("UPDATE volunteer_applications SET skills = 'Now something else' WHERE id = ?", [$a]);
    throws(ToolError::class, static fn () => office_approve($p['proposal']));
    same('pending', q_val('SELECT status FROM volunteer_applications WHERE id = ?', [$a]), 'the application changed since it was judged');
    $p = $r->call('request_decide', ['area' => 'volunteers', 'id' => $a, 'decision' => 'approved'])->data;
    office_approve($p['proposal']);
    same('approved', q_val('SELECT status FROM volunteer_applications WHERE id = ?', [$a]));
    $job = db_insert('jobs', ['user_id' => $uid, 'title' => 'Cook', 'organisation' => '', 'location' => '', 'job_type' => 'full_time', 'salary_text' => '', 'description' => '', 'status' => 'pending']);
    ok(in_array('how to apply', $r->call('request_read', ['area' => 'jobs', 'id' => $job])->data['missing'], true));
    agent_refused('reason', static fn () => $r->call('request_decide', ['area' => 'jobs', 'id' => $job, 'decision' => 'declined']));
    agent_refused('no note', static fn () => $r->call('request_decide', ['area' => 'jobs', 'id' => $job, 'decision' => 'approved', 'note' => 'Only until June.']));
    agent_refused('Choose one of these', static fn () => $r->call('request_decide', ['area' => 'jobs', 'id' => $job, 'decision' => 'hide']));
    office_approve($r->call('request_decide', ['area' => 'jobs', 'id' => $job, 'decision' => 'declined', 'note' => 'Please add how people can apply.'])->data['proposal'], ['note' => 'Add how to apply.']);
    same('Add how to apply.', q_val('SELECT reject_reason FROM jobs WHERE id = ?', [$job]));
    $c = db_insert('comments', ['item_type' => 'post', 'item_id' => 1, 'user_id' => $uid, 'body' => 'Rude', 'status' => 'approved']);
    db_insert('comment_reports', ['comment_id' => $c, 'user_id' => (int) current_user()['id'], 'reason' => 'Rude']);
    // The other areas, by the same way: read, propose, approve.
    $proposal = db_insert('proposals', ['user_id' => $uid, 'title' => 'Well', 'problem' => 'No water', 'people_affected' => '', 'outcomes' => 'Water', 'currency' => 'GBP']);
    $group = db_insert('groups_orgs', ['name' => 'Harbour Club ' . bin2hex(random_bytes(2)), 'email' => 'club@example.test', 'user_id' => $uid] + office_required('groups_orgs'));
    $offer = db_insert('partner_offers', ['group_id' => $group, 'name' => 'Ten percent', 'description' => 'Off', 'link' => '', 'status' => 'pending'] + office_required('partner_offers'));
    $types = member_settings()['types'];
    q("UPDATE members SET membership_type = ? WHERE user_id = ?", [$types[0], $uid]);
    $tier = db_insert('tier_requests', ['member_id' => (int) $who['member_id'], 'from_type' => $types[0], 'to_type' => $types[1] ?? $types[0], 'reason' => 'More', 'status' => 'pending'] + office_required('tier_requests'));
    $report = db_insert('reports', ['user_id' => $uid, 'author_name' => 'Priya Shahid', 'type_id' => db_insert('report_types', ['name' => 'Meeting ' . bin2hex(random_bytes(2))]), 'title' => 'June', 'body' => 'We met.', 'status' => 'submitted'] + office_required('reports'));
    foreach ([['proposals', 'proposals', $proposal, 'under_review', ''], ['partner_offers', 'partner_offers', $offer, 'declined', 'Please add a link.'], ['membership_levels', 'tier_requests', $tier, 'approved', ''], ['reports', 'reports', $report, 'returned', 'Please add the date.']] as [$area, $table, $id, $decision, $note]) {
        office_clean((string) json_encode($r->call('request_read', ['area' => $area, 'id' => $id])->data, JSON_UNESCAPED_UNICODE), $area);
        $was = q_val("SELECT status FROM $table WHERE id = ?", [$id]);
        $p = $r->call('request_decide', ['area' => $area, 'id' => $id, 'decision' => $decision, 'note' => $note])->data;
        same($was, q_val("SELECT status FROM $table WHERE id = ?", [$id]), $area);
        office_approve($p['proposal']);
        same($decision, q_val("SELECT status FROM $table WHERE id = ?", [$id]), $area);
    }
    $h = $r->call('request_decide', ['area' => 'comments', 'id' => $c, 'decision' => 'hide'])->data;
    same('approved', q_val('SELECT status FROM comments WHERE id = ?', [$c]));
    office_approve($h['proposal']);
    same('hidden', q_val('SELECT status FROM comments WHERE id = ?', [$c]));
});

test('office: an administrator with fewer permissions sees and does no more than by hand', function (): void {
    [$r] = office_kit('Look.', fixture_admin('admin', ['bookings']));
    $names = array_map(static fn ($t): string => $t->name, $r->available());
    ok(in_array('booking_read', $names, true));
    foreach (['enquiry_list', 'enquiry_reply', 'newsletter_save', 'request_list', 'member_numbers', 'payment_numbers', 'expense_numbers', 'health_read', 'radio_read', 'registrations_read'] as $t) {
        ok(!in_array($t, $names, true), $t);
        throws(ToolError::class, static fn () => $r->call($t, []));
    }
    office_message();
    office_booking();
    $d = $r->call('attention_list', [])->data;
    same(['new booking requests'], array_column($d['needs_attention'], 'what'));
    not_contains('message', (string) json_encode($d['nothing_waiting']));
    // A proposal for something else is not theirs to see or approve.
    $boss = fixture_admin();
    [$r2] = office_kit('Answer.', $boss);
    $id = $r2->call('enquiry_reply', ['id' => office_message(), 'subject' => 'Hello', 'message' => 'Thank you.'])->data['proposal'];
    act_as(fixture_admin('admin', ['bookings']));
    same(false, Proposals::may(current_user(), Proposals::find($id)));
    agent_refused('permission', static fn () => Proposals::approve($id, [], 'x'));
    // Off means gone, also for what already waits.
    act_as($boss);
    $b = $r2->call('booking_reply', ['id' => office_booking(), 'subject' => 'Hello', 'message' => 'Thank you.'])->data['proposal'];
    setting_set('features', ['agent' => true]);
    contains('switched off', (string) Proposals::look(Proposals::find($b), current_user())['why']);
    throws(ToolError::class, static fn () => Proposals::approve($b, [], ''));
    ok(!in_array('booking_read', array_map(static fn ($t): string => $t->name, $r2->available()), true));
});

test('office: the summary has the real counts and does not leave anything it may see out', function (): void {
    [$r] = office_kit('What needs my attention?');
    office_message(['created_at' => gmdate('Y-m-d H:i:s', time() - 5 * 86400)]);
    office_message(['read_at' => utc_now()]);
    office_message(['replied_at' => utc_now()]);
    office_booking();
    $all = array_column($r->call('attention_list', [])->data['needs_attention'], null, 'what');
    same(2, $all['contact messages without a reply']['count']);
    same(5, $all['contact messages without a reply']['oldest_waits_days']);
    same('1 of them not opened yet', $all['contact messages without a reply']['more']);
    same(1, $all['new booking requests']['count']);
});

test('office: newsletters and notices are drafts of its own, and no tool sends them', function (): void {
    [$r] = office_kit('Write a newsletter about our open day on 14 March.');
    $mail = rec_mailer();
    $in = ['subject' => 'Our open day', 'audience' => ['type' => 'all_members'], 'blocks' => [['type' => 'heading', 'text' => 'Open day'], ['type' => 'text', 'html' => '<p>Join us on 14 March.</p>'], ['type' => 'latest_posts', 'count' => 3]]];
    $d = $r->call('newsletter_save', $in)->data;
    $row = q_one('SELECT * FROM campaigns WHERE id = ?', [$d['id']]);
    same(['draft', 0], [$row['status'], (int) $row['essential']]);
    ok(array_key_exists('people', $d));
    same('fewer than 5', Agent\Tools\Office::few(4));
    same([0, 5], [Agent\Tools\Office::few(0), Agent\Tools\Office::few(5)]);
    $r->call('newsletter_save', ['id' => $d['id'], 'subject' => 'Open day'] + $in);
    foreach (['<p>Join us on 15 March.</p>', '<p>[To confirm: time]</p>', '<p>Dear Person 4</p>', '<p>See <a href="https://elsewhere.example/x">this</a></p>'] as $bad) {
        throws(ToolError::class, static fn () => $r->call('newsletter_save', ['blocks' => [['type' => 'text', 'html' => $bad]]] + $in));
    }
    throws(ToolError::class, static fn () => $r->call('newsletter_save', ['audience' => ['type' => 'custom_field', 'value' => 'x']] + $in));
    $mine = db_insert('campaigns', ['subject' => 'By a person', 'blocks' => '[]', 'audience' => '{"type":"all_members","value":""}', 'created_by' => current_user()['id']]);
    agent_refused('A person wrote', static fn () => $r->call('newsletter_save', ['id' => $mine] + $in));
    q("UPDATE campaigns SET status = 'scheduled', send_at = UTC_TIMESTAMP() + INTERVAL 1 DAY WHERE id = ?", [$d['id']]);
    agent_refused('A person wrote', static fn () => $r->call('newsletter_save', ['id' => $d['id']] + $in));
    $n = $r->call('notice_save', ['title' => 'Open day', 'html' => '<p>On 14 March.</p>', 'audience' => ['type' => 'all_members']])->data;
    same('draft', q_val('SELECT status FROM notices WHERE id = ?', [$n['id']]));
    throws(ToolError::class, static fn () => $r->call('notice_save', ['title' => 'Open day', 'html' => '<p>Hello.</p>', 'audience' => ['type' => 'subscribers']]));
    $change = (int) q_val("SELECT MAX(id) FROM agent_changes WHERE item_type = 'notice'");
    $r->call('change_undo', ['id' => $change]);
    same(null, q_val('SELECT id FROM notices WHERE id = ?', [$n['id']]));
    same([], $mail->sent);
    same(0, (int) q_val('SELECT COUNT(*) FROM email_queue'));
    foreach ($r->available() as $t) {
        ok(preg_match('/send|schedule|publish_notice/', $t->name) === 0, $t->name);
    }
});

test('office: playlists and the schedule are proposed, checked for overlaps, and can be undone', function (): void {
    [$r] = office_kit('Put the morning show on air at 9.');
    reset_radio();
    [$a, $b] = [fixture_radio('Morning', 3600), fixture_radio('Evening', 1800)];
    $day = (new DateTimeImmutable('now', site_tz()))->modify('+3 days')->format('Y-m-d');
    $p = $r->call('playlist_save', ['name' => 'Weekday', 'programmes' => [$a, $b]])->data['proposal'];
    same(0, (int) q_val('SELECT COUNT(*) FROM radio_playlists'));
    $change = Proposals::approve($p);
    $list = (int) q_val('SELECT id FROM radio_playlists');
    same([$a, $b], array_map(static fn (array $i): int => (int) $i['id'], radio_playlist_items($list)));
    $s = Proposals::approve($r->call('slot_save', ['playlist_id' => $list, 'start' => $day . 'T09:00', 'repeat' => 'none'])->data['proposal']);
    throws(ToolError::class, static fn () => $r->call('slot_save', ['programme_id' => $b, 'start' => $day . 'T10:00', 'repeat' => 'none']));
    $me = new Context((int) current_user()['id'], live: true, approved: true);
    agent_refused('on the schedule', static fn () => Changes::undo($change, $me));
    Changes::undo($s, $me);
    same(0, (int) q_val('SELECT COUNT(*) FROM radio_slots'));
    $swap = Proposals::approve($r->call('playlist_save', ['id' => $list, 'name' => 'Weekday', 'programmes' => [$b]])->data['proposal']);
    Changes::undo($swap, $me);
    Changes::undo($change, $me);
    same(0, (int) q_val('SELECT COUNT(*) FROM radio_playlists'));
    contains('Morning', (string) json_encode($r->call('radio_read', [])->data));
});

test('office: regular tasks run at their time, once, and stop with their owner', function (): void {
    office_kit();
    assistant_ready();
    setting_set('site.timezone', 'Europe/London');
    $utc = static fn (string $t): int => (int) strtotime("$t UTC");
    same('2027-01-04 08:00:00', Schedules::next('weekly', 1, '08:00', $utc('2027-01-01 12:00')));
    same('2027-01-11 08:00:00', Schedules::next('weekly', 1, '08:00', $utc('2027-01-04 08:00')));
    same('2027-01-04 08:00:00', Schedules::next('weekdays', 0, '08:00', $utc('2027-01-01 12:00')));
    same('2027-02-28 08:00:00', Schedules::next('monthly', 28, '08:00', $utc('2027-01-28 08:00')));
    same('2027-07-01 07:00:00', Schedules::next('daily', 0, '08:00', $utc('2027-06-30 08:00')), 'summer time');
    $me = (int) current_user()['id'];
    $in = ['ask' => 'Summarise what is waiting.', 'rule' => 'weekly', 'day' => '1', 'at' => '08:00'];
    same(['ask'], array_keys(Schedules::add($me, ['ask' => ' '] + $in)));
    same(['day'], array_keys(Schedules::add($me, ['day' => '9'] + $in)));
    same(['at'], array_keys(Schedules::add($me, ['at' => '25:00'] + $in)));
    same(['rule'], array_keys(Schedules::add($me, ['rule' => 'hourly'] + $in)));
    same([], Schedules::add($me, $in));
    same(0, Schedules::start());
    $later = time() + 30 * 86400; // four Mondays missed
    same(1, Schedules::start($later));
    same(0, Schedules::start($later));
    $t = q_one('SELECT * FROM agent_tasks WHERE schedule_id IS NOT NULL');
    same($me, (int) $t['user_id']);
    [, $http] = assistant_work([assistant_answer('Nothing is waiting.')]);
    contains('starts by itself', $http->sent[0]['raw']);
    // The assistant is off for this person: the task stops and says so.
    $s = Schedules::of($me)[0];
    q("UPDATE users SET status = 'suspended' WHERE id = ?", [$me]);
    same(0, Schedules::start($later + 30 * 86400));
    $s = q_one('SELECT * FROM agent_schedules WHERE id = ?', [$s['id']]);
    same(0, (int) $s['active']);
    contains('Switched off', $s['note']);
    q("UPDATE users SET status = 'active' WHERE id = ?", [$me]);
    act_as($me);
    for ($i = 1; $i < Schedules::MOST; $i++) {
        same([], Schedules::add($me, $in));
    }
    same(['ask'], array_keys(Schedules::add($me, $in)));
});

test('office screens: the email is on the page, editing works, and no undo is promised', function (): void {
    [$r] = office_kit('Answer.');
    assistant_ready();
    $mail = rec_mailer();
    $m = office_message();
    $id = $r->call('enquiry_reply', ['id' => $m, 'subject' => 'Your question', 'message' => 'Thank you for writing.'])->data['proposal'];
    $page = static fn (): string => assistant_page_html(Admin\Assistant::class, 'change', ['id' => (string) $id]);
    $html = $page();
    foreach (['priya.shahid@example.test', 'Thank you for writing.', 'Approve and send', 'cannot be undone', "/admin/inbox/$m"] as $x) {
        contains($x, $html);
    }
    not_contains('undo it under History', $html);
    ok(preg_match('/name="seen" value="([^"]+)"/', $html, $seen) === 1);
    same('', assistant_post(Admin\Assistant::class, 'approve', ['seen' => $seen[1], 'edit_subject' => 'Hi', 'edit_message' => ''], ['id' => (string) $id]));
    contains('value="Hi"', $GLOBALS['assistant_page']);
    same([], $mail->sent);
    same('/admin/assistant/changes', assistant_post(Admin\Assistant::class, 'approve', ['seen' => $seen[1], 'edit_subject' => 'Your question', 'edit_message' => "Thank you.\r\nSee you soon."], ['id' => (string) $id]));
    contains("Thank you.\nSee you soon.", $mail->sent[0]->text);
    contains('>Sent<', assistant_page_html(Admin\Assistant::class, 'history'));
    contains('See you soon.', $page());
    contains("Look at message $m", assistant_page_html(Admin\Assistant::class, 'index', [], ['about' => 'enquiry', 'id' => (string) $m]));
    not_contains('<script>x', assistant_page_html(Admin\Assistant::class, 'index', [], ['about' => '<script>x', 'id' => '1']));
    same('See <a href="/admin/inbox/4">/admin/inbox/4</a>. &lt;b&gt; https://x.example/admin/inbox/4', Admin\Assistant::linked('See /admin/inbox/4. <b> https://x.example/admin/inbox/4'));
    same('/admin/assistant/regular', assistant_post(Admin\Assistant::class, 'addRegular', ['ask' => 'Summarise <b>all</b>', 'rule' => 'monthly', 'weekday' => '1', 'monthday' => '3', 'at' => '08:00']));
    $html = assistant_page_html(Admin\Assistant::class, 'regular');
    contains('Every month on day 3 at 08:00', $html);
    contains('Summarise &lt;b&gt;all', $html);
    $s = Schedules::of((int) current_user()['id'])[0];
    act_as(fixture_admin());
    throws(Core\HttpException::class, static fn () => assistant_post(Admin\Assistant::class, 'removeRegular', [], ['id' => (string) $s['id']]));
    same(1, (int) q_val('SELECT COUNT(*) FROM agent_schedules'));
});

test('office: nothing of this exists on a local draft site', function (): void {
    [$r] = agent_kit();
    setting_set('features', array_fill_keys(OFFICE_FEATURES, true));
    foreach ($r->available() as $t) {
        same(null, $t->when, $t->name);
    }
    throws(ToolError::class, static fn () => $r->call('enquiry_list', []));
});
