<?php /** @var array $form @var array $rows @var bool $unread @var array $counts @var int $page @var int $per */
$base = '/admin/forms/' . (int) $form['id'];
$pages = (int) ceil(($unread ? (int) $counts['unread'] : (int) $counts['total']) / $per);
$keep = $unread ? ['show' => 'unread'] : [];
?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/forms">Forms</a> / <a href="<?= $base ?>"><?= e($form['title']) ?></a> /</p><h1>Answers</h1></div>
  <?php if ((int) $counts['total'] > 0): ?><div class="actions"><a class="btn ghost" href="<?= $base ?>/answers.csv"><?= icon('download') ?> Export CSV</a></div><?php endif ?></div>
<div class="panel">
  <?= tabs_html($base . '/answers', 'show', $unread ? 'unread' : '', ['' => ['All', (int) $counts['total']], 'unread' => ['Unread', (int) $counts['unread']]]) ?>
  <ul class="inbox-list">
    <?php if (!$rows): ?><li class="empty-row"><?= $unread ? 'Nothing unread.' : 'No answers yet.' ?></li><?php endif ?>
    <?php foreach ($rows as $r): $sum = form_entry_summary($r); ?>
      <li class="<?= $r['read_at'] === null ? 'unread' : '' ?>"><a href="<?= $base ?>/answers/<?= (int) $r['id'] ?>">
        <span class="inbox-from"><?php if ($r['read_at'] === null): ?><span class="unread-dot" aria-hidden="true"></span><span class="sr-only">Unread: </span><?php endif ?>Answer <?= (int) $r['id'] ?></span>
        <span class="inbox-subject"><?= $sum !== '' ? e($sum) : '<span class="muted">No short answers</span>' ?></span>
        <span class="inbox-meta"><time class="tabular" datetime="<?= e(iso_date($r['created_at'])) ?>"><?= e(fmt_date($r['created_at'], 'j M, H:i')) ?></time></span>
      </a></li>
    <?php endforeach ?>
  </ul>
  <?php if ($pages > 1): ?><div class="pager"><span class="tabular">Page <?= (int) $page ?> of <?= $pages ?></span><span class="btn-row">
    <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(url_with($base . '/answers', $keep, ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
    <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(url_with($base . '/answers', $keep, ['page' => $page + 1])) ?>">Next</a><?php endif ?>
  </span></div><?php endif ?>
</div>
