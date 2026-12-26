<?php
declare(strict_types=1);

// The site agent (docs/agent.md): safety rules of the tools, the adapters
// against recorded-shape replies, and the runner's limits. No network, no AI.

use Agent\Brief;
use Agent\Changes;
use Agent\Context;
use Agent\Facts;
use Agent\Http;
use Agent\McpServer;
use Agent\Models;
use Agent\Plan;
use Agent\Provider\Provider;
use Agent\ProviderError;
use Agent\Registry;
use Agent\Result;
use Agent\Runner;
use Agent\Schema;
use Agent\ToolError;

/** Replays answers and keeps what was sent. */
class AgentFakeHttp extends Http
{
    /** @var list<array{url:string, headers:array, body:array, raw:string}> */
    public array $sent = [];
    public int $waited = 0;

    /** @param list<array{0:int,1:array|string}> $answers */
    public function __construct(private array $answers)
    {
    }

    protected function send(string $url, array $headers, string $body): array
    {
        $this->sent[] = ['url' => $url, 'headers' => $headers, 'body' => json_decode($body, true), 'raw' => $body];
        [$status, $answer] = array_shift($this->answers) ?? throw new LogicException('no answer left');
        return [$status, is_string($answer) ? $answer : (string) json_encode($answer), null];
    }

    protected function pause(int $seconds): void
    {
        $this->waited += $seconds;
    }
}

/** A workspace with a brief and an approved plan. */
function agent_kit(string $brief = '', bool $approved = true, bool $readOnly = false, ?int $user = null, bool $workspace = true): array
{
    $c = config_all();
    $c['agent'] = ['workspace' => $workspace];
    $c['base_url'] = 'http://127.0.0.1:8099';
    $c['db']['host'] = '127.0.0.1';
    config_all($c);
    q('DELETE FROM agent_facts');
    setting_set('agent.plan', ['status' => $approved ? 'approved' : 'submitted']);
    setting_set('features', []);
    $dir = sys_get_temp_dir() . '/agent-brief-' . bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents("$dir/brief.md", $brief);
    $user ??= fixture_admin();
    act_as($user);
    $ctx = new Context($user, new Brief($dir), Runner::open($user, 'test', 'test', 'test', ''), $readOnly);
    return [new Registry($ctx), $ctx, $dir];
}

function agent_refused(string $needle, callable $fn): void
{
    contains($needle, throws(ToolError::class, $fn)->getMessage());
}

test('agent schema: refuses wrong types, unknown and missing arguments', function (): void {
    $s = ['type' => 'object', 'properties' => ['n' => ['type' => 'integer', 'minimum' => 1], 'l' => ['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 3]]], 'required' => ['n'], 'additionalProperties' => false];
    same([], Schema::errors($s, ['n' => 1, 'l' => ['abc']]));
    same(['input.n'], array_keys(Schema::errors($s, ['n' => '1'])));
    same(['input.n', 'input.x'], array_keys(Schema::errors($s, ['x' => 1])));
    same(['input.l.0'], array_keys(Schema::errors($s, ['n' => 1, 'l' => ['abcd']])));
    same(['input.n'], array_keys(Schema::errors($s, ['n' => 0])));
    ok(Schema::errors(['type' => 'string'], "a\x00b") !== []);
});

test('agent facts: finds numbers, money, times, contacts and links however they are written', function (): void {
    $t = Facts::tokens('Ring 01632 960417 or +44 1632 960417, mail Hello@A.example, see https://www.a.example/x/. £1,200 or £1.2k, 15% off, 10.30am to 1pm, 17:30, BS7671, 24/7, 3rd.');
    foreach (['phone:1632960417', 'email:hello@a.example', 'url:a.example/x', 'money:£1200', 'percent:15', 'time:10:30', 'time:13:00', 'time:17:30', 'code:BS7671', 'code:24/7', 'number:3'] as $k) {
        ok(isset($t[$k]), "$k in " . implode(' ', array_keys($t)));
    }
    same([], Facts::problems('Open 16:00 to 7pm. £4.00 a week.', 'Thursday 4pm to 7pm, members pay £4'));
    same([], Facts::problems('Friday 12:00 to 2pm', 'Every Friday, 12 noon to 2pm'));
    same([], Facts::problems('<p>Call [To confirm: the telephone number]</p>', ''));
    // A marker cannot carry a claim past the check.
    foreach (['[To confirm: fully accredited]', '[To confirm: 500 clients]', '[To confirm: call 0800 123 4567]', '[To confirm: ' . str_repeat('very ', 40) . ']'] as $claim) {
        ok(Facts::problems($claim, 'We fit bathrooms.') !== [], $claim);
    }
    foreach (['Over 500 families', 'Since 1998', 'Gas Safe registered', 'Fully insured', 'An award-winning team', 'Twenty years of care', '“They were quick and very tidy indeed”', 'Save 20%', 'Mail a@b.example'] as $claim) {
        ok(Facts::problems($claim, 'We fit bathrooms in Millbrook.') !== [], $claim);
    }
});

test('agent brief: only its own folder, and no secrets or lists of people', function (): void {
    [$r, $ctx, $dir] = agent_kit('Hello');
    file_put_contents("$dir/access.txt", "Login\npassword: hunter2hunter2");
    file_put_contents("$dir/people.csv", implode("\n", array_map(static fn (int $i): string => "p$i@x.example", range(1, 8))));
    file_put_contents("$dir/.hidden.md", 'x');
    file_put_contents(dirname($dir) . '/outside.md', 'outside');
    symlink(dirname($dir) . '/outside.md', "$dir/link.md");
    same(['access.txt', 'brief.md', 'people.csv'], array_column($r->call('brief_read', [])->data['files'], 'file'));
    same('Hello', $r->call('brief_read', ['file' => 'brief.md'])->data['text']);
    foreach (['../outside.md', 'link.md', '.hidden.md', '/etc/passwd', 'brief.md/../../outside.md'] as $f) {
        agent_refused('no such file', static fn () => $r->call('brief_read', ['file' => $f]));
    }
    agent_refused('password or key', static fn () => $r->call('brief_read', ['file' => 'access.txt']));
    agent_refused('list of people', static fn () => $r->call('brief_read', ['file' => 'people.csv']));
    not_contains('hunter2', $ctx->brief()->corpus());
    foreach (['DB_PASSWORD=hunter2secret', 'AWS_SECRET_ACCESS_KEY=abcd1234efgh', '{"password": "hunter2secret"}', 'ghp_' . str_repeat('a1', 18), "username,password\njo,abc", "name,phone\nJo,1",
        implode("\n", array_map(static fn (int $i): string => "Person $i, 01632 96010$i", range(0, 7)))] as $bad) {
        ok(Brief::unsafe($bad) !== null, mb_substr($bad, 0, 40));
    }
    foreach (['Phone 01632 960417, email hello@a.example', 'The secret of good soup is time.', 'Pinned posts, tokens of thanks', "Tuesday, Thursday\nopen late"] as $good) {
        same(null, Brief::unsafe($good), $good);
    }
});

test('agent facts tool: the quote must be in the file and the value may not add to it', function (): void {
    [$r] = agent_kit("We opened in **March 2019**.\nPhone 01632 960417");
    $f = static fn (string $v, string $q): array => ['name' => 'f' . md5($v), 'value' => $v, 'file' => 'brief.md', 'quote' => $q];
    same(1, $r->call('facts_record', ['facts' => [$f('Opened in March 2019', 'We opened in March 2019.')]])->data['recorded']);
    same(0, $r->call('facts_record', ['facts' => [$f('Opened in 2018', 'We opened in 2018')]])->data['recorded']);
    same(0, $r->call('facts_record', ['facts' => [$f('Opened in March 2019, 500 members', 'We opened in March 2019.')]])->data['recorded']);
    same(1, count(Facts::all()));
    same(0, $r->call('facts_record', ['facts' => [$f('Opened, as Dr Amara Okafor agreed with permission', 'We')]])->data['recorded']);
});

test('agent gate: live sites, unapproved plans, missing permissions and read-only runs change nothing', function (): void {
    $page = ['title' => 'Gate page', 'search_description' => 'x', 'status' => 'draft', 'sections' => []];
    [$r] = agent_kit('', true, false, null, false);
    agent_refused('not a local draft site', static fn () => $r->call('page_create', $page));
    [$r] = agent_kit('', false);
    agent_refused('not approved', static fn () => $r->call('page_create', $page));
    [$r] = agent_kit('', true, true);
    agent_refused('no tool called', static fn () => $r->call('page_create', $page));
    [$r2] = agent_kit('', true, true);
    ok(in_array('facts_record', array_map(static fn ($t): string => $t->name, $r2->available()), true), 'planning may take notes');
    $review = new Registry(new Context((int) current_user()['id'], null, null, true, '', true));
    agent_refused('no tool called', static fn () => $review->call('missing_add', ['label' => 'x']));
    [$r] = agent_kit('', true, false, null, false);
    agent_refused('not a local draft site', static fn () => $r->call('site_overview', []));
    [$r] = agent_kit('', true, true);
    not_contains('page_create', implode(' ', array_map(static fn ($t): string => $t->name, $r->available())));
    [$r] = agent_kit('', true, false, fixture_admin('admin', ['pages_menus']));
    agent_refused('permission', static fn () => $r->call('settings_update', ['name' => 'X']));
    $id = $r->call('page_create', $page)->data['page_id'];
    ok($id > 0);
    agent_refused('permission', static fn () => $r->call('content_list', ['type' => 'events']));
    act_as(null);
    agent_refused('permission', static fn () => $r->call('site_overview', []));
    // The mode needs the flag and a local address and a local database.
    foreach ([['base_url', 'https://example.org'], ['db', ['host' => 'db.example.org']]] as [$k, $v]) {
        $saved = config_all();
        config_all([$k => $v] + $saved);
        same('managed', Context::mode());
        config_all($saved); // whole: agent_kit() alone would leave later tests without a database name
        agent_kit();
    }
    same(null, q_val("SELECT 1 FROM pages WHERE title = 'Gate page' AND status = 'published'"));
});

test('agent tools: nothing for people, money, email, users or raw access', function (): void {
    [$r] = agent_kit();
    foreach ($r->available() as $t) {
        ok(!preg_match('/member|user|role|payment|mail|send|sql|shell|exec|file_write|approve|key/', $t->name), $t->name);
        ok(strlen($t->description) > 15 && $t->schema()['additionalProperties'] === false, $t->name);
    }
    agent_refused('is not an argument', static fn () => $r->call('settings_update', ['smtp_host' => 'x']));
    agent_refused('must be one of', static fn () => $r->call('content_list', ['type' => 'members']));
});

test('agent sections: strict settings, no sample wording, no switched-off features', function (): void {
    [$r] = agent_kit('We open on Tuesday.');
    $make = static fn (array $s): Result => $r->call('page_create', ['title' => 'Page ' . strtr(bin2hex(random_bytes(4)), '0123456789', 'ghijklmnop'), 'search_description' => 'About it', 'status' => 'published', 'sections' => $s]);
    agent_refused('not a section type', static fn () => $make([['type' => 'nope', 'settings' => []]]));
    agent_refused('is not a setting', static fn () => $make([['type' => 'hero', 'settings' => ['headline' => 'x']]]));
    foreach (builder_section_types() as $type => $class) {
        $sample = \Agent\Sections::sample(['type' => $type, 'settings' => $class::defaults()]);
        if ($sample !== null) {
            agent_refused('', static fn () => $make([['type' => $type, 'settings' => $class::defaults()]]));
        }
    }
    // Left-out words are blank, not the builder's samples.
    $id = $make([['type' => 'hero', 'settings' => ['heading' => 'Open on Tuesday']]])->data['page_id'];
    $hero = $r->call('page_read', ['page_id' => $id])->data['sections'][0];
    same('Open on Tuesday', $hero['settings']['heading']);
    same(null, \Agent\Sections::sample($hero));
    foreach ($hero['settings'] as $k => $v) {
        ok(!is_string($v) || $k === 'heading' || !str_contains($v, ' '), "$k is blank");
    }
    agent_refused('not in the recorded facts', static fn () => $r->call('section_update', ['page_id' => $id, 'section_id' => $hero['id'], 'settings' => ['heading' => 'Serving 900 families']]));
    $r->call('features_set', ['features' => ['events' => false]]);
    agent_refused('switched off', static fn () => $make([['type' => 'upcoming_events', 'settings' => []]]));
    agent_refused('switched off', static fn () => $r->call('content_create', ['type' => 'events', 'fields' => ['title' => 'x', 'status' => 'draft']]));
});

test('agent changes: every edit can be undone, and undo refuses after a newer change', function (): void {
    [$r, $ctx] = agent_kit("Soup lunch on Friday. Repair £60. Phone 01632 960552.");
    $r->call('facts_record', ['facts' => [['name' => 'all', 'value' => 'Repair £60, phone 01632 960552', 'file' => 'brief.md', 'quote' => 'Repair £60. Phone 01632 960552.']]]);
    $last = static fn (): int => (int) q_val('SELECT MAX(id) FROM agent_changes');
    // settings
    setting_set('contact.phone', 'old');
    $r->call('settings_update', ['contact_phone' => '01632 960552', 'currency' => 'GBP']);
    same(['01632 960552', 'GBP'], [setting('contact.phone'), site_currency()]);
    $r->call('change_undo', ['id' => $last()]);
    same('old', setting('contact.phone'));
    $r->call('settings_update', ['currency' => 'GBP']);
    // content
    $r->call('features_set', ['features' => ['services' => true]]);
    $id = $r->call('content_create', ['type' => 'services', 'fields' => ['name' => 'Boiler repair', 'summary' => 'We mend it', 'price_type' => 'fixed', 'price_minor' => '60', 'status' => 'published']])->data['id'];
    same(6000, (int) q_val('SELECT price_minor FROM services WHERE id = ?', [$id]));
    agent_refused('£75', static fn () => $r->call('content_update', ['type' => 'services', 'id' => $id, 'fields' => ['price_minor' => '75']]));
    $r->call('content_update', ['type' => 'services', 'id' => $id, 'fields' => ['summary' => 'Fixed fast']]);
    $c = $last();
    same(6000, (int) q_val('SELECT price_minor FROM services WHERE id = ?', [$id]), 'other fields stay');
    q("UPDATE services SET summary = 'By hand' WHERE id = ?", [$id]);
    agent_refused('changed since', static fn () => $r->call('change_undo', ['id' => $c]));
    q("UPDATE services SET summary = 'Fixed fast' WHERE id = ?", [$id]);
    $r->call('change_undo', ['id' => $c]);
    same('We mend it', q_val('SELECT summary FROM services WHERE id = ?', [$id]));
    agent_refused('already undone', static fn () => $r->call('change_undo', ['id' => $c]));
    // pages, sections and menus
    $page = $r->call('page_create', ['title' => 'Soup lunch', 'search_description' => 'Lunch on Friday', 'status' => 'published', 'sections' => [['type' => 'hero', 'settings' => ['heading' => 'Soup on Friday']]]])->data;
    $created = $last();
    $r->call('section_update', ['page_id' => $page['page_id'], 'section_id' => $page['sections'][0]['id'], 'settings' => ['heading' => 'Lunch on Friday']]);
    contains('Lunch on Friday', (string) q_val('SELECT sections FROM pages WHERE id = ?', [$page['page_id']]), 'live on a local draft site');
    $r->call('change_undo', ['id' => $last()]);
    contains('Soup on Friday', (string) q_val('SELECT sections FROM pages WHERE id = ?', [$page['page_id']]));
    $was = \Agent\Tools\Site::menuSnapshot('main');
    agent_refused('does not exist', static fn () => $r->call('menu_set', ['place' => 'main', 'name' => 'Main', 'items' => [['label' => 'X', 'link' => '/nowhere']]]));
    $r->call('menu_set', ['place' => 'main', 'name' => 'Main', 'items' => [['label' => 'Home', 'link' => '/'], ['label' => 'Lunch', 'link' => '/soup-lunch', 'children' => [['label' => 'Services', 'link' => '/services']]]]]);
    same('/soup-lunch', \Agent\Tools\Site::menuSnapshot('main')['items'][1]['link']);
    $r->call('change_undo', ['id' => $last()]);
    same($was, \Agent\Tools\Site::menuSnapshot('main'));
    $r->call('change_undo', ['id' => $created]);
    same(null, q_val('SELECT id FROM pages WHERE id = ?', [$page['page_id']]));
    // hours
    agent_refused('09:15', static fn () => $r->call('hours_set', ['name' => 'Shop', 'days' => ['monday' => [['09:15', '17:00']]]]));
    ok((int) q_val("SELECT COUNT(*) FROM audit_log WHERE summary LIKE 'agent: %'") > 5, 'in the audit log');
});

test('agent undo and publishing leave a person\'s own work alone', function (): void {
    [$r, $ctx] = agent_kit('Soup on Friday.');
    $hero = static fn (string $h): array => [['type' => 'hero', 'settings' => ['heading' => $h]]];
    $make = static fn (string $title, string $status): array => $r->call('page_create', ['title' => $title, 'search_description' => 'x', 'status' => $status, 'sections' => $hero('Soup')])->data;
    $byHand = static function (int $id, bool $publish) use ($ctx): void {
        $p = q_one('SELECT * FROM pages WHERE id = ?', [$id]);
        $s = builder_draft_sections($p);
        $s[0]['settings']['heading'] = 'Written by hand';
        $rev = builder_save_draft($id, $s, (int) $p['revision'], $ctx->userId);
        $publish && builder_publish($id, $rev, $ctx->userId);
    };
    // Undoing "create" after a person edited the sections.
    $a = $make('Hand one', 'published');
    $change = (int) q_val('SELECT MAX(id) FROM agent_changes');
    $byHand($a['page_id'], true);
    agent_refused('changed since', static fn () => $r->call('change_undo', ['id' => $change]));
    ok(q_val('SELECT id FROM pages WHERE id = ?', [$a['page_id']]) !== null);
    // A person's unpublished draft is not published by a section change, or by going live.
    $b = $make('Hand two', 'published');
    $byHand($b['page_id'], false);
    agent_refused('unpublished changes', static fn () => $r->call('section_add', ['page_id' => $b['page_id'], 'section' => $hero('More')[0]]));
    not_contains('Written by hand', (string) q_val('SELECT sections FROM pages WHERE id = ?', [$b['page_id']]));
    $c = $make('Hand three', 'draft');
    $byHand($c['page_id'], false);
    agent_refused('unpublished changes', static fn () => $r->call('page_update', ['page_id' => $c['page_id'], 'status' => 'published']));
    $d = $make('Hand four', 'draft');
    same('published', $r->call('page_update', ['page_id' => $d['page_id'], 'status' => 'published'])->data['status']);
    // An event people registered for stays.
    $r->call('features_set', ['features' => ['events' => true]]);
    $r->call('facts_record', ['facts' => [['name' => 'd', 'value' => 'Soup on Friday', 'file' => 'brief.md', 'quote' => 'Soup on Friday.']]]);
    $e = db_insert('events', ['title' => 'Lunch', 'slug' => 'lunch-' . bin2hex(random_bytes(4)), 'start_at' => '2027-01-30 10:00:00', 'status' => 'published']);
    db_insert('event_registrations', ['event_id' => $e, 'name' => 'Jo', 'email' => 'jo@x.example']);
    agent_refused('registered', static fn () => \Agent\Tools\Content::restore('event', $e, null, $ctx));
});

test('agent links and private fields: checked, and not shown', function (): void {
    [$r] = agent_kit('We mend boilers.');
    $r->call('features_set', ['features' => ['services' => true, 'team' => true]]);
    $svc = static fn (string $body): Result => $r->call('content_create', ['type' => 'services', 'fields' => ['name' => 'Boilers', 'summary' => 'x', 'body' => $body, 'price_type' => 'request', 'status' => 'draft']]);
    agent_refused('phish.example', static fn () => $svc('<p><a href="https://phish.example/pay">Book now</a></p>'));
    agent_refused('from other websites', static fn () => $svc('<p><img src="https://collector.example/x?d=1" alt="x"></p>'));
    agent_refused('from other websites', static fn () => $r->call('page_create', ['title' => 'Pic', 'search_description' => 'x', 'status' => 'draft', 'sections' => [['type' => 'rich_text', 'settings' => ['body' => '<p><img src="https://collector.example/x" alt="x"></p>']]]]));
    ok($svc('<p><a href="/contact">Send the form</a></p>')->data['id'] > 0);
    agent_refused('anywhere.example', static fn () => $r->call('settings_update', ['header_button' => ['label' => 'Go', 'link' => ' https://anywhere.example']]));
    $g = (int) (q_val('SELECT MIN(id) FROM leader_groups') ?? db_insert('leader_groups', ['name' => 'Team', 'slug' => 'team-x']));
    $id = db_insert('leaders', ['name' => 'Jo', 'slug' => 'jo-' . bin2hex(random_bytes(4)), 'group_id' => $g, 'email' => 'private@x.example', 'phone' => '01632 960999']);
    $seen = $r->call('content_read', ['type' => 'leaders', 'id' => $id])->json();
    not_contains('private@x.example', $seen);
    not_contains('960999', $seen);
    // A form never gets a privacy promise the client did not make.
    $r->call('page_create', ['title' => 'Write to us', 'search_description' => 'x', 'status' => 'draft', 'sections' => [['type' => 'contact', 'settings' => ['heading' => 'Write']]]]);
    contains('[To confirm: what happens to the details', (string) q_val('SELECT after_json FROM agent_changes ORDER BY id DESC LIMIT 1'));
});

test('agent truth: people, consent, dates and policies need the brief', function (): void {
    [$r] = agent_kit('Maureen Oduya, pantry manager. Open morning Saturday 30 January 2027, 10am to 12 noon.');
    $r->call('features_set', ['features' => ['services' => true, 'events' => true, 'team' => true]]);
    $r->call('facts_record', ['facts' => [['name' => 'm', 'value' => 'Maureen Oduya is the pantry manager', 'file' => 'brief.md', 'quote' => 'Maureen Oduya, pantry manager'],
        ['name' => 'e', 'value' => 'Open morning Saturday 30 January 2027, 10am', 'file' => 'brief.md', 'quote' => 'Open morning Saturday 30 January 2027, 10am to 12 noon.']]]);
    foreach (['Jo Bloggs', 'Jo Bloggs [To confirm: x]'] as $name) {
        agent_refused('People, clients', static fn () => $r->call('content_create', ['type' => 'testimonials', 'fields' => ['quote' => 'pantry manager', 'name' => $name, 'status' => 'published']]));
    }
    agent_refused('28 January', static fn () => $r->call('content_create', ['type' => 'events', 'fields' => ['title' => 'Open morning', 'start_at' => '2027-01-28T10:00', 'status' => 'published']]));
    agent_refused('11:00', static fn () => $r->call('content_create', ['type' => 'events', 'fields' => ['title' => 'Open morning', 'start_at' => '2027-01-30T11:00', 'status' => 'published']]));
    $id = $r->call('content_create', ['type' => 'events', 'fields' => ['title' => 'Open morning', 'start_at' => '2027-01-30T10:00', 'status' => 'published']])->data['id'];
    contains('2027-01-30 10:00', (string) q_val('SELECT start_at FROM events WHERE id = ?', [$id]));
});

test('agent design: unreadable colours are refused', function (): void {
    [$r] = agent_kit();
    agent_refused('hard to read', static fn () => $r->call('design_set', ['theme' => 'civic', 'accent' => '#ffffaa']));
    same('civic', $r->call('design_set', ['theme' => 'civic', 'brand' => '#1f5c4a', 'with_theme_layout' => true])->data['theme']);
    same('#1f5c4a', strtolower(design_effective()['brand']));
    $r->call('change_undo', ['id' => (int) q_val('SELECT MAX(id) FROM agent_changes')]);
});

test('agent media: brief pictures only, with a description, and undo removes them', function (): void {
    [$r, , $dir] = agent_kit('x');
    copy(fixture_jpeg(1200, 800), "$dir/van.jpg");
    $seen = $r->call('picture_view', ['file' => 'van.jpg']);
    same([1200, 'image/jpeg'], [$seen->data['width'], $seen->images[0]['mime']]);
    agent_refused('is required', static fn () => $r->call('media_add', ['file' => 'van.jpg']));
    $id = $r->call('media_add', ['file' => 'van.jpg', 'alt' => 'A yellow circle on blue'])->data['media_id'];
    ok(media_find($id) !== null && is_file("$dir/van.jpg"));
    $r->call('change_undo', ['id' => (int) q_val('SELECT MAX(id) FROM agent_changes')]);
    same(null, media_find($id));
});

// ---- Adapters ------------------------------------------------------------------

/** For each company: a tool call answer, a final answer and a cut-off answer, in the shapes of its documentation. */
function agent_replies(): array
{
    $u = ['input_tokens' => 100, 'cache_read_input_tokens' => 40, 'cache_creation_input_tokens' => 10, 'output_tokens' => 20];
    $o = ['input_tokens' => 150, 'input_tokens_details' => ['cached_tokens' => 50], 'output_tokens' => 20];
    $g = ['total_input_tokens' => 150, 'total_cached_tokens' => 50, 'total_output_tokens' => 15, 'total_thought_tokens' => 5];
    $c = ['prompt_tokens' => 150, 'prompt_tokens_details' => ['cached_tokens' => 50], 'completion_tokens' => 20];
    return [
        'anthropic' => [
            '{"content":[{"type":"thinking","thinking":"","signature":"sig=="},{"type":"tool_use","id":"t1","name":"facts_list","input":{}}],"stop_reason":"tool_use","usage":' . json_encode($u) . '}',
            ['content' => [['type' => 'text', 'text' => 'Finished']], 'stop_reason' => 'end_turn', 'usage' => $u],
            ['content' => [['type' => 'tool_use', 'id' => 't2', 'name' => 'missing_add', 'input' => ['label' => 'never']]], 'stop_reason' => 'max_tokens', 'usage' => $u],
        ],
        'openai' => [
            '{"status":"completed","output":[{"type":"reasoning","id":"r1","summary":[],"encrypted_content":"enc"},{"type":"function_call","id":"f1","call_id":"t1","name":"facts_list","arguments":"{}"}],"usage":' . json_encode($o) . '}',
            ['status' => 'completed', 'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => 'Finished']]]], 'usage' => $o],
            ['status' => 'incomplete', 'incomplete_details' => ['reason' => 'max_output_tokens'], 'output' => [['type' => 'function_call', 'call_id' => 't2', 'name' => 'missing_add', 'arguments' => '{"label":"never"}']], 'usage' => $o],
        ],
        'google' => [
            '{"status":"requires_action","steps":[{"type":"thought","signature":"sig","summary":[]},{"type":"function_call","id":"t1","name":"facts_list","arguments":{}}],"usage":' . json_encode($g) . '}',
            ['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Finished']]]], 'usage' => $g],
            ['status' => 'incomplete', 'steps' => [['type' => 'function_call', 'id' => 't2', 'name' => 'missing_add', 'arguments' => ['label' => 'never']]], 'usage' => $g],
        ],
        'compatible' => [
            '{"choices":[{"finish_reason":"tool_calls","message":{"role":"assistant","content":null,"tool_calls":[{"id":"t1","type":"function","function":{"name":"facts_list","arguments":"{}"}}]}}],"usage":' . json_encode($c) . '}',
            ['choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'Finished']]], 'usage' => $c],
            ['choices' => [['finish_reason' => 'length', 'message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 't2', 'type' => 'function', 'function' => ['name' => 'missing_add', 'arguments' => '{"label":"never"}']]]]]], 'usage' => $c],
        ],
    ];
}

function agent_run(string $service, array $answers, float $limit = 5, ?array $price = [2, 0.2, 10]): array
{
    [$r, $ctx] = agent_kit();
    $http = new AgentFakeHttp($answers);
    $p = Provider::make($service, $http, 'model-x', 'sk-secret-123456', 'SYSTEM', $r->available(), 'low', 'https://api.example.com/v1/');
    return [(new Runner($r, $ctx, $p, $price, $limit, static function (string $s): void {}))->run('TASK'), $http, $ctx];
}

test('agent adapters: each one calls tools, replays the answer unchanged and counts tokens', function (): void {
    $urls = ['anthropic' => 'https://api.anthropic.com/v1/messages', 'openai' => 'https://api.openai.com/v1/responses', 'google' => 'https://generativelanguage.googleapis.com/v1beta/interactions', 'compatible' => 'https://api.example.com/v1/chat/completions'];
    foreach (agent_replies() as $service => [$call, $final]) {
        [$out, $http, $ctx] = agent_run($service, [[200, $call], [200, $final]]);
        same(['done', 'Finished', 2], [$out['status'], $out['text'], $out['steps']], $service);
        same($urls[$service], $http->sent[0]['url']);
        not_contains('sk-secret', $http->sent[0]['raw'], $service);
        contains('sk-secret-123456', implode(' ', $http->sent[0]['headers']));
        contains('SYSTEM', $http->sent[0]['raw']);
        // The first request's history is an unchanged beginning of the second's.
        $field = ['anthropic' => 'messages', 'openai' => 'input', 'google' => 'input', 'compatible' => 'messages'][$service];
        $a = $http->sent[0]['body'][$field];
        $b = $http->sent[1]['body'][$field];
        same($a, array_slice($b, 0, count($a)), $service);
        // Reasoning goes back as it came; an empty {} stays an object.
        $marks = ['anthropic' => ['"signature":"sig=="', '"input":{}'], 'openai' => ['"encrypted_content":"enc"', '"arguments":"{}"'], 'google' => ['"signature":"sig"', '"arguments":{}'], 'compatible' => ['"arguments":"{}"']][$service];
        foreach ($marks as $m) {
            contains($m, $http->sent[1]['raw'], $service);
        }
        contains('t1', json_encode(array_slice($b, -1)), "$service result");
        not_contains('"properties":[]', $http->sent[0]['raw'], $service);
        $run = q_one('SELECT * FROM agent_runs WHERE id = ?', [$ctx->runId]);
        same(['done', 200, 40], [$run['status'], (int) $run['input_tokens'], (int) $run['output_tokens']], $service);
        ok((int) $run['cost_microusd'] > 0);
    }
});

test('agent adapters: a cut-off, refused or failed answer runs no tool', function (): void {
    foreach (agent_replies() as $service => [, , $cut]) {
        q('DELETE FROM agent_placeholders');
        [$out] = agent_run($service, [[200, $cut]]);
        same('stopped', $out['status'], $service);
        same(0, (int) q_val('SELECT COUNT(*) FROM agent_placeholders'), $service);
    }
    [$out] = agent_run('anthropic', [[200, ['content' => [], 'stop_reason' => 'refusal', 'usage' => []]]]);
    contains('refusal', $out['note']);
});

test('agent adapters: pictures go in each format, and are left out where not supported', function (): void {
    $img = new Result(['a' => 1], [['mime' => 'image/jpeg', 'data' => 'RAW']]);
    foreach (['anthropic' => '"media_type":"image/jpeg","data":"UkFX"', 'openai' => '"image_url":"data:image/jpeg;base64,UkFX"', 'google' => '"mime_type":"image/jpeg","data":"UkFX"', 'compatible' => 'A picture was left out'] as $service => $needle) {
        $http = new AgentFakeHttp([[200, agent_replies()[$service][1]]]);
        $p = Provider::make($service, $http, 'm', 'k', 's', [], 'low', 'https://api.example.com/v1');
        $p->results([['id' => 'x', 'name' => 'page_preview', 'result' => $img], ['id' => 'y', 'name' => 'page_create', 'result' => 'Nothing was saved']]);
        $p->send();
        contains($needle, $http->sent[0]['raw'], $service);
        contains('Nothing was saved', $http->sent[0]['raw'], $service);
    }
});

test('agent http: retries busy answers, hides the key, and refuses unsafe addresses', function (): void {
    $http = new AgentFakeHttp([[429, []], [529, []], [200, ['ok' => 1]]]);
    same(1, $http->post('https://x.example', [], '{}')->ok);
    ok($http->waited > 0);
    $e = throws(ProviderError::class, static fn () => (new AgentFakeHttp([[401, ['error' => ['message' => 'Bad key sk-secret-123456']]]]))->post('https://x.example', ['Authorization' => 'Bearer sk-secret-123456'], '{}'));
    not_contains('sk-secret', $e->getMessage());
    contains('did not accept the key', $e->getMessage());
    foreach (['http://api.example.com', 'https://127.0.0.1/v1', 'https://10.0.0.5', 'https://169.254.169.254/latest', 'https://u:p@8.8.8.8', 'file:///etc/passwd', 'https://[::1]/'] as $u) {
        throws(ProviderError::class, static fn () => Http::target($u));
    }
    same(['8.8.8.8', 443, '8.8.8.8'], Http::target('https://8.8.8.8/v1'));
    agent_kit();
    $c = config_all();
    $c['agent']['allow_private_hosts'] = ['127.0.0.1'];
    config_all($c);
    same(11434, Http::target('http://127.0.0.1:11434/v1')[1]);
    agent_kit();
});

test('agent runner: stops at the money limit, on unknown prices, on repeats and on service errors', function (): void {
    [$call, $final] = agent_replies()['anthropic'];
    [$out, $http] = agent_run('anthropic', [], 0.01);
    same(['stopped', 0], [$out['status'], count($http->sent)]);
    [$out, $http] = agent_run('anthropic', [], 5, null);
    same(['failed', 0], [$out['status'], count($http->sent)]);
    $bad = ['content' => [['type' => 'tool_use', 'id' => 't', 'name' => 'nope', 'input' => ['a' => 1]]], 'stop_reason' => 'tool_use', 'usage' => []];
    [$out, $http] = agent_run('anthropic', [[200, $bad]]);
    same(['stopped', 1], [$out['status'], count($http->sent)]);
    contains('does not say how much', $out['note']);
    $bad['usage'] = ['input_tokens' => 5, 'output_tokens' => 5];
    [$out, $http] = agent_run('anthropic', array_fill(0, 10, [200, $bad]));
    same(['stopped', 4], [$out['status'], count($http->sent)]);
    [$out] = agent_run('anthropic', [[400, ['error' => ['message' => 'no']]]]);
    same('failed', $out['status']);
    setting_set('agent.monthly_limit_usd', 25.0);
    // Another run used the month up: this one stops, though its own limit is far away.
    q("INSERT INTO agent_runs (kind, cost_microusd) VALUES ('test', 24990000)");
    $other = (int) q_val('SELECT MAX(id) FROM agent_runs');
    [$out, $http] = agent_run('anthropic', [[200, $final]]);
    same(['stopped', 0], [$out['status'], count($http->sent)]);
    q('DELETE FROM agent_runs WHERE id = ?', [$other]);
    // A lost answer counts as the most it can have cost.
    [$r, $ctx] = agent_kit();
    $lost = new class ([]) extends AgentFakeHttp {
        protected function send(string $url, array $headers, string $body): array
        {
            throw new ProviderError('too long', ProviderError::MAYBE_BILLED);
        }
    };
    (new Runner($r, $ctx, Provider::make('anthropic', $lost, 'm', 'k', 's', [], 'low', ''), [2, 0.2, 10], 5, static function (string $s): void {}))->run('T');
    $cost = (int) q_val('SELECT cost_microusd FROM agent_runs WHERE id = ?', [$ctx->runId]);
    ok($cost > 160000 && $cost < 200000, "longest answer and what was sent: $cost");
    setting_set('agent.monthly_limit_usd', 0.0);
    [$out, $http] = agent_run('anthropic', [[200, $final]]);
    same(['stopped', 0], [$out['status'], count($http->sent)]);
    setting_set('agent.monthly_limit_usd', 25.0);
    same(4_000_000 + 5_000_000 + 200_000 + 20_000_000, Models::cost([4, 0.2, 20], ['input' => 1_000_000, 'cache_write' => 1_000_000, 'cached' => 1_000_000, 'output' => 1_000_000]));
});

test('agent keys: sealed in the database, never in the tools\' answers', function (): void {
    [$r] = agent_kit();
    Models::saveKey('openai', 'sk-very-secret-key');
    not_contains('very-secret', (string) q_val("SELECT value FROM settings WHERE `key` = 'agent.keys'"));
    if (getenv('OPENAI_API_KEY') === false) {
        same('sk-very-secret-key', Models::key('openai'));
    }
    foreach (['site_overview', 'plan_read', 'changes_list', 'facts_list'] as $t) {
        not_contains('agent.keys', $r->call($t, [])->json());
        not_contains('sb2:', $r->call($t, [])->json());
    }
    Models::saveKey('openai', '');
});

test('agent mcp: lists and calls tools under the same rules', function (): void {
    [$r] = agent_kit('Hi', false);
    $s = new McpServer($r, 'HELP');
    $init = $s->handle('{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18"}}');
    same(['2025-06-18', 'HELP'], [$init['result']['protocolVersion'], $init['result']['instructions']]);
    same(null, $s->handle('{"jsonrpc":"2.0","method":"notifications/initialized"}'));
    contains('"inputSchema"', json_encode($s->handle('{"jsonrpc":"2.0","id":2,"method":"tools/list"}')));
    $bad = $s->handle('{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"site_kind_set","arguments":{"kind":"business"}}}');
    same(true, $bad['result']['isError']);
    contains('Hi', $s->handle('{"jsonrpc":"2.0","id":4,"method":"tools/call","params":{"name":"brief_read","arguments":{"file":"brief.md"}}}')['result']['content'][0]['text']);
    same(-32600, $s->handle('nonsense')['error']['code']);
    same(-32601, $s->handle('{"jsonrpc":"2.0","id":5,"method":"x"}')['error']['code']);
});

test('agent plan: submitted by the agent, approved only by a person', function (): void {
    [$r] = agent_kit('', false);
    $plan = ['summary' => 's', 'site_kind' => array_key_first(site_kinds()), 'features_on' => [], 'pages' => [['title' => 'Home', 'purpose' => 'p', 'sections' => ['hero']]], 'menu' => ['Home'], 'themes' => [['key' => 'civic', 'why' => 'w']], 'missing' => [], 'questions' => []];
    agent_refused('is not a theme', static fn () => $r->call('plan_submit', ['themes' => [['key' => 'nope', 'why' => 'w']]] + $plan));
    $r->call('plan_submit', $plan);
    ok(!Plan::approved());
    $approve = static fn () => Plan::approve((int) current_user()['id'], 'Use green');
    throws(DomainException::class, $approve);
    Plan::shown();
    $r->call('plan_submit', ['summary' => 'something else'] + $plan);
    throws(DomainException::class, $approve); // not the version that was read
    Plan::shown();
    $approve();
    ok(Plan::approved());
    agent_refused('already approved', static fn () => $r->call('plan_submit', $plan));
    setting_set('agent.plan', null);
});
