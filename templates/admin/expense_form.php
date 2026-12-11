<?php /** @var ?array $claim @var array $items @var array $files @var ?array $bank @var bool $editable @var array $values @var array $errors @var array $chapters @var array $history */
$c = $claim;
?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/expenses/mine">My expense claims</a> /</p><h1><?= $c ? e($c['title']) : 'Make an expense claim' ?></h1>
    <?php if ($c): ?><p><?= workflow_badge((string) $c['status'], EXPENSE_STATUSES, expense_badge_classes(true)) ?> <span class="muted tabular"><?= e(money((int) $c['total_minor'], (string) $c['currency'])) ?></span></p><?php endif ?></div>
</div>
<?php if ($c && (string) $c['admin_note'] !== ''): ?><div class="notice <?= in_array($c['status'], ['queried', 'declined'], true) ? 'warn' : 'info' ?>"><p><strong><?= $c['status'] === 'queried' ? 'Question from the admin who checked it:' : 'Note from the admin who handled it:' ?></strong> <?= nl2br(e((string) $c['admin_note']), false) ?></p></div><?php endif ?>
<?php if ($c && $c['status'] === 'paid'): ?><p class="notice info">Paid on <?= e(report_date((string) $c['paid_on'])) ?>, reference <?= e((string) $c['payment_reference']) ?>.</p><?php endif ?>
<div class="form-layout">
  <div>
    <?php if ($c): ?>
      <section class="panel"><div class="panel-head"><h2>Claim</h2></div><div class="panel-body">
        <?= view('partials/expense_lines_table', ['claim' => $c, 'items' => $items, 'admin' => true]) ?>
        <h3 class="h3">Receipts</h3>
        <?= view('partials/attachments_list', ['files' => $files, 'empty' => 'No receipts attached.']) ?>
        <h3 class="h3">Bank details</h3>
        <?= view('partials/expense_bank', ['bank' => $bank, 'claim' => $c]) ?>
      </div></section>
    <?php endif ?>
    <?php if ($editable): ?>
      <form class="panel" method="post" action="<?= $c ? '/admin/expenses/mine/' . (int) $c['id'] : '/admin/expenses/new' ?>" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <div class="panel-head"><h2><?= $c ? ($c['status'] === 'queried' ? 'Answer and send back' : 'Change the claim') : 'The claim' ?></h2></div>
        <div class="panel-body fields">
          <?php if ($errors): ?><p class="error" role="alert">Please fix the highlighted fields. If you chose receipts, choose them again.</p><?php endif ?>
          <?php if ($c && $c['status'] === 'queried'): ?>
            <?= view('partials/ffield', ['name' => 'answer', 'label' => 'Your answer', 'type' => 'textarea', 'required' => true, 'extra' => ' maxlength="' . WORKFLOW_NOTE_MAX . '"', 'hint' => 'Answer the question above. Bank details go in their own fields, not here.', 'values' => array_map(static fn ($x) => is_scalar($x) ? (string) $x : '', $values), 'errors' => $errors]) ?>
          <?php endif ?>
          <?= view('account/_expense_fields', ['values' => $values, 'errors' => $errors, 'chapters' => $chapters, 'files' => $files, 'currency' => $c ? (string) $c['currency'] : ($chapters[0] === [] ? site_currency() : null)]) ?>
          <div class="form-actions"><button class="btn accent" type="submit"><?= icon($c ? 'check' : 'send') ?> <?= $c ? ($c['status'] === 'queried' ? 'Send my answer and the claim' : 'Save changes') : 'Send the claim' ?></button><a class="btn ghost" href="/admin/expenses/mine">Cancel</a></div>
        </div>
      </form>
      <?php if ($c): ?>
        <form class="panel panel-body" method="post" action="/admin/expenses/mine/<?= (int) $c['id'] ?>/withdraw" data-confirm="Withdraw this claim? It will not be paid, and its bank details are removed.">
          <?= csrf_field() ?>
          <h2>Withdraw</h2>
          <p class="muted">If you no longer want this paid. Its bank details are removed.</p>
          <button class="btn danger-ghost small" type="submit"><?= icon('close') ?> Withdraw the claim</button>
        </form>
      <?php endif ?>
      <script type="module" src="<?= e(asset('assets/js/expense-lines.js')) ?>"></script>
    <?php endif ?>
  </div>
  <?php if ($history): ?>
    <div class="side"><section class="panel"><div class="panel-head"><h2>History</h2></div><div class="panel-body">
      <?= view('partials/expense_history', ['history' => $history]) ?>
    </div></section></div>
  <?php endif ?>
</div>
