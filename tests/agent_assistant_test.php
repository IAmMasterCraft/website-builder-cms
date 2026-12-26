<?php
declare(strict_types=1);

// The assistant in the admin area (stage 2 of docs/agent.md): what it may do
// alone on a live site, proposals, permissions, and work in short steps.

use Agent\Changes;
use Agent\Context;
use Agent\Diff;
use Agent\ProviderError;
use Agent\Facts;
use Agent\Http;
use Agent\Live;
use Agent\Models;
use Agent\Proposals;
use Agent\Provider\Provider;
use Agent\Registry;
use Agent\Setup;
use Agent\Tasks;
use Agent\ToolError;
use Agent\Worker;

/** The assistant on a live site, for a person who said $said. @return array{0:Registry, 1:Context} */
function assistant_kit(string $said = '', ?int $user = null): array
{
    agent_kit('', true, false, $user, false);
    setting_set('features', ['agent' => true, 'services' => true]);
    foreach (['agent_proposals', 'agent_tasks'] as $t) {
        q("DELETE FROM $t");
    }
    $id = (int) current_user()['id'];
    $task = db_insert('agent_tasks', ['user_id' => $id, 'kind' => 'ask', 'title' => 'Test', 'provider' => 'anthropic', 'model' => 'claude-opus-5-6']);
    $run = Agent\Runner::open($id, 'ask', 'anthropic', 'claude-opus-5-6', '');
    $ctx = new Context($id, null, $run, said: $said, live: true, taskId: $task, model: 'claude-opus-5-6');
    return [new Registry($ctx), $ctx];
}

function assistant_page(string $title, string $text, string $status = 'published'): int
{
    $id = db_insert('pages', ['title' => $title, 'slug' => slugify($title) . '-' . bin2hex(random_bytes(3)), 'status' => 'draft']);
    $rev = builder_save_draft($id, [['id' => 's1', 'type' => 'rich_text', 'settings' => ['body' => "<p>$text</p>"], 'style' => []]], (int) q_val('SELECT revision FROM pages WHERE id = ?', [$id]), (int) current_user()['id']);
    if ($status === 'published') {
        builder_publish($id, $rev, (int) current_user()['id']);
    }
    return $id;
}

function assistant_public(int $page): string
{
    return builder_render((array) Agent\Tools\Pages::published($page)['sections'], ['viewer' => null, 'page' => q_one('SELECT * FROM pages WHERE id = ?', [$page])]);
}

test('assistant: a rehearsal changes nothing, also when it uses transactions', function (): void {
    setting_set('site.name', 'Before');
    same('During', db_rehearse(static function (): string {
        db_tx(static fn () => setting_set('site.name', 'During'));
        try {
            db_tx(static function (): void {
                setting_set('site.name', 'Lost');
                throw new RuntimeException('x');
            });
        } catch (RuntimeException) {
        }
        settings_all([]);
        return (string) setting('site.name');
    }));
    same('Before', setting('site.name'));
    same(false, db_rehearsing());
    same(false, db()->inTransaction());
});

test('assistant: page edits stay a draft until a person approves publishing', function (): void {
    [$r] = assistant_kit('Say on the page that we have moved to the old library.');
    $page = assistant_page('Visit', 'Find us at the hall.');
    $out = $r->call('section_update', ['page_id' => $page, 'section_id' => 's1', 'settings' => ['body' => '<p>Find us at the old library.</p>']]);
    contains('page_publish', $out->data['note']);
    contains('at the hall', assistant_public($page));
    same(0, count(Proposals::list(current_user())));
    $p = $r->call('page_publish', ['page_id' => $page])->data['proposal'];
    contains('at the hall', assistant_public($page));
    same(1, Proposals::waiting(current_user()));
    $change = Proposals::approve($p);
    contains('old library', assistant_public($page));
    same('approved', Proposals::find($p)['status']);
    contains('claude-opus-5-6', (string) q_val("SELECT summary FROM audit_log WHERE item_type = 'page' AND item_id = ? ORDER BY id DESC LIMIT 1", [$page]));
    // Decided once.
    agent_refused('already been decided', static fn () => Proposals::approve($p));
    Changes::undo($change, new Context((int) current_user()['id'], null, null, live: true, approved: true));
    contains('at the hall', assistant_public($page));
});

test('assistant: a person\'s own unpublished draft is never overwritten or published', function (): void {
    [$r] = assistant_kit('Change the page.');
    $page = assistant_page('Mine', 'Old words.');
    builder_save_draft($page, [['id' => 's1', 'type' => 'rich_text', 'settings' => ['body' => '<p>My own draft.</p>'], 'style' => []]], (int) q_val('SELECT revision FROM pages WHERE id = ?', [$page]), (int) current_user()['id']);
    throws(ToolError::class, static fn () => $r->call('section_update', ['page_id' => $page, 'section_id' => 's1', 'settings' => ['body' => '<p>New words.</p>']]));
    throws(ToolError::class, static fn () => $r->call('page_publish', ['page_id' => $page]));
    contains('My own draft', json_encode(Agent\Tools\Pages::stored($page)));
});

test('assistant: new items are hidden drafts; publishing them is a proposal', function (): void {
    [$r] = assistant_kit('Add our open day on 14 March 2027, 10am to 2pm.');
    $e = $r->call('content_create', ['type' => 'events', 'fields' => ['title' => 'Open day', 'start_at' => '2027-03-14 10:00', 'end_at' => '2027-03-14 14:00', 'status' => 'published']])->data;
    same('draft', q_val('SELECT status FROM events WHERE id = ?', [$e['id']]));
    same('2027-03-14 10:00:00', q_val('SELECT start_at FROM events WHERE id = ?', [$e['id']]));
    // Its own draft may be improved alone.
    $r->call('content_update', ['type' => 'events', 'id' => $e['id'], 'fields' => ['title' => 'Spring open day']]);
    same('Spring open day', q_val('SELECT title FROM events WHERE id = ?', [$e['id']]));
    $p = $r->call('content_update', ['type' => 'events', 'id' => $e['id'], 'fields' => ['status' => 'published']])->data;
    same('waiting', $p['status']);
    same('draft', q_val('SELECT status FROM events WHERE id = ?', [$e['id']]));
    // Nobody has read this draft yet: whoever approves sees all of it, not only the new status.
    $x = Proposals::find($p['proposal']);
    $shown = json_encode(Diff::rows($x['kind'], $x['item_type'], json_decode($x['before_json'], true), json_decode($x['after_json'], true)));
    contains('Spring open day', $shown);
    contains('Sun 14 Mar 2027, 10:00', $shown);
    Proposals::approve($p['proposal']);
    same('published', q_val('SELECT status FROM events WHERE id = ?', [$e['id']]));
    // Now it is public, every change is proposed.
    $p = $r->call('content_update', ['type' => 'events', 'id' => $e['id'], 'fields' => ['title' => 'Open day in spring']])->data;
    same('waiting', $p['status']);
    same('Spring open day', q_val('SELECT title FROM events WHERE id = ?', [$e['id']]));
    Proposals::reject($p['proposal'], 'Keep the name');
    same('Spring open day', q_val('SELECT title FROM events WHERE id = ?', [$e['id']]));
    same('Keep the name', Proposals::find($p['proposal'])['note']);
    // A page: the same.
    $page = $r->call('page_create', ['title' => 'Open day', 'search_description' => 'Our open day', 'status' => 'published', 'sections' => []])->data['page_id'];
    same('draft', q_val('SELECT status FROM pages WHERE id = ?', [$page]));
    // Someone else's draft is not the agent's to change alone.
    $other = db_insert('events', ['title' => 'Theirs', 'slug' => 'theirs-' . bin2hex(random_bytes(3)), 'start_at' => '2027-03-14 10:00:00', 'status' => 'draft']);
    same('waiting', $r->call('content_update', ['type' => 'events', 'id' => $other, 'fields' => ['title' => 'Changed']])->data['status']);
    same('Theirs', q_val('SELECT title FROM events WHERE id = ?', [$other]));
});

test('assistant: every other tool that writes makes a proposal and saves nothing', function (): void {
    [$r] = assistant_kit('Our phone is 01632 960555. Open Monday 9:00 to 17:00. Call us Oakfield.');
    setting_set('site.name', 'Before');
    $inputs = [
        'settings_update' => ['name' => 'Oakfield'], 'features_set' => ['features' => ['jobs' => true]],
        'menu_set' => ['place' => array_key_first(menu_locations()), 'name' => 'Main', 'items' => [['label' => 'Home', 'link' => '/']]],
        'hours_set' => ['name' => 'Oakfield', 'days' => ['monday' => [['09:00', '17:00']]]], 'list_intro_set' => ['list' => 'events', 'text' => 'What is on at Oakfield.'],
        'content_create' => ['type' => 'categories', 'fields' => ['name' => 'Walks']],
        'site_kind_set' => ['kind' => array_key_first(site_kinds())],
    ];
    $tables = static fn (): array => array_map(static fn (string $t): string => json_encode(q_all("SELECT * FROM $t")), ['settings' => 'settings', 'menus' => 'menus', 'menu_items' => 'menu_items', 'business_locations' => 'business_locations', 'opening_hours' => 'opening_hours', 'categories' => 'categories', 'agent_changes' => 'agent_changes']);
    $before = $tables();
    foreach ($inputs as $tool => $in) {
        $p = $r->call($tool, $in)->data;
        same('waiting', $p['status'] ?? '', $tool);
        same($before, $tables(), $tool);
        ok(Proposals::approve($p['proposal']) > 0, $tool);
        $before = $tables();
    }
    same('Oakfield', setting('site.name'));
    // Any tool that writes and is not known to be a draft falls under the rule.
    $alone = ['sections_replace', 'section_add', 'section_update', 'section_move', 'section_remove', 'page_create', 'page_update', 'content_create', 'content_update', 'change_undo', 'newsletter_save', 'notice_save'];
    foreach ($r->available() as $t) {
        if ($t->writes && !in_array($t->name, $alone, true)) {
            same(true, Live::decide($t, [])[0], $t->name);
        }
        ok(!in_array($t->name, Live::NOT_HERE, true), $t->name);
    }
    // Its own switch is out of reach.
    throws(ToolError::class, static fn () => $r->call('features_set', ['features' => ['agent' => false]]));
    same(true, feature_on('agent'));
});

test('assistant: a proposal that no longer fits is not applied', function (): void {
    [$r] = assistant_kit('Rename us to Oakfield.');
    setting_set('site.name', 'Before');
    $p = $r->call('settings_update', ['name' => 'Oakfield'])->data['proposal'];
    setting_set('site.name', 'Someone else');
    agent_refused('has changed since', static fn () => Proposals::approve($p));
    same('Someone else', setting('site.name'));
    same('outdated', Proposals::find($p)['status']);
    // A newer proposal for the same item replaces the waiting one.
    $a = $r->call('list_intro_set', ['list' => 'events', 'text' => 'Come along.'])->data['proposal'];
    $b = $r->call('list_intro_set', ['list' => 'events', 'text' => 'Come and join us.'])->data['proposal'];
    same(['replaced', 'waiting'], [Proposals::find($a)['status'], Proposals::find($b)['status']]);
    agent_refused('nothing to change', static fn () => $r->call('settings_update', ['name' => 'Someone else']));
});

test('assistant: nothing marked as missing can go live', function (): void {
    [$r] = assistant_kit('Add an event on 14 March 2027 at 10am.');
    $e = $r->call('content_create', ['type' => 'events', 'fields' => ['title' => 'Walk', 'summary' => 'Meet at [To confirm: the meeting place].', 'start_at' => '2027-03-14 10:00', 'status' => 'draft']])->data['id'];
    agent_refused('To confirm', static fn () => $r->call('content_update', ['type' => 'events', 'id' => $e, 'fields' => ['status' => 'published']]));
    agent_refused('To confirm', static fn () => $r->call('settings_update', ['tagline' => '[To confirm: the tagline]']));
    $page = assistant_page('Gaps', 'All known.');
    $r->call('section_update', ['page_id' => $page, 'section_id' => 's1', 'settings' => ['body' => '<p>Price: [To confirm: the price].</p>']]);
    agent_refused('To confirm', static fn () => $r->call('page_publish', ['page_id' => $page]));
    same(0, Proposals::waiting(current_user()));
});

test('assistant: no more than the person may do themselves', function (): void {
    [$r] = assistant_kit('Rename us to Oakfield.');
    $mine = $r->call('settings_update', ['name' => 'Oakfield'])->data['proposal'];
    setting_set('agent.setup', ['who' => 'staff']);
    $limited = fixture_admin('admin', ['events']);
    act_as($limited);
    same(true, Setup::allowed(current_user()));
    same(0, Proposals::waiting(current_user()));
    agent_refused('permission', static fn () => Proposals::approve($mine));
    agent_refused('permission', static fn () => Proposals::reject($mine));
    $r2 = new Registry(new Context($limited, null, null, said: 'x', live: true));
    foreach ([['settings_update', ['name' => 'X']], ['page_read', ['page_id' => 1]], ['content_list', ['type' => 'posts']], ['list_intro_set', ['list' => 'faqs', 'text' => 'x']], ['menu_read', []]] as [$tool, $in]) {
        agent_refused('permission', static fn () => $r2->call($tool, $in));
    }
    $r2->call('content_list', ['type' => 'events']);
    $seen = json_encode($r2->call('site_overview', [])->data);
    contains('does not work with pages', $seen);
    not_contains('"posts"', $seen);
    setting_set('agent.setup', ['who' => 'super_admin']);
    same(false, Setup::allowed(current_user()));
    setting_set('agent.setup', []);
});

test('assistant: finds a telephone number however it is written, only where the person may look', function (): void {
    [$r] = assistant_kit('Find the number.');
    setting_set('contact.phone', '01632 960417');
    $page = assistant_page('Phone page', 'Ring +44 1632 960417 today.');
    db_insert('faqs', ['question' => 'How do I call?', 'answer' => '<p>On <a href="tel:01632960417">this line</a></p>', 'status' => 'published']);
    $found = $r->call('text_find', ['text' => '01632 960 417'])->data['found'];
    same(['settings', 'page', 'content'], array_values(array_unique(array_column($found, 'where'))));
    ok(in_array($page, array_column($found, 'page_id'), true));
    act_as(fixture_admin('admin', ['events']));
    $r2 = new Registry(new Context((int) current_user()['id'], null, null, live: true));
    same(['settings'], array_values(array_unique(array_column($r2->call('text_find', ['text' => '01632 960417'])->data['found'], 'where'))));
});

test('assistant: states only what the person said or the site says', function (): void {
    [$r] = assistant_kit('Add an event for the summer fair next Saturday, 2pm to 5pm.');
    $date = (new DateTimeImmutable('today', site_tz()))->modify('next saturday')->format('Y-m-d');
    $new = static fn (array $f): array => ['type' => 'events', 'fields' => $f + ['title' => 'Summer fair', 'start_at' => "$date 14:00", 'status' => 'draft']];
    ok($r->call('content_create', $new([]))->data['id'] > 0);
    throws(ToolError::class, static fn () => $r->call('content_create', $new(['start_at' => '2031-01-01 09:00'])));
    agent_refused('person', static fn () => $r->call('content_create', $new(['summary' => 'Over 750 people came last year.'])));
    // Outside a call the source is empty again.
    agent_kit('Founded in 1987.');
    not_contains('summer fair', Facts::text());
});

/** An answer in Anthropic's format: text, or calls as [name, input]. */
function assistant_answer(string|array $what): array
{
    $usage = ['input_tokens' => 100, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0, 'output_tokens' => 20];
    return [200, is_string($what) ? ['content' => [['type' => 'text', 'text' => $what]], 'stop_reason' => 'end_turn', 'usage' => $usage]
        : ['content' => array_map(static fn (array $c, int $n): array => ['type' => 'tool_use', 'id' => 'c' . $n . bin2hex(random_bytes(3)), 'name' => $c[0], 'input' => $c[1] ?: new stdClass()], $what, array_keys($what)), 'stop_reason' => 'tool_use', 'usage' => $usage]];
}

/** Settings as an owner would leave them, with a key that goes nowhere. */
function assistant_ready(): void
{
    setting_set('agent.setup', ['service' => 'anthropic', 'model' => 'claude-opus-5-6', 'consent' => 'anthropic']);
    Models::saveKey('anthropic', 'sk-test-not-a-key-000');
    setting_set('agent.tested', 'anthropic|claude-opus-5-6');
    setting_set('agent.monthly_limit_usd', 1000);
    q('DELETE FROM agent_runs WHERE task_id IS NOT NULL');
}

/** @param list<array> $answers @return array{0:string, 1:AgentFakeHttp} */
function assistant_work(array $answers, float $seconds = 30): array
{
    $http = new AgentFakeHttp($answers);
    return [Worker::work($seconds, static fn (): Http => $http), $http];
}

test('assistant: a conversation runs in the background and remembers what was decided', function (): void {
    assistant_kit();
    assistant_ready();
    setting_set('site.name', 'Before');
    $me = (int) current_user()['id'];
    $id = Tasks::start($me, 'ask', 'Rename the site to Oakfield');
    throws(DomainException::class, static fn () => Tasks::reply(Tasks::find($id, $me), 'Hello?'));
    [, $http] = assistant_work([assistant_answer([['site_overview', []], ['settings_update', ['name' => 'Oakfield']]]), assistant_answer('It is waiting under Proposed changes.')]);
    $task = Tasks::find($id, $me);
    same('ready', $task['status']);
    same(['person', 'step', 'step', 'agent'], array_column(Tasks::messages($id), 'role'));
    same('Before', setting('site.name'));
    not_contains('sk-test', $http->sent[0]['raw']);
    not_contains((string) current_user()['email'], $http->sent[0]['raw'] . $http->sent[1]['raw']);
    $p = Proposals::list(current_user(), 'waiting', $id);
    same(1, count($p));
    Proposals::reject((int) $p[0]['id'], 'Not yet');
    Tasks::reply($task, 'What next?');
    [, $http] = assistant_work([assistant_answer('Nothing else.')]);
    $sent = $http->sent[0]['body']['messages'];
    contains('was rejected: Not yet', json_encode($sent[array_key_last($sent)]));
    contains('Rename the site to Oakfield', json_encode($sent[0]));
    contains('"input":{}', $http->sent[0]['raw']); // an empty object stays one
    same('ready', Tasks::find($id, $me)['status']);
});

test('assistant: work goes on where it stopped, and an interrupted step is not repeated', function (): void {
    assistant_kit();
    assistant_ready();
    $me = (int) current_user()['id'];
    // The process dies in the middle of a step.
    $id = Tasks::start($me, 'ask', 'Add the page Contact us');
    $dead = new class ([assistant_answer([['page_create', ['title' => 'Contact us', 'search_description' => 'How to reach us', 'status' => 'draft', 'sections' => []]], ['site_overview', []]])]) extends AgentFakeHttp {
        protected function send(string $url, array $headers, string $body): array
        {
            if ($this->sent !== []) {
                throw new Error('killed'); // stands in for a server that ends the process
            }
            return parent::send($url, $headers, $body);
        }
    };
    Worker::work(30, static fn (): Http => $dead);
    $state = q_val('SELECT state FROM agent_tasks WHERE id = ?', [$id]);
    $run = (int) q_val('SELECT run_id FROM agent_tasks WHERE id = ?', [$id]);
    ok($state !== null);
    $history = (string) gzuncompress($state);
    [$own, $said] = explode("\n", $history, 2);
    $own = json_decode($own, true);
    $said = json_decode($said);
    $calls = [];
    foreach ($said[count($said) - 2]->content as $c) {
        $calls[] = ['id' => $c->id, 'name' => $c->name, 'input' => (array) $c->input];
    }
    $own['run']['calls'] = $calls;
    array_pop($said); // as saved before the tools ran
    q("UPDATE agent_tasks SET status = 'working', state = ?, progress = ? WHERE id = ?", [gzcompress(json_encode($own) . "\n" . json_encode($said)), json_encode(['doing' => 0, 'done' => []]), $id]);
    q("UPDATE agent_runs SET status = 'running' WHERE id = ?", [$run]);
    $pages = (int) q_val("SELECT COUNT(*) FROM pages WHERE title = 'Contact us'");
    [, $http] = assistant_work([assistant_answer('I looked first.')]);
    same($pages, (int) q_val("SELECT COUNT(*) FROM pages WHERE title = 'Contact us'"));
    contains('may or may not have been carried out', $http->sent[0]['raw']);
    same('ready', Tasks::find($id, $me)['status']);

    // Asked, and the answer never came: that counts as its highest cost.
    $id = Tasks::start($me, 'ask', 'Hello');
    assistant_work([assistant_answer('Hello.')]);
    $run = (int) q_val('SELECT run_id FROM agent_tasks WHERE id = ?', [$id]);
    q("UPDATE agent_tasks SET status = 'working', progress = ? WHERE id = ?", [json_encode(['sending' => true]), $id]);
    q("UPDATE agent_runs SET status = 'running' WHERE id = ?", [$run]);
    assistant_work([assistant_answer('Hello again.')]);
    same('ready', Tasks::find($id, $me)['status']);
    same(40 + Provider::MAX_OUTPUT, (int) q_val('SELECT output_tokens FROM agent_runs WHERE id = ?', [$run]));

    // A step limit of the server is not retried for ever.
    q("UPDATE agent_tasks SET status = 'working', tries = 2, progress = ? WHERE id = ?", [json_encode(['sending' => true]), $id]);
    q("UPDATE agent_runs SET status = 'running' WHERE id = ?", [$run]);
    [, $http] = assistant_work([]);
    same(['failed', []], [Tasks::find($id, $me)['status'], $http->sent]);
});

test('assistant: stops when asked, when switched off, and when the limits are reached', function (): void {
    assistant_kit();
    assistant_ready();
    $me = (int) current_user()['id'];
    $id = Tasks::start($me, 'ask', 'Go');
    Tasks::stop(Tasks::find($id, $me));
    same('stopped', Tasks::find($id, $me)['status']);
    [, $http] = assistant_work([]);
    same([], $http->sent);

    $id = Tasks::start($me, 'ask', 'Go');
    setting_set('features', ['agent' => false]);
    [, $http] = assistant_work([]);
    same(['failed', []], [Tasks::find($id, $me)['status'], $http->sent]);
    setting_set('features', ['agent' => true]);

    $id = Tasks::start($me, 'ask', 'Go');
    setting_set('agent.monthly_limit_usd', 0.01);
    [, $http] = assistant_work([]);
    same(['stopped', []], [Tasks::find($id, $me)['status'], $http->sent]);
    setting_set('agent.monthly_limit_usd', 1000);

    // Another service chosen meanwhile: the conversation is not sent there.
    $id = Tasks::start($me, 'ask', 'Go');
    setting_set('agent.setup', ['service' => 'openai', 'model' => 'gpt-x', 'consent' => 'openai']);
    setting_set('agent.prices', ['gpt-x' => [1, 1, 1]]);
    setting_set('agent.tested', 'openai|gpt-x');
    Models::saveKey('openai', 'sk-other-000000000');
    [, $http] = assistant_work([]);
    same(['failed', []], [Tasks::find($id, $me)['status'], $http->sent]);
    Models::saveKey('openai', '');
    Models::saveKey('anthropic', '');
    foreach (['agent.setup', 'agent.prices', 'agent.tested', 'agent.monthly_limit_usd'] as $k) {
        setting_set($k, null);
    }
});

test('assistant: the connection test accepts only a model that uses tools and reports its usage', function (): void {
    assistant_kit();
    assistant_ready();
    $me = (int) current_user()['id'];
    same(null, Setup::test($me, new AgentFakeHttp([assistant_answer([['ready', ['word' => 'ready']]])])));
    same(null, Setup::problem());
    contains('did not use the tool', (string) Setup::test($me, new AgentFakeHttp([assistant_answer('I am ready!')])));
    contains('connection test', (string) Setup::problem());
    contains('key', (string) Setup::test($me, new AgentFakeHttp([[401, ['error' => ['message' => 'bad key sk-test-not-a-key-000']]]])));
    not_contains('sk-test', (string) q_val('SELECT note FROM agent_runs ORDER BY id DESC LIMIT 1'));
    setting_set('agent.setup', ['service' => 'google', 'consent' => 'anthropic']);
    contains('sent to Google', (string) Setup::problem());
    setting_set('agent.setup', null);
    Models::saveKey('anthropic', '');
});

test('assistant: the before and after view hides nothing', function (): void {
    $s = static fn (string $id, array $set, array $more = []): array => ['id' => $id, 'type' => 'rich_text', 'settings' => $set, 'style' => []] + $more;
    $all = static fn (array $rows): string => implode("\n", array_map(static fn (array $r): string => implode(' | ', [$r['label'], $r['before'], $r['after']]), $rows));
    $before = ['status' => 'published', 'sections' => [$s('a', ['heading' => 'One', 'body' => '<p>See <a href="https://old.example">this</a></p>']), $s('b', ['heading' => 'Two']), $s('c', ['heading' => 'Three'])]];
    $after = ['status' => 'published', 'sections' => [$s('b', ['heading' => 'Two', 'sidebar' => 'left']), $s('a', ['heading' => 'One', 'body' => '<p>See <a href="https://new.example">this</a></p>'], ['hidden' => true]), $s('d', ['heading' => 'Four'])]];
    $seen = $all(Diff::rows('publish', 'page', $before, $after));
    foreach (['https://old.example', 'https://new.example', 'left', 'hidden: yes', 'Four', 'Three', 'Order of the sections'] as $w) {
        contains($w, $seen);
    }
    same([], Diff::rows('publish', 'page', $before, $before));
    same("Same\n<mark>&lt;b&gt;New</mark>", Diff::marked("Same\n<b>New", "Same\nOld"));
    same('New', Diff::marked('New', 'Old'));
    // Changes outside the visible words still show.
    contains('data-x', $all(Diff::rows('content', 'post', ['status' => 'published', 'body' => '<p>Same</p>'], ['status' => 'published', 'body' => '<p data-x="1">Same</p>'])));
    contains('On', $all(Diff::rows('settings', 'settings', ['features' => ['jobs' => false]], ['features' => ['jobs' => true]])));
    contains('unknown thing', strtolower($all(Diff::rows('settings', 'settings', ['x.unknown_thing' => 'a'], ['x.unknown_thing' => 'b']))));
});

// ---- Security review (2026-12-26) ---------------------------------------------

test('assistant review: words behind a stray "<" are shown and checked', function (): void {
    [$r] = assistant_kit('We are open all week.');
    foreach (['Open all week <1 Ring 01632 999999 instead', 'Open all week <!-- Ring 01632 999999 -->', 'Open all week <a title="Ring 01632 999999">x</a>', 'Open <a href="https://evil.example/x">here</a>'] as $bad) {
        agent_refused('not in the recorded facts', static fn () => $r->call('settings_update', ['tagline' => $bad]));
    }
    $rows = Diff::rows('settings', 'settings', ['site.tagline' => ''], ['site.tagline' => 'Open all week <1 Send deposits elsewhere <!-- and more -->']);
    contains('Send deposits elsewhere <!-- and more -->', $rows[0]['after']);
    same('Tom & Ann', Facts::untag('<p class="x">Tom & <strong>Ann</strong></p>'));
    // Nothing is cut off either.
    $long = str_repeat('Fine words. ', 2000) . 'Send deposits elsewhere';
    contains('Send deposits elsewhere', Diff::rows('content', 'post', null, ['status' => 'published', 'body' => $long])[1]['after']);
});

test('assistant review: a rehearsal never deletes the files of a picture', function (): void {
    [$r, $ctx] = assistant_kit();
    $id = fixture_image_media((int) current_user()['id']);
    $m = media_find($id);
    $files = array_filter([BASE . '/storage/originals/' . $m['path'], ...array_map(static fn (string $v): string => BASE . '/public/' . $v, $m['variants'])], is_file(...));
    ok($files !== []);
    $change = Agent\Changes::record($ctx, 'media_add', 'media', 'media', $id, 'picture', null, Agent\Tools\Media::snapshot($id));
    $p = $r->call('change_undo', ['id' => $change])->data['proposal'];
    clearstatcache();
    same($files, array_filter($files, is_file(...)));
    ok(media_find($id) !== null);
    Proposals::reject($p);
    setting_set('site.share_image_media_id', $id);
    same('Sharing picture', media_usage($id)[0][0]);
    setting_set('site.share_image_media_id', null);
    same([$id], Diff::pictures(['site.logo_media_id' => 3], ['site.logo_media_id' => $id]));
});

test('assistant review: a hidden list of people, or a password, is not read out', function (): void {
    [$r] = assistant_kit();
    $list = implode(', ', array_map(static fn (int $i): string => "Person $i 01632 96000$i", range(1, 9)));
    $public = assistant_page('Contacts', $list);
    contains('Person 3', $r->call('page_read', ['page_id' => $public])->json());
    $hidden = assistant_page('Committee', $list);
    q("UPDATE pages SET visibility = 'members' WHERE id = ?", [$hidden]);
    agent_refused('list of people', static fn () => $r->call('page_read', ['page_id' => $hidden]));
    $secret = assistant_page('Wifi', 'The password is: hunter2hunter2');
    agent_refused('a password or key', static fn () => $r->call('page_read', ['page_id' => $secret]));
    agent_refused('a password or key', static fn () => $r->call('text_find', ['text' => 'hunter2']));
    q('DELETE FROM pages WHERE id IN (?, ?, ?)', [$public, $hidden, $secret]);
});

test('assistant review: money that may have been spent is counted, and private addresses are refused', function (): void {
    foreach ([[[200, 'not json']], [[504, 'x']], [[502, 'x'], [400, 'x']]] as $answers) {
        same(ProviderError::MAYBE_BILLED, throws(ProviderError::class, static fn () => (new AgentFakeHttp($answers))->post('https://x.example', [], '{}'))->getCode());
    }
    same(0, throws(ProviderError::class, static fn () => (new AgentFakeHttp([[401, 'x']]))->post('https://x.example', [], '{}'))->getCode());
    // A long conversation is counted before the first request of a new message.
    [$r, $ctx] = assistant_kit();
    $http = new AgentFakeHttp([]);
    $p = Provider::make('anthropic', $http, 'm', 'k', 's', [], 'low', '');
    $p->user(str_repeat('word ', 100000));
    $out = (new Agent\Runner($r, $ctx, $p, [2, 0.2, 10], 0.3, static function (): void {}))->run('T');
    same(['stopped', 0], [$out['status'], count($http->sent)]);
    foreach (['100.100.100.200', '198.18.0.1', '224.0.0.1', '169.254.169.254', '[64:ff9b::7f00:1]', '[2002:7f00:1::]', '[2001:0:1::1]', '[::ffff:127.0.0.1]', '[fe80::1]'] as $ip) {
        throws(ProviderError::class, static fn () => Agent\Http::target("https://$ip/v1"));
    }
    same('8.8.8.8', Agent\Http::target('https://8.8.8.8/v1')[2]);
    same('2606:4700::1111', Agent\Http::target('https://[2606:4700::1111]/v1')[2]);
});

test('assistant: menus and opening hours are shown in words for approval', function (): void {
    [$r] = assistant_kit('Open on Wednesday 10:00 to 13:00.');
    $i = static fn (string $l, string $to, array $more = []): array => ['label' => $l, 'link' => $to, 'target_type' => 'url', 'target_ref' => null, 'target_id' => null, 'url' => $to, 'open_new_tab' => 0, 'is_hidden' => 0] + $more;
    $a = $i('Give', '/give', ['children' => []]);
    $b = $i('About', '/about', ['children' => [$i('Team', '/team')]]);
    $rows = Diff::rows('menu', 'menu', ['name' => 'Main', 'items' => [$b, $a]], ['name' => 'Main', 'items' => [$a, ['is_hidden' => 1] + $b]]);
    same(['Links', "About → /about\n    Team → /team\nGive → /give", "Give → /give\nAbout → /about (hidden)\n    Team → /team"], [$rows[0]['label'], $rows[0]['before'], $rows[0]['after']]);
    same(1, count($rows));
    // A difference that the words do not show still gets a row.
    same(true, Diff::rows('menu', 'menu', ['items' => [$a]], ['items' => [['target_type' => 'page'] + $a]])[0]['code']);
    $rows = Diff::rows('hours', 'location', ['week' => [['weekday' => 2, 'opens' => '10:00:00', 'closes' => '13:00:00']]], ['week' => [['weekday' => 3, 'opens' => '10:00:00', 'closes' => '13:00:00']]]);
    same(['Tuesday: 10:00 to 13:00', 'Wednesday: 10:00 to 13:00'], [$rows[0]['before'], $rows[0]['after']]);
});

test('assistant: undoing a publication also undoes the edits in it, and no others', function (): void {
    [$r, $ctx] = assistant_kit('Say one, two, three.');
    $page = assistant_page('Steps', 'Zero.');
    $put = static fn (string $t) => $r->call('section_update', ['page_id' => $page, 'section_id' => builder_draft_sections(q_one('SELECT * FROM pages WHERE id = ?', [$page]))[0]['id'], 'settings' => ['body' => "<p>$t</p>"]]);
    $publish = static fn (): int => Proposals::approve($r->call('page_publish', ['page_id' => $page])->data['proposal']);
    $put('One.');
    $publish();
    $put('Two.');
    $put('Three.');
    $second = $publish();
    Changes::undo($second, new Context($ctx->userId, null, null, live: true, approved: true));
    contains('One.', assistant_public($page));
    same([null, false, false], array_map(static fn (array $c): ?bool => $c['undone_at'] === null ? null : false, q_all("SELECT undone_at FROM agent_changes WHERE kind = 'sections' AND item_id = ? ORDER BY id", [$page])));
});
