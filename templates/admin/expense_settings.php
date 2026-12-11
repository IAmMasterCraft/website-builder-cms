<?php /** @var array $values @var array $errors @var int $retention_years */ ?>
<div class="page-head"><div><h1>Expense settings</h1><p>Who may claim expenses, and how long bank details are kept.</p></div></div>
<form class="panel settings-form" method="post" action="/admin/settings/expenses" novalidate>
  <?= csrf_field() ?>
  <div class="panel-body fields">
    <?= field_html('partners', 'Partners can claim expenses', 'checkbox', (string) ($values['partners'] ?? '0'), null, ['prefix' => 'es', 'hint' => 'Group accounts can then make claims from their account, for work you asked them to do. Officers and admins can always claim.']) ?>
    <?= field_html('blank_days', 'Days before bank details are removed from a paid claim', 'number', (string) ($values['blank_days'] ?? '90'), $errors['blank_days'] ?? null, ['prefix' => 'es', 'min' => 0, 'max' => 365, 'hint' => 'Counted from the payment date (0 to 365; 0 removes them the night after payment). Declined and withdrawn claims lose their bank details at once.']) ?>
    <p class="hint">Paid claims themselves are kept as accounting records for <?= e(pluralise($retention_years, 'year')) ?>, the period set in <a href="/admin/settings/payments">Payment settings</a>.</p>
    <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save settings</button></div>
  </div>
</form>
