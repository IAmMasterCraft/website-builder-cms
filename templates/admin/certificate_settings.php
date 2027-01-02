<?php /** H4. @var array $values @var array $errors @var ?array $seal @var ?array $logo @var array $sig_images */
$v = static fn (string $k): string => (string) ($values[$k] ?? '');
$err = static fn (string $k): ?string => $errors[$k] ?? null;
$ph = static fn (string $kind): string => implode(' ', array_map(static fn (string $p): string => '{' . $p . '}', CERT_PLACEHOLDERS[$kind]));
?>
<div class="page-head"><div><h1>Certificate settings</h1><p>The wording, border, seal and signatures of membership and inauguration certificates. Changes show on every certificate the next time it is opened or printed.</p></div>
  <div class="actions"><a class="btn ghost" href="/admin/settings/certificates/artwork/membership"><?= icon('image') ?> Use your own artwork</a><a class="btn ghost" href="/admin/certificates"><?= icon('award') ?> Certificates</a></div></div>
<?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?><span>Please fix the <?= e(pluralise(count($errors), 'problem')) ?> below.</span></div><?php endif ?>
<form method="post" action="/admin/settings/certificates" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?>
  <div class="form-layout">
    <div>
      <section class="panel"><div class="panel-head"><h2>Membership certificate</h2></div><div class="panel-body fields">
        <?= field_html('membership_title', 'Title', 'text', $v('membership_title'), $err('membership_title'), ['prefix' => 'cs', 'max' => CERT_TITLE_MAX, 'required' => true]) ?>
        <?= field_html('membership_wording', 'Wording', 'textarea', $v('membership_wording'), $err('membership_wording'), ['prefix' => 'cs', 'rows' => 5, 'max' => CERT_WORDING_MAX, 'required' => true,
            'hint' => 'One paragraph per line. A line holding only a placeholder, such as {name}, prints large. Placeholders: ' . $ph('membership') . '. The member number, type, ' . chapter_word(false, true) . ' and join date are also printed below the wording. The signatory and signature are the ID card’s (Membership settings).']) ?>
      </div></section>
      <section class="panel"><div class="panel-head"><h2>Inauguration certificate</h2></div><div class="panel-body fields">
        <?= field_html('inauguration_title', 'Title', 'text', $v('inauguration_title'), $err('inauguration_title'), ['prefix' => 'cs', 'max' => CERT_TITLE_MAX, 'required' => true]) ?>
        <?= field_html('inauguration_wording', 'Wording', 'textarea', $v('inauguration_wording'), $err('inauguration_wording'), ['prefix' => 'cs', 'rows' => 5, 'max' => CERT_WORDING_MAX, 'required' => true,
            'hint' => 'Placeholders: ' . $ph('inauguration') . '. {chapter_word} is your word for a ' . chapter_word(false, true) . '.']) ?>
        <?= field_html('levels', 'Levels', 'textarea', $v('levels'), $err('levels'), ['prefix' => 'cs', 'rows' => 4, 'hint' => 'One per line: the level wording admins choose when they issue a certificate.']) ?>
        <?php foreach ([1, 2] as $i): ?>
          <fieldset class="field"><legend>Signatory <?= $i ?> (suggested on the issue form)</legend>
            <?= field_html("sig{$i}_name", 'Name', 'text', $v("sig{$i}_name"), $err("sig{$i}_name"), ['prefix' => 'cs', 'max' => 80]) ?>
            <?= field_html("sig{$i}_title", 'Title', 'text', $v("sig{$i}_title"), $err("sig{$i}_title"), ['prefix' => 'cs', 'max' => 80]) ?>
            <div class="field media-field"><span class="label">Signature image <?= $i ?></span>
              <div class="media-preview file"><?= $sig_images[$i] ? img_html($sig_images[$i], '12rem', '', '', true, 400) : '<span>None</span>' ?></div>
              <label for="cs-sig<?= $i ?>_image" class="hint">A PNG with a transparent background works best. Only admins can open it.</label><input type="file" id="cs-sig<?= $i ?>_image" name="sig<?= $i ?>_image" accept="image/png,image/jpeg,image/webp">
              <?php if ($err("sig{$i}_image")): ?><p class="error"><?= e((string) $err("sig{$i}_image")) ?></p><?php endif ?>
              <?php if ($sig_images[$i]): ?><label class="check"><input type="checkbox" name="sig<?= $i ?>_image_remove" value="1"> Remove</label><?php endif ?>
            </div>
          </fieldset>
        <?php endforeach ?>
      </div></section>
    </div>
    <div class="side">
      <section class="panel"><div class="panel-head"><h2>Design</h2></div><div class="panel-body fields">
        <?= field_html('border', 'Border', 'select', $v('border'), $err('border'), ['prefix' => 'cs', 'options' => CERT_BORDERS, 'hint' => 'Drawn in your theme’s colours.']) ?>
        <div class="field media-field"><span class="label">Seal or logo</span>
          <div class="media-preview file"><?= $seal ? img_html($seal, '8rem', '', '', true, 400) : ($logo ? img_html($logo, '8rem', '', '', true, 400) . '<span class="hint">The site logo (used until you add a seal)</span>' : '<span>None: the first letter of the site name is used</span>') ?></div>
          <label for="cs-seal" class="hint">Printed at the top, in a circle. A square image works best.</label><input type="file" id="cs-seal" name="seal" accept="image/png,image/jpeg,image/webp">
          <?php if ($err('seal')): ?><p class="error"><?= e((string) $err('seal')) ?></p><?php endif ?>
          <?php if ($seal): ?><label class="check"><input type="checkbox" name="seal_remove" value="1"> Remove (use the site logo)</label><?php endif ?>
        </div>
      </div></section>
      <div class="panel panel-body"><button class="btn accent" type="submit"><?= icon('check') ?> Save settings</button></div>
    </div>
  </div>
</form>
