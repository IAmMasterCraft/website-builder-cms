<?php /** @var string $uri @var string $key */ ?>
<ol class="two-step-steps">
  <li>Install an authenticator app on your phone, for example Google Authenticator, Microsoft Authenticator or 1Password.</li>
  <li>In the app, add an account and scan this code.
    <div class="two-step-qr" data-qr="<?= e($uri) ?>" role="img" aria-label="QR code for your authenticator app"></div>
    <p class="hint">Cannot scan it? Type this key into the app instead: <code><?= e($key) ?></code></p></li>
</ol>
<script type="module" src="<?= e(asset('assets/js/card.js')) ?>"></script>
