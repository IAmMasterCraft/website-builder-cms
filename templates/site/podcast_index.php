<?php /** @var list<array> $shows @var list<array> $latest */ ?>
<?= view('partials/page_hero', ['heading' => 'Podcast', 'intro' => 'Shows from ' . setting('site.name') . '. Listen here or follow in your podcast app.', 'crumbs' => ['Podcast' => null]]) ?>
<section class="section">
  <div class="container">
    <?php if ($shows): ?>
      <div class="grid cols-3" data-reveal-group>
        <?php foreach ($shows as $s): $cover = media_find($s['cover_media_id'] ? (int) $s['cover_media_id'] : null); ?>
          <article class="card show-card" data-reveal>
            <div class="card-media square<?= $cover ? '' : ' no-image' ?>"><?= $cover ? img_html($cover, '(min-width: 72rem) 24rem, (min-width: 40rem) 45vw, 100vw', '', '', true, 800) : icon('mic') ?></div>
            <div class="card-body">
              <h2 class="h4"><a href="<?= e(podcast_show_url($s)) ?>"><?= e($s['title']) ?></a></h2>
              <?php if ((string) $s['summary'] !== ''): ?><p><?= e(excerpt((string) $s['summary'], 160)) ?></p><?php endif ?>
            </div>
          </article>
        <?php endforeach ?>
      </div>
      <?php if ($latest): ?>
        <h2 class="h3 section-gap">Latest episodes</h2>
        <div class="episode-list"><?php foreach ($latest as $ep): ?><?= view('partials/episode_row', ['ep' => $ep, 'showName' => true]) ?><?php endforeach ?></div>
      <?php endif ?>
    <?php else: ?>
      <?= view('partials/empty', ['message' => 'No podcast is published yet.']) ?>
    <?php endif ?>
  </div>
</section>
