<?php /** @var array $values @var array $errors @var array $chapters @var array $user */ ?>
<p><a href="/account/expenses"><?= icon('chevron-left') ?> Expense claims</a></p>
<section class="dash-card" id="claim-form" aria-labelledby="exp-new">
  <div class="dash-card-head"><h2 id="exp-new">Make an expense claim</h2></div>
  <?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?> Please fix the highlighted fields. If you chose receipts, choose them again.</div><?php endif ?>
  <form class="form" method="post" action="/account/expenses" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <?= view('account/_expense_fields', ['values' => $values, 'errors' => $errors, 'chapters' => $chapters, 'files' => [], 'fixed_chapter' => $user['role'] === 'member',
        'currency' => $user['role'] === 'member' || $chapters[0] === [] ? chapter_currency($chapters[2]) : null]) ?>
    <p class="btn-row"><button class="btn accent" type="submit"><?= icon('send') ?> Send the claim</button> <a class="btn ghost" href="/account/expenses">Cancel</a></p>
  </form>
</section>
<script type="module" src="<?= e(asset('assets/js/expense-lines.js')) ?>"></script>
