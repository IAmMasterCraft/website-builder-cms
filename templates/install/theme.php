<?= view('install/_steps', ['step' => $step]) ?>
<h1>Choose a theme</h1>
<p class="muted">You can change it, and adjust colours and fonts, at any time under Design, where every theme can be previewed on your own pages first.</p>
<?php
$card = static function (string $key, array $t, string $current): string {
    $thumb = $t['has_preview']
        ? '<img src="/theme-preview/' . e($key) . '.webp" alt="" width="480" height="300" loading="lazy">'
        : '<svg viewBox="0 0 4 1" preserveAspectRatio="none" aria-hidden="true" focusable="false">' . implode('', array_map(static fn (int $i, string $sw): string => '<rect x="' . $i . '" y="0" width="1" height="1" fill="' . e(hex_valid($sw) ? $sw : '#cccccc') . '"/>', array_keys(array_slice($t['swatches'], 0, 4)), array_slice($t['swatches'], 0, 4))) . '</svg>';
    return '<label class="theme-choice"><input type="radio" name="theme" value="' . e($key) . '"' . ($key === $current ? ' checked' : '') . '><span class="theme-thumb">' . $thumb . '</span><strong>' . e($t['name']) . '</strong><span class="muted">' . e($t['summary'] ?? $t['description']) . '</span></label>';
};
$suggested = array_values(array_filter($suggested ?? [], static fn (string $k): bool => isset($themes[$k])));
?>
<form method="post" action="/install/theme">
  <?= csrf_field() ?>
  <?php if ($suggested): ?>
  <fieldset class="theme-choices"><legend><strong>Suggested for your kind of site</strong></legend>
    <?php foreach ($suggested as $key): ?><?= $card($key, $themes[$key], $current) ?><?php endforeach ?>
  </fieldset>
  <?php endif ?>
  <fieldset class="theme-choices"><legend><strong><?= $suggested ? 'Every other theme' : 'Themes' ?></strong></legend>
    <?php foreach ($themes as $key => $t): if (in_array($key, $suggested, true)) { continue; } ?><?= $card($key, $t, $current) ?><?php endforeach ?>
  </fieldset>
  <?php if (isset($errors['theme'])): ?><p class="error"><?= e($errors['theme']) ?></p><?php endif ?>
  <div class="form-actions"><button class="btn accent" type="submit">Continue</button></div>
</form>
