<?php /** @var string $from @var string $to @var array $r @var array $ytd @var array $dash */
// G9: one total per currency (never added together); a currency column appears when there is more than one.
$multi = count(array_unique(array_merge(array_keys($r['totals']), array_keys($ytd), array_keys($dash['month']), array_column($r['items'], 'currency')))) > 1;
$curCell = static fn (string $code): string => $multi ? '<td>' . e($code) . '</td>' : '';
$curHead = $multi ? '<th scope="col">Currency</th>' : '';
?>
<div class="pay-admin">
<div class="page-head"><div><h1>Payment reports</h1><p>Confirmed payments (reversals subtracted) by date paid.</p></div>
  <div class="actions"><a class="btn ghost" href="/admin/payments/reports.csv?from=<?= e($from) ?>&amp;to=<?= e($to) ?>"><?= icon('download') ?> Export CSV</a></div></div>
<form class="toolbar panel panel-body" method="get" action="/admin/payments/reports">
  <label for="rp-from">From</label><input type="date" id="rp-from" name="from" value="<?= e($from) ?>">
  <label for="rp-to">To</label><input type="date" id="rp-to" name="to" value="<?= e($to) ?>">
  <button class="btn small ghost" type="submit">Show</button>
</form>
<dl class="pay-stats">
  <div><dt>Total <?= e((new DateTimeImmutable($from))->format('j M Y')) ?> – <?= e((new DateTimeImmutable($to))->format('j M Y')) ?></dt><dd class="tabular"><?= money_totals_html($r['totals']) ?></dd></div>
  <div><dt>Year to date</dt><dd class="tabular"><?= money_totals_html($ytd) ?></dd></div>
  <div><dt>Collected this month</dt><dd class="tabular"><?= money_totals_html($dash['month']) ?></dd></div>
  <div><dt>Waiting for review</dt><dd class="tabular"><?= (int) $dash['pending'] ?></dd></div>
</dl>
<div class="dash-grid">
  <section class="panel"><div class="panel-head"><h2>By item</h2></div><div class="table-wrap"><table class="data"><caption class="sr-only">Totals by item</caption>
    <thead><tr><th scope="col">Item</th><?= $curHead ?><th scope="col">Payments</th><th scope="col">Total</th></tr></thead><tbody>
    <?php if (!$r['items']): ?><tr><td colspan="<?= $multi ? 4 : 3 ?>" class="empty-row">No payments in this period.</td></tr><?php endif ?>
    <?php foreach ($r['items'] as $i): ?><tr><td><?= $i['item_id'] !== null ? '<a href="/admin/payments/items/' . (int) $i['item_id'] . '">' . e($i['name']) . '</a>' : e($i['name']) ?></td><?= $curCell($i['currency']) ?><td class="tabular"><?= (int) $i['n'] ?></td><td class="tabular"><?= e(money((int) $i['total'], $i['currency'])) ?></td></tr><?php endforeach ?>
  </tbody></table></div></section>
  <div>
    <section class="panel"><div class="panel-head"><h2>By month</h2></div><div class="table-wrap"><table class="data"><caption class="sr-only">Totals by month</caption>
      <thead><tr><th scope="col">Month</th><?= $curHead ?><th scope="col">Payments</th><th scope="col">Total</th></tr></thead><tbody>
      <?php foreach ($r['months'] as $m): ?><tr><td><?= e((new DateTimeImmutable($m['ym'] . '-01'))->format('F Y')) ?></td><?= $curCell((string) $m['currency']) ?><td class="tabular"><?= (int) $m['n'] ?></td><td class="tabular"><?= e(money((int) $m['total'], (string) $m['currency'])) ?></td></tr><?php endforeach ?>
    </tbody></table></div></section>
    <section class="panel"><div class="panel-head"><h2>By method</h2></div><div class="table-wrap"><table class="data"><caption class="sr-only">Totals by method</caption>
      <thead><tr><th scope="col">Method</th><?= $curHead ?><th scope="col">Payments</th><th scope="col">Total</th></tr></thead><tbody>
      <?php foreach ($r['methods'] as $m): ?><tr><td><?= e(PAYMENT_METHODS[$m['method']] ?? (string) $m['method']) ?></td><?= $curCell((string) $m['currency']) ?><td class="tabular"><?= (int) $m['n'] ?></td><td class="tabular"><?= e(money((int) $m['total'], (string) $m['currency'])) ?></td></tr><?php endforeach ?>
    </tbody></table></div></section>
    <?php if ($dash['outstanding']): ?><section class="panel"><div class="panel-head"><h2>Most outstanding</h2></div><ul class="activity"><?php foreach ($dash['outstanding'] as $o): ?><li><a href="/admin/payments/items/<?= (int) $o['id'] ?>"><?= e($o['name']) ?></a><span class="tabular"><?= e(money((int) $o['outstanding_minor'], (string) $o['currency'])) ?></span></li><?php endforeach ?></ul></section><?php endif ?>
  </div>
</div>
</div>
