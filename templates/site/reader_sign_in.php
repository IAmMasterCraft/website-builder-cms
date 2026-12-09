<?php /** @var string $return @var bool $sent @var array $errors @var array $old */
$err = static fn (string $k): string => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="rd-' . $k . '-err"' : '';
$msg = static fn (string $k): string => isset($errors[$k]) ? '<p class="error" id="rd-' . $k . '-err">' . e($errors[$k]) . '</p>' : ''; ?>
<section class="section">
  <div class="container narrow">
    <div class="auth-card">
      <?php if ($sent): ?>
        <span class="verify-icon" aria-hidden="true"><?= icon('mail') ?></span>
        <h1 class="<?= e(fit_cls('Check your inbox')) ?>"><span class="fit-t">Check your inbox</span></h1>
        <p>We have emailed you a sign-in link. Open it on this device within <?= READER_LINK_HOURS ?> hours and you can comment straight away.</p>
        <p class="muted">Nothing there? Look in your spam folder, or <a href="/comments/sign-in?return=<?= e(rawurlencode($return)) ?>">ask for another link</a>.</p>
      <?php else: ?>
        <h1 class="<?= e(fit_cls('Sign in to comment')) ?>"><span class="fit-t">Sign in to comment</span></h1>
        <p>No password and no membership: we email you a link, and you comment under the name you choose here.</p>
        <?php if (isset($errors['form'])): ?><div class="flash error" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div><?php endif ?>
        <form class="form" method="post" action="/comments/sign-in" novalidate>
          <?= csrf_field() ?>
          <?= form_guard_fields('reader') ?>
          <input type="hidden" name="return" value="<?= e($return) ?>">
          <div class="field"><label for="rd-name">Your name</label><input type="text" id="rd-name" name="name" required maxlength="80" autocomplete="name" value="<?= e((string) ($old['name'] ?? '')) ?>"<?= $err('name') ?>><?= $msg('name') ?><p class="hint">Shown next to your comments.</p></div>
          <div class="field"><label for="rd-email">Email</label><input type="email" id="rd-email" name="email" required maxlength="190" autocomplete="email" value="<?= e((string) ($old['email'] ?? '')) ?>"<?= $err('email') ?>><?= $msg('email') ?><p class="hint">Never shown. Used only to send the link.</p></div>
          <p><button class="btn accent" type="submit"><?= icon('mail') ?> Email me a sign-in link</button></p>
        </form>
        <p class="muted">Already have an account here? <a href="/login?next=<?= e(rawurlencode($return)) ?>">Log in with your password</a>.</p>
      <?php endif ?>
    </div>
  </div>
</section>
