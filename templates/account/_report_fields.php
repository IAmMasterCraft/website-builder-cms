<?php /** The report form's fields (member account and admin). @var array $values @var array $errors @var array $types @var array $chapters [options, required, fixed] @var array $links @var array $files @var string $prefix @var bool $officer_form (the chapter is the Officer's own, shown as text) */
$v = static fn (string $k): string => is_scalar($values[$k] ?? null) ? (string) $values[$k] : '';
$err = static fn (string $k): ?string => $errors[$k] ?? null;
$desc = static fn (string $k, string $id, bool $hint = false): string => ($d = trim(($hint ? "$id-hint " : '') . ($err($k) !== null ? "$id-err" : ''))) !== '' ? ' aria-describedby="' . e($d) . '"' . ($err($k) !== null ? ' aria-invalid="true"' : '') : '';
$errLine = static fn (string $k, string $id): string => $err($k) !== null ? '<p class="error" id="' . e($id) . '-err">' . e((string) $err($k)) . '</p>' : '';
[$chapterOptions, $chapterRequired, $chapterFixed] = $chapters;
$typeOptions = [];
foreach ($types as $t) {
    if ((int) $t['is_active'] === 1 || (string) $t['id'] === $v('type_id')) {
        $typeOptions[(string) $t['id']] = (string) $t['name'];
    }
}
$p = $prefix;
?>
<div class="field"><label for="<?= e($p) ?>-type">Type of report</label>
  <select id="<?= e($p) ?>-type" name="type_id" required<?= $desc('type_id', $p . '-type') ?>><option value="">Choose…</option><?php foreach ($typeOptions as $k => $l): ?><option value="<?= e($k) ?>"<?= $v('type_id') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
  <?= $errLine('type_id', $p . '-type') ?></div>
<div class="field"><label for="<?= e($p) ?>-title">Title</label>
  <input type="text" id="<?= e($p) ?>-title" name="title" value="<?= e($v('title')) ?>" maxlength="200" required<?= $desc('title', $p . '-title') ?>>
  <?= $errLine('title', $p . '-title') ?></div>
<?php if (!empty($officer_form)): ?>
  <p class="field"><span class="label-text"><?= e(chapter_word(false)) ?></span><br><?= $chapterFixed !== null ? e(reset($chapterOptions) ?: '') : 'None (the whole organisation)' ?> <span class="muted">(your own <?= e(chapter_word(false, true)) ?>)</span></p>
<?php elseif ($chapterOptions !== []): ?>
  <div class="field"><label for="<?= e($p) ?>-chapter"><?= e(chapter_word(false)) ?></label>
    <select id="<?= e($p) ?>-chapter" name="chapter_id"<?= $chapterRequired ? ' required' : '' ?><?= $desc('chapter_id', $p . '-chapter') ?>><?php if ($chapterRequired): ?><option value="">Choose…</option><?php endif ?><?php foreach ($chapterOptions as $k => $l): ?><option value="<?= e((string) $k) ?>"<?= $v('chapter_id') === (string) $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
    <?= $errLine('chapter_id', $p . '-chapter') ?></div>
<?php endif ?>
<div class="field"><label for="<?= e($p) ?>-date">Date of the meeting or activity</label>
  <input type="date" id="<?= e($p) ?>-date" name="activity_date" value="<?= e($v('activity_date')) ?>" required<?= $desc('activity_date', $p . '-date') ?>>
  <?= $errLine('activity_date', $p . '-date') ?></div>
<div class="field"><label for="<?= e($p) ?>-body" id="<?= e($p) ?>-body-lbl">The report</label>
  <div class="rt" data-rt>
    <div class="rt-editor" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="<?= e($p) ?>-body-lbl" hidden><?= \Core\Sanitizer::clean($v('body')) ?></div>
    <textarea id="<?= e($p) ?>-body" name="body" data-richtext rows="12"<?= $desc('body', $p . '-body', true) ?>><?= e($v('body')) ?></textarea>
  </div>
  <p class="hint" id="<?= e($p) ?>-body-hint">Who attended, what was discussed or done, decisions and next steps. Attach longer documents as files.</p>
  <?= $errLine('body', $p . '-body') ?></div>
<?php if (count($links) > 1): ?>
  <div class="field"><label for="<?= e($p) ?>-link">Linked project or proposal <span class="muted">(optional)</span></label>
    <select id="<?= e($p) ?>-link" name="link"<?= $desc('link', $p . '-link') ?>><?php foreach ($links as $k => $l): ?><option value="<?= e((string) $k) ?>"<?= $v('link') === (string) $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
    <?= $errLine('link', $p . '-link') ?></div>
<?php endif ?>
<?= view('partials/attachments_input', ['files' => $files ?? [], 'error' => $errors['files'] ?? null, 'prefix' => $p . '-att', 'context' => 'report']) ?>
