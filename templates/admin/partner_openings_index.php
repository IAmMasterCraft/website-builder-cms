<?php /** @var array $rows @var int $total @var int $page @var int $per @var array $filters @var array $counts @var array $groups */
$pages = (int) ceil($total / $per);
$keep = array_filter(['group' => $filters['group'] !== '0' ? $filters['group'] : '', 'q' => $filters['q']], static fn (string $v): bool => $v !== '');
$tabs = ['open' => ['Open', $counts['open']], 'closed' => ['Closed', $counts['closed']], 'all' => ['All', $counts['all']]];
$query = $keep + ($filters['state'] !== 'open' ? ['state' => $filters['state']] : []);
?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/partners">Partner offers</a> /</p><h1>Partner openings</h1><p>Openings partner groups posted for members. Members express interest; the group contacts them itself. You can see and remove openings.</p></div>
  <div class="actions"><a class="btn ghost" href="<?= e(url_with('/admin/partners/openings.csv', $query, [])) ?>"><?= icon('download') ?> Export CSV</a></div></div>
<div class="panel">
  <?= tabs_html('/admin/partners/openings', 'state', $filters['state'], $tabs, $keep) ?>
  <form class="toolbar" method="get" action="/admin/partners/openings" role="search">
    <?php if ($filters['state'] !== 'open'): ?><input type="hidden" name="state" value="<?= e($filters['state']) ?>"><?php endif ?>
    <label for="oq" class="sr-only">Search openings</label>
    <input type="search" id="oq" name="q" value="<?= e($filters['q']) ?>" placeholder="Title or group" maxlength="100">
    <label for="og" class="sr-only">Group</label>
    <select id="og" name="group"><option value="">All groups</option><?php foreach ($groups as $gv => $gl): ?><option value="<?= e((string) $gv) ?>"<?= $filters['group'] === (string) $gv ? ' selected' : '' ?>><?= e($gl) ?></option><?php endforeach ?></select>
    <button class="btn small ghost" type="submit">Filter</button>
  </form>
  <div class="table-wrap">
    <table class="data">
      <caption class="sr-only">Partner openings</caption>
      <thead><tr><th scope="col">Opening</th><th scope="col">Group</th><th scope="col">Closes</th><th scope="col">Status</th><th scope="col">Interested</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="5" class="empty-row">No openings here.</td></tr><?php endif ?>
      <?php foreach ($rows as $o): ?>
        <tr>
          <td class="title-cell"><a href="/admin/partners/openings/<?= (int) $o['id'] ?>"><?= e($o['title']) ?></a></td>
          <td><?= e($o['group_name']) ?></td>
          <td class="tabular"><?= e(partner_date_text((string) $o['closes_on'])) ?></td>
          <td><span class="badge <?= partner_opening_is_open($o) ? 'ok' : 'draft' ?>"><?= e(partner_opening_state($o)) ?></span></td>
          <td class="tabular"><?= (int) $o['interested'] ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <div class="pager">
    <?= meta_html([e(pluralise($total, 'opening')), $pages > 1 ? 'page ' . $page . ' of ' . $pages : ''], 'meta-inline tabular') ?>
    <span class="btn-row">
      <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(url_with('/admin/partners/openings', $query, ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
      <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(url_with('/admin/partners/openings', $query, ['page' => $page + 1])) ?>">Next</a><?php endif ?>
    </span>
  </div>
</div>
