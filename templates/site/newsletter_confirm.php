<?php /** @var ?array $sub @var string $token */ ?>
<section class="section">
  <div class="container narrow">
    <div class="auth-card">
      <?php if ($sub === null): ?>
        <h1 class="<?= e(fit_cls('This link has expired')) ?>"><span class="fit-t">This link has expired</span></h1>
        <p>Confirmation links work for <?= NEWSLETTER_CONFIRM_DAYS ?> days and only once. If you are not subscribed yet, <a href="/newsletter">sign up again</a> and we will send a fresh link.</p>
      <?php else: ?>
        <span class="verify-icon" aria-hidden="true"><?= icon('mail') ?></span>
        <h1 class="<?= e(fit_cls('Confirm your subscription')) ?>"><span class="fit-t">Confirm your subscription</span></h1>
        <p>Start sending the <?= e(setting('site.name')) ?> newsletter to <strong><?= e($sub['email']) ?></strong>.</p>
        <form method="post" action="/newsletter/confirm/<?= e($token) ?>"><?= csrf_field() ?><button class="btn accent" type="submit"><?= icon('check') ?> Yes, subscribe me</button></form>
        <p class="muted">Did not ask for this? Ignore the email: nothing is sent unless you confirm, and the sign-up is removed after <?= NEWSLETTER_CONFIRM_DAYS ?> days.</p>
      <?php endif ?>
    </div>
  </div>
</section>
