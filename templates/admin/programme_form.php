<?php /** @var array $programme @var array $groups @var array $values @var array $errors */ ?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/programmes">Programmes</a> /</p><h1><?= e((string) $programme['name']) ?></h1>
  <p><span class="badge <?= (int) $programme['published'] ? 'ok' : 'draft' ?>"><?= (int) $programme['published'] ? 'Published' : 'Not published' ?></span></p></div>
  <?php if ((int) $programme['published']): ?><div class="actions"><a class="btn ghost" href="/programmes/<?= e(rawurlencode((string) $programme['slug'])) ?>"><?= icon('external') ?> View page</a></div><?php endif ?></div>
<div class="form-layout">
  <form class="panel" method="post" action="/admin/programmes/<?= (int) $programme['id'] ?>" novalidate>
    <?= csrf_field() ?>
    <div class="panel-body fields">
      <?= view('admin/_programme_fields', ['values' => $values, 'errors' => $errors, 'groups' => $groups, 'prefix' => 'pr']) ?>
      <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save programme</button><a class="btn ghost" href="/admin/programmes">Cancel</a></div>
    </div>
  </form>
  <div class="side">
    <form class="panel panel-body" method="post" action="/admin/programmes/<?= (int) $programme['id'] ?>/delete" data-confirm="Delete this programme? The groups stay as they are.">
      <?= csrf_field() ?>
      <h2>Delete programme</h2>
      <p class="muted">Deletes the programme and its public page. The groups taking part are not changed.</p>
      <button class="btn danger-ghost small" type="submit"><?= icon('trash') ?> Delete programme</button>
    </form>
  </div>
</div>
