<?php /** @var bool $sent @var array $errors @var array $old @var list<array> $topics */ ?>
<section class="section">
  <div class="container">
    <?php if ($sent): ?>
      <div class="auth-card">
        <span class="verify-icon" aria-hidden="true"><?= icon('mail') ?></span>
        <h1 class="<?= e(fit_cls('Check your inbox')) ?>"><span class="fit-t">Check your inbox</span></h1>
        <p>We have sent an email to the address you gave. Open the link in it to confirm your subscription; nothing else arrives until you do. The link works for <?= NEWSLETTER_CONFIRM_DAYS ?> days.</p>
        <p class="muted">Nothing there? Look in your spam folder, or <a href="/newsletter">try again</a> with a different address.</p>
      </div>
    <?php else: ?>
      <div class="subscribe-band newsletter-page">
        <div class="subscribe-copy">
          <h1 class="<?= e(fit_cls('Get the newsletter')) ?>"><span class="fit-t">Get the newsletter</span></h1>
          <p class="lede">New posts and news from <?= e(setting('site.name')) ?>, sent to your inbox. No account needed.</p>
        </div>
        <div class="subscribe-form-wrap">
          <?= view('partials/subscribe_form', ['idp' => 'nl', 'source' => 'newsletter page', 'errors' => $errors, 'old' => $old, 'topics' => $topics]) ?>
        </div>
      </div>
    <?php endif ?>
  </div>
</section>
