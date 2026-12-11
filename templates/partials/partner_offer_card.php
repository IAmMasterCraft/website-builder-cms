<?php /** @var array $offer @var ?string $headingTag @var ?bool $showGroup */
$h = $headingTag ?? 'h3';
$img = media_find($offer['image_media_id'] !== null ? (int) $offer['image_media_id'] : null);
$link = partner_link((string) $offer['link']); ?>
<article class="card partner-offer" data-reveal>
  <?php if ($img): ?><div class="card-media"><?= img_html($img, '(min-width: 72rem) 24rem, (min-width: 40rem) 45vw, 100vw', '', '', true, 800) ?></div><?php endif ?>
  <div class="card-body">
    <<?= $h ?>><?= e($offer['name']) ?></<?= $h ?>>
    <?php if (!empty($showGroup)): ?><p class="partner-offer-by muted">From <a href="/groups/<?= e(rawurlencode((string) $offer['group_slug'])) ?>"><?= e($offer['group_name']) ?></a></p><?php endif ?>
    <p class="partner-offer-text"><?= nl2br(e((string) $offer['description']), false) ?></p>
    <?php if ($link !== null && $link !== ''): ?>
      <p class="card-foot"><a class="partner-offer-link" href="<?= e($link) ?>" rel="noopener nofollow ugc"><?= icon('external') ?> <?= e(preg_replace('#^https?://(www\.)?#i', '', rtrim($link, '/')) ?? $link) ?><span class="sr-only"> (<?= e($offer['name']) ?>, another website)</span></a></p>
    <?php endif ?>
  </div>
</article>
