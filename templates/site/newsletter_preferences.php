<?php /** @var string $email @var ?array $sub @var string $token @var list<array> $topics @var list<int> $chosen */
$base = '/newsletter/preferences/' . $token; ?>
<section class="section">
  <div class="container narrow">
    <div class="auth-card prefs-card">
      <h1 class="<?= e(fit_cls('Newsletter preferences')) ?>"><span class="fit-t">Newsletter preferences</span></h1>
      <p>For <strong><?= e($email) ?></strong>.</p>
      <?php if ($sub === null): ?>
        <p>This address is not on the newsletter list. <a href="/newsletter">Sign up</a> to get it.</p>
      <?php elseif ($sub['status'] === 'unsubscribed'): ?>
        <p>You are unsubscribed and get no newsletters. To get them again, <a href="/newsletter">sign up</a> and confirm the email we send.</p>
      <?php elseif ($sub['status'] === 'pending'): ?>
        <p>Your subscription is waiting for confirmation: open the link in the email we sent. Nothing is sent until then.</p>
      <?php else: ?>
        <form class="form" method="post" action="<?= e($base) ?>">
          <?= csrf_field() ?>
          <div class="field"><label for="pf-first">First name <span class="muted">(optional)</span></label><input type="text" id="pf-first" name="first_name" maxlength="80" autocomplete="given-name" value="<?= e($sub['first_name']) ?>"></div>
          <?php if ($topics): ?>
            <fieldset class="field topic-choices"><legend>Send me</legend>
              <?php foreach ($topics as $t): ?>
                <label class="check-line"><input type="checkbox" name="topics[]" value="<?= (int) $t['id'] ?>"<?= in_array((int) $t['id'], $chosen, true) ? ' checked' : '' ?>> <span><?= e($t['name']) ?><?php if ((string) $t['description'] !== ''): ?> <span class="muted"><?= e($t['description']) ?></span><?php endif ?></span></label>
              <?php endforeach ?>
            </fieldset>
          <?php endif ?>
          <p><button class="btn accent" type="submit">Save preferences</button></p>
        </form>
        <h2 class="h4">Stop the newsletter</h2>
        <form method="post" action="<?= e($base) ?>/unsubscribe"><?= csrf_field() ?><button class="btn ghost" type="submit">Unsubscribe from everything</button></form>
      <?php endif ?>
      <?php if ($sub !== null): ?>
        <h2 class="h4">Your data</h2>
        <p>We keep your email, first name, topics, when and where you signed up, and which newsletters we sent you.</p>
        <div class="btn-row">
          <form method="post" action="<?= e($base) ?>/export"><?= csrf_field() ?><button class="btn ghost" type="submit"><?= icon('download') ?> Download my data</button></form>
          <form method="post" action="<?= e($base) ?>/delete" data-confirm="Delete everything we hold about this address?"><?= csrf_field() ?><button class="btn ghost" type="submit"><?= icon('trash') ?> Delete my data</button></form>
        </div>
        <?php if ($sub['status'] === 'unsubscribed'): ?><p class="hint muted">After deleting, we keep only a note that this address asked not to be emailed, so it is never added by mistake.</p><?php endif ?>
      <?php endif ?>
    </div>
  </div>
</section>
