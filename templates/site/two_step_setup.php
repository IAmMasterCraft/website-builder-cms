<?php /** @var string $next @var array $errors @var string $uri @var string $key */ $err = $errors['code'] ?? null; ?>
<div class="container">
  <div class="auth-card">
    <h1 class="<?= e(fit_cls('Set up two-step login')) ?>"><span class="fit-t">Set up two-step login</span></h1>
    <p>This site asks its admins for a code from their phone as well as a password. It takes a minute to set up.</p>
    <?= view('partials/two_step_steps', ['uri' => $uri, 'key' => $key]) ?>
    <form class="form" method="post" action="/login/two-step" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <div class="field"><label for="code">The 6-digit code your app shows</label><input type="text" id="code" name="code" required maxlength="10" inputmode="numeric" autocomplete="one-time-code"<?= $err ? ' aria-invalid="true" aria-describedby="code-err"' : '' ?>>
        <?php if ($err): ?><p class="error" id="code-err" role="alert"><?= e($err) ?></p><?php endif ?></div>
      <button class="btn accent" type="submit">Finish set-up</button>
    </form>
    <form class="auth-links" method="post" action="/logout"><?= csrf_field() ?><button class="btn ghost small" type="submit">Log out</button></form>
  </div>
</div>
