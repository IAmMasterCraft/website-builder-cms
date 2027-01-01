<?php
/** One question in the form editor. @var string $i row key @var int $n its number @var array $q @var array $errors */
$v = static fn (string $k): string => is_scalar($q[$k] ?? null) ? (string) $q[$k] : '';
$type = $v('type') !== '' ? $v('type') : 'text';
$id = 'fq-' . $i;
$err = static fn (string $k): string => isset($errors["$i.$k"]) ? '<p class="error" id="' . e("$id-$k-err") . '">' . e($errors["$i.$k"]) . '</p>' : '';
$aria = static function (string $k, string $hint = '') use ($errors, $i, $id): string {
    $d = trim($hint . (isset($errors["$i.$k"]) ? " $id-$k-err" : ''));
    return ($d !== '' ? ' aria-describedby="' . e($d) . '"' : '') . (isset($errors["$i.$k"]) ? ' aria-invalid="true"' : '');
};
$choice = in_array($type, FORM_CHOICE_TYPES, true);
?>
<fieldset class="fieldset-plain form-q" data-form-row>
  <legend data-form-legend>Question <?= (int) $n ?></legend>
  <input type="hidden" name="q[<?= e($i) ?>][id]" value="<?= e($v('id')) ?>">
  <div class="form-q-tools" data-form-tools hidden>
    <button class="icon-btn" type="button" data-form-up aria-label="Move question up"><?= icon('chevron-up') ?></button>
    <button class="icon-btn" type="button" data-form-down aria-label="Move question down"><?= icon('chevron-down') ?></button>
    <button class="icon-btn" type="button" data-form-remove aria-label="Remove question"><?= icon('trash') ?></button>
  </div>
  <div class="form-q-main">
    <div class="field"><label for="<?= e($id) ?>-label">Question</label><input type="text" id="<?= e($id) ?>-label" name="q[<?= e($i) ?>][label]" value="<?= e($v('label')) ?>" maxlength="200"<?= $aria('label') ?>><?= $err('label') ?></div>
    <div class="field"><label for="<?= e($id) ?>-type">Kind of answer</label><select id="<?= e($id) ?>-type" name="q[<?= e($i) ?>][type]" data-form-type<?= $aria('type') ?>><?php foreach (FORM_FIELD_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= $type === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select><?= $err('type') ?></div>
  </div>
  <div class="field" data-form-options><label for="<?= e($id) ?>-options">Choices, one per line</label><textarea id="<?= e($id) ?>-options" name="q[<?= e($i) ?>][options]" rows="4"<?= $aria('options', "$id-options-hint") ?>><?= e($v('options')) ?></textarea><p class="hint" id="<?= e($id) ?>-options-hint">Only for “Dropdown”, “One choice” and “Several choices”.</p><?= $err('options') ?></div>
  <div class="field"><label for="<?= e($id) ?>-hint">Help under the question (optional)</label><textarea id="<?= e($id) ?>-hint" name="q[<?= e($i) ?>][hint]" rows="1" maxlength="1000"<?= $aria('hint') ?>><?= e($v('hint')) ?></textarea><?= $err('hint') ?></div>
  <div class="form-q-foot">
    <label class="check" data-form-required><input type="checkbox" name="q[<?= e($i) ?>][required]" value="1"<?= $v('required') === '1' ? ' checked' : '' ?>> An answer is required</label>
    <div class="field form-q-pos" data-form-plain><label for="<?= e($id) ?>-pos">Place</label><input type="number" id="<?= e($id) ?>-pos" name="q[<?= e($i) ?>][pos]" value="<?= e($v('pos') !== '' ? $v('pos') : (string) $n) ?>" step="any" data-form-pos></div>
    <label class="check" data-form-plain><input type="checkbox" name="q[<?= e($i) ?>][remove]" value="1"<?= $v('remove') === '1' ? ' checked' : '' ?>> Remove this question</label>
  </div>
</fieldset>
