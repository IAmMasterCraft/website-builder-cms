<?php /** @var array $s @var string $h */
$sub = $h === 'h1' ? 'h2' : 'h3';
$style = in_array($s['style'], ['dots', 'checks', 'numbers'], true) ? $s['style'] : 'dots'; ?>
<div class="container pt-grid">
  <div class="pt-copy" data-reveal>
    <<?= $h ?> class="<?= e(fit_cls((string) $s['heading'])) ?>"><?= fit_in((string) $s['heading']) ?></<?= $h ?>>
    <?= lead_in_html((string) $s['eyebrow'], (string) $s['text']) ?>
    <?= view('sections/_button', ['s' => $s]) ?>
  </div>
  <div>
    <?php if (trim((string) $s['list_label']) !== ''): ?><p class="pt-label"><?= e($s['list_label']) ?></p><?php endif ?>
    <ul class="points style-<?= e($style) ?>" data-reveal-group>
      <?php foreach ($s['points'] as $p): ?>
        <li class="point" data-reveal><span class="point-mark" aria-hidden="true"><?= $style === 'checks' ? icon('check') : '' ?></span><<?= $sub ?> class="<?= e(fit_cls((string) $p['title'])) ?>"><?= fit_in((string) $p['title']) ?></<?= $sub ?>><?php if (($p['text'] ?? '') !== ''): ?><p><?= e($p['text']) ?></p><?php endif ?></li>
      <?php endforeach ?>
    </ul>
  </div>
</div>
