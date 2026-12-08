<?php /** @var array $series @var ?array $cover @var list<array> $rows */ ?>
<?= view('partials/page_hero', ['heading' => $series['name'], 'intro' => $series['description'] !== '' ? $series['description'] : null, 'crumbs' => [$series['name'] => null]]) ?>
<section class="section">
  <div class="container narrow-wide">
    <p class="tabular muted">A series in <?= e(pluralise(count($rows), 'part')) ?>, read in order.</p>
    <ol class="contents-list">
      <?php foreach ($rows as $i => $r): ?>
        <li>
          <span class="contents-num tabular" aria-hidden="true"><?= $i + 1 ?></span>
          <div>
            <h2 class="h4"><a href="<?= e(post_url($r)) ?>"><?= e($r['title']) ?></a></h2>
            <p class="muted"><?= e(fmt_date($r['publish_at'], 'j F Y')) ?><?php if ($r['byline'] !== ''): ?>, by <?= e($r['byline']) ?><?php endif ?>. <?= e(reading_label((string) $r['body'])) ?>.</p>
            <?php if (($r['summary'] ?? '') !== ''): ?><p><?= e(excerpt((string) $r['summary'], 200)) ?></p><?php endif ?>
          </div>
        </li>
      <?php endforeach ?>
    </ol>
  </div>
</section>
