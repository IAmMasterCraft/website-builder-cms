<?php /** @var list<string> $codes @var string $message */ ?>
<div class="page-head"><div><h1>Your recovery codes</h1><p role="status"><?= e($message) ?></p></div></div>
<section class="panel"><div class="panel-body">
  <?= view('partials/recovery_codes', ['codes' => $codes]) ?>
  <p><a class="btn accent" href="/admin/two-step">I have saved them</a></p>
</div></section>
