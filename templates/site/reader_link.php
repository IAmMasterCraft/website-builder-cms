<?php /** @var ?array $reader @var string $token @var string $return */ ?>
<section class="section">
  <div class="container narrow">
    <div class="auth-card">
      <?php if ($reader === null): ?>
        <h1 class="<?= e(fit_cls('This link has expired')) ?>"><span class="fit-t">This link has expired</span></h1>
        <p>Sign-in links work once, for <?= READER_LINK_HOURS ?> hours. <a href="/comments/sign-in">Ask for a new one</a>.</p>
      <?php else: ?>
        <span class="verify-icon" aria-hidden="true"><?= icon('message') ?></span>
        <h1 class="<?= e(fit_cls('Sign in to comment')) ?>"><span class="fit-t">Sign in to comment</span></h1>
        <p>Signing in as <strong><?= e($reader['display_name']) ?></strong>.</p>
        <form method="post" action="/comments/sign-in/<?= e($token) ?>"><?= csrf_field() ?><input type="hidden" name="return" value="<?= e($return) ?>"><button class="btn accent" type="submit">Sign in</button></form>
      <?php endif ?>
    </div>
  </div>
</section>
