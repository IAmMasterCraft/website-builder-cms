<?php
/** J1: the questions of one form. @var array $form @var bool $preview @var string $sub heading level inside the form */
$fid = (int) $form['id'];
[$p, $nth] = form_dom_prefix($fid);
$state = is_array($_SESSION['form_state'] ?? null) && ($_SESSION['form_state']['id'] ?? 0) === $fid ? $_SESSION['form_state'] : [];
if (!$preview && $state !== []) {
    unset($_SESSION['form_state']);
}
$errors = is_array($state['errors'] ?? null) ? $state['errors'] : [];
$old = is_array($state['old'] ?? null) ? $state['old'] : [];
$questions = form_questions($form);
$shut = form_closed_to($form, current_user());
$hasFile = in_array('file', array_column($questions, 'type'), true);
?>
<div class="form-card"<?= $nth === 1 ? ' id="form-' . $fid . '"' : '' ?>>
<?php if (isset($state['sent'])): ?>
  <div class="flash success" role="status"><?= icon('check') ?><span><?= nl2br(e((string) $form['success_message'] !== '' ? $form['success_message'] : 'Thank you, your answers have been sent.')) ?></span></div>
<?php elseif ($shut === 'closed'): ?>
  <p><?= e((string) $form['closed_message'] !== '' ? $form['closed_message'] : 'This form is closed.') ?></p>
<?php elseif ($shut === 'members'): ?>
  <p>This form is for members.</p>
  <p><a class="btn" href="/login?next=<?= e(rawurlencode(request_path())) ?>">Log in</a></p>
<?php else: ?>
  <?php if (isset($errors['form'])): ?><div class="flash error" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div><?php endif ?>
  <form class="form" method="post" action="<?= e(form_url($form)) ?>"<?= $hasFile ? ' enctype="multipart/form-data"' : '' ?> novalidate>
    <?= csrf_field() ?>
    <?= form_guard_fields('form-' . $fid, null, $p) ?>
    <input type="hidden" name="return" value="<?= e(request_path()) ?>">
    <?php foreach ($questions as $q):
        $id = $p . '-' . $q['id'];
        $name = $q['id'];
        $type = $q['type'];
        $err = $errors[$name] ?? null;
        $val = $old[$name] ?? '';
        $text = is_string($val) ? $val : '';
        $hint = $type === 'file' ? trim($q['hint'] . ' PDF or photo, up to 5 MB.') : $q['hint'];
        $desc = trim(($hint !== '' ? "$id-hint " : '') . ($err !== null ? "$id-err" : ''));
        $attrs = ($desc !== '' ? ' aria-describedby="' . $desc . '"' : '') . ($err !== null ? ' aria-invalid="true"' : '') . ($q['required'] ? ' required' : '');
        $label = e($q['label']) . ($q['required'] ? '' : ' <span class="muted">(optional)</span>');
        $after = ($hint !== '' ? '<p class="hint" id="' . $id . '-hint">' . e($hint) . '</p>' : '') . ($err !== null ? '<p class="error" id="' . $id . '-err">' . e($err) . '</p>' : '');
        if ($type === 'info'): ?>
      <div class="form-info"><<?= $sub ?>><?= e($q['label']) ?></<?= $sub ?>><?php if ($q['hint'] !== ''): ?><p><?= nl2br(e($q['hint'])) ?></p><?php endif ?></div>
    <?php elseif ($type === 'radio' || $type === 'checks'): ?>
      <fieldset class="field form-choices"<?= $desc !== '' ? ' aria-describedby="' . $desc . '"' : '' ?>><legend class="label"><?= $label ?></legend>
        <?php foreach ($q['options'] as $i => $o): $on = $type === 'checks' ? in_array($o, (array) $val, true) : $text === $o; ?>
          <label class="check-line"><input type="<?= $type === 'checks' ? 'checkbox' : 'radio' ?>" id="<?= $id . '-' . $i ?>" name="<?= $name . ($type === 'checks' ? '[]' : '') ?>" value="<?= e($o) ?>"<?= $on ? ' checked' : '' ?><?= $type === 'radio' && $q['required'] ? ' required' : '' ?>> <span><?= e($o) ?></span></label>
        <?php endforeach ?>
        <?= $after ?>
      </fieldset>
    <?php elseif ($type === 'tick'): ?>
      <div class="field"><label class="check-line"><input type="checkbox" id="<?= $id ?>" name="<?= $name ?>" value="1"<?= $text === '1' ? ' checked' : '' ?><?= $attrs ?>> <span><?= $label ?></span></label><?= $after ?></div>
    <?php elseif ($type === 'select'): ?>
      <div class="field"><label for="<?= $id ?>"><?= $label ?></label><select id="<?= $id ?>" name="<?= $name ?>"<?= $attrs ?>><option value="">Choose one</option><?php foreach ($q['options'] as $o): ?><option value="<?= e($o) ?>"<?= $text === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach ?></select><?= $after ?></div>
    <?php elseif ($type === 'textarea'): ?>
      <div class="field"><label for="<?= $id ?>"><?= $label ?></label><textarea id="<?= $id ?>" name="<?= $name ?>" rows="5" maxlength="<?= FORM_LONG_MAX ?>"<?= $attrs ?>><?= e($text) ?></textarea><?= $after ?></div>
    <?php elseif ($type === 'file'): ?>
      <div class="field"><label for="<?= $id ?>"><?= $label ?></label><input type="file" id="<?= $id ?>" name="<?= $name ?>" accept=".pdf,.jpg,.jpeg,.png,.webp,.gif"<?= $attrs ?>><?= $after ?></div>
    <?php else: ?>
      <div class="field"><label for="<?= $id ?>"><?= $label ?></label><input type="<?= $type === 'number' ? 'text' : $type ?>"<?= $type === 'number' ? ' inputmode="decimal"' : '' ?> id="<?= $id ?>" name="<?= $name ?>" value="<?= e($text) ?>"<?= ['text' => ' maxlength="' . FORM_TEXT_MAX . '"', 'email' => ' maxlength="190" autocomplete="email"', 'tel' => ' maxlength="40" autocomplete="tel"'][$type] ?? '' ?><?= $attrs ?>><?= $after ?></div>
    <?php endif; endforeach ?>
    <p><button class="btn accent" type="submit"><?= e((string) $form['submit_label'] !== '' ? $form['submit_label'] : 'Send') ?></button></p>
    <?php if ((string) $form['privacy_note'] !== ''): ?><p class="hint muted"><?= nl2br(e($form['privacy_note'])) ?></p><?php endif ?>
  </form>
<?php endif ?>
</div>
