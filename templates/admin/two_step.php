<?php /** @var array $errors @var bool $on @var bool $super @var bool $enrolled @var bool $replacing @var bool $forced_off @var int $left @var string $uri @var string $key @var array $missing */
$pw = static fn (string $p): string => field_html($p . 'password', 'Your password', 'password', '', $errors[$p . 'password'] ?? null, ['required' => true, 'prefix' => 't', 'autocomplete' => 'current-password']);
$code = static fn (string $n, string $label, string $hint = ''): string => field_html($n, $label, 'text', '', $errors[$n] ?? null, ['required' => true, 'max' => 20, 'prefix' => 't', 'autocomplete' => 'one-time-code', 'hint' => $hint]);
?>
<div class="page-head"><div><h1>Two-step login</h1><p>Admins type a code from their phone as well as their password, so a stolen password is not enough to get in. Members are never asked.</p></div></div>
<?= form_errors_html($errors) ?>
<div class="form-layout">
  <div class="stack">
  <?php if ($super): ?>
    <form class="panel" method="post" action="/admin/two-step/switch" novalidate aria-labelledby="switch-h">
      <?= csrf_field() ?>
      <div class="panel-head"><h2 id="switch-h">For every admin</h2><span class="badge <?= $on ? 'ok' : '' ?>"><?= $on ? 'On' : 'Off' ?></span></div>
      <div class="panel-body fields">
      <?php if ($forced_off): ?>
        <p class="notice-box">Switched off in <code>config.php</code> (<code>'two_step' =&gt; false</code>). Remove that line to use it again.</p>
      <?php elseif ($on): ?>
        <?php if ($missing): ?><p>Not set up yet, and asked at their next visit: <?= e(implode(', ', array_column($missing, 'display_name'))) ?>.</p><?php endif ?>
        <p>Switching it off lets every admin in with a password alone. Authenticators are kept, in case you switch it on again.</p>
        <input type="hidden" name="on" value="0">
        <?= $pw('switch_') ?><?= $code('switch_code', 'Code from your app') ?>
        <div class="form-actions"><button class="btn danger-ghost" type="submit">Switch off</button></div>
      <?php else: ?>
        <p>Once it is on, each admin sets up their phone the next time they open the site. You set up yours now.</p>
        <input type="hidden" name="on" value="1">
        <?php if (!$enrolled): ?><?= view('partials/two_step_steps', ['uri' => $uri, 'key' => $key]) ?><?php endif ?>
        <?= $pw('switch_') ?><?= $code('switch_code', $enrolled ? 'Code from your app' : 'The 6-digit code your app shows') ?>
        <div class="form-actions"><button class="btn accent" type="submit"><?= icon('shield') ?> Switch on</button></div>
      <?php endif ?>
      </div>
    </form>
  <?php endif ?>
  <?php if ($on && $enrolled): ?>
    <section class="panel" id="yours" aria-labelledby="yours-h">
      <div class="panel-head"><h2 id="yours-h">Your authenticator</h2><span class="badge ok">Set up</span></div>
      <?php if ($replacing): ?>
      <form class="panel-body fields" method="post" action="/admin/two-step/setup" novalidate>
        <?= csrf_field() ?>
        <?= view('partials/two_step_steps', ['uri' => $uri, 'key' => $key]) ?>
        <?= $code('new_code', 'The 6-digit code the new app shows') ?>
        <div class="form-actions"><button class="btn accent" type="submit">Save the new authenticator</button></div>
      </form>
      <?php else: ?>
      <form class="panel-body fields" method="post" action="/admin/two-step/replace" novalidate>
        <?= csrf_field() ?>
        <h3>New phone</h3>
        <?= $pw('replace_') ?><?= $code('replace_code', 'Code from your current app', 'Or a recovery code, if the old phone is gone.') ?>
        <div class="form-actions"><button class="btn" type="submit">Set up another phone</button></div>
      </form>
      <?php endif ?>
    </section>
  <?php endif ?>
  </div>
  <?php if ($on && $enrolled): ?>
  <form class="panel side" method="post" action="/admin/two-step/recovery" novalidate aria-labelledby="rec-h">
    <?= csrf_field() ?>
    <div class="panel-head"><h2 id="rec-h">Recovery codes</h2></div>
    <div class="panel-body fields">
      <p>You have <strong><?= e(pluralise($left, 'unused code')) ?></strong>. Each one lets you in once without your phone.</p>
      <?= $pw('recovery_') ?><?= $code('recovery_code', 'Code from your app') ?>
      <div class="form-actions"><button class="btn ghost" type="submit">Make new codes</button></div>
    </div>
  </form>
  <?php endif ?>
</div>
