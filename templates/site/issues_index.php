<?php /** @var list<array> $issues */ ?>
<?= view('partials/page_hero', ['heading' => 'Issues', 'intro' => 'Every issue, newest first.', 'crumbs' => ['Issues' => null]]) ?>
<section class="section">
  <div class="container">
    <?php if ($issues): ?>
      <div class="grid cols-3 issue-grid" data-reveal-group>
        <?php foreach ($issues as $is): $cover = media_find($is['cover_media_id'] ? (int) $is['cover_media_id'] : null); ?>
          <article class="card issue-card" data-reveal>
            <div class="card-media<?= $cover ? '' : ' no-image' ?>"><?= $cover ? img_html($cover, '(min-width: 72rem) 24rem, (min-width: 40rem) 45vw, 100vw', '', '', true, 800) : icon('book-open') ?></div>
            <div class="card-body">
              <p class="issue-number tabular">No. <?= (int) $is['number'] ?></p>
              <h2 class="h4"><a href="<?= e(issue_url($is)) ?>"><?= e($is['title']) ?></a></h2>
              <?php if ($is['issue_date'] !== null): ?><p class="muted"><time datetime="<?= e((string) $is['issue_date']) ?>"><?= e(issue_date_label((string) $is['issue_date'])) ?></time></p><?php endif ?>
            </div>
          </article>
        <?php endforeach ?>
      </div>
    <?php else: ?>
      <?= view('partials/empty', ['message' => 'No issues are published yet.']) ?>
    <?php endif ?>
  </div>
</section>
