<?php /** @var array $task @var list<array> $messages @var list<array> $proposals @var int $cost @var ?string $closed @var ?string $problem @var string $text @var ?string $error @var bool $slow @var bool $live @var bool $owner @var bool $files */
$id = (int) $task['id'];
$busy = in_array($task['status'], ['queued', 'working'], true);
$who = ['person' => 'You', 'agent' => 'Assistant', 'note' => 'Note', 'step' => ''];
$last = $messages ? (int) end($messages)['id'] : 0;
$state = ['waiting' => ['Waiting for you', 'warn'], 'approved' => ['Approved', 'ok'], 'rejected' => ['Rejected', 'draft'], 'replaced' => ['Replaced by a newer one', 'draft'], 'outdated' => ['No longer fits', 'bad']];
?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/assistant"><?= $live ? 'Assistant' : 'Build this site' ?></a> /</p><h1><?= e($task['title']) ?></h1></div>
</div>
<div class="booking-layout">
  <div class="assist-talk">
    <ol class="assist-lines" id="assist-lines" data-assist data-src="/admin/assistant/<?= $id ?>/messages" data-last="<?= $last ?>" data-busy="<?= $busy ? '1' : '0' ?>" aria-live="polite" aria-label="Conversation">
      <?php foreach ($messages as $m): ?>
        <li class="assist-line is-<?= e($m['role']) ?>"><?php if ($who[$m['role']] !== ''): ?><strong class="assist-who"><?= e($who[$m['role']]) ?></strong><?php endif ?><div class="assist-text"><?= $m['role'] === 'agent' ? Admin\Assistant::linked($m['body']) : e($m['body']) ?></div><?php if ($at = Agent\Tasks::files($m['files'])): ?>
          <ul class="assist-files" aria-label="Attached files"><?php foreach ($at as $f): ?><li><?php if ($f['kind'] === 'image'): ?><img src="<?= e(media_url($f['media'], 400)) ?>" alt="" loading="lazy"><?php endif ?><span><?= e($f['name']) ?></span></li><?php endforeach ?></ul><?php endif ?></li>
      <?php endforeach ?>
    </ol>
    <div id="end">
    <?php if ($busy): ?>
      <div class="assist-busy"><p data-assist-status role="status"><?= $task['stop_requested'] ? 'Stopping after this step.' : ($task['status'] === 'queued' ? 'Waiting to start. This can take a minute.' : 'Working. You can leave this page; it goes on.') ?></p>
        <div class="btn-row"><noscript><a class="btn ghost small" href="/admin/assistant/<?= $id ?>#end">Refresh</a></noscript>
        <?php if (!$task['stop_requested']): ?><form method="post" action="/admin/assistant/<?= $id ?>/stop"><?= csrf_field() ?><button class="btn ghost small" type="submit">Stop</button></form><?php endif ?></div></div>
      <div class="notice-box" data-assist-slow<?= $slow ? '' : ' hidden' ?>><p>Nothing has picked this up for two minutes. The background job of this site may not be running. <?= $owner ? '<a href="/admin/health">Look at System health</a>.' : 'Ask a super admin to look at System health.' ?></p></div>
    <?php elseif ($task['kind'] !== 'ask'): ?>
      <p><a class="btn accent" href="/admin/assistant">Back to the steps</a></p>
    <?php elseif ($closed !== null || $problem !== null): ?>
      <p class="notice-box"><?= e($closed ?? $problem) ?></p>
      <p><a class="btn accent" href="/admin/assistant">New conversation</a></p>
    <?php else: ?>
      <form class="assist-reply" method="post" action="/admin/assistant/<?= $id ?>"<?= $files ? ' enctype="multipart/form-data"' : '' ?> novalidate>
        <?= csrf_field() ?>
        <?= field_html('message', 'Your answer', 'textarea', $text, $error, ['rows' => 3, 'max' => 8000]) ?>
        <?= $files ? view('admin/_assistant_files') : '' ?>
        <div class="btn-row"><button class="btn accent" type="submit"><?= icon('send') ?> Send</button><a class="btn ghost" href="/admin/assistant">New conversation</a></div>
      </form>
    <?php endif ?>
    </div>
  </div>
  <div class="booking-actions">
    <?php if ($live): ?>
    <section class="panel" aria-labelledby="as-changes"><div class="panel-head"><h2 id="as-changes">Changes to approve</h2></div>
      <?php if (!$proposals): ?><p class="panel-body muted"><?= $busy ? 'None yet.' : 'None from this conversation.' ?></p><?php else: ?>
      <ul class="mod-list">
        <?php foreach ($proposals as $x): ?><li><a href="/admin/assistant/changes/<?= (int) $x['id'] ?>"><?= e(ucfirst((string) $x['summary'])) ?></a><span><span class="badge <?= $state[$x['status']][1] ?>"><?= e($state[$x['status']][0]) ?></span></span></li><?php endforeach ?>
      </ul><?php endif ?>
    </section>
    <?php endif ?>
    <section class="panel" aria-labelledby="as-about"><div class="panel-head"><h2 id="as-about">About</h2></div><div class="panel-body">
      <dl class="booking-facts"><dt>Model</dt><dd><?= e($task['model']) ?></dd><dt>Cost so far</dt><dd class="tabular">about $<?= e(number_format($cost / 1e6, 2)) ?></dd></dl>
    </div></section>
  </div>
</div>
