<?php /** @var array $rows */ ?>
<?= view('partials/page_hero', ['heading' => 'Programmes', 'intro' => 'What we run together with our partner groups.', 'crumbs' => ['Programmes' => null]]) ?>
<section class="section">
  <div class="container">
    <?php if ($rows): ?>
      <ul class="dir-list programme-list">
        <?php foreach ($rows as $pr): ?>
          <li class="dir-item">
            <h2><a href="/programmes/<?= e(rawurlencode((string) $pr['slug'])) ?>"><?= e($pr['name']) ?></a></h2>
            <?php if ((string) $pr['description'] !== ''): ?><p><?= e(excerpt((string) $pr['description'], 220)) ?></p><?php endif ?>
            <p class="muted tabular"><?= e(pluralise((int) $pr['groups_count'], 'partner group')) ?></p>
          </li>
        <?php endforeach ?>
      </ul>
    <?php else: ?><?= view('partials/empty', ['message' => 'No programmes are listed yet.']) ?><?php endif ?>
  </div>
</section>
