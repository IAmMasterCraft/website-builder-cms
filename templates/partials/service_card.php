<?php /** @var array $service @var ?string $headingTag @var ?bool $showPrice */
$h = $headingTag ?? 'h3';
$cover = media_find($service['cover_media_id'] ? (int) $service['cover_media_id'] : null);
$price = ($showPrice ?? true) ? service_price_label($service) : '';
$duration = ($showPrice ?? true) ? service_duration_label($service['duration_minutes'] !== null ? (int) $service['duration_minutes'] : null) : '';
$url = '/services/' . rawurlencode((string) $service['slug']); ?>
<article class="card svc-card" data-reveal>
  <?php if ($cover): ?><div class="card-media"><?= img_html($cover, '(min-width: 72rem) 24rem, (min-width: 40rem) 45vw, 100vw', '', '', true, 800) ?></div><?php endif ?>
  <div class="card-body">
    <<?= $h ?>><a href="<?= e($url) ?>"><?= e($service['name']) ?></a></<?= $h ?>>
    <?php if (($service['summary'] ?? '') !== ''): ?><p><?= e(excerpt((string) $service['summary'], 180)) ?></p><?php endif ?>
    <div class="card-foot">
      <?php if ($price !== '' || $duration !== ''): ?>
        <p class="svc-price"><?php if ($price !== ''): ?><strong class="tabular"><?= e($price) ?></strong><?php endif ?><?php if ($duration !== ''): ?> <span class="muted tabular"><?= e($duration) ?></span><?php endif ?></p>
      <?php else: ?><span></span><?php endif ?>
      <?php if (service_bookable($service)): ?>
        <a class="btn small svc-book" href="/book?service=<?= e(rawurlencode((string) $service['slug'])) ?>">Book<span class="sr-only"> <?= e($service['name']) ?></span></a>
      <?php endif ?>
    </div>
  </div>
</article>
