<?php /** @var array $programmes @var array $groups @var array $values @var array $errors */ ?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/partners">Partner offers</a> /</p><h1>Programmes</h1><p>The programmes partner groups take part in. Each published programme has a public page listing its groups, and groups see their programmes in their account.</p></div>
  <div class="actions"><a class="btn ghost" href="/programmes"><?= icon('external') ?> Public page</a></div></div>
<div class="form-layout">
  <div class="panel">
    <div class="table-wrap">
      <table class="data">
        <caption class="sr-only">Programmes</caption>
        <thead><tr><th scope="col">Programme</th><th scope="col">Status</th><th scope="col">Groups</th><th scope="col">Order</th></tr></thead>
        <tbody>
        <?php if (!$programmes): ?><tr><td colspan="4" class="empty-row">No programmes yet. Add the first one with the form.</td></tr><?php endif ?>
        <?php foreach ($programmes as $pr): ?>
          <tr>
            <td class="title-cell"><a href="/admin/programmes/<?= (int) $pr['id'] ?>"><?= e($pr['name']) ?></a><br><span class="muted">/programmes/<?= e($pr['slug']) ?></span></td>
            <td><span class="badge <?= (int) $pr['published'] ? 'ok' : 'draft' ?>"><?= (int) $pr['published'] ? 'Published' : 'Not published' ?></span></td>
            <td class="tabular"><?= (int) $pr['groups_count'] ?></td>
            <td class="tabular"><?= (int) $pr['sort'] ?></td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table>
    </div>
  </div>
  <form class="panel" id="new-programme" method="post" action="/admin/programmes" novalidate>
    <?= csrf_field() ?>
    <div class="panel-head"><h2>Add a programme</h2></div>
    <div class="panel-body fields">
      <?= view('admin/_programme_fields', ['values' => $values, 'errors' => $errors, 'groups' => $groups, 'prefix' => 'pr']) ?>
      <div class="form-actions"><button class="btn accent" type="submit"><?= icon('plus') ?> Add programme</button></div>
    </div>
  </form>
</div>
