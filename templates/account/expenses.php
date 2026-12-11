<?php /** @var bool $can_claim @var array $claims */
$classes = expense_badge_classes(false);
?>
<?php if ($can_claim): ?>
  <p class="lede">Claim back what you spent on work for the organisation: list what you paid for, attach the receipts and give the bank details to pay into. An administrator checks the claim, may ask you a question, and pays it.</p>
  <p class="btn-row"><a class="btn accent" href="/account/expenses/new"><?= icon('plus') ?> Make a claim</a></p>
<?php endif ?>
<section class="dash-card" aria-labelledby="exp-mine">
  <div class="dash-card-head"><h2 id="exp-mine">My claims</h2></div>
  <?php if (!$claims): ?>
    <p class="muted">You have not made a claim yet.</p>
  <?php else: ?>
    <div class="table-card"><table class="simple-table stack">
      <caption class="sr-only">Your expense claims</caption>
      <thead><tr><th scope="col">Claim</th><th scope="col" class="num">Total</th><th scope="col">Sent</th><th scope="col">Status</th></tr></thead>
      <tbody>
      <?php foreach ($claims as $c): ?>
        <tr>
          <td><a href="/account/expenses/<?= (int) $c['id'] ?>"><strong><?= e($c['title']) ?></strong></a></td>
          <td class="num tabular" data-label="Total"><?= e(money((int) $c['total_minor'], (string) $c['currency'])) ?></td>
          <td data-label="Sent"><time datetime="<?= e(iso_date((string) $c['created_at'])) ?>"><?= e(fmt_date((string) $c['created_at'])) ?></time></td>
          <td data-label="Status"><?= workflow_badge((string) $c['status'], EXPENSE_STATUSES, $classes) ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
  <?php endif ?>
</section>
