<?php /** @var array $s @var array $d @var string $h */
$layout = in_array($s['layout'] ?? 'cards', ['cards', 'band', 'rules'], true) ? $s['layout'] : 'cards'; ?>
<div class="container">
  <?= view('sections/_head', ['s' => $s, 'h' => $h]) ?>
  <?php $fitAll = fit_cls(implode(' ', array_map('strval', (array) ($d['values'] ?? []))), true); // one size for the row ?>
  <div class="figs"><ul class="stats is-<?= e($layout) ?> n-<?= min(6, count($s['items'])) ?>" role="list" data-reveal-group>
    <?php foreach ($s['items'] as $i => $item): $v = (string) ($d['values'][$i] ?? ''); $ic = (string) ($item['icon'] ?? ''); ?>
      <li class="stat" data-reveal>
        <?php if ($ic !== '' && array_key_exists($ic, icon_options())): ?><span class="icon-tile" aria-hidden="true"><?= icon($ic) ?></span><?php endif ?>
        <strong class="stat-value <?= e($fitAll) ?>"><?= fit_in($v, $s['animate'] && preg_match('/\d/', $v) ? ' data-count' : '') ?></strong>
        <span class="stat-label"><?= e($item['label']) ?></span>
      </li>
    <?php endforeach ?>
  </ul></div>
</div>
