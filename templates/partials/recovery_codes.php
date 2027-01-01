<?php /** @var list<string> $codes */ ?>
<p>If you lose your phone, each of these codes lets you in once. <strong>They are shown only now.</strong> Save them in a password manager or print them, and keep them away from your phone.</p>
<ul class="recovery-codes"><?php foreach ($codes as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach ?></ul>
