<?php /** @var string $design @var string $action @var array<string,string> $tabs @var list<array> $items @var array $errors @var ?array $picture @var ?array $example */
$d = ARTWORK_DESIGNS[$design];
$rows = array_pad($items, min(ARTWORK_MAX_ITEMS, count($items) + 3), null);
$select = static function (string $name, string $label, array $options, string $value): string {
    $html = '<select name="' . e($name) . '" aria-label="' . e($label) . '">';
    foreach ($options as $k => $l) {
        $html .= '<option value="' . e($k) . '"' . ($k === $value ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return $html . '</select>';
}; ?>
<div class="page-head"><div><h1>Your own artwork</h1><p>Use your finished design as the background. Gather prints the names, numbers, photo and QR code on top.</p></div></div>
<nav class="queue-tabs" aria-label="Designs"><ul><?php foreach ($tabs as $href => $label): ?><li><a href="<?= e($href) ?>"<?= $href === $action ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li><?php endforeach ?></ul></nav>
<?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?><span>Nothing was saved. Please fix the problems below.</span></div><?php endif ?>
<?php if ($example): ?>
  <section class="panel"><div class="panel-head"><h2>Example</h2></div><div class="panel-body"><div class="artwork-preview"><?= view('partials/artwork', ['art' => $example, 'replaced' => false]) ?></div></div></section>
<?php endif ?>
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?>
  <section class="panel"><div class="panel-head"><h2>Picture</h2></div><div class="panel-body fields">
    <div class="field media-field"><label for="aw-picture"><?= $picture ? 'Replace the picture' : 'Picture' ?></label>
      <input type="file" id="aw-picture" name="picture" accept="image/png,image/jpeg,image/webp" aria-describedby="aw-picture-hint<?= isset($errors['picture']) ? ' aw-picture-err' : '' ?>"<?= isset($errors['picture']) ? ' aria-invalid="true"' : '' ?>>
      <p class="hint" id="aw-picture-hint"><?= $d['folder'] === 'certificates' ? 'A4 landscape prints best at 3508 × 2480 pixels.' : 'A card is 85.6 × 54 mm: 1012 × 638 pixels or more in the same shape.' ?> <?= $picture ? '' : 'Until you add one, Gather’s own design is used.' ?></p>
      <?php if (isset($errors['picture'])): ?><p class="error" id="aw-picture-err"><?= e($errors['picture']) ?></p><?php endif ?>
      <?php if ($picture): ?><label class="check"><input type="checkbox" name="picture_remove" value="1"> Remove the picture (use Gather’s own design)</label><?php endif ?>
    </div>
  </div></section>
  <section class="panel"><div class="panel-head"><h2>What is printed on it</h2></div><div class="panel-body fields">
    <p class="hint">Write text, placeholders, or both. Placeholders: <?php foreach ($d['placeholders'] as $p): ?><code>{<?= e($p) ?>}</code> <?php endforeach ?>. In capitals, such as <code>{<?= e(strtoupper($d['placeholders'][0])) ?>}</code>, the value prints in capitals. Left, width and size are percent of the picture’s width; top is percent of its height. Empty a line’s text to remove it.</p>
    <div class="table-wrap" tabindex="0" role="region" aria-label="Lines"><table class="table artwork-lines">
      <thead><tr><th scope="col">Text</th><th scope="col">Left</th><th scope="col">Top</th><th scope="col">Width</th><th scope="col">Size</th><th scope="col">Align</th><th scope="col">Weight</th><th scope="col">Colour</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $n => $i): $blank = $i === null; $i ??= artwork_item([]); $name = "items[$n]"; $ln = 'line ' . ($n + 1); $err = $errors['items'][$n] ?? null; ?>
        <tr>
          <td><input type="text" name="<?= $name ?>[text]" value="<?= $blank ? '' : e($i['text']) ?>" maxlength="<?= ARTWORK_TEXT_MAX ?>" aria-label="Text, <?= $ln ?>"<?= $err !== null ? ' aria-invalid="true" aria-describedby="aw-err-' . $n . '"' : '' ?>><?php if ($err !== null): ?><p class="error" id="aw-err-<?= $n ?>"><?= e($err) ?></p><?php endif ?></td>
          <?php foreach (['x' => ['Left', 0, 100], 'y' => ['Top', 0, 100], 'w' => ['Width', 1, 100], 'size' => ['Size', 0.5, 20]] as $k => [$label, $min, $max]): ?>
            <td><input type="number" name="<?= $name ?>[<?= $k ?>]" value="<?= e((string) $i[$k]) ?>" min="<?= $min ?>" max="<?= $max ?>" step="0.1" aria-label="<?= $label ?>, <?= $ln ?>"></td>
          <?php endforeach ?>
          <td><?= $select($name . '[align]', 'Align, ' . $ln, ARTWORK_ALIGN, $i['align']) ?></td>
          <td><?= $select($name . '[weight]', 'Weight, ' . $ln, ARTWORK_WEIGHT, $i['weight']) ?></td>
          <td><?= $select($name . '[colour]', 'Colour, ' . $ln, ARTWORK_COLOUR, $i['colour']) ?></td>
        </tr>
      <?php endforeach ?>
      </tbody></table></div>
    <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save and see the example</button></div>
  </div></section>
</form>
<script type="module" src="<?= e(asset('assets/js/card.js')) ?>"></script>
