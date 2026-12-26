<?php
declare(strict_types=1);

// The assistant's admin screens: settings, what may be sent, and that pages
// render for the people who may see them. Routes and CSRF: smoke_admin.php.

use Agent\Models;
use Agent\Proposals;
use Agent\Setup;
use Agent\Tasks;

/** Post to a controller; where it sends the browser, or '' when it shows a page again. */
function assistant_post(string $class, string $method, array $post, array $params = []): string
{
    request('POST', '/admin/assistant', $post + ['_csrf' => csrf_token()]);
    ob_start();
    try {
        $class::$method($params);
        return '';
    } catch (Core\Redirect $r) {
        return $r->location;
    } finally {
        $GLOBALS['assistant_page'] = (string) ob_get_clean();
    }
}

function assistant_page_html(string $class, string $method, array $params = [], array $get = []): string
{
    request('GET', '/admin/assistant', [], $get);
    ob_start();
    try {
        $class::$method($params);
    } finally {
        $html = (string) ob_get_clean();
    }
    return $html;
}

test('assistant screens: settings need agreement and a price, and a key stays with its company', function (): void {
    assistant_kit();
    foreach (['agent.setup', 'agent.tested', 'agent.prices', 'agent.keys', 'agent.monthly_limit_usd'] as $k) {
        setting_set($k, null);
    }
    $post = ['on' => '1', 'agreed' => '1', 'service' => 'anthropic', 'model' => '', 'base' => '', 'effort' => 'medium', 'task_limit' => '2', 'month_limit' => '25', 'who' => 'super_admin', 'price_in' => '4', 'price_cached' => '0.2', 'price_out' => '20'];
    $save = static fn (array $more): string => assistant_post(Admin\AssistantSettings::class, 'save', $more + $post);
    same('', $save(['agreed' => '']));
    contains('Tick this first', $GLOBALS['assistant_page']);
    same('', $save(['task_limit' => '0']));
    same('', $save(['model' => 'some-new-model']));
    contains('Enter the prices of some-new-model', $GLOBALS['assistant_page']);
    same('', $save(['service' => 'compatible', 'model' => 'x', 'base' => 'http://127.0.0.1:11434/v1', 'price_in' => '1', 'price_out' => '1']));
    same('', $save(['service' => 'compatible', 'model' => 'x', 'base' => 'https://127.0.0.1/v1', 'price_in' => '1', 'price_out' => '1']));
    same('anthropic', Setup::get()['service']);
    same('/admin/settings/assistant', $save([]));
    same('anthropic', Setup::get()['consent']);
    same(null, setting('agent.prices')['claude-opus-5-6'] ?? null, 'known prices are not copied');
    same('/admin/settings/assistant', assistant_post(Admin\AssistantSettings::class, 'key', ['api_key' => 'sk-test-abcdef-123456']));
    same('sk-test-abcdef-123456', Models::key('anthropic'));
    $sealed = (string) q_val("SELECT value FROM settings WHERE `key` = 'agent.keys'");
    not_contains('sk-test-abcdef', $sealed);
    not_contains('sk-test-abcdef', assistant_page_html(Admin\AssistantSettings::class, 'edit'));
    contains('connection test', (string) Setup::problem());
    // Another company: agreement asked again, no key there.
    same('/admin/settings/assistant', $save(['service' => 'openai', 'model' => '', 'agreed' => '1']));
    same(['openai', ''], [Setup::get()['consent'], Models::key('openai')]);
    same('sk-test-abcdef-123456', Models::key('anthropic'));
    same('/admin/settings/assistant', $save(['on' => '', 'agreed' => '']));
    same(false, feature_on('agent'));
    contains('Confirm that', (string) Setup::problem());
    not_contains('sk-test', implode(' ', array_column(q_all('SELECT summary FROM audit_log ORDER BY id DESC LIMIT 20'), 'summary')));
    Models::saveKey('anthropic', '');
    setting_set('agent.setup', null);
});

test('assistant screens: a message with a password or a list of people is not kept or sent', function (): void {
    assistant_kit();
    assistant_ready();
    $before = (int) q_val('SELECT COUNT(*) FROM agent_messages');
    foreach (['', 'The password is: hunter2hunter2', implode(' ', array_map(static fn (int $i): string => "p$i@x.example", range(1, 8)))] as $bad) {
        same('', assistant_post(Admin\Assistant::class, 'start', ['message' => $bad]));
    }
    same($before, (int) q_val('SELECT COUNT(*) FROM agent_messages'));
    contains('/admin/assistant/', assistant_post(Admin\Assistant::class, 'start', ['message' => 'Rename us to <b>Oakfield</b>']));
});

test('assistant screens: conversations are private, and text from the model is only text', function (): void {
    [$r] = assistant_kit('Rename us to Oakfield.');
    assistant_ready();
    setting_set('site.name', 'Before');
    $p = $r->call('settings_update', ['name' => 'Oakfield'])->data['proposal'];
    $me = (int) current_user()['id'];
    $id = Tasks::start($me, 'ask', 'Hello <script>alert(1)</script>');
    Tasks::say($id, 'agent', '<img src=x onerror=alert(1)>');
    $html = assistant_page_html(Admin\Assistant::class, 'show', ['id' => (string) $id]);
    contains('&lt;img src=x', $html);
    not_contains('<img src=x', $html);
    not_contains('<script>alert', $html);
    contains('Before', assistant_page_html(Admin\Assistant::class, 'change', ['id' => (string) $p]));
    $link = 'href="/admin/assistant/changes/' . $p . '"';
    contains($link, assistant_page_html(Admin\Assistant::class, 'changes'));
    assistant_page_html(Admin\Assistant::class, 'history');
    act_as(fixture_admin());
    same(404, throws(Core\HttpException::class, static fn () => Admin\Assistant::show(['id' => (string) $id]))->status);
    // An administrator within their own permissions sees neither the proposal nor the build screens.
    setting_set('agent.setup', ['who' => 'staff'] + (array) setting('agent.setup'));
    act_as(fixture_admin('admin', ['events']));
    same(403, throws(Core\HttpException::class, static fn () => Admin\Assistant::change(['id' => (string) $p]))->status);
    same(403, throws(Core\HttpException::class, static fn () => assistant_post(Admin\Assistant::class, 'approve', [], ['id' => (string) $p]))->status);
    same('waiting', Proposals::find($p)['status']);
    not_contains($link, assistant_page_html(Admin\Assistant::class, 'changes'));
    same(403, throws(Core\HttpException::class, static fn () => assistant_post(Admin\Studio::class, 'brief', []))->status);
    act_as(fixture_admin());
    same(404, throws(Core\HttpException::class, static fn () => assistant_post(Admin\Studio::class, 'brief', []))->status, 'a live site is not rebuilt');
    setting_set('agent.setup', null);
    Models::saveKey('anthropic', '');
});

test('assistant screens: brief, plan and approval on a draft site', function (): void {
    [, , $dir] = agent_kit('', false);
    $c = config_all();
    $c['agent']['brief'] = $dir;
    config_all($c);
    assistant_ready();
    q('DELETE FROM agent_tasks');
    setting_set('features', ['agent' => true]);
    setting_set('agent.plan', null);
    same('/admin/assistant#brief', assistant_post(Admin\Studio::class, 'brief', ['notes' => 'We bake bread in Millbrook.']));
    same('We bake bread in Millbrook.', file_get_contents("$dir/notes.md"));
    assistant_post(Admin\Studio::class, 'brief', ['notes' => 'password: hunter2hunter2']);
    same('We bake bread in Millbrook.', file_get_contents("$dir/notes.md"));
    file_put_contents(dirname($dir) . '/keep.md', 'x');
    assistant_post(Admin\Studio::class, 'removeFile', ['file' => '../keep.md']);
    ok(is_file(dirname($dir) . '/keep.md'));
    contains('We bake bread', assistant_page_html(Admin\Assistant::class, 'index'));
    $plan = ['status' => 'submitted', 'summary' => 'A small site <b>', 'site_kind' => 'business', 'features_on' => ['services'], 'pages' => [['title' => 'Home', 'purpose' => 'Say what they bake', 'sections' => ['Hero']]], 'menu' => ['Home'], 'themes' => [['key' => 'oak', 'why' => 'Warm']], 'questions' => ['Which days?'], 'missing' => []];
    setting_set('agent.plan', $plan);
    $html = assistant_page_html(Admin\Assistant::class, 'index');
    contains('Which days?', $html);
    contains('A small site &lt;b&gt;', $html);
    // Only the version that was on the screen can be approved.
    assistant_post(Admin\Studio::class, 'approve', ['mark' => 'other', 'answers' => '']);
    same('submitted', Agent\Plan::current()['status']);
    same('/admin/assistant', assistant_post(Admin\Studio::class, 'run', [], ['kind' => 'build']));
    assistant_post(Admin\Studio::class, 'approve', ['mark' => Agent\Plan::mark(), 'answers' => 'Tuesday to Saturday']);
    same('approved', Agent\Plan::current()['status']);
    contains('/admin/assistant/', assistant_post(Admin\Studio::class, 'run', ['limit' => '3'], ['kind' => 'build']));
    same(3000000, (int) q_val("SELECT budget_microusd FROM agent_tasks WHERE kind = 'build' ORDER BY id DESC LIMIT 1"));
    q('DELETE FROM agent_tasks');
    foreach (['agent.setup', 'agent.plan', 'agent.tested', 'features'] as $k) {
        setting_set($k, null);
    }
    Models::saveKey('anthropic', '');
});
