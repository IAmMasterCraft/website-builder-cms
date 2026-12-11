<?php /** @var array $claim @var array $items @var array $files @var ?array $bank @var bool $editable @var array $history @var array $values @var array $errors @var array $chapters @var array $user */
$c = $claim;
?>
<p><a href="/account/expenses"><?= icon('chevron-left') ?> Expense claims</a></p>
<section class="dash-card expense-flow" aria-labelledby="exp-status">
  <div class="dash-card-head"><h2 id="exp-status"><?= e($c['title']) ?></h2><?= workflow_badge((string) $c['status'], EXPENSE_STATUSES, expense_badge_classes(false)) ?></div>
  <?php if ((string) $c['admin_note'] !== ''): ?>
    <div class="notice <?= in_array($c['status'], ['queried', 'declined'], true) ? 'warn' : 'info' ?>"><p><strong><?= $c['status'] === 'queried' ? 'Our question:' : 'A note from us:' ?></strong></p><p class="message-body"><?= nl2br(e((string) $c['admin_note']), false) ?></p></div>
  <?php endif ?>
  <p><?= match ((string) $c['status']) {
      'submitted' => 'We have your claim. You can still change it below, or withdraw it, until it is approved.',
      'queried' => 'Please answer our question in the form below and send the claim back.',
      'approved' => 'Your claim was approved. We will pay it and let you know.',
      'paid' => 'Paid on ' . e(report_date((string) $c['paid_on'])) . ', reference ' . e((string) $c['payment_reference']) . '.',
      'declined' => 'This claim was declined.',
      default => 'You withdrew this claim.',
  } ?></p>
  <dl class="facts">
    <?php if (feature_on('branches')): ?><dt><?= e(chapter_word(false)) ?></dt><dd><?= e($c['chapter_name'] ?? 'None (the whole organisation)') ?></dd><?php endif ?>
    <dt>Sent</dt><dd><?= e(fmt_date((string) $c['created_at'])) ?></dd>
  </dl>
  <?php if ((string) $c['details'] !== ''): ?><p class="message-body"><?= nl2br(e((string) $c['details']), false) ?></p><?php endif ?>
  <?= view('partials/expense_lines_table', ['claim' => $c, 'items' => $items]) ?>
  <h3 class="h3">Receipts</h3>
  <?= view('partials/attachments_list', ['files' => $files, 'empty' => 'No receipts attached.']) ?>
  <h3 class="h3">Bank details</h3>
  <?= view('partials/expense_bank', ['bank' => $bank, 'claim' => $c]) ?>
  <?php if ($history): ?>
    <h3 class="h3">History</h3>
    <?= view('partials/expense_history', ['history' => $history]) ?>
  <?php endif ?>
</section>

<?php if ($editable): ?>
  <section class="dash-card" id="claim-form" aria-labelledby="exp-edit">
    <div class="dash-card-head"><h2 id="exp-edit"><?= $c['status'] === 'queried' ? 'Answer and send back' : 'Change the claim' ?></h2></div>
    <?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?> Please fix the highlighted fields. If you chose receipts, choose them again.</div><?php endif ?>
    <form class="form" method="post" action="/account/expenses/<?= (int) $c['id'] ?>" enctype="multipart/form-data" novalidate>
      <?= csrf_field() ?>
      <?php if ($c['status'] === 'queried'): ?>
        <?= view('partials/ffield', ['name' => 'answer', 'label' => 'Your answer', 'type' => 'textarea', 'required' => true, 'extra' => ' maxlength="' . WORKFLOW_NOTE_MAX . '"', 'hint' => 'Answer the question above. Change the claim below too if needed (bank details go in their own fields, not here).', 'values' => array_map(static fn ($x) => is_scalar($x) ? (string) $x : '', $values), 'errors' => $errors]) ?>
      <?php endif ?>
      <?= view('account/_expense_fields', ['values' => $values, 'errors' => $errors, 'chapters' => $chapters, 'files' => $files, 'fixed_chapter' => $user['role'] === 'member', 'currency' => (string) $c['currency']]) ?>
      <p class="btn-row"><button class="btn accent" type="submit"><?= icon('check') ?> <?= $c['status'] === 'queried' ? 'Send my answer and the claim' : 'Save changes' ?></button></p>
    </form>
  </section>
  <section class="dash-card" aria-labelledby="exp-withdraw">
    <div class="dash-card-head"><h2 id="exp-withdraw">Withdraw the claim</h2></div>
    <form method="post" action="/account/expenses/<?= (int) $c['id'] ?>/withdraw" data-confirm="Withdraw this claim? It will not be paid, and its bank details are removed.">
      <?= csrf_field() ?>
      <p class="muted">If you no longer want this paid. The claim stays in your list as withdrawn and its bank details are removed.</p>
      <button class="btn ghost small" type="submit"><?= icon('close') ?> Withdraw the claim</button>
    </form>
  </section>
  <script type="module" src="<?= e(asset('assets/js/expense-lines.js')) ?>"></script>
<?php endif ?>
