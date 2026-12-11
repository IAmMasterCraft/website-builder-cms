<?php /**
 * H2/H3: choose up to three private files (PDF or image, 5 MB each); on an
 * edit form the files already attached can be ticked for removal.
 * @var list<array> $files already attached @var ?string $error @var string $prefix id prefix
 */
$files ??= [];
$prefix ??= 'att';
$left = max(0, ATTACHMENT_MAX_FILES - count($files));
$desc = $prefix . '-files-hint' . (!empty($error) ? ' ' . $prefix . '-files-err' : '');
?>
<fieldset class="field attachment-field" id="<?= e($prefix) ?>-files-set">
  <legend>Files <span class="muted">(optional)</span></legend>
  <?php if ($files): ?>
    <ul class="attachment-list">
      <?php foreach ($files as $a): ?>
        <li><a href="<?= e(attachment_url($a)) ?>" rel="nofollow"><?= e((string) $a['original_name'] !== '' ? $a['original_name'] : 'Attachment') ?></a> <span class="muted">(<?= e(attachment_meta($a)) ?>)</span>
          <label class="check-line"><input type="checkbox" name="remove[]" value="<?= (int) $a['id'] ?>"> <span>Remove<span class="sr-only"> <?= e((string) $a['original_name']) ?></span></span></label></li>
      <?php endforeach ?>
    </ul>
  <?php endif ?>
  <label for="<?= e($prefix) ?>-files"><?= $files ? 'Add files' : 'Attach files' ?></label>
  <input type="file" id="<?= e($prefix) ?>-files" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.gif,application/pdf,image/jpeg,image/png,image/webp,image/gif" aria-describedby="<?= e($desc) ?>"<?= !empty($error) ? ' aria-invalid="true"' : '' ?>>
  <p class="hint" id="<?= e($prefix) ?>-files-hint">Up to <?= ATTACHMENT_MAX_FILES ?> files in all<?= $files ? ' (' . (int) $left . ' more now, or tick Remove first)' : '' ?>: PDF or photos (JPG, PNG, WebP, GIF), 5 MB each. Files are private: only you and the administrators who handle this can open them.</p>
  <?php if (!empty($error)): ?><p class="error" id="<?= e($prefix) ?>-files-err"><?= e($error) ?> Please choose the files again.</p><?php endif ?>
</fieldset>
