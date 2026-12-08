<?php /** @var array $ep @var ?bool $showName @var ?string $headingTag */
$h = $headingTag ?? 'h3';
$cover = media_find($ep['cover_media_id'] ? (int) $ep['cover_media_id'] : (!empty($ep['show_cover_media_id']) ? (int) $ep['show_cover_media_id'] : null));
$num = array_filter([$ep['season'] !== null ? 'Season ' . (int) $ep['season'] : '', $ep['episode_number'] !== null ? 'Episode ' . (int) $ep['episode_number'] : '']); ?>
<article class="episode-row" data-reveal>
  <?php if ($cover): ?><div class="episode-art"><?= img_html($cover, '6rem', '', '', true, 300) ?></div><?php endif ?>
  <div class="episode-main">
    <?php if (!empty($showName) || $num): ?><p class="episode-kicker"><?= e(implode(', ', array_merge(!empty($showName) ? [(string) $ep['show_title']] : [], array_values($num)))) ?></p><?php endif ?>
    <<?= $h ?> class="h4"><a href="<?= e(episode_url($ep)) ?>"><?= e($ep['title']) ?></a></<?= $h ?>>
    <div class="card-meta">
      <span><?= icon('calendar') ?><time datetime="<?= e(iso_date((string) ($ep['publish_at'] ?: $ep['created_at']))) ?>"><?= e(fmt_date((string) ($ep['publish_at'] ?: $ep['created_at']))) ?></time></span>
      <?php if (($d = podcast_duration_words($ep['duration_seconds'] !== null ? (int) $ep['duration_seconds'] : null)) !== ''): ?><span><?= icon('clock') ?><?= e(trim($d)) ?></span><?php endif ?>
      <?php if ((int) $ep['explicit'] === 1): ?><span class="badge">Explicit</span><?php endif ?>
    </div>
    <?php if (($ep['summary'] ?? '') !== ''): ?><p><?= e(excerpt((string) $ep['summary'], 220)) ?></p><?php endif ?>
  </div>
</article>
