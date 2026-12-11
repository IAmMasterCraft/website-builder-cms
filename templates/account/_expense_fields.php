<?php /**
 * The expense claim form's fields (member account and admin).
 * @var array $values @var array $errors @var array $chapters [options, required, fixed] @var list<array> $files
 * @var bool $fixed_chapter the chapter is the Officer's own, shown as text @var string $currency the currency the amounts are read in (null: the chosen chapter's)
 */
$fv = ['values' => array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $values), 'errors' => $errors];
[$chapterOptions, $chapterRequired, $chapterFixed] = $chapters;
$v = static fn (string $k): string => is_scalar($values[$k] ?? null) ? (string) $values[$k] : '';
$rows = [];
foreach (is_array($values['items'] ?? null) ? $values['items'] : [] as $r) {
    if (is_array($r)) {
        $rows[] = ['description' => is_string($r['description'] ?? null) ? $r['description'] : '', 'unit' => is_string($r['unit'] ?? null) ? $r['unit'] : '', 'qty' => is_string($r['qty'] ?? null) ? $r['qty'] : ''];
    }
}
$rows = array_values(array_filter($rows, static fn (array $r): bool => implode('', $r) !== ''));
$blank = ['description' => '', 'unit' => '', 'qty' => ''];
// The filled lines plus one spare (at least three, at most the limit); "Add a line" adds more.
$want = min(EXPENSE_MAX_LINES, max(3, count($rows) + 1));
while (count($rows) < $want) {
    $rows[] = $blank;
}
$itemsErr = $errors['items'] ?? null;
$cur = $currency ?? null;
?>
<?= view('partials/ffield', ['name' => 'title', 'label' => 'What was the work?', 'required' => true, 'extra' => ' maxlength="200"', 'hint' => 'In a line, for example “Venue and refreshments for the March training day”.'] + $fv) ?>
<?= view('partials/ffield', ['name' => 'details', 'label' => 'Details', 'type' => 'textarea', 'extra' => ' maxlength="2000"', 'hint' => 'Anything that helps us check the claim: who asked for the work, dates, places.'] + $fv) ?>
<?php if (!empty($fixed_chapter)): ?>
  <p class="field"><span class="label-text"><?= e(chapter_word(false)) ?></span><br><?= $chapterFixed !== null ? e((string) (reset($chapterOptions) ?: '')) : 'None (the whole organisation)' ?> <span class="muted">(your own <?= e(chapter_word(false, true)) ?>)</span></p>
<?php elseif ($chapterOptions !== []): ?>
  <div class="field"><label for="exp-chapter"><?= e(chapter_word(false)) ?></label>
    <select id="exp-chapter" name="chapter_id" aria-describedby="exp-chapter-hint<?= isset($errors['chapter_id']) ? ' exp-chapter-err' : '' ?>"<?= isset($errors['chapter_id']) ? ' aria-invalid="true"' : '' ?><?= $chapterRequired ? ' required' : '' ?>><?php if ($chapterRequired): ?><option value="">Choose…</option><?php endif ?><?php foreach ($chapterOptions as $k => $l): ?><option value="<?= e((string) $k) ?>"<?= $v('chapter_id') === (string) $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
    <p class="hint" id="exp-chapter-hint">The <?= e(chapter_word(false, true)) ?> the work was for. Its admins handle the claim, and the amounts are in its currency.</p>
    <?php if (isset($errors['chapter_id'])): ?><p class="error" id="exp-chapter-err"><?= e($errors['chapter_id']) ?></p><?php endif ?></div>
<?php endif ?>

<fieldset class="field expense-lines-set" id="exp-lines" aria-describedby="exp-lines-hint<?= $itemsErr ? ' exp-lines-err' : '' ?>">
  <legend>What you paid for</legend>
  <p class="hint" id="exp-lines-hint">One line for each thing: a description, the cost of one<?= $cur !== null ? ' in ' . e($cur) : ' (in the currency of the ' . e(chapter_word(false, true)) . ')' ?> and how many. We add up the totals when you send the claim. Leave spare lines empty.</p>
  <?php if ($itemsErr): ?><p class="error" id="exp-lines-err"><?= e($itemsErr) ?></p><?php endif ?>
  <ol class="expense-lines" data-expense-lines data-max="<?= EXPENSE_MAX_LINES ?>">
    <?php foreach ($rows as $i => $r): $n = $i + 1; ?>
      <li class="expense-line">
        <div class="field exp-desc"><label for="exp-l<?= $n ?>-d">Line <?= $n ?>: description</label>
          <input type="text" id="exp-l<?= $n ?>-d" name="items[<?= $i ?>][description]" value="<?= e($r['description']) ?>" maxlength="300"></div>
        <div class="field exp-unit"><label for="exp-l<?= $n ?>-u">Cost of one<?= $cur !== null ? ' (' . e($cur) . ')' : '' ?></label>
          <input type="text" id="exp-l<?= $n ?>-u" name="items[<?= $i ?>][unit]" value="<?= e($r['unit']) ?>" inputmode="decimal" maxlength="20" autocomplete="off"></div>
        <div class="field exp-qty"><label for="exp-l<?= $n ?>-q">How many</label>
          <input type="text" id="exp-l<?= $n ?>-q" name="items[<?= $i ?>][qty]" value="<?= e($r['qty']) ?>" inputmode="decimal" maxlength="10" placeholder="1" autocomplete="off"></div>
      </li>
    <?php endforeach ?>
  </ol>
  <p><button class="btn small ghost" type="button" data-add-line hidden><?= icon('plus') ?> Add a line</button></p>
</fieldset>

<?= view('partials/attachments_input', ['files' => $files ?? [], 'error' => $errors['files'] ?? null, 'prefix' => 'exp-att', 'context' => 'expense']) ?>

<fieldset class="field expense-bank" id="exp-bank">
  <legend>Bank details to pay into</legend>
  <p class="hint">Kept on this claim only: you and the admins who handle expense claims can see them. They are removed when the claim is declined or withdrawn, and <?= e(pluralise(expense_settings()['blank_days'], 'day')) ?> after it is paid.<?= !isset($values['bank_account_name']) && $errors ? ' For your safety, please enter them again.' : '' ?></p>
  <?= view('partials/ffield', ['name' => 'bank_account_name', 'label' => 'Name on the account', 'required' => true, 'auto' => 'off', 'extra' => ' maxlength="120"'] + $fv) ?>
  <?= view('partials/ffield', ['name' => 'bank_name', 'label' => 'Bank', 'auto' => 'off', 'extra' => ' maxlength="120"'] + $fv) ?>
  <?= view('partials/ffield', ['name' => 'bank_account_number', 'label' => 'Account number', 'auto' => 'off', 'extra' => ' maxlength="40" inputmode="text" spellcheck="false"'] + $fv) ?>
  <?= view('partials/ffield', ['name' => 'bank_other', 'label' => 'Other payment details', 'type' => 'textarea', 'auto' => 'off', 'extra' => ' maxlength="500"', 'hint' => 'For example a sort code, IBAN and BIC, or mobile money number. Give these if you have no bank and account number above.'] + $fv) ?>
</fieldset>
