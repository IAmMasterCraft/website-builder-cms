<?php /** @var array $project @var ?array $cover @var array $case K3 @var list<array> $items @var ?array $prev @var ?array $next @var bool $is_preview */
$facts = array_filter(['Client' => (string) ($project['client'] ?? ''), 'Year' => $project['year'] !== null ? (string) $project['year'] : '', 'Role' => (string) ($project['role'] ?? '')]) + $case['facts'];
$caption = trim((string) ($cover['caption'] ?? '')); ?>
<article>
  <header class="article-head">
    <div class="container narrow-wide">
      <nav class="breadcrumbs" aria-label="Breadcrumb"><ol><li><a href="/">Home</a></li><li><a href="/portfolio">Portfolio</a></li><li><span aria-current="page"><?= e($project['title']) ?></span></li></ol></nav>
      <?php if ($is_preview): ?><p class="notice warn">Preview: this project is not published yet.</p><?php endif ?>
      <?php if ($case['type'] !== ''): ?><p class="case-type"><span class="chip"><?= e($case['type']) ?></span></p><?php endif ?>
      <h1 class="<?= e(fit_cls((string) $project['title'])) ?>"><?= fit_in((string) $project['title']) ?></h1>
      <?php if (($project['summary'] ?? '') !== ''): ?><p class="lede"><?= e($project['summary']) ?></p><?php endif ?>
      <?php if ($facts || $project['disciplines']): ?>
        <dl class="project-facts">
          <?php foreach ($facts as $k => $v): ?><div><dt><?= e($k) ?></dt><dd><?= e($v) ?></dd></div><?php endforeach ?>
          <?php if ($project['disciplines']): ?><div><dt>Disciplines</dt><dd><?php foreach ($project['disciplines'] as $i => $d): ?><?= $i > 0 ? ', ' : '' ?><a href="/portfolio?discipline=<?= e(rawurlencode($d['slug'])) ?>"><?= e($d['name']) ?></a><?php endforeach ?></dd></div><?php endif ?>
        </dl>
      <?php endif ?>
      <?php if (!empty($project['external_url'])): ?><p><a class="btn ghost" href="<?= e($project['external_url']) ?>" rel="noopener" target="_blank"><?= icon('external') ?> See the live work<span class="sr-only"> (opens in a new tab)</span></a></p><?php endif ?>
    </div>
  </header>
  <?php if ($cover): preload_image($cover, '(min-width: 80rem) 80rem, 100vw'); ?><div class="container"><figure class="article-cover"><?= img_html($cover, '(min-width: 80rem) 80rem, 100vw', '', '', false, 1600) ?></figure><?php if ($caption !== ''): ?><p class="cover-caption"><?= e($caption) ?></p><?php endif ?></div><?php endif ?>
  <?php if ($case['texts']): ?>
    <div class="section article-body"><div class="container narrow"><div class="prose">
      <?php foreach ($case['texts'] as $heading => $text): ?><h2><?= e($heading) ?></h2><?php foreach (preg_split('/\R{2,}/', trim($text)) ?: [] as $para): ?><p><?= nl2br(e($para)) ?></p><?php endforeach ?><?php endforeach ?>
    </div></div></div>
  <?php endif ?>
  <?php if (trim(strip_tags((string) ($project['body'] ?? ''))) !== ''): ?>
    <div class="section article-body"><div class="container narrow"><div class="prose"><?= rich((string) $project['body']) ?></div></div></div>
  <?php endif ?>
  <?php if ($case['related'] !== null): $rel = $case['related']; ?>
    <aside class="container narrow case-related" aria-label="Related service">
      <?php if ($rel['name'] !== ''): ?><p class="h3"><?= e($rel['name']) ?></p><?php endif ?>
      <?php if ($rel['href'] !== ''): ?><p><a class="btn" href="<?= e($rel['href']) ?>"><?= e($rel['label']) ?></a></p><?php endif ?>
    </aside>
  <?php endif ?>
  <?php if ($items): ?>
    <section class="section" aria-labelledby="project-gallery">
      <div class="container">
        <h2 id="project-gallery" class="h3">Gallery</h2>
        <ul class="project-gallery">
          <?php foreach ($items as $it): ?>
            <li>
              <figure>
                <?php if ($it['kind'] === 'image' && $it['media']): ?>
                  <?= img_html($it['media'], '(min-width: 64rem) 40rem, 100vw', $it['alt'] !== '' ? $it['alt'] : null, '', true, 1200) ?>
                <?php elseif ($it['embed'] !== null && $it['embed']['kind'] === 'iframe'): ?>
                  <div class="embed"><iframe src="<?= e($it['embed']['src']) ?>" title="<?= e($it['caption'] !== '' ? $it['caption'] : $it['embed']['provider'] . ' video') ?>" loading="lazy" allow="fullscreen; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation"></iframe></div>
                <?php endif ?>
                <?php $words = $it['caption'] !== '' ? $it['caption'] : trim((string) ($it['media']['caption'] ?? '')); if ($words !== ''): ?><figcaption><?= e($words) ?></figcaption><?php endif ?>
              </figure>
            </li>
          <?php endforeach ?>
        </ul>
      </div>
    </section>
  <?php endif ?>
  <?php if ($prev || $next): ?>
    <nav class="container project-nav" aria-label="More projects">
      <?php if ($prev): ?><a class="link-arrow" href="<?= e(portfolio_url($prev)) ?>" rel="prev"><?= icon('chevron-left') ?> <?= e($prev['title']) ?></a><?php else: ?><span></span><?php endif ?>
      <?php if ($next): ?><a class="link-arrow" href="<?= e(portfolio_url($next)) ?>" rel="next"><?= e($next['title']) ?> <?= icon('arrow-right') ?></a><?php endif ?>
    </nav>
  <?php endif ?>
</article>
