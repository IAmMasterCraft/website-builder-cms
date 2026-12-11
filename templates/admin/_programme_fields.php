<?php /** @var array $values @var array $errors @var array $groups @var string $prefix */
$v = static fn (string $k): string => is_scalar($values[$k] ?? null) ? (string) $values[$k] : '';
$chosen = array_map('strval', is_array($values['groups'] ?? null) ? $values['groups'] : []);
?>
<?= field_html('name', 'Name', 'text', $v('name'), $errors['name'] ?? null, ['required' => true, 'max' => 160, 'prefix' => $prefix]) ?>
<?= field_html('slug', 'Web address', 'text', $v('slug'), $errors['slug'] ?? null, ['max' => 160, 'prefix' => $prefix, 'hint' => 'The end of /programmes/…: letters, numbers and dashes. Leave empty to make it from the name.']) ?>
<?= field_html('description', 'Description', 'textarea', $v('description'), $errors['description'] ?? null, ['rows' => 5, 'max' => 4000, 'prefix' => $prefix, 'hint' => 'Shown on the programme’s public page. Leave a blank line between paragraphs.']) ?>
<?= field_html('sort', 'Order', 'number', $v('sort') !== '' ? $v('sort') : '0', $errors['sort'] ?? null, ['prefix' => $prefix, 'hint' => 'Lower numbers come first.']) ?>
<?= field_html('published', 'Published (has a public page)', 'checkbox', $v('published') === '1' ? '1' : '0', null, ['prefix' => $prefix]) ?>
<fieldset class="field"><legend>Groups taking part</legend>
  <?php if (!$groups): ?><p class="muted">No groups yet. Groups register at /join/group.</p><?php endif ?>
  <div class="check-columns">
  <?php foreach ($groups as $gid => $gname): ?>
    <label class="check-line"><input type="checkbox" name="groups[]" value="<?= e((string) $gid) ?>"<?= in_array((string) $gid, $chosen, true) ? ' checked' : '' ?>> <span><?= e($gname) ?></span></label>
  <?php endforeach ?>
  </div>
  <p class="hint">Only listed (active) groups appear on the public page; hidden groups see the programme in their account.</p>
</fieldset>
