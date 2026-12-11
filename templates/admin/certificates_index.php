<?php /** H4. @var array $rows @var int $total @var int $page @var int $per @var array $filters @var array $counts @var bool $scoped @var array $chapters @var bool $branches_on */
$pages = (int) ceil($total / $per);
$keep = array_filter(['chapter' => $filters['chapter'] !== '0' ? $filters['chapter'] : '', 'q' => $filters['q']], static fn (string $v): bool => $v !== '');
$tabs = ['current' => ['Current', $counts['current']], 'replaced' => ['Replaced', $counts['replaced']], 'all' => ['All', $counts['current'] + $counts['replaced']]];
$query = $keep + ($filters['status'] !== 'current' ? ['status' => $filters['status']] : []);
?>
<div class="page-head"><div><h1>Certificates</h1><p>Inauguration certificates of <?= $scoped ? 'your ' . e(chapter_word(true, true)) : e(chapter_word(true, true)) ?>. Each prints on an A4 landscape page, with a QR code anyone can scan to check it. Members print their own membership certificate from their account; you can print one from the member’s page.</p></div>
  <div class="actions">
    <?php if (!$scoped): ?><a class="btn accent" href="/admin/certificates/new"><?= icon('plus') ?> Issue a certificate</a><?php endif ?>
    <a class="btn ghost" href="<?= e(url_with('/admin/certificates.csv', $query, [])) ?>"><?= icon('download') ?> Export CSV</a>
    <?php if (user_can(current_user(), 'super_admin')): ?><a class="btn ghost" href="/admin/settings/certificates"><?= icon('settings') ?> Certificate settings</a><?php endif ?>
  </div></div>
<?php if (!$branches_on): ?><p class="notice">The <?= e(chapter_word(true, true)) ?> feature is off, so no new inauguration certificate can be issued. Certificates already issued still check as before.</p><?php endif ?>
<div class="panel">
  <?= tabs_html('/admin/certificates', 'status', $filters['status'], $tabs, $keep) ?>
  <form class="toolbar" method="get" action="/admin/certificates" role="search">
    <?php if ($filters['status'] !== 'current'): ?><input type="hidden" name="status" value="<?= e($filters['status']) ?>"><?php endif ?>
    <label for="cq" class="sr-only">Search certificates</label>
    <input type="search" id="cq" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(chapter_word(false)) ?> or number" maxlength="100">
    <?php if ($chapters): ?>
      <label for="cc" class="sr-only"><?= e(chapter_word(false)) ?></label>
      <select id="cc" name="chapter"><option value=""><?= $scoped ? 'All your ' : 'All ' ?><?= e(chapter_word(true, true)) ?></option><?php foreach ($chapters as $cv => $cl): ?><option value="<?= e((string) $cv) ?>"<?= $filters['chapter'] === (string) $cv ? ' selected' : '' ?>><?= e($cl) ?></option><?php endforeach ?></select>
    <?php endif ?>
    <button class="btn small ghost" type="submit">Filter</button>
    <?php if ($keep): ?><a class="btn small ghost" href="<?= e(url_with('/admin/certificates', $filters['status'] !== 'current' ? ['status' => $filters['status']] : [], [])) ?>">Clear</a><?php endif ?>
  </form>
  <div class="table-wrap">
    <table class="data">
      <caption class="sr-only">Inauguration certificates</caption>
      <thead><tr><th scope="col"><?= e(chapter_word(false)) ?></th><th scope="col">Number</th><th scope="col">Level</th><th scope="col">Date</th><th scope="col">Status</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="5" class="empty-row">No certificates here.<?= !$scoped && $filters['status'] === 'current' ? ' Issue the first one with “Issue a certificate”.' : '' ?></td></tr><?php endif ?>
      <?php foreach ($rows as $c): ?>
        <tr>
          <td class="title-cell"><a href="/admin/certificates/<?= (int) $c['id'] ?>"><?= e($c['chapter_name']) ?></a><?= $c['chapter_id'] === null ? ' <span class="muted">(deleted)</span>' : '' ?></td>
          <td class="tabular"><?= e($c['number']) ?></td>
          <td><?= e($c['level']) ?></td>
          <td class="tabular"><time datetime="<?= e((string) $c['issued_on']) ?>"><?= e(certificate_date_words((string) $c['issued_on'])) ?></time></td>
          <td><span class="badge <?= $c['status'] === 'current' ? 'ok' : 'draft' ?>"><?= $c['status'] === 'current' ? 'Current' : 'Replaced' ?></span></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <div class="pager">
    <?= meta_html([e(pluralise($total, 'certificate')), $pages > 1 ? 'page ' . $page . ' of ' . $pages : ''], 'meta-inline tabular') ?>
    <span class="btn-row">
      <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(url_with('/admin/certificates', $query, ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
      <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(url_with('/admin/certificates', $query, ['page' => $page + 1])) ?>">Next</a><?php endif ?>
    </span>
  </div>
</div>
