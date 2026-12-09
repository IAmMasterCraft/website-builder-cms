<?php /** @var array $s @var array $d @var string $h */ ?>
<div class="container">
  <?= view('sections/_head', ['s' => $s, 'h' => $h]) ?>
  <div class="cal-toolbar"><h3 class="h3"><?= e($d['label']) ?></h3>
    <div class="cal-nav"><a class="btn ghost small" href="<?= e($d['next']) ?>">Next month <?= icon('chevron-right') ?></a></div></div>
  <?php if (($s['_variant'] ?? '') === 'index'): /* F2: the month's events as a list of dated rows */
      $days = array_values(array_filter(array_merge(...$d['weeks']), static fn (array $day): bool => $day['in_month'] && $day['events'] !== [])); ?>
    <?php if ($days === []): ?><?= view('partials/empty', ['message' => 'No events this month.']) ?><?php else: ?>
    <ol class="cal-index">
      <?php foreach ($days as $day): $dt = new DateTimeImmutable($day['date']); ?>
        <li>
          <time class="cal-index-date" datetime="<?= e($day['date']) ?>"><span class="tabular"><?= e($dt->format('j')) ?></span> <?= e($dt->format('D')) ?></time>
          <ul><?php foreach ($day['events'] as $ev): ?><li><a href="<?= e(event_url($ev)) ?>"><?= e($ev['title']) ?></a> <span class="muted tabular"><?= e(fmt_date($ev['start_at'], 'H:i')) ?></span></li><?php endforeach ?></ul>
        </li>
      <?php endforeach ?>
    </ol>
    <?php endif ?>
  <?php else: ?>
  <?= view('partials/calendar_month', ['weeks' => $d['weeks'], 'label' => $d['label']]) ?>
  <?php endif ?>
</div>
