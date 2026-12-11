<?php /** @var array $type @var array $values @var array $errors @var int $reports */ ?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/reports">Reports</a> / <a href="/admin/reports/types">Report types</a> /</p><h1><?= e((string) $type['name']) ?></h1>
  <p><?= e(pluralise($reports, 'report')) ?></p></div></div>
<div class="form-layout">
  <form class="panel" method="post" action="/admin/reports/types/<?= (int) $type['id'] ?>" novalidate>
    <?= csrf_field() ?>
    <div class="panel-body fields">
      <?= view('admin/_report_type_fields', ['values' => $values, 'errors' => $errors]) ?>
      <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save type</button><a class="btn ghost" href="/admin/reports/types">Cancel</a></div>
    </div>
  </form>
  <div class="side">
    <form class="panel panel-body" method="post" action="/admin/reports/types/<?= (int) $type['id'] ?>/delete" data-confirm="Delete this report type?">
      <?= csrf_field() ?>
      <h2>Delete type</h2>
      <?php if ($reports > 0): ?>
        <p class="muted">Reports use this type, so it cannot be deleted. Untick “Offered for new reports” to retire it.</p>
      <?php else: ?>
        <p class="muted">No report uses this type yet.</p>
        <button class="btn danger-ghost small" type="submit"><?= icon('trash') ?> Delete type</button>
      <?php endif ?>
    </form>
  </div>
</div>
