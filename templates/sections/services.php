<?php /** @var array $s @var array $d @var string $h @var array $ctx */
$services = $d['services'];
if ($services === []) {
    if (!empty($ctx['preview'])) { ?><div class="container"><p class="blk-empty">Services: add services under Content → Services. This section stays hidden from visitors until one is published.</p></div><?php }
    return;
}
$show = !empty($s['show_prices']); ?>
<div class="container">
  <?= view('sections/_head', ['s' => $s, 'h' => $h]) ?>
  <?php if ($s['layout'] === 'list'): ?>
    <ul class="svc-list">
      <?php foreach ($services as $sv): $price = $show ? service_price_label($sv) : ''; $dur = $show ? service_duration_label($sv['duration_minutes'] !== null ? (int) $sv['duration_minutes'] : null) : ''; ?>
        <li data-reveal>
          <div class="svc-list-main">
            <h3 class="h3"><a href="/services/<?= e(rawurlencode((string) $sv['slug'])) ?>"><?= e($sv['name']) ?></a></h3>
            <?php if (($sv['summary'] ?? '') !== ''): ?><p><?= e(excerpt((string) $sv['summary'], 200)) ?></p><?php endif ?>
          </div>
          <div class="svc-list-side">
            <?php if ($price !== '' || $dur !== ''): ?><p class="svc-price"><?php if ($price !== ''): ?><strong class="tabular"><?= e($price) ?></strong><?php endif ?><?php if ($dur !== ''): ?> <span class="muted tabular"><?= e($dur) ?></span><?php endif ?></p><?php endif ?>
            <?php if (service_bookable($sv)): ?><a class="btn small ghost" href="/book?service=<?= e(rawurlencode((string) $sv['slug'])) ?>">Book<span class="sr-only"> <?= e($sv['name']) ?></span></a><?php endif ?>
          </div>
        </li>
      <?php endforeach ?>
    </ul>
  <?php else: ?>
    <div class="grid cols-3" data-reveal-group><?php foreach ($services as $sv): ?><?= view('partials/service_card', ['service' => $sv, 'showPrice' => $show]) ?><?php endforeach ?></div>
  <?php endif ?>
</div>
