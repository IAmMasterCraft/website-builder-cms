<?php /** H2/H3: a record's private files, as download links. @var list<array> $files @var string $empty text when there are none ('' = print nothing) */
$empty ??= 'No files attached.';
?>
<?php if ($files): ?>
  <ul class="attachment-list">
    <?php foreach ($files as $a): ?>
      <li><a href="<?= e(attachment_url($a)) ?>" rel="nofollow"><?= icon((string) $a['mime'] === 'application/pdf' ? 'file' : 'image') ?> <?= e((string) $a['original_name'] !== '' ? $a['original_name'] : 'Attachment') ?></a> <span class="muted">(<?= e(attachment_meta($a)) ?>)</span></li>
    <?php endforeach ?>
  </ul>
<?php elseif ($empty !== ''): ?>
  <p class="muted"><?= e($empty) ?></p>
<?php endif ?>
