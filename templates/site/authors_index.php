<?php /** @var list<array> $authors */ ?>
<?= view('partials/page_hero', ['heading' => 'Authors', 'intro' => 'The people who write for ' . setting('site.name') . '.', 'crumbs' => ['Authors' => null]]) ?>
<section class="section">
  <div class="container">
    <?php if ($authors): ?>
      <ul class="author-grid" data-reveal-group>
        <?php foreach ($authors as $a): $photo = media_find($a['photo_media_id'] ? (int) $a['photo_media_id'] : null); ?>
          <li class="author-card" data-reveal>
            <?php if ($photo): ?><?= img_html($photo, '6rem', '', 'avatar', true, 300) ?><?php else: ?><span class="avatar avatar-initial" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $a['name'], 0, 1))) ?></span><?php endif ?>
            <div>
              <h2 class="h4"><a href="<?= e(author_url($a)) ?>"><?= e($a['name']) ?></a></h2>
              <?php if ((string) $a['role_title'] !== ''): ?><p class="muted"><?= e($a['role_title']) ?></p><?php endif ?>
              <p class="tabular"><?= e(pluralise((int) $a['post_count'], 'post')) ?></p>
            </div>
          </li>
        <?php endforeach ?>
      </ul>
    <?php else: ?>
      <?= view('partials/empty', ['message' => 'No author profiles are published yet.']) ?>
    <?php endif ?>
  </div>
</section>
