<?php /** @var array $rows @var bool $can_handle */
$classes = expense_badge_classes(true);
?>
<div class="page-head"><div><h1>My expense claims</h1><p>Claims you made. You can change one, or withdraw it, while it waits or after a question; another admin approves and pays it.</p></div>
  <div class="actions"><a class="btn accent" href="/admin/expenses/new"><?= icon('plus') ?> Make a claim</a><?php if ($can_handle): ?> <a class="btn ghost" href="/admin/expenses">All claims</a><?php endif ?></div></div>
<div class="panel">
  <div class="table-wrap">
    <table class="data">
      <caption class="sr-only">Your expense claims</caption>
      <thead><tr><th scope="col">Claim</th><th scope="col" class="num">Total</th><th scope="col">Sent</th><th scope="col">Status</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="4" class="empty-row">You have not made a claim yet.</td></tr><?php endif ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="title-cell"><a href="/admin/expenses/mine/<?= (int) $r['id'] ?>"><?= e($r['title']) ?></a><?= $r['chapter_name'] !== null ? '<br><span class="muted">' . e($r['chapter_name']) . '</span>' : '' ?></td>
          <td class="num tabular"><?= e(money((int) $r['total_minor'], (string) $r['currency'])) ?></td>
          <td class="tabular"><?= e(fmt_date((string) $r['created_at'])) ?></td>
          <td><?= workflow_badge((string) $r['status'], EXPENSE_STATUSES, $classes) ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
</div>
