<?php /** @var array $rows @var int $total @var int $page @var int $per @var array $filters @var array $counts @var array $types @var bool $scoped @var array $chapters */
$pages = (int) ceil($total / $per);
$classes = report_badge_classes(true);
$keep = array_filter(['type' => $filters['type'] !== '0' ? $filters['type'] : '', 'chapter' => $filters['chapter'] !== '0' ? $filters['chapter'] : '', 'from' => $filters['from'], 'to' => $filters['to'], 'q' => $filters['q']], static fn (string $v): bool => $v !== '');
$tabs = [];
foreach (REPORT_STATUSES as $k => $label) {
    $tabs[$k] = [$k === 'submitted' ? 'To acknowledge' : $label, $counts[$k]];
}
$tabs['all'] = ['All', array_sum($counts)];
$query = $keep + ($filters['status'] !== 'submitted' ? ['status' => $filters['status']] : []);
?>
<div class="page-head"><div><h1>Reports</h1><p>Reports from admins and Officers<?= $scoped ? ' in your ' . e(chapter_word(true, true)) : '' ?>. Acknowledge them, or return them with a note saying what should change.</p></div>
  <div class="actions">
    <a class="btn accent" href="/admin/reports/new"><?= icon('plus') ?> Write a report</a>
    <a class="btn ghost" href="<?= e(url_with('/admin/reports.csv', $query, [])) ?>"><?= icon('download') ?> Export CSV</a>
    <?php if (!$scoped): ?><a class="btn ghost" href="/admin/reports/types"><?= icon('tag') ?> Report types</a><?php endif ?>
  </div></div>
<div class="panel">
  <?= tabs_html('/admin/reports', 'status', $filters['status'], $tabs, $keep) ?>
  <form class="toolbar" method="get" action="/admin/reports" role="search">
    <?php if ($filters['status'] !== 'submitted'): ?><input type="hidden" name="status" value="<?= e($filters['status']) ?>"><?php endif ?>
    <label for="rq" class="sr-only">Search reports</label>
    <input type="search" id="rq" name="q" value="<?= e($filters['q']) ?>" placeholder="Title or writer" maxlength="100">
    <label for="rt" class="sr-only">Type</label>
    <select id="rt" name="type"><option value="">All types</option><?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>"<?= $filters['type'] === (string) $t['id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach ?></select>
    <?php if ($chapters): ?>
      <label for="rc" class="sr-only"><?= e(chapter_word(false)) ?></label>
      <select id="rc" name="chapter"><option value=""><?= $scoped ? 'All your ' : 'All ' ?><?= e(chapter_word(true, true)) ?></option><?php foreach ($chapters as $cv => $cl): ?><option value="<?= e((string) $cv) ?>"<?= $filters['chapter'] === (string) $cv ? ' selected' : '' ?>><?= e($cl) ?></option><?php endforeach ?></select>
    <?php endif ?>
    <label for="rfrom">From</label><input type="date" id="rfrom" name="from" value="<?= e($filters['from']) ?>">
    <label for="rto">to</label><input type="date" id="rto" name="to" value="<?= e($filters['to']) ?>">
    <button class="btn small ghost" type="submit">Filter</button>
    <?php if ($keep): ?><a class="btn small ghost" href="<?= e(url_with('/admin/reports', $filters['status'] !== 'submitted' ? ['status' => $filters['status']] : [], [])) ?>">Clear</a><?php endif ?>
  </form>
  <div class="table-wrap">
    <table class="data">
      <caption class="sr-only">Reports</caption>
      <thead><tr><th scope="col">Report</th><th scope="col">Type</th><?php if ($chapters): ?><th scope="col"><?= e(chapter_word(false)) ?></th><?php endif ?><th scope="col">Date</th><th scope="col">Status</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="<?= $chapters ? 5 : 4 ?>" class="empty-row">No reports here.</td></tr><?php endif ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="title-cell"><a href="/admin/reports/<?= (int) $r['id'] ?>"><?= e($r['title']) ?></a><br><span class="muted"><?= e($r['author_name'] !== '' ? $r['author_name'] : 'Former account') ?></span></td>
          <td><?= e($r['type_name']) ?></td>
          <?php if ($chapters): ?><td><?= e($r['chapter_name'] ?? 'Whole organisation') ?></td><?php endif ?>
          <td class="tabular"><time datetime="<?= e((string) $r['activity_date']) ?>"><?= e(report_date((string) $r['activity_date'])) ?></time></td>
          <td><?= workflow_badge((string) $r['status'], REPORT_STATUSES, $classes) ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <div class="pager">
    <?= meta_html([e(pluralise($total, 'report')), $pages > 1 ? 'page ' . $page . ' of ' . $pages : ''], 'meta-inline tabular') ?>
    <span class="btn-row">
      <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(url_with('/admin/reports', $query, ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
      <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(url_with('/admin/reports', $query, ['page' => $page + 1])) ?>">Next</a><?php endif ?>
    </span>
  </div>
</div>
