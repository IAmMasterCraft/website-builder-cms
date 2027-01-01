<?php /** @var list<string> $codes @var string $next */ ?>
<div class="container">
  <div class="auth-card">
    <h1 class="<?= e(fit_cls('Your recovery codes')) ?>"><span class="fit-t">Your recovery codes</span></h1>
    <p role="status">Two-step login is set up.</p>
    <?= view('partials/recovery_codes', ['codes' => $codes]) ?>
    <p><a class="btn accent" href="<?= e($next) ?>">I have saved them</a></p>
  </div>
</div>
