<?php /** @var list<array> $rows @var int $total @var int $space @var int $page @var int $pages */ ?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/media">Media library</a> /</p><h1>Bin</h1>
  <p class="tabular"><?= $total ? e(pluralise($total, 'file')) . ', ' . e(human_bytes((int) $space)) . '. ' : '' ?>Deleted and replaced files wait here for <?= MEDIA_BIN_DAYS ?> days, off the site. Then they are erased.</p></div></div>
<div class="panel">
  <?php if ($rows): ?>
    <ul class="media-grid">
      <?php foreach ($rows as $m): $id = (int) $m['id']; $name = $m['title'] ?: $m['original_name']; $until = (new DateTimeImmutable((string) $m['binned_at'], utc()))->modify('+' . MEDIA_BIN_DAYS . ' days')->format('Y-m-d H:i:s'); ?>
        <li class="media-item">
          <div class="thumb"><?php if ($m['kind'] === 'image'): ?><img src="/admin/media/bin/<?= $id ?>/picture" alt="" loading="lazy"><?php else: ?><?= e(strtoupper(pathinfo((string) $m['path'], PATHINFO_EXTENSION))) ?><?php endif ?></div>
          <div class="meta"><strong><?= e($name) ?></strong><br><span><?= e((string) $m['original_name']) ?></span><br><span class="tabular">Erased after <time datetime="<?= e(iso_date($until)) ?>"><?= e(fmt_date($until)) ?></time></span></div>
          <div class="btn-row">
            <form method="post" action="/admin/media/bin/<?= $id ?>/restore"><?= csrf_field() ?><button class="btn small ghost" type="submit">Restore<span class="sr-only"> <?= e($name) ?></span></button></form>
            <form method="post" action="/admin/media/bin/<?= $id ?>/erase" data-confirm="Delete this file for good? This cannot be undone."><?= csrf_field() ?><button class="btn small danger-ghost" type="submit">Delete now<span class="sr-only">: <?= e($name) ?></span></button></form>
          </div>
        </li>
      <?php endforeach ?>
    </ul>
  <?php else: ?><p class="empty-row">The bin is empty.</p><?php endif ?>
  <?php if ($pages > 1): ?>
    <div class="pager"><span>Page <?= (int) $page ?> of <?= $pages ?></span><span class="btn-row">
      <?php if ($page > 1): ?><a class="btn small ghost" href="/admin/media/bin?page=<?= $page - 1 ?>">Previous</a><?php endif ?>
      <?php if ($page < $pages): ?><a class="btn small ghost" href="/admin/media/bin?page=<?= $page + 1 ?>">Next</a><?php endif ?>
    </span></div>
  <?php endif ?>
</div>
