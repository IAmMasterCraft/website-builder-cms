<?php /** @var array $rows */ ?>
<div class="page-head"><div><h1>Opening hours</h1><p>Your locations with their weekly hours, holidays and special hours. Shown by the “Hours and location” section and the booking form, and given to search engines.</p></div>
  <div class="actions"><a class="btn accent" href="/admin/hours/new"><?= icon('plus') ?> Add a location</a></div></div>
<?php if (!$rows): ?>
  <div class="panel panel-body"><p class="empty-row">No locations yet. Add one with its address and opening hours.</p></div>
<?php endif ?>
<?php foreach ($rows as $r): $l = $r['location']; ?>
  <section class="panel" aria-labelledby="loc-<?= (int) $l['id'] ?>">
    <div class="panel-head"><h2 id="loc-<?= (int) $l['id'] ?>"><a href="/admin/hours/<?= (int) $l['id'] ?>"><?= e($l['name']) ?></a></h2>
      <?php if ($r['status'] !== null): ?><span class="badge <?= $r['status']['open'] ? 'ok' : 'draft' ?>"><?= e($r['status']['text']) ?></span><?php endif ?></div>
    <div class="panel-body">
      <?php if ($l['address'] !== ''): ?><p class="muted"><?= e(str_replace("\n", ', ', (string) $l['address'])) ?></p><?php endif ?>
      <dl class="booking-facts">
        <?php foreach ($r['week'] as $w): ?><dt><?= e($w['day']) ?></dt><dd class="tabular"><?= e($w['text']) ?></dd><?php endforeach ?>
      </dl>
      <?php if ($r['exceptions']): ?><p class="hint">Coming up: <?= e(implode('; ', array_map(static fn (array $x): string => $x['dates'] . ($x['label'] !== '' ? ' ' . $x['label'] : '') . ', ' . strtolower($x['text']), $r['exceptions']))) ?></p><?php endif ?>
      <p><a class="btn small ghost" href="/admin/hours/<?= (int) $l['id'] ?>"><?= icon('pencil') ?> Edit<span class="sr-only"> <?= e($l['name']) ?></span></a></p>
    </div>
  </section>
<?php endforeach ?>
