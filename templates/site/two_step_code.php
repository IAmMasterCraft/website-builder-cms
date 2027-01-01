<?php /** @var string $next @var array $errors */ $err = $errors['code'] ?? null; ?>
<div class="container">
  <div class="auth-card">
    <h1 class="<?= e(fit_cls('Enter your code')) ?>"><span class="fit-t">Enter your code</span></h1>
    <p class="muted">Open your authenticator app and type the 6-digit code it shows for this site.</p>
    <form class="form" method="post" action="/login/code" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <div class="field"><label for="code">Code</label><input type="text" id="code" name="code" required maxlength="20" autocomplete="one-time-code" autocapitalize="none" spellcheck="false" autofocus aria-describedby="code-hint<?= $err ? ' code-err' : '' ?>"<?= $err ? ' aria-invalid="true"' : '' ?>>
        <p class="hint" id="code-hint">Lost your phone? Type one of your recovery codes instead.</p>
        <?php if ($err): ?><p class="error" id="code-err" role="alert"><?= e($err) ?></p><?php endif ?></div>
      <button class="btn accent" type="submit">Continue</button>
    </form>
    <form class="auth-links" method="post" action="/logout"><?= csrf_field() ?><button class="btn ghost small" type="submit">Use another account</button></form>
  </div>
</div>
