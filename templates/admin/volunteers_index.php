<?php /** @var array $rows @var int $total @var int $page @var int $per @var array $filters @var array $counts @var array $areas @var bool $scoped @var array $chapters */
$pages = (int) ceil($total / $per);
$classes = workflow_badge_classes(true);
$keep = array_filter(['area' => $filters['area'] !== '0' ? $filters['area'] : '', 'chapter' => $filters['chapter'] !== '0' ? $filters['chapter'] : '', 'q' => $filters['q']], static fn (string $v): bool => $v !== '');
$tabs = [];
foreach (VOLUNTEER_STATUSES as $k => $label) {
    $tabs[$k] = [$k === 'pending' ? 'Waiting' : $label, $counts[$k]];
}
$tabs['all'] = ['All', array_sum($counts)];
$query = $keep + ($filters['status'] !== 'pending' ? ['status' => $filters['status']] : []);
?>
<div class="page-head"><div><h1>Volunteers</h1><p>Members’ applications to volunteer<?= $scoped ? ' in your ' . e(chapter_word(true, true)) : '' ?>. Open one to approve or decline it with a note the member sees.</p></div>
  <div class="actions">
    <a class="btn ghost" href="<?= e(url_with('/admin/volunteers.csv', $query, [])) ?>"><?= icon('download') ?> Export CSV</a>
    <?php if (!$scoped): ?><a class="btn ghost" href="/admin/volunteers/areas"><?= icon('tag') ?> Volunteering areas</a><?php endif ?>
  </div></div>
<div class="panel">
  <?= tabs_html('/admin/volunteers', 'status', $filters['status'], $tabs, $keep) ?>
  <form class="toolbar" method="get" action="/admin/volunteers" role="search">
    <?php if ($filters['status'] !== 'pending'): ?><input type="hidden" name="status" value="<?= e($filters['status']) ?>"><?php endif ?>
    <label for="vq" class="sr-only">Search applications</label>
    <input type="search" id="vq" name="q" value="<?= e($filters['q']) ?>" placeholder="Name, email or member number" maxlength="100">
    <label for="va" class="sr-only">Area</label>
    <select id="va" name="area"><option value="">All areas</option><?php foreach ($areas as $a): ?><option value="<?= (int) $a['id'] ?>"<?= $filters['area'] === (string) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?><?= (int) $a['is_open'] ? '' : ' (closed)' ?></option><?php endforeach ?></select>
    <?php if ($chapters): ?>
      <label for="vc" class="sr-only"><?= e(chapter_word(false)) ?></label>
      <select id="vc" name="chapter"><option value=""><?= $scoped ? 'All your ' : 'All ' ?><?= e(chapter_word(true, true)) ?></option><?php foreach ($chapters as $cv => $cl): ?><option value="<?= e((string) $cv) ?>"<?= $filters['chapter'] === (string) $cv ? ' selected' : '' ?>><?= e($cl) ?></option><?php endforeach ?></select>
    <?php endif ?>
    <button class="btn small ghost" type="submit">Filter</button>
    <?php if ($keep): ?><a class="btn small ghost" href="<?= e(url_with('/admin/volunteers', $filters['status'] !== 'pending' ? ['status' => $filters['status']] : [], [])) ?>">Clear</a><?php endif ?>
  </form>
  <div class="table-wrap">
    <table class="data">
      <caption class="sr-only">Volunteer applications</caption>
      <thead><tr><th scope="col">Member</th><th scope="col">Area</th><?php if ($chapters): ?><th scope="col"><?= e(chapter_word(false)) ?></th><?php endif ?><th scope="col">Status</th><th scope="col">Sent</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="<?= $chapters ? 5 : 4 ?>" class="empty-row">No applications here.</td></tr><?php endif ?>
      <?php foreach ($rows as $x): ?>
        <tr>
          <td class="title-cell"><a href="/admin/volunteers/<?= (int) $x['id'] ?>"><?= e(member_full_name($x)) ?></a><br><span class="muted"><?= e($x['member_number'] ?? $x['email']) ?></span></td>
          <td><?= e($x['area_name']) ?></td>
          <?php if ($chapters): ?><td><?= e($x['chapter_name'] ?? '—') ?></td><?php endif ?>
          <td><?= workflow_badge((string) $x['status'], VOLUNTEER_STATUSES, $classes) ?></td>
          <td class="tabular"><time datetime="<?= e(iso_date((string) $x['created_at'])) ?>"><?= e(fmt_date((string) $x['created_at'])) ?></time></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <div class="pager">
    <?= meta_html([e(pluralise($total, 'application')), $pages > 1 ? 'page ' . $page . ' of ' . $pages : ''], 'meta-inline tabular') ?>
    <span class="btn-row">
      <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(url_with('/admin/volunteers', $query, ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
      <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(url_with('/admin/volunteers', $query, ['page' => $page + 1])) ?>">Next</a><?php endif ?>
    </span>
  </div>
</div>
