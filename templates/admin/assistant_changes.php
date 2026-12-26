<?php /** @var string $tab @var list<array> $proposals @var int $waiting */
$state = ['approved' => ['Approved', 'ok'], 'rejected' => ['Rejected', 'draft'], 'replaced' => ['Replaced by a newer one', 'draft'], 'outdated' => ['No longer fits', 'bad']];
?>
<div class="page-head"><div><h1>Proposed changes</h1><p>What the assistant prepared: changes that visitors would see, answers and decisions. Open one to see exactly what happens if you approve it.</p></div></div>
<?= tabs_html('/admin/assistant/changes', 'show', $tab, ['waiting' => ['Waiting', $waiting], 'decided' => ['Decided', null]]) ?>
<section class="panel" aria-label="<?= $tab === 'waiting' ? 'Waiting' : 'Decided' ?>">
  <?php if (!$proposals): ?><p class="panel-body muted"><?= $tab === 'waiting' ? 'Nothing waits for you.' : 'Nothing decided yet.' ?></p><?php else: ?>
  <ul class="mod-list assist-list">
    <?php foreach ($proposals as $x): ?>
      <li><a href="/admin/assistant/changes/<?= (int) $x['id'] ?>"><?= e(ucfirst((string) $x['summary'])) ?></a>
        <span class="muted">asked by <?= e($x['person'] ?? 'a former account') ?>, <time datetime="<?= e(iso_date((string) $x['created_at'])) ?>"><?= e(fmt_date((string) $x['created_at'], 'j M, H:i')) ?></time></span>
        <?php if ($tab !== 'waiting'): ?><span class="badge <?= $state[$x['status']][1] ?>"><?= e($state[$x['status']][0]) ?></span><?php endif ?></li>
    <?php endforeach ?>
  </ul><?php endif ?>
</section>
