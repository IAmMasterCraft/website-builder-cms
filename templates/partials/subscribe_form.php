<?php /** @var string $idp @var string $source @var ?array $errors @var ?array $old @var ?list<array> $topics @var ?string $button @var ?bool $show_topics @var ?bool $show_name */
$errors ??= [];
$old ??= [];
$topics ??= [];
$showTopics = ($show_topics ?? true) && count($topics) > 1;
$showName = $show_name ?? true;
$chosen = array_map('intval', (array) ($old['topics'] ?? array_column(array_filter($topics, static fn (array $t): bool => (int) $t['is_default'] === 1), 'id')));
$err = static fn (string $k): string => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="' . e($idp) . '-' . $k . '-err"' : '';
$msg = static fn (string $k): string => isset($errors[$k]) ? '<p class="error" id="' . e($idp) . '-' . $k . '-err">' . e($errors[$k]) . '</p>' : ''; ?>
<form class="form subscribe-form" method="post" action="/newsletter" novalidate>
  <?= csrf_field() ?>
  <?= form_guard_fields('newsletter') ?>
  <input type="hidden" name="source" value="<?= e($source) ?>">
  <?php if (isset($errors['form'])): ?><div class="flash error" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div><?php endif ?>
  <div class="subscribe-fields">
    <div class="field"><label for="<?= e($idp) ?>-email">Email</label><input type="email" id="<?= e($idp) ?>-email" name="email" required maxlength="190" autocomplete="email" value="<?= e((string) ($old['email'] ?? '')) ?>"<?= $err('email') ?>><?= $msg('email') ?></div>
    <?php if ($showName): ?><div class="field"><label for="<?= e($idp) ?>-first">First name <span class="muted">(optional)</span></label><input type="text" id="<?= e($idp) ?>-first" name="first_name" maxlength="80" autocomplete="given-name" value="<?= e((string) ($old['first_name'] ?? '')) ?>"<?= $err('first_name') ?>><?= $msg('first_name') ?></div><?php endif ?>
  </div>
  <?php if ($showTopics): ?>
    <fieldset class="field topic-choices"<?= isset($errors['topics']) ? ' aria-describedby="' . e($idp) . '-topics-err"' : '' ?>>
      <legend>Topics</legend>
      <input type="hidden" name="topics_present" value="1">
      <?php foreach ($topics as $t): ?>
        <label class="check-line"><input type="checkbox" name="topics[]" value="<?= (int) $t['id'] ?>"<?= in_array((int) $t['id'], $chosen, true) ? ' checked' : '' ?>> <span><?= e($t['name']) ?><?php if ((string) $t['description'] !== ''): ?> <span class="muted"><?= e($t['description']) ?></span><?php endif ?></span></label>
      <?php endforeach ?>
      <?= $msg('topics') ?>
    </fieldset>
  <?php endif ?>
  <p><button class="btn accent" type="submit"><?= icon('mail') ?> <?= e($button ?? 'Subscribe') ?></button></p>
  <p class="hint muted">We send a link to confirm. Every email has a one-click unsubscribe link.</p>
</form>
