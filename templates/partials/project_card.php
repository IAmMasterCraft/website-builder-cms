<?php /** @var array $project @var ?string $headingTag */
$h = $headingTag ?? 'h3';
$cover = media_find($project['cover_media_id'] ? (int) $project['cover_media_id'] : null);
$type = feature_on('case_studies') ? (string) ($project['case_type'] ?? '') : ''; // K3
$meta = array_filter([$type !== '' ? (CASE_TYPES[$type] ?? '') : '', (string) ($project['client'] ?? ''), $project['year'] !== null ? (string) $project['year'] : '']); ?>
<article class="card project-card" data-reveal>
  <?php if ($cover): ?><div class="card-media"><?= img_html($cover, '(min-width: 72rem) 24rem, (min-width: 40rem) 45vw, 100vw', '', '', true, 800) ?></div><?php endif ?>
  <div class="card-body">
    <<?= $h ?>><a href="<?= e(portfolio_url($project)) ?>"><?= e($project['title']) ?></a></<?= $h ?>>
    <?php if ($meta): ?><p class="project-meta muted"><?= e(implode(', ', $meta)) ?></p><?php endif ?>
    <?php if (($project['summary'] ?? '') !== ''): ?><p><?= e(excerpt((string) $project['summary'], 160)) ?></p><?php endif ?>
    <?php if (!empty($project['disciplines'])): ?><ul class="project-tags" aria-label="Disciplines"><?php foreach ($project['disciplines'] as $d): ?><li><?= e($d['name']) ?></li><?php endforeach ?></ul><?php endif ?>
  </div>
</article>
