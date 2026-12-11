<?php /** @var array $rows @var int $total @var int $page @var int $per @var array $filters @var array $counts @var bool $scoped @var array $chapters */
$pages = (int) ceil($total / $per);
$classes = proposal_badge_classes(true);
$keep = array_filter(['chapter' => $filters['chapter'] !== '0' ? $filters['chapter'] : '', 'from' => $filters['from'], 'q' => $filters['q']], static fn (string $v): bool => $v !== '');
$tabs = ['open' => ['Open', $counts['submitted'] + $counts['under_review'] + $counts['more_info']]];
foreach (PROPOSAL_STATUSES as $k => $label) {
    $tabs[$k] = [$k === 'submitted' ? 'New' : $label, $counts[$k]];
}
$tabs['all'] = ['All', array_sum($counts)];
$query = $keep + ($filters['status'] !== 'open' ? ['status' => $filters['status']] : []);
?>
<div class="page-head"><div><h1>Proposals</h1><p>Project proposals from members and groups<?= $scoped ? ' in your ' . e(chapter_word(true, true)) : '' ?>. Open one to read it and its files, change its status with a note to the proposer, or make a draft project from it.</p></div>
  <div class="actions"><a class="btn ghost" href="<?= e(url_with('/admin/proposals.csv', $query, [])) ?>"><?= icon('download') ?> Export CSV</a></div></div>
<div class="panel">
  <?= tabs_html('/admin/proposals', 'status', $filters['status'], $tabs, $keep) ?>
  <form class="toolbar" method="get" action="/admin/proposals" role="search">
    <?php if ($filters['status'] !== 'open'): ?><input type="hidden" name="status" value="<?= e($filters['status']) ?>"><?php endif ?>
    <label for="pq" class="sr-only">Search proposals</label>
    <input type="search" id="pq" name="q" value="<?= e($filters['q']) ?>" placeholder="Title, name or email" maxlength="100">
    <label for="pf" class="sr-only">Sent by</label>
    <select id="pf" name="from"><option value="">Members and groups</option><option value="member"<?= $filters['from'] === 'member' ? ' selected' : '' ?>>Members</option><option value="group"<?= $filters['from'] === 'group' ? ' selected' : '' ?>>Groups</option></select>
    <?php if ($chapters): ?>
      <label for="pc" class="sr-only"><?= e(chapter_word(false)) ?></label>
      <select id="pc" name="chapter"><option value=""><?= $scoped ? 'All your ' : 'All ' ?><?= e(chapter_word(true, true)) ?></option><?php foreach ($chapters as $cv => $cl): ?><option value="<?= e((string) $cv) ?>"<?= $filters['chapter'] === (string) $cv ? ' selected' : '' ?>><?= e($cl) ?></option><?php endforeach ?></select>
    <?php endif ?>
    <button class="btn small ghost" type="submit">Filter</button>
    <?php if ($keep): ?><a class="btn small ghost" href="<?= e(url_with('/admin/proposals', $filters['status'] !== 'open' ? ['status' => $filters['status']] : [], [])) ?>">Clear</a><?php endif ?>
  </form>
  <div class="table-wrap">
    <table class="data">
      <caption class="sr-only">Project proposals</caption>
      <thead><tr><th scope="col">Proposal</th><th scope="col">From</th><?php if ($chapters): ?><th scope="col"><?= e(chapter_word(false)) ?></th><?php endif ?><th scope="col">Status</th><th scope="col">Sent</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="<?= $chapters ? 5 : 4 ?>" class="empty-row">No proposals here.</td></tr><?php endif ?>
      <?php foreach ($rows as $x): ?>
        <tr>
          <td class="title-cell"><a href="/admin/proposals/<?= (int) $x['id'] ?>"><?= e($x['title']) ?></a><?php if ($x['cost_minor'] !== null): ?><br><span class="muted tabular"><?= e(money((int) $x['cost_minor'], (string) $x['currency'])) ?></span><?php endif ?></td>
          <td><?= e(proposal_proposer($x)) ?><br><span class="muted"><?= $x['proposer_role'] === 'group' ? 'Group' : 'Member' ?></span></td>
          <?php if ($chapters): ?><td><?= e($x['chapter_name'] ?? '—') ?></td><?php endif ?>
          <td><?= workflow_badge((string) $x['status'], PROPOSAL_STATUSES, $classes) ?></td>
          <td class="tabular"><time datetime="<?= e(iso_date((string) $x['created_at'])) ?>"><?= e(fmt_date((string) $x['created_at'])) ?></time></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <div class="pager">
    <?= meta_html([e(pluralise($total, 'proposal')), $pages > 1 ? 'page ' . $page . ' of ' . $pages : ''], 'meta-inline tabular') ?>
    <span class="btn-row">
      <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(url_with('/admin/proposals', $query, ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
      <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(url_with('/admin/proposals', $query, ['page' => $page + 1])) ?>">Next</a><?php endif ?>
    </span>
  </div>
</div>
