<?php /** @var array $values @var array $errors @var array $submitter @var ?string $currency */ ?>
<p class="lede">Tell us about the project. Fields marked optional can be left empty. You can change the proposal until an administrator starts reviewing it, and again if they ask you for more information.</p>
<section class="dash-card" id="proposal-form" aria-labelledby="prop-new">
  <div class="dash-card-head"><h2 id="prop-new">Your proposal</h2></div>
  <?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?> Please fix the highlighted fields. If you chose files, choose them again.</div><?php endif ?>
  <form class="form" method="post" action="/account/proposals" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <?= view('account/_proposal_fields', ['values' => $values, 'errors' => $errors, 'files' => [], 'currency' => $currency, 'is_group' => $submitter['kind'] === 'group']) ?>
    <p class="btn-row"><button class="btn accent" type="submit"><?= icon('send') ?> Send my proposal</button> <a class="btn ghost" href="/account/proposals">Cancel</a></p>
  </form>
</section>
