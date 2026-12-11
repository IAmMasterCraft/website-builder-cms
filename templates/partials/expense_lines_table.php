<?php /** H6: a claim's lines with the totals computed on the server. @var array $claim @var list<array> $items @var bool $admin (admin table style) */
$cur = (string) $claim['currency'];
$admin ??= false;
?>
<div class="<?= $admin ? 'table-wrap' : 'table-card' ?>"><table class="<?= $admin ? 'data' : 'simple-table stack' ?> expense-lines-table">
  <caption class="sr-only">Lines of the claim, in <?= e($cur) ?></caption>
  <thead><tr><th scope="col">What</th><th scope="col" class="num">Cost of one</th><th scope="col" class="num">How many</th><th scope="col" class="num">Total</th></tr></thead>
  <tbody>
  <?php foreach ($items as $i): ?>
    <tr>
      <td><?= e((string) $i['description']) ?></td>
      <td class="num tabular" data-label="Cost of one"><?= e(money((int) $i['unit_minor'], $cur)) ?></td>
      <td class="num tabular" data-label="How many"><?= e(expense_quantity_text((string) $i['quantity'])) ?></td>
      <td class="num tabular" data-label="Total"><?= e(money((int) $i['total_minor'], $cur)) ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
  <tfoot><tr><th scope="row" colspan="3">Claim total (<?= e($cur) ?>)</th><td class="num tabular" data-label="Claim total"><strong><?= e(money((int) $claim['total_minor'], $cur)) ?></strong></td></tr></tfoot>
</table></div>
