<?php /** G6: says the list is reordered and lets the visitor clear the choice (a form, works without JS). @var ?array $view (country_chooser_view()) @var string $what */
if (empty($view) || $view['current'] === null) { return; } ?>
<form class="country-note" method="post" action="/country">
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($view['back']) ?>">
  <p><?= icon('globe') ?><span><?= e(ucfirst($what)) ?> from <?= e((string) $view['current_name']) ?> come first. Everything else follows.</span></p>
  <button class="btn small ghost" type="submit" name="clear" value="1">Show in date order</button>
</form>
