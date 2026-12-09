<?php /** @var array $author @var ?array $photo @var array $social @var list<array> $rows @var int $total @var int $page @var int $per */
$labels = leader_social_networks(); ?>
<div class="page-hero">
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb"><ol><li><a href="/">Home</a></li><li><a href="/authors">Authors</a></li><li><span aria-current="page"><?= e($author['name']) ?></span></li></ol></nav>
    <div class="author-head">
      <?php if ($photo): ?><?= img_html($photo, '8rem', '', 'avatar', false, 400) ?><?php endif ?>
      <div>
        <h1 class="<?= e(fit_cls((string) $author['name'])) ?>"><?= fit_in((string) $author['name']) ?></h1>
        <?php if ((string) $author['role_title'] !== ''): ?><p class="lede"><?= e($author['role_title']) ?></p><?php endif ?>
      </div>
    </div>
  </div>
</div>
<section class="section">
  <div class="container">
    <div class="author-about">
      <?php if (trim(strip_tags((string) $author['bio'])) !== ''): ?><div class="prose"><?= rich((string) $author['bio']) ?></div><?php endif ?>
      <ul class="author-links">
        <?php foreach ($social as $net => $url): if (!is_string($url) || !isset($labels[$net])) { continue; } ?>
          <li><a href="<?= e($url) ?>" target="_blank" rel="noopener me"><?= icon($net === 'website' ? 'globe' : $net) ?> <?= e($labels[$net]) ?><span class="sr-only"> (opens in a new tab)</span></a></li>
        <?php endforeach ?>
        <li><a href="<?= e(author_url($author)) ?>/feed.xml"><?= icon('rss') ?> Feed of <?= e($author['name']) ?>’s posts</a></li>
      </ul>
    </div>
    <h2 class="h3 author-posts-title">Posts <span class="muted tabular">(<?= (int) $total ?>)</span></h2>
    <?php if ($rows): ?>
      <div class="grid cols-3" data-reveal-group><?php foreach ($rows as $r): ?><?= view('partials/post_card', ['post' => $r]) ?><?php endforeach ?></div>
      <?= view('partials/pagination', ['total' => $total, 'per' => $per, 'page' => $page, 'path' => author_url($author), 'query' => []]) ?>
    <?php else: ?>
      <?= view('partials/empty', ['message' => 'No posts yet.']) ?>
    <?php endif ?>
  </div>
</section>
