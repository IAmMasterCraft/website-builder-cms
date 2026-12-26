<?php /** @var list<array> $tasks @var array $values @var array $errors @var ?string $problem @var bool $owner @var bool $cron @var float $limit */
use Agent\Schedules;
$v = static fn (string $k): string => (string) ($values[$k] ?? '');
$err = static fn (string $k): ?string => $errors[$k] ?? null;
?>
<div class="page-head"><div><h1>Regular tasks</h1><p>Work the assistant does for you by itself, such as a summary every Monday. It reads and prepares; you still approve every change, email and decision.</p></div></div>
<?php if ($problem !== null): ?><?= view('admin/_assistant_problem', ['problem' => $problem, 'owner' => $owner]) ?><?php endif ?>
<?php if (!$cron): ?><div class="notice-box"><p>The background job of this site is not running, so nothing starts by itself. <?= $owner ? '<a href="/admin/health">System health</a> shows how to set it up.' : 'Ask a super admin to look at System health.' ?></p></div><?php endif ?>
<section class="panel" aria-labelledby="ar-list"><div class="panel-head"><h2 id="ar-list">Your tasks</h2></div>
  <?php if (!$tasks): ?><p class="panel-body muted">None yet.</p><?php else: ?>
  <ul class="mod-list assist-regular">
    <?php foreach ($tasks as $t): $on = (bool) $t['active']; ?>
      <li><div><p class="assist-text"><?= e($t['ask']) ?></p>
        <p class="muted"><?= e(Schedules::label($t)) ?>. <?= $on ? 'Next: ' . e(fmt_datetime((string) $t['next_at'])) . '.' : 'Switched off.' ?><?php if ($t['last_task'] !== null): ?> <a href="/admin/assistant/<?= (int) $t['last_task'] ?>">Open the last result<span class="sr-only"> of: <?= e(mb_substr((string) $t['ask'], 0, 80)) ?></span></a><?php endif ?></p>
        <?php if ((string) $t['note'] !== ''): ?><p class="notice-box"><?= e($t['note']) ?></p><?php endif ?></div>
        <div class="btn-row">
          <form method="post" action="/admin/assistant/regular/<?= (int) $t['id'] ?>/turn"><?= csrf_field() ?><input type="hidden" name="on" value="<?= $on ? '' : '1' ?>"><button class="btn ghost small" type="submit"><?= $on ? 'Switch off' : 'Switch on' ?><span class="sr-only">: <?= e(mb_substr((string) $t['ask'], 0, 80)) ?></span></button></form>
          <form method="post" action="/admin/assistant/regular/<?= (int) $t['id'] ?>/remove" data-confirm="Remove this regular task? The conversations it made stay."><?= csrf_field() ?><button class="btn danger-ghost small" type="submit">Remove<span class="sr-only">: <?= e(mb_substr((string) $t['ask'], 0, 80)) ?></span></button></form>
        </div></li>
    <?php endforeach ?>
  </ul><?php endif ?>
</section>
<form class="panel assist-new" method="post" action="/admin/assistant/regular" novalidate aria-labelledby="ar-new">
  <?= csrf_field() ?>
  <div class="panel-head"><h2 id="ar-new">New regular task</h2></div>
  <div class="panel-body fields">
    <?= form_errors_html($errors) ?>
    <?= field_html('ask', 'What should the assistant do?', 'textarea', $v('ask'), $err('ask'), ['rows' => 3, 'max' => 2000, 'hint' => 'For example: “Summarise what needs my attention” or “Draft replies to the enquiries that wait”.']) ?>
    <div class="assist-when">
      <?= field_html('rule', 'How often', 'select', $v('rule'), $err('rule'), ['options' => Schedules::RULES]) ?>
      <?= field_html('weekday', 'Day, for every week', 'select', $v('weekday'), $err('weekday'), ['options' => Schedules::DAYS]) ?>
      <?= field_html('monthday', 'Day, for every month', 'number', $v('monthday'), $err('monthday'), ['min' => 1, 'max' => 28]) ?>
      <?= field_html('at', 'Time', 'time', $v('at'), $err('at'), ['hint' => site_tz()->getName()]) ?>
    </div>
    <p class="hint">Each run costs money like any other request: at most $<?= e(number_format($limit, 2)) ?>, and never more than the monthly limit.</p>
    <div class="form-actions"><button class="btn accent" type="submit"><?= icon('plus') ?> Add task</button></div>
  </div>
</form>
