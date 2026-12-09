<?php /** @var array $s @var array $d @var string $h */ $m = $d['media']; ?>
<div class="container sm-grid<?= $s['image_position'] === 'right' ? ' media-right' : '' ?>">
  <?php if ($m): ?>
  <figure class="sm-media" data-reveal="zoom">
    <?= img_html($m, '(min-width: 60rem) 40rem, 100vw', null, '', true, 1600) ?>
    <?php if (trim((string) $s['chip_value']) !== ''): ?><figcaption class="float-chip"><strong<?= preg_match('/\d/', (string) $s['chip_value']) ? ' data-count' : '' ?>><?= e($s['chip_value']) ?></strong><span><?= e($s['chip_label']) ?></span></figcaption><?php endif ?>
  </figure>
  <?php endif ?>
  <div class="sm-copy" data-reveal>
    <<?= $h ?> class="<?= e(fit_cls((string) $s['heading'])) ?>"><?= fit_in((string) $s['heading']) ?></<?= $h ?>>
    <?= lead_in_html((string) $s['eyebrow'], (string) $s['text']) ?>
    <?= view('sections/_button', ['s' => $s, 'cls' => 'ghost']) ?>
    <?php if ($s['metrics']): ?>
    <?php $fitAll = fit_cls(implode(' ', array_map(static fn (array $mt): string => (string) $mt['value'], $s['metrics'])), true); ?>
    <div class="figs"><ul class="metrics n-<?= min(6, count($s['metrics'])) ?>" data-reveal-group>
      <?php foreach ($s['metrics'] as $mt): ?><li class="metric" data-reveal><span class="metric-label"><?= e($mt['label']) ?></span><strong class="metric-value <?= e($fitAll) ?>"><?= fit_in((string) $mt['value'], preg_match('/\d/', (string) $mt['value']) ? ' data-count' : '') ?></strong></li><?php endforeach ?>
    </ul></div>
    <?php endif ?>
  </div>
</div>
