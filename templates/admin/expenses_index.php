<?php /** @var array $rows @var int $total @var int $page @var int $per @var array $filters @var array $counts @var array $totals @var bool $scoped @var array $chapters @var array $claimants @var array $user */
$pages = (int) ceil($total / $per);
$classes = expense_badge_classes(true);
$keep = array_filter(['chapter' => $filters['chapter'] !== '0' ? $filters['chapter'] : '', 'claimant' => $filters['claimant'] !== '0' ? $filters['claimant'] : '', 'from' => $filters['from'], 'to' => $filters['to'], 'q' => $filters['q']], static fn (string $v): bool => $v !== '');
$tabs = ['open' => ['Open', $counts['submitted'] + $counts['queried'] + $counts['approved']]];
foreach (EXPENSE_STATUSES as $k => $label) {
    $tabs[$k] = [$k === 'submitted' ? 'To check' : ($k === 'approved' ? 'To pay' : $label), $counts[$k]];
}
$tabs['all'] = ['All', array_sum($counts)];
$query = $keep + ($filters['status'] !== 'open' ? ['status' => $filters['status']] : []);
?>
<div class="page-head"><div><h1>Expense claims</h1><p>Claims from Officers<?= expense_settings()['partners'] ? ', admins and partner groups' : ' and admins' ?><?= $scoped ? ' in your ' . e(chapter_word(true, true)) : '' ?>. Check each claim, ask a question if something is unclear, approve it, then mark it paid with the date and reference.</p></div>
  <div class="actions">
    <a class="btn accent" href="/admin/expenses/new"><?= icon('plus') ?> Make a claim</a>
    <a class="btn ghost" href="<?= e(url_with('/admin/expenses.csv', $query, [])) ?>"><?= icon('download') ?> Export CSV</a>
  </div></div>
<div class="stat-grid expense-totals" role="group" aria-label="Totals per currency">
  <div class="stat-card"><span class="label"><?= icon('check') ?>Paid</span><span class="value tabular"><?= money_totals_html($totals['paid']) ?></span></div>
  <div class="stat-card<?= $totals['outstanding'] ? ' attention' : '' ?>"><span class="label"><?= icon('clock') ?>Outstanding</span><span class="value tabular"><?= money_totals_html($totals['outstanding']) ?></span></div>
</div>
<p class="hint">Outstanding: claims waiting to be checked, asked about or approved and not yet paid. Totals follow the filters below (every status). Each currency has its own total: amounts in different currencies are never added together.</p>
<div class="panel">
  <?= tabs_html('/admin/expenses', 'status', $filters['status'], $tabs, $keep) ?>
  <form class="toolbar" method="get" action="/admin/expenses" role="search">
    <?php if ($filters['status'] !== 'open'): ?><input type="hidden" name="status" value="<?= e($filters['status']) ?>"><?php endif ?>
    <label for="eq" class="sr-only">Search claims</label>
    <input type="search" id="eq" name="q" value="<?= e($filters['q']) ?>" placeholder="Work, claimant or reference" maxlength="100">
    <?php if ($claimants): ?>
      <label for="ecl" class="sr-only">Claimant</label>
      <select id="ecl" name="claimant"><option value="">All claimants</option><?php foreach ($claimants as $cv => $cl): ?><option value="<?= e((string) $cv) ?>"<?= $filters['claimant'] === (string) $cv ? ' selected' : '' ?>><?= e($cl) ?></option><?php endforeach ?></select>
    <?php endif ?>
    <?php if ($chapters): ?>
      <label for="ec" class="sr-only"><?= e(chapter_word(false)) ?></label>
      <select id="ec" name="chapter"><option value=""><?= $scoped ? 'All your ' : 'All ' ?><?= e(chapter_word(true, true)) ?></option><?php foreach ($chapters as $cv => $cl): ?><option value="<?= e((string) $cv) ?>"<?= $filters['chapter'] === (string) $cv ? ' selected' : '' ?>><?= e($cl) ?></option><?php endforeach ?></select>
    <?php endif ?>
    <label for="efrom">Sent from</label><input type="date" id="efrom" name="from" value="<?= e($filters['from']) ?>">
    <label for="eto">to</label><input type="date" id="eto" name="to" value="<?= e($filters['to']) ?>">
    <button class="btn small ghost" type="submit">Filter</button>
    <?php if ($keep): ?><a class="btn small ghost" href="<?= e(url_with('/admin/expenses', $filters['status'] !== 'open' ? ['status' => $filters['status']] : [], [])) ?>">Clear</a><?php endif ?>
  </form>
  <div class="table-wrap">
    <table class="data">
      <caption class="sr-only">Expense claims</caption>
      <thead><tr><th scope="col">Claim</th><?php if ($chapters): ?><th scope="col"><?= e(chapter_word(false)) ?></th><?php endif ?><th scope="col" class="num">Total</th><th scope="col">Sent</th><th scope="col">Status</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="<?= $chapters ? 5 : 4 ?>" class="empty-row">No claims here.</td></tr><?php endif ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="title-cell"><a href="/admin/expenses/<?= (int) $r['id'] ?>"><?= e($r['title']) ?></a><br><span class="muted"><?= e($r['claimant_name'] !== '' ? $r['claimant_name'] : 'Former account') ?><?= $r['user_id'] !== null && (int) $r['user_id'] === (int) $user['id'] ? ' (you)' : '' ?></span></td>
          <?php if ($chapters): ?><td><?= e($r['chapter_name'] ?? 'Whole organisation') ?></td><?php endif ?>
          <td class="num tabular"><?= e(money((int) $r['total_minor'], (string) $r['currency'])) ?></td>
          <td class="tabular"><time datetime="<?= e(iso_date((string) $r['created_at'])) ?>"><?= e(fmt_date((string) $r['created_at'])) ?></time></td>
          <td><?= workflow_badge((string) $r['status'], EXPENSE_STATUSES, $classes) ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <div class="pager">
    <?= meta_html([e(pluralise($total, 'claim')), $pages > 1 ? 'page ' . $page . ' of ' . $pages : ''], 'meta-inline tabular') ?>
    <span class="btn-row">
      <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(url_with('/admin/expenses', $query, ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
      <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(url_with('/admin/expenses', $query, ['page' => $page + 1])) ?>">Next</a><?php endif ?>
    </span>
  </div>
</div>
