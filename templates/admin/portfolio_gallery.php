<?php /** @var array $project @var list<array> $items */
$base = '/admin/portfolio/' . (int) $project['id'] . '/gallery'; ?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/portfolio">Portfolio</a> / <a href="/admin/portfolio/<?= (int) $project['id'] ?>/edit"><?= e($project['title']) ?></a> /</p><h1>Gallery</h1><p class="tabular"><?= e(pluralise(count($items), 'item')) ?></p></div>
  <div class="actions"><a class="btn ghost" href="<?= e(portfolio_url($project)) ?>" target="_blank" rel="noopener"><?= icon('eye') ?> View project</a></div>
</div>
<div class="panel">
  <div class="panel-body gallery-add">
    <form class="upload-box" method="post" action="<?= e($base) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <div class="field"><label for="gi">Add images</label><input type="file" id="gi" name="images[]" multiple required accept="<?= e(media_accept('image')) ?>"><p class="hint">Up to 30 at a time. JPEG, PNG, WebP or GIF, 10 MB each.</p></div>
      <button class="btn accent" type="submit"><?= icon('upload') ?> Upload</button>
    </form>
    <form class="upload-box" method="post" action="<?= e($base) ?>/video">
      <?= csrf_field() ?>
      <div class="field"><label for="gv">Add a video</label><input type="url" id="gv" name="video_url" required maxlength="500" placeholder="https://www.youtube.com/watch?v=…" aria-describedby="gv-hint"><p class="hint" id="gv-hint">A YouTube or Vimeo link. It plays on the project page (YouTube without tracking cookies).</p></div>
      <div class="field"><label for="gvc">Caption</label><input type="text" id="gvc" name="caption" maxlength="300"></div>
      <button class="btn" type="submit"><?= icon('play') ?> Add video</button>
    </form>
  </div>
  <?php if ($items): ?>
    <form id="captions" method="post" action="<?= e($base) ?>/save"><?= csrf_field() ?></form>
    <ul class="photo-list">
      <?php foreach ($items as $i => $it): $iid = (int) $it['id']; ?>
        <li class="photo-card" id="item-<?= $iid ?>">
          <?php if ($it['kind'] === 'image' && $it['media']): ?><?= img_html($it['media'], '14rem', '', '', true, 400) ?>
          <?php else: ?><div class="video-chip"><?= icon('play') ?> <span><?= e($it['embed']['provider'] ?? 'Video') ?></span> <a href="<?= e($it['video_url']) ?>" target="_blank" rel="noopener"><?= e(excerpt($it['video_url'], 48)) ?></a></div><?php endif ?>
          <div class="fields">
            <div class="field"><label for="cap-<?= $iid ?>">Caption</label><input form="captions" type="text" id="cap-<?= $iid ?>" name="caption[<?= $iid ?>]" value="<?= e($it['caption']) ?>" maxlength="300"></div>
            <?php if ($it['kind'] === 'image'): ?><div class="field"><label for="alt-<?= $iid ?>">Alt text</label><input form="captions" type="text" id="alt-<?= $iid ?>" name="alt[<?= $iid ?>]" value="<?= e($it['alt']) ?>" maxlength="300"></div><?php else: ?><input form="captions" type="hidden" name="alt[<?= $iid ?>]" value=""><?php endif ?>
          </div>
          <div class="btn-row">
            <form class="inline-form" method="post" action="<?= e($base) ?>/<?= $iid ?>/move"><?= csrf_field() ?><input type="hidden" name="dir" value="up"><button class="btn tiny ghost" type="submit"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('arrow-up') ?><span class="sr-only">Move item <?= $i + 1 ?> earlier</span></button></form>
            <form class="inline-form" method="post" action="<?= e($base) ?>/<?= $iid ?>/move"><?= csrf_field() ?><input type="hidden" name="dir" value="down"><button class="btn tiny ghost" type="submit"<?= $i === count($items) - 1 ? ' disabled' : '' ?>><?= icon('arrow-down') ?><span class="sr-only">Move item <?= $i + 1 ?> later</span></button></form>
            <form class="inline-form" method="post" action="<?= e($base) ?>/<?= $iid ?>/delete" data-confirm="Remove this from the gallery?"><?= csrf_field() ?><button class="btn tiny danger-ghost" type="submit"><?= icon('trash') ?><span class="sr-only">Remove item <?= $i + 1 ?></span></button></form>
          </div>
        </li>
      <?php endforeach ?>
    </ul>
    <div class="panel-body"><button class="btn accent" type="submit" form="captions">Save captions and alt text</button></div>
  <?php else: ?><p class="empty-row">No images or videos yet. Add some above.</p><?php endif ?>
</div>
