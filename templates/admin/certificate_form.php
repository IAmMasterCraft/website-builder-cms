<?php /** H4: issue or reissue. @var ?array $replacing @var array $values @var array $errors @var list<string> $levels @var array $chapters @var array $sig_images @var list<array> $old_sigs */
$v = static fn (string $k): string => (string) ($values[$k] ?? '');
$err = static fn (string $k): ?string => $errors[$k] ?? null;
$action = $replacing !== null ? '/admin/certificates/' . (int) $replacing['id'] . '/reissue' : '/admin/certificates/new';
?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/certificates">Certificates</a> /<?php if ($replacing !== null): ?> <a href="/admin/certificates/<?= (int) $replacing['id'] ?>"><?= e($replacing['number']) ?></a> /<?php endif ?></p>
  <h1><?= e($title) ?></h1>
  <p><?= $replacing !== null
      ? 'The new certificate gets a new number and QR code. The old one (' . e($replacing['number']) . ') will show as replaced when anyone checks it.'
      : 'An inauguration certificate for a ' . e(chapter_word(false, true)) . '. ' . ($own_artwork ? 'It prints on your own artwork, which carries its own signatures.' : 'The wording and border come from Certificate settings.') ?></p></div></div>
<?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?><span>Please fix the <?= e(pluralise(count($errors), 'problem')) ?> below.</span></div><?php endif ?>
<form class="panel settings-form" method="post" action="<?= e($action) ?>" novalidate>
  <?= csrf_field() ?>
  <div class="panel-body fields">
    <?php if ($replacing !== null): ?>
      <p><strong><?= e(chapter_word(false)) ?>:</strong> <?= e((string) (chapter_find((int) $replacing['chapter_id'])['name'] ?? $replacing['chapter_name'])) ?></p>
    <?php else: ?>
      <?= field_html('chapter_id', chapter_word(false), 'select', $v('chapter_id'), $err('chapter_id'), ['prefix' => 'ci', 'required' => true, 'options' => ['' => 'Choose…'] + $chapters]) ?>
    <?php endif ?>
    <?= field_html('level', 'Level', 'select', $v('level'), $err('level'), ['prefix' => 'ci', 'required' => true, 'options' => array_combine($levels, $levels), 'hint' => 'The wording printed for the level. Edit the list in Certificate settings.']) ?>
    <?= field_html('issued_on', 'Date of inauguration', 'date', $v('issued_on'), $err('issued_on'), ['prefix' => 'ci', 'required' => true]) ?>
    <?php if ($ask_people || $v('people') !== ''): ?>
      <?= field_html('people', 'Names to print', 'textarea', $v('people'), $err('people'), ['prefix' => 'ci', 'rows' => ARTWORK_PEOPLE, 'hint' => 'Up to ' . ARTWORK_PEOPLE . ', one per line, for example the coordinators.']) ?>
    <?php endif ?>
    <?php if (!$own_artwork): foreach ([1, 2] as $i): $img = $sig_images[$i] ?? null; $oldImg = ($old_sigs[$i - 1]['media_id'] ?? null) !== null; ?>
      <fieldset class="field">
        <legend><?= $i === 1 ? 'First signatory' : 'Second signatory (optional)' ?></legend>
        <?= field_html("sig{$i}_name", 'Name', 'text', $v("sig{$i}_name"), $err("sig{$i}_name"), ['prefix' => 'ci', 'max' => 80, 'required' => $i === 1]) ?>
        <?= field_html("sig{$i}_title", 'Title', 'text', $v("sig{$i}_title"), $err("sig{$i}_title"), ['prefix' => 'ci', 'max' => 80, 'placeholder' => $i === 1 ? 'President' : 'Secretary']) ?>
        <?php if ($img !== null || $oldImg): ?>
          <?= field_html("sig{$i}_image", 'Print the signature image', 'checkbox', $v("sig{$i}_image") === '1' ? '1' : '0', null, ['prefix' => 'ci', 'hint' => $img !== null ? 'Signature image ' . $i . ' from Certificate settings.' : 'The image on the certificate being replaced.']) ?>
        <?php else: ?>
          <p class="hint">No signature image <?= $i ?> in Certificate settings: a line is printed for a handwritten signature.</p>
        <?php endif ?>
        <?php if ($i === 2): ?><p class="hint">Leave the name and title empty for one signatory only.</p><?php endif ?>
      </fieldset>
    <?php endforeach; endif ?>
    <div class="form-actions">
      <button class="btn accent" type="submit"><?= icon('check') ?> <?= $replacing !== null ? 'Reissue certificate' : 'Issue certificate' ?></button>
      <a class="btn ghost" href="<?= $replacing !== null ? '/admin/certificates/' . (int) $replacing['id'] : '/admin/certificates' ?>">Cancel</a>
    </div>
  </div>
</form>
