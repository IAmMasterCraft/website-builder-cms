<?php /** @var array $c @var array $items @var array $files @var ?array $bank @var array $history @var list<string> $moves @var array $values @var array $errors @var bool $own @var ?string $delete_problem */
$classes = expense_badge_classes(true);
$choice = (string) ($values['status'] ?? '');
$moveLabels = ['queried' => 'Ask the claimant a question', 'approved' => 'Approve', 'paid' => 'Mark as paid', 'declined' => 'Decline'];
$kinds = ['officer' => 'Officer', 'staff' => 'Admin', 'group' => 'Partner group'];
$today = (new DateTimeImmutable('now', site_tz()))->format('Y-m-d');
?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/expenses">Expense claims</a> /</p><h1><?= e($c['title']) ?></h1>
    <p><?= workflow_badge((string) $c['status'], EXPENSE_STATUSES, $classes) ?> <span class="muted tabular"><?= e(money((int) $c['total_minor'], (string) $c['currency'])) ?></span></p></div>
  <?php if ($own): ?><div class="actions"><a class="btn ghost" href="/admin/expenses/mine/<?= (int) $c['id'] ?>"><?= icon('pen') ?> Open my claim</a></div><?php endif ?>
</div>
<div class="booking-layout">
  <div class="thread">
    <section class="panel" aria-labelledby="ex-details"><div class="panel-head"><h2 id="ex-details">Claim</h2></div><div class="panel-body expense-flow">
      <dl class="booking-facts">
        <dt>Claimant</dt><dd><?= e($c['claimant_name'] !== '' ? $c['claimant_name'] : 'Former account') ?> <span class="badge members"><?= e($kinds[$c['claimant_kind']] ?? $c['claimant_kind']) ?></span><?= $c['user_id'] === null ? ' <span class="muted">(account deleted)</span>' : '' ?></dd>
        <?php if (feature_on('branches')): ?><dt><?= e(chapter_word(false)) ?></dt><dd><?= e($c['chapter_name'] ?? 'Whole organisation') ?></dd><?php endif ?>
        <dt>Sent</dt><dd><time datetime="<?= e(iso_date((string) $c['created_at'])) ?>"><?= e(fmt_datetime((string) $c['created_at'])) ?></time></dd>
        <?php if ($c['approved_at'] !== null): ?><dt>Approved</dt><dd><?= e(fmt_date((string) $c['approved_at'])) ?><?= $c['approved_by_name'] !== null ? ', ' . e($c['approved_by_name']) : '' ?></dd><?php endif ?>
        <?php if ($c['status'] === 'paid'): ?><dt>Paid</dt><dd><?= e(report_date((string) $c['paid_on'])) ?>, reference <?= e((string) $c['payment_reference']) ?><?= $c['paid_by_name'] !== null ? ' (' . e($c['paid_by_name']) . ')' : '' ?></dd><?php endif ?>
      </dl>
      <?php if ((string) $c['details'] !== ''): ?><p class="message-body"><?= nl2br(e((string) $c['details']), false) ?></p><?php endif ?>
      <?= view('partials/expense_lines_table', ['claim' => $c, 'items' => $items, 'admin' => true]) ?>
      <h3 class="h3">Receipts</h3>
      <?= view('partials/attachments_list', ['files' => $files, 'empty' => 'No receipts attached.']) ?>
    </div></section>
    <section class="panel" aria-labelledby="ex-bank"><div class="panel-head"><h2 id="ex-bank">Bank details</h2></div><div class="panel-body expense-flow">
      <?= view('partials/expense_bank', ['bank' => $bank, 'claim' => $c]) ?>
      <?php if ($bank !== null): ?><p class="hint">Only the claimant and admins who handle this claim see these. Do not copy them into notes or emails. They are removed <?= $c['status'] === 'paid' ? e(pluralise(expense_settings()['blank_days'], 'day')) . ' after the payment date' : 'automatically after payment, or at once if the claim is declined or withdrawn' ?>.</p><?php endif ?>
    </div></section>
    <section class="panel" aria-labelledby="ex-history"><div class="panel-head"><h2 id="ex-history">History</h2></div><div class="panel-body">
      <?= view('partials/expense_history', ['history' => $history, 'admin' => true]) ?>
    </div></section>
  </div>
  <div class="booking-actions">
    <?php if ($moves && $own): ?>
      <p class="panel panel-body muted" id="decide">You made this claim, so another admin checks, approves and pays it.</p>
    <?php elseif ($moves): ?>
      <form class="panel" id="decide" method="post" action="/admin/expenses/<?= (int) $c['id'] ?>/decide" novalidate>
        <?= csrf_field() ?><input type="hidden" name="seen" value="<?= e((string) ($seen ?? '')) ?>">
        <div class="panel-head"><h2>Decision</h2></div>
        <div class="panel-body fields">
          <?php if ($c['status'] === 'queried'): ?><p class="muted">Waiting for the claimant’s answer. You can still approve or decline the claim.</p><?php endif ?>
          <fieldset class="field"><legend>What next</legend>
            <?php foreach ($moves as $m): ?><label class="check-line"><input type="radio" name="status" value="<?= e($m) ?>"<?= $choice === $m || count($moves) === 1 ? ' checked' : '' ?>> <span><?= e($moveLabels[$m]) ?></span></label><?php endforeach ?>
          </fieldset>
          <?php if (in_array('paid', $moves, true)): ?>
            <?= field_html('paid_on', 'Date paid (for “Mark as paid”)', 'date', (string) ($values['paid_on'] ?? $today), null, ['prefix' => 'ex']) ?>
            <?= field_html('reference', 'Payment reference (for “Mark as paid”)', 'text', (string) ($values['reference'] ?? ''), null, ['prefix' => 'ex', 'max' => 120, 'hint' => 'The bank transfer reference or cheque number, so the payment can be found in the accounts.']) ?>
          <?php endif ?>
          <?= field_html('note', 'Note to the claimant', 'textarea', (string) ($values['note'] ?? ''), $errors['note'] ?? null, ['prefix' => 'ex', 'rows' => 4, 'max' => WORKFLOW_NOTE_MAX, 'hint' => 'Needed to ask a question or to decline: the claimant sees it and gets an email. Leave the bank details out.']) ?>
          <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save</button></div>
        </div>
      </form>
    <?php endif ?>
    <?php if ($delete_problem === null): ?>
      <form class="panel panel-body" method="post" action="/admin/expenses/<?= (int) $c['id'] ?>/delete" data-confirm="Delete this claim with its receipts and history? This cannot be undone.">
        <?= csrf_field() ?>
        <h2>Delete</h2>
        <p class="muted">Removes the claim, its lines, receipts and history.</p>
        <button class="btn danger-ghost small" type="submit"><?= icon('trash') ?> Delete claim</button>
      </form>
    <?php endif ?>
  </div>
</div>
