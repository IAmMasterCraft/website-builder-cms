<?php /** @var array $s @var array $d @var string $h @var array $ctx */
if ($d['listings'] === []) {
    if (!empty($ctx['preview'])) { ?><div class="container"><p class="blk-empty">Businesses and products: add them under Content → Businesses and products. This section stays hidden from visitors until one is published.</p></div><?php }
    return;
}
$sub = $h === 'h1' ? 'h2' : 'h3'; ?>
<div class="container">
  <?= view('sections/_head', ['s' => $s, 'h' => $h]) ?>
  <div class="grid cols-3" data-reveal-group>
    <?php foreach ($d['listings'] as $l):
        $cover = media_find($l['cover_media_id'] !== null ? (int) $l['cover_media_id'] : null);
        $logo = media_find($l['logo_media_id'] !== null ? (int) $l['logo_media_id'] : null);
        $href = listing_href($l);
        $out = str_starts_with($href, 'https://');
        $ready = !empty($s['show_readiness']) ? (LISTING_READINESS[$l['readiness']] ?? '') : ''; ?>
      <article class="card listing-card" data-reveal>
        <?php if ($cover): ?><div class="card-media"><?= img_html($cover, '(min-width: 72rem) 24rem, (min-width: 40rem) 45vw, 100vw', $l['image_alt'] !== '' ? (string) $l['image_alt'] : null, '', true, 800) ?></div><?php endif ?>
        <div class="card-body">
          <?php if ($logo): ?><div class="listing-logo"><?= img_html($logo, '10rem', '', '', true, 400) ?></div><?php endif ?>
          <<?= $sub ?> class="h3"><?= e($l['name']) ?></<?= $sub ?>>
          <?php if ($l['readiness'] !== '' && $ready !== ''): ?><p class="listing-ready"><span class="chip"><?= e($ready) ?></span></p><?php endif ?>
          <?php if (($l['summary'] ?? '') !== ''): ?><p><?= e($l['summary']) ?></p><?php endif ?>
          <?php if ($href !== ''): ?><div class="card-foot"><a class="btn small<?= $out ? '' : ' ghost' ?>" href="<?= e($href) ?>"<?= $out ? ' target="_blank" rel="noopener"' : '' ?>><?= e(listing_button_label($l)) ?><span class="sr-only">: <?= e($l['name']) ?><?= $out ? ' (opens in a new tab)' : '' ?></span></a></div><?php endif ?>
        </div>
      </article>
    <?php endforeach ?>
  </div>
</div>
