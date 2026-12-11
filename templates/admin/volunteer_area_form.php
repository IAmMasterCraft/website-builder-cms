<?php /** @var array $area @var array $values @var array $errors @var int $applications */ ?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/volunteers">Volunteers</a> / <a href="/admin/volunteers/areas">Volunteering areas</a> /</p><h1><?= e((string) $area['name']) ?></h1>
  <p><?= e(pluralise($applications, 'application')) ?></p></div></div>
<div class="form-layout">
  <form class="panel" method="post" action="/admin/volunteers/areas/<?= (int) $area['id'] ?>" novalidate>
    <?= csrf_field() ?>
    <div class="panel-body fields">
      <?= view('admin/_volunteer_area_fields', ['values' => $values, 'errors' => $errors, 'prefix' => 'va']) ?>
      <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save area</button><a class="btn ghost" href="/admin/volunteers/areas">Cancel</a></div>
    </div>
  </form>
  <div class="side">
    <form class="panel panel-body" method="post" action="/admin/volunteers/areas/<?= (int) $area['id'] ?>/delete" data-confirm="Delete this area?">
      <?= csrf_field() ?>
      <h2>Delete area</h2>
      <?php if ($applications > 0): ?>
        <p class="muted">This area has applications, so it cannot be deleted. Untick “Open for applications” to close it.</p>
      <?php else: ?>
        <p class="muted">No one has applied for this area yet.</p>
        <button class="btn danger-ghost small" type="submit"><?= icon('trash') ?> Delete area</button>
      <?php endif ?>
    </form>
  </div>
</div>
