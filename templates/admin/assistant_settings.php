<?php /** @var array $values @var array $errors @var array $saved @var string $company @var ?string $problem @var bool $tested @var bool $has_key @var bool $env @var int $spent @var float $limit @var list<array> $runs */
use Agent\Models;
use Agent\Setup;
$v = static fn (string $k): string => (string) ($values[$k] ?? '');
$err = static fn (string $k): ?string => $errors[$k] ?? null;
$models = array_merge(...array_map(Models::known(...), array_keys(Models::SERVICES)));
$steps = ['done' => ['Done', 'ok'], 'running' => ['Working', 'warn'], 'stopped' => ['Stopped', 'draft'], 'failed' => ['Failed', 'bad']];
$kinds = ['ask' => 'Conversation', 'test' => 'Connection test', 'plan' => 'Plan', 'build' => 'Build', 'fix' => 'Fixes', 'review' => 'Second opinion', 'mcp' => 'Through an AI app'];
?>
<div class="page-head"><div><h1>AI assistant</h1><p>The assistant uses your own account with an AI company, and that company bills you. It prepares changes; people approve them.</p></div></div>
<div class="form-layout">
  <form class="stack" method="post" action="/admin/settings/assistant" novalidate>
    <?= form_errors_html($errors) ?>
    <section class="panel" aria-labelledby="ai-use"><div class="panel-head"><h2 id="ai-use">Use</h2></div><div class="panel-body fields">
      <?= csrf_field() ?>
      <?= field_html('on', 'Assistant switched on', 'checkbox', $v('on')) ?>
      <?= field_html('who', 'Who may use it', 'select', $v('who'), null, ['options' => ['super_admin' => 'Super admins only', 'staff' => 'All administrators, each within their own permissions'], 'hint' => 'Administrators limited to a chapter never see it.']) ?>
    </div></section>
    <section class="panel" aria-labelledby="ai-company"><div class="panel-head"><h2 id="ai-company">Company and model</h2></div><div class="panel-body fields">
      <?= field_html('service', 'Company', 'select', $v('service'), $err('service'), ['options' => Models::SERVICES]) ?>
      <div class="field"><label for="f-model">Model</label><input type="text" id="f-model" name="model" list="ai-models" maxlength="120" value="<?= e($v('model')) ?>" autocomplete="off" spellcheck="false" aria-describedby="f-model-hint<?= $err('model') ? ' f-model-err" aria-invalid="true' : '' ?>">
        <datalist id="ai-models"><?php foreach ($models as $m): ?><option value="<?= e($m) ?>"><?php endforeach ?></datalist>
        <p class="hint" id="f-model-hint">Empty takes our suggestion for the company. Tried with a real account so far: gpt-6.2-sol from OpenAI. With another one, begin with small requests.</p><?php if ($err('model')): ?><p class="error" id="f-model-err"><?= e($err('model')) ?></p><?php endif ?></div>
      <?= field_html('base', 'Address of the service', 'url', $v('base'), $err('base'), ['max' => 300, 'hint' => 'Only for “Another service in the OpenAI format”, such as https://api.example.com/v1.']) ?>
      <?= field_html('effort', 'Thinking', 'select', $v('effort'), null, ['options' => ['low' => 'Low: quicker and cheaper', 'medium' => 'Medium', 'high' => 'High: slower and dearer']]) ?>
    </div></section>
    <section class="panel" aria-labelledby="ai-privacy"><div class="panel-head"><h2 id="ai-privacy">What is sent</h2></div><div class="panel-body fields">
      <p>What you write to the assistant, and the site texts, drafts, settings and pictures it reads to do the work, go to the company you choose. That includes pages and posts for members only, and the names, titles, sizes and folders of files in the media library, also of those you attach. Pictures go as a reduced copy, and only when it has to look at them. What is inside a document is not sent. Office work sends counts and facts: how many messages wait, which service and days a booking asks for, totals of payments. People appear only as “Person 12”. Names, email addresses, telephone numbers, bank details, receipts, private messages, confidential concerns, photos of members, attachments of forms and passwords are not sent.</p>
      <?= field_html('free_text', 'Let the assistant read what people write in messages, bookings, applications, reports and comments', 'checkbox', $v('free_text') !== '' ? '1' : '', null, ['hint' => 'Off: it sees that a message is there, not what it says, so its replies are general. On: the words go to the company chosen above. Names the site knows, email addresses, telephone numbers, links and postcodes are taken out first, but other names and private details that somebody writes in a message cannot always be recognised. Tell people in your privacy notice before you switch this on.']) ?>
      <ul><?php foreach (Setup::PRIVACY as $k => $line): ?><li><?= e($line) ?></li><?php endforeach ?></ul>
      <p class="muted">This is what the companies said on 23 December 2026; their terms decide. Your privacy notice may need to mention it.</p>
      <?= field_html('agreed', 'I agree that this is sent to the company chosen above', 'checkbox', $v('agreed'), $err('agreed'), ['hint' => 'You are asked again if you change the company.']) ?>
    </div></section>
    <section class="panel" aria-labelledby="ai-cost"><div class="panel-head"><h2 id="ai-cost">Spending limits, in US dollars</h2></div><div class="panel-body fields">
      <?= field_html('task_limit', 'Most for one request', 'text', $v('task_limit'), $err('task_limit'), ['max' => 10]) ?>
      <?= field_html('month_limit', 'Most for one calendar month', 'text', $v('month_limit'), $err('month_limit'), ['max' => 10, 'hint' => 'The assistant stops before a step that could go over. Set a limit with the company too: its bill is what counts.']) ?>
      <fieldset class="field"><legend>Price of the model, per million tokens</legend>
        <?= field_html('price_in', 'Read', 'text', $v('price_in'), $err('price_in'), ['max' => 10]) ?>
        <?= field_html('price_cached', 'Read again (cached)', 'text', $v('price_cached'), $err('price_cached'), ['max' => 10]) ?>
        <?= field_html('price_out', 'Written', 'text', $v('price_out'), $err('price_out'), ['max' => 10, 'hint' => 'Filled in for the models we know. Check them on the company’s price page.']) ?>
      </fieldset>
      <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save settings</button></div>
    </div></section>
  </form>
  <div class="side">
    <section class="panel" aria-labelledby="ai-state"><div class="panel-head"><h2 id="ai-state">State</h2><?php if ($problem === null): ?><span class="badge ok">Ready</span><?php else: ?><span class="badge warn">Not ready</span><?php endif ?></div><div class="panel-body fields">
      <p><?= e($problem ?? ($v('on') === '1' ? 'Ready to use.' : 'Everything is set. Switch it on to use it.')) ?></p>
      <form method="post" action="/admin/settings/assistant/test"><?= csrf_field() ?><button class="btn ghost" type="submit"><?= icon('activity') ?> Test the connection</button><p class="hint">Sends one small question to <?= e($company) ?>, which costs less than a cent with most models. Takes up to a minute.<?= $tested ? ' Last test passed.' : '' ?></p></form>
    </div></section>
    <section class="panel" aria-labelledby="ai-key"><div class="panel-head"><h2 id="ai-key">Key for <?= e($company) ?></h2></div><div class="panel-body fields">
      <?php if ($env): ?><p>The key comes from the server’s own settings, so there is nothing to enter here.</p><?php else: ?>
      <p><?= $has_key ? 'A key is saved. It is stored encrypted and never shown again.' : 'No key saved yet. Create one in your account with the company, for this site only.' ?></p>
      <form class="fields" method="post" action="/admin/settings/assistant/key"><?= csrf_field() ?><?= field_html('api_key', $has_key ? 'New key' : 'Key', 'password', '', null, ['max' => 400, 'autocomplete' => 'off']) ?><div class="btn-row"><button class="btn ghost" type="submit">Save key</button><?php if ($has_key): ?><button class="btn danger-ghost" type="submit" name="remove" value="1">Remove</button><?php endif ?></div></form><?php endif ?>
    </div></section>
    <section class="panel" aria-labelledby="ai-spent"><div class="panel-head"><h2 id="ai-spent">Spent this month</h2></div><div class="panel-body">
      <p class="tabular"><strong>$<?= e(number_format($spent / 1e6, 2)) ?></strong> of $<?= e(number_format($limit, 2)) ?></p><p class="hint">Our own estimate from the prices on this page.</p>
    </div></section>
  </div>
</div>
<section class="panel" aria-labelledby="ai-runs"><div class="panel-head"><h2 id="ai-runs">Latest work</h2></div>
  <?php if (!$runs): ?><p class="panel-body muted">Nothing yet.</p><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th scope="col">When</th><th scope="col">What</th><th scope="col">For</th><th scope="col">Model</th><th scope="col">Steps</th><th scope="col">Cost</th><th scope="col">State</th></tr></thead><tbody>
    <?php foreach ($runs as $r): ?><tr><td><?= e(fmt_date((string) $r['created_at'], 'j M, H:i')) ?></td><td><?= e($kinds[$r['kind']] ?? ucfirst((string) $r['kind'])) ?></td><td><?= e($r['person'] ?? 'Former account') ?></td><td><?= e($r['model']) ?></td><td class="tabular"><?= (int) $r['steps'] ?></td><td class="tabular">$<?= e(number_format((int) $r['cost_microusd'] / 1e6, 2)) ?></td>
      <td><span class="badge <?= $steps[$r['status']][1] ?? '' ?>"><?= e($steps[$r['status']][0] ?? $r['status']) ?></span><?php if ((string) $r['note'] !== ''): ?><br><span class="muted"><?= e($r['note']) ?></span><?php endif ?></td></tr><?php endforeach ?>
  </tbody></table></div><?php endif ?>
</section>
