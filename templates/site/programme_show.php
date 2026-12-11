<?php /** @var array $programme @var array $groups */ ?>
<?= view('partials/page_hero', ['heading' => $programme['name'], 'intro' => null, 'crumbs' => ['Programmes' => '/programmes', $programme['name'] => null]]) ?>
<section class="section">
  <div class="container programme-show">
    <?php if ((string) $programme['description'] !== ''): ?>
      <div class="prose"><?php foreach (preg_split('/\n{2,}/', (string) $programme['description']) ?: [] as $para): ?><p><?= nl2br(e(trim($para)), false) ?></p><?php endforeach ?></div>
    <?php endif ?>
    <h2 class="group-show-title">Partner groups taking part</h2>
    <?php if ($groups): ?>
      <ul class="dir-list">
        <?php foreach ($groups as $g): $logo = media_find($g['logo_media_id'] ? (int) $g['logo_media_id'] : null); ?>
          <li class="dir-item">
            <?php if ($logo): ?><?= img_html($logo, '56px', '', 'dir-logo', true, 400) ?><?php endif ?>
            <h3><a href="/groups/<?= e(rawurlencode((string) $g['slug'])) ?>"><?= e($g['name']) ?></a></h3>
            <?php if ($g['country']): ?><p class="muted"><?= e($g['country']) ?></p><?php endif ?>
          </li>
        <?php endforeach ?>
      </ul>
    <?php else: ?><?= view('partials/empty', ['message' => 'No partner groups are listed for this programme yet.']) ?><?php endif ?>
  </div>
</section>
