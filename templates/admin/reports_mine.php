<?php /** @var array $rows @var bool $can_review */
$classes = report_badge_classes(true);
?>
<div class="page-head"><div><h1>My reports</h1><p>Reports you wrote. You can change one while it waits or after it was returned to you.</p></div>
  <div class="actions"><a class="btn accent" href="/admin/reports/new"><?= icon('plus') ?> Write a report</a><?php if ($can_review): ?> <a class="btn ghost" href="/admin/reports">All reports</a><?php endif ?></div></div>
<div class="panel">
  <div class="table-wrap">
    <table class="data">
      <caption class="sr-only">Your reports</caption>
      <thead><tr><th scope="col">Report</th><th scope="col">Type</th><th scope="col">Date</th><th scope="col">Status</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="4" class="empty-row">You have not written a report yet.</td></tr><?php endif ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="title-cell"><a href="/admin/reports/mine/<?= (int) $r['id'] ?>"><?= e($r['title']) ?></a><?= $r['chapter_name'] !== null ? '<br><span class="muted">' . e($r['chapter_name']) . '</span>' : '' ?></td>
          <td><?= e($r['type_name']) ?></td>
          <td class="tabular"><?= e(report_date((string) $r['activity_date'])) ?></td>
          <td><?= workflow_badge((string) $r['status'], REPORT_STATUSES, $classes) ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
</div>
