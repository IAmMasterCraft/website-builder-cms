<?php /** @var string $problem @var bool $owner */ ?>
<section class="panel" aria-labelledby="as-setup"><div class="panel-head"><h2 id="as-setup">Not ready yet</h2></div><div class="panel-body">
  <p><?= e($problem) ?></p>
  <?php if ($owner): ?><p class="btn-row"><a class="btn accent" href="/admin/settings/assistant"><?= icon('settings') ?> Open the settings</a></p><?php else: ?><p>Ask a super admin to do this.</p><?php endif ?>
</div></section>
