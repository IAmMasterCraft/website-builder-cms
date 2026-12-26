<?php /** @var ?string $problem @var list<array> $recent @var int $waiting @var bool $owner @var string $company @var bool $cron @var string $text @var ?string $error @var bool $files */ ?>
<div class="page-head">
  <div><h1>Assistant</h1><p>Say what you want changed on the site, or what you want prepared. Nothing visitors see changes, and no email goes out, until you approve it.</p></div>
  <?php if ($waiting > 0): ?><div class="actions"><a class="btn accent" href="/admin/assistant/changes"><?= icon('inbox') ?> <?= e(pluralise($waiting, 'change')) ?> to approve</a></div><?php endif ?>
</div>
<?php if ($problem !== null): ?>
  <?= view('admin/_assistant_problem', ['problem' => $problem, 'owner' => $owner]) ?>
<?php else: ?>
  <?php if (!$cron): ?><div class="notice-box"><p>The background job of this site is not running, so nothing will pick up your message. <?= $owner ? '<a href="/admin/health">System health</a> shows how to set it up.' : 'Ask a super admin to look at System health.' ?></p></div><?php endif ?>
  <form class="panel assist-new" method="post" action="/admin/assistant"<?= $files ? ' enctype="multipart/form-data"' : '' ?> novalidate>
    <?= csrf_field() ?>
    <div class="panel-body fields">
      <?= field_html('message', 'What do you need?', 'textarea', $text, $error, ['rows' => 4, 'max' => 8000, 'hint' => 'For example: “Add our open day on 14 March, 10am to 2pm, to the events” or “Our phone number is now 01632 960555, change it everywhere”. Or: “What needs my attention?” and “Draft replies to the enquiries that wait”.']) ?>
      <?= $files ? view('admin/_assistant_files') : '' ?>
      <p class="hint">Your message and the site text it needs are sent to <?= e($company) ?>. Do not write passwords or details about members.</p>
      <div class="form-actions"><button class="btn accent" type="submit"><?= icon('send') ?> Send</button></div>
    </div>
  </form>
<?php endif ?>
<?= view('admin/_assistant_recent', ['recent' => $recent]) ?>
