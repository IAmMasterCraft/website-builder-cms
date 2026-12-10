<?php /** G6: the "Choose your country" form (header panel and, on phones, the menu). @var array $cc country_chooser_view() @var string $id id prefix @var string $class */ ?>
<form class="<?= e($class) ?>" method="post" action="/country">
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($cc['back']) ?>">
  <label for="<?= e($id) ?>">Choose your country</label>
  <select id="<?= e($id) ?>" name="country" aria-describedby="<?= e($id) ?>-hint">
    <option value="">All countries</option>
    <?php foreach ($cc['options'] as $code => $name): ?><option value="<?= e($code) ?>"<?= $cc['current'] === $code ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?>
  </select>
  <p class="country-hint" id="<?= e($id) ?>-hint">News and events from there come first. Nothing is hidden.</p>
  <div class="country-actions"><button class="btn small accent" type="submit">Save</button><?php if ($cc['current'] !== null): ?><button class="btn small ghost" type="submit" name="clear" value="1">Clear</button><?php endif ?></div>
</form>
