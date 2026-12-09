<?php /** @var array $s @var array $d @var string $h */ $m = $d['media']; ?>
<div class="container">
  <div class="ab-head" data-reveal>
    <div>
      <<?= $h ?> class="<?= e(fit_cls((string) $s['heading'])) ?>"><?= fit_in((string) $s['heading']) ?></<?= $h ?>>
    </div>
    <div class="ab-text">
      <?php $paras = array_values(array_filter(array_map('trim', preg_split('/\R{2,}/', (string) $s['text']) ?: []))); ?>
      <?= lead_in_html((string) $s['eyebrow'], $paras[0] ?? '') ?>
      <?php foreach (array_slice($paras, 1) as $para): ?><p><?= e($para) ?></p><?php endforeach ?>
      <?= view('sections/_button', ['s' => $s, 'cls' => 'on-dark']) ?>
    </div>
  </div>
  <?php if ($m || $s['counters']): ?>
  <figure class="ab-media" data-reveal="zoom">
    <?= $m ? img_html($m, '(min-width: 80rem) 80rem, 100vw', null, '', true, 1600) : '' ?>
    <?php if ($s['counters']): ?>
    <ul class="ab-counters">
      <?php foreach ($s['counters'] as $c): ?><li><strong<?= preg_match('/\d/', (string) $c['value']) ? ' data-count' : '' ?>><?= e($c['value']) ?></strong><span><?= e($c['label']) ?></span></li><?php endforeach ?>
    </ul>
    <?php endif ?>
  </figure>
  <?php endif ?>
</div>
