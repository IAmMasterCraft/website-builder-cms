<?php /** @var list<array> $changes */ ?>
<div class="page-head"><div><h1>History</h1><p>Everything the assistant changed, newest first, drafts included. Undo puts back what was there before.</p></div></div>
<section class="panel" aria-label="Changes">
  <?php if (!$changes): ?><p class="panel-body muted">The assistant has not changed anything yet.</p><?php else: ?>
  <ul class="mod-list assist-list">
    <?php foreach ($changes as $c): ?>
      <li><span><?= e(ucfirst((string) $c['summary'])) ?></span>
        <span class="muted">for <?= e($c['person'] ?? 'a former account') ?><?= (string) $c['model'] !== '' ? ', ' . e($c['model']) : '' ?>, <time datetime="<?= e(iso_date((string) $c['created_at'])) ?>"><?= e(fmt_date((string) $c['created_at'], 'j M, H:i')) ?></time></span>
        <?php if ($c['undone_at'] !== null): ?><span class="badge draft">Undone</span><?php else: ?>
        <form method="post" action="/admin/assistant/history/<?= (int) $c['id'] ?>/undo"><?= csrf_field() ?><button class="btn ghost small" type="submit">Undo<span class="sr-only">: <?= e($c['summary']) ?></span></button></form><?php endif ?></li>
    <?php endforeach ?>
  </ul><?php endif ?>
</section>
