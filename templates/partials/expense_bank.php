<?php /** H6: the bank details of a claim, for the claimant and the admins who handle it. @var ?array $bank @var array $claim */ ?>
<?php if ($bank !== null): ?>
  <dl class="facts bank-facts">
    <dt>Name on the account</dt><dd><?= e($bank['account_name']) ?></dd>
    <?php if ($bank['bank_name'] !== ''): ?><dt>Bank</dt><dd><?= e($bank['bank_name']) ?></dd><?php endif ?>
    <?php if ($bank['account_number'] !== ''): ?><dt>Account number</dt><dd class="tabular"><?= e($bank['account_number']) ?></dd><?php endif ?>
    <?php if ($bank['other'] !== ''): ?><dt>Other details</dt><dd class="message-body"><?= nl2br(e($bank['other']), false) ?></dd><?php endif ?>
  </dl>
<?php else: ?>
  <p class="muted">The bank details were removed<?= $claim['bank_blanked_at'] !== null ? ' on ' . e(fmt_date((string) $claim['bank_blanked_at'])) : '' ?><?= match ((string) $claim['status']) { 'paid' => ' after the claim was paid', 'declined' => ' when the claim was declined', 'withdrawn' => ' when the claim was withdrawn', default => '' } ?>.</p>
<?php endif ?>
