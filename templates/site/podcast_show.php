<?php /** @var array $show @var ?array $cover @var list<array> $episodes @var int $total @var int $page @var int $per */
$feed = base_url(podcast_feed_url($show)); ?>
<div class="page-hero">
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb"><ol><li><a href="/">Home</a></li><li><a href="/podcast">Podcast</a></li><li><span aria-current="page"><?= e($show['title']) ?></span></li></ol></nav>
    <div class="show-head">
      <?php if ($cover): ?><?= img_html($cover, '12rem', '', 'show-cover', false, 600) ?><?php endif ?>
      <div>
        <h1 class="<?= e(fit_cls((string) $show['title'])) ?>"><?= fit_in((string) $show['title']) ?></h1>
        <?php if ((string) $show['summary'] !== ''): ?><p class="lede"><?= e($show['summary']) ?></p><?php endif ?>
        <p class="muted">Hosted by <?= e((string) ($show['author_name'] ?: setting('site.name'))) ?>. <?= e(pluralise($total, 'episode')) ?>.</p>
      </div>
    </div>
  </div>
</div>
<section class="section">
  <div class="container podcast-layout">
    <div>
      <?php if (trim(strip_tags((string) $show['description'])) !== ''): ?><div class="prose show-about"><?= rich((string) $show['description']) ?></div><?php endif ?>
      <h2 class="h3">Episodes</h2>
      <?php if ($episodes): ?>
        <div class="episode-list"><?php foreach ($episodes as $ep): ?><?= view('partials/episode_row', ['ep' => $ep]) ?><?php endforeach ?></div>
        <?= view('partials/pagination', ['total' => $total, 'per' => $per, 'page' => $page, 'path' => podcast_show_url($show), 'query' => []]) ?>
      <?php else: ?><?= view('partials/empty', ['message' => 'The first episode is on its way.']) ?><?php endif ?>
    </div>
    <aside class="follow-box" aria-labelledby="follow-title">
      <h2 id="follow-title" class="h4">Follow the show</h2>
      <p>Paste this address into your podcast app (look for “Add by URL” or “Follow a show by URL”).</p>
      <label for="feed-url" class="sr-only">Podcast feed address</label>
      <input id="feed-url" type="text" readonly value="<?= e($feed) ?>" class="feed-url">
      <p><a class="link-arrow" href="<?= e(podcast_feed_url($show)) ?>"><?= icon('rss') ?> Open the feed</a></p>
    </aside>
  </div>
</section>
