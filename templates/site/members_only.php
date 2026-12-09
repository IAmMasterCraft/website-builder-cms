<section class="section">
  <div class="container narrow error-page">
    <h1 class="<?= e(fit_cls((string) t('members.only'))) ?>"><?= fit_in((string) t('members.only')) ?></h1>
    <?= lead_in_html('Members area', t('members.login_to_view'), ' class="lede"') ?>
    <p><a class="btn" href="/login?next=<?= e(rawurlencode(request_path())) ?>">Log in</a> <a class="btn ghost" href="/join">Become a member</a></p>
  </div>
</section>
