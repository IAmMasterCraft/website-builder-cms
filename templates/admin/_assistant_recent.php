<?php /** @var list<array> $recent */
$words = ['queued' => 'Waiting', 'working' => 'Working', 'ready' => 'Answered', 'stopped' => 'Stopped', 'failed' => 'Failed'];
$class = ['queued' => 'warn', 'working' => 'warn', 'ready' => 'ok', 'failed' => 'bad'];
?>
<section class="panel" aria-labelledby="as-recent"><div class="panel-head"><h2 id="as-recent">Your conversations</h2></div>
  <?php if (!$recent): ?><p class="panel-body muted">None yet.</p><?php else: ?>
  <ul class="mod-list assist-list">
    <?php foreach ($recent as $t): ?>
      <li><a href="/admin/assistant/<?= (int) $t['id'] ?>"><?= e($t['title']) ?></a><span class="muted"><time datetime="<?= e(iso_date((string) $t['created_at'])) ?>"><?= e(fmt_date((string) $t['created_at'], 'j M, H:i')) ?></time></span><span class="badge <?= $class[$t['status']] ?? '' ?>"><?= e($words[$t['status']]) ?></span></li>
    <?php endforeach ?>
  </ul><?php endif ?>
</section>
