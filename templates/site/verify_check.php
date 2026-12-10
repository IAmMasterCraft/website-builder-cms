<?php /** @var ?array $result @var array $errors @var string $number @var string $word */ ?>
<div class="container">
  <div class="auth-card member-check">
    <h1 class="<?= e(fit_cls('Check a member')) ?>"><span class="fit-t">Check a member</span></h1>
    <p class="muted">Is a membership current? Type the member number. Members choose whether they can be checked.</p>
    <?php if ($result !== null): ?>
      <section class="member-check-result<?= $result['found'] ? ' is-found' : '' ?>" id="result" tabindex="-1" aria-labelledby="mc-result-title">
        <?php if ($result['found']): ?>
          <h2 id="mc-result-title"><?= e($result['name']) ?></h2>
          <dl class="member-check-facts">
            <div><dt>Member number</dt><dd class="tabular"><?= e($result['number']) ?></dd></div>
            <div><dt>Membership</dt><dd><?= $result['current'] ? icon('circle-check') . ' Current' : icon('clock') . ' Not current' ?></dd></div>
            <?php if (($result['chapter'] ?? null) !== null): ?><div><dt><?= e($word) ?></dt><dd><?= e($result['chapter']) ?></dd></div><?php endif ?>
          </dl>
        <?php else: ?>
          <h2 id="mc-result-title">No public record</h2>
          <p>We have nothing to show for <strong class="tabular"><?= e($result['number']) ?></strong>. The number may be mistyped, or the member has not chosen to allow public checks.</p>
        <?php endif ?>
      </section>
    <?php endif ?>
    <form class="form" method="post" action="/verify" novalidate>
      <?= csrf_field() ?>
      <div class="field"><label for="mc-number">Member number</label><input type="text" id="mc-number" name="number" required maxlength="60" autocomplete="off" spellcheck="false" class="tabular" value="<?= e($number) ?>"<?= isset($errors['number']) ? ' aria-invalid="true" aria-describedby="err-number"' : '' ?>>
        <?php if (isset($errors['number'])): ?><p class="error" id="err-number"><?= e($errors['number']) ?></p><?php endif ?></div>
      <button class="btn" type="submit">Check</button>
    </form>
    <p class="small-text muted">To check a member card in full, with the holder’s photo, scan the QR code printed on the card.</p>
  </div>
</div>
