<?php /** @var array $rows @var int $total @var int $page @var int $per @var array $filters @var array $counts @var array $groups */
$pages = (int) ceil($total / $per);
$classes = workflow_badge_classes(true);
$keep = array_filter(['group' => $filters['group'] !== '0' ? $filters['group'] : '', 'q' => $filters['q']], static fn (string $v): bool => $v !== '');
$tabs = ['pending' => ['Waiting', $counts['pending']], 'approved' => ['Approved', $counts['approved']], 'declined' => ['Declined', $counts['declined']], 'all' => ['All', array_sum($counts)]];
$query = $keep + ($filters['status'] !== 'pending' ? ['status' => $filters['status']] : []);
?>
<div class="page-head"><div><h1>Partner offers</h1><p>Products and services partner groups want to show. Approve one to show it on the group’s page and in the members’ “Partner offers” list.</p></div>
  <div class="actions">
    <a class="btn ghost" href="<?= e(url_with('/admin/partners.csv', $query, [])) ?>"><?= icon('download') ?> Export CSV</a>
    <a class="btn ghost" href="/admin/partners/openings"><?= icon('briefcase') ?> Openings</a>
    <a class="btn ghost" href="/admin/programmes"><?= icon('layers') ?> Programmes</a>
  </div></div>
<div class="panel">
  <?= tabs_html('/admin/partners', 'status', $filters['status'], $tabs, $keep) ?>
  <form class="toolbar" method="get" action="/admin/partners" role="search">
    <?php if ($filters['status'] !== 'pending'): ?><input type="hidden" name="status" value="<?= e($filters['status']) ?>"><?php endif ?>
    <label for="pq" class="sr-only">Search items</label>
    <input type="search" id="pq" name="q" value="<?= e($filters['q']) ?>" placeholder="Item, group or group ID" maxlength="100">
    <label for="pg" class="sr-only">Group</label>
    <select id="pg" name="group"><option value="">All groups</option><?php foreach ($groups as $gv => $gl): ?><option value="<?= e((string) $gv) ?>"<?= $filters['group'] === (string) $gv ? ' selected' : '' ?>><?= e($gl) ?></option><?php endforeach ?></select>
    <button class="btn small ghost" type="submit">Filter</button>
    <?php if ($keep): ?><a class="btn small ghost" href="<?= e(url_with('/admin/partners', $filters['status'] !== 'pending' ? ['status' => $filters['status']] : [], [])) ?>">Clear</a><?php endif ?>
  </form>
  <div class="table-wrap">
    <table class="data">
      <caption class="sr-only">Partner offers</caption>
      <thead><tr><th scope="col">Item</th><th scope="col">Group</th><th scope="col">Status</th><th scope="col">Changed</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="4" class="empty-row">No items here.</td></tr><?php endif ?>
      <?php foreach ($rows as $o): ?>
        <tr>
          <td class="title-cell"><a href="/admin/partners/<?= (int) $o['id'] ?>"><?= e($o['name']) ?></a></td>
          <td><?= e($o['group_name']) ?><?= $o['group_status'] !== 'active' ? ' <span class="badge draft">' . e($o['group_status']) . '</span>' : '' ?></td>
          <td><?= workflow_badge((string) $o['status'], PARTNER_OFFER_STATUSES, $classes) ?></td>
          <td class="tabular"><time datetime="<?= e(iso_date((string) $o['updated_at'])) ?>"><?= e(fmt_date((string) $o['updated_at'])) ?></time></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <div class="pager">
    <?= meta_html([e(pluralise($total, 'item')), $pages > 1 ? 'page ' . $page . ' of ' . $pages : ''], 'meta-inline tabular') ?>
    <span class="btn-row">
      <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(url_with('/admin/partners', $query, ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
      <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(url_with('/admin/partners', $query, ['page' => $page + 1])) ?>">Next</a><?php endif ?>
    </span>
  </div>
</div>
