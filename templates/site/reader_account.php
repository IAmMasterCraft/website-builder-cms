<?php /** @var array $user @var int $comments */ ?>
<section class="section">
  <div class="container narrow">
    <div class="auth-card">
      <h1 class="<?= e(fit_cls('Your reader account')) ?>"><span class="fit-t">Your reader account</span></h1>
      <p>You are signed in as <strong><?= e($user['display_name']) ?></strong> (<?= e($user['email']) ?>) and can comment on posts. You have written <?= e(pluralise($comments, 'comment')) ?>.</p>
      <form class="form" method="post" action="/comments/account/name">
        <?= csrf_field() ?>
        <div class="field"><label for="ra-name">Name shown with your comments</label><input type="text" id="ra-name" name="name" required maxlength="80" autocomplete="name" value="<?= e($user['display_name']) ?>"></div>
        <p><button class="btn" type="submit">Save name</button></p>
      </form>
      <h2 class="h4">Leave</h2>
      <div class="btn-row">
        <form method="post" action="/logout"><?= csrf_field() ?><button class="btn ghost" type="submit"><?= icon('logout') ?> Sign out</button></form>
        <form method="post" action="/comments/account/delete" data-confirm="Delete your reader account and the text of all your comments?"><?= csrf_field() ?><button class="btn ghost" type="submit"><?= icon('trash') ?> Delete my account</button></form>
      </div>
      <p class="hint muted">Deleting removes your name, email and the text of your comments. Replies from other people stay.</p>
    </div>
  </div>
</section>
