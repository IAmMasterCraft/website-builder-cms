<?php /** @var array $types @var array $values @var array $errors */ ?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/reports">Reports</a> /</p><h1>Report types</h1><p>The kinds of report admins and Officers can send. One list for the whole site.</p></div></div>
<div class="form-layout">
  <div class="panel">
    <div class="table-wrap">
      <table class="data">
        <caption class="sr-only">Report types</caption>
        <thead><tr><th scope="col">Type</th><th scope="col">Status</th><th scope="col">Reports</th><th scope="col">Order</th></tr></thead>
        <tbody>
        <?php if (!$types): ?><tr><td colspan="4" class="empty-row">No types yet. Add the first one with the form.</td></tr><?php endif ?>
        <?php foreach ($types as $t): ?>
          <tr>
            <td class="title-cell"><a href="/admin/reports/types/<?= (int) $t['id'] ?>"><?= e($t['name']) ?></a></td>
            <td><span class="badge <?= (int) $t['is_active'] ? 'ok' : 'draft' ?>"><?= (int) $t['is_active'] ? 'Offered' : 'Retired' ?></span></td>
            <td class="tabular"><a href="/admin/reports?status=all&amp;type=<?= (int) $t['id'] ?>"><?= (int) $t['reports'] ?><span class="sr-only"> reports of type <?= e($t['name']) ?></span></a></td>
            <td class="tabular"><?= (int) $t['sort'] ?></td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table>
    </div>
  </div>
  <form class="panel" id="new-type" method="post" action="/admin/reports/types" novalidate>
    <?= csrf_field() ?>
    <div class="panel-head"><h2>Add a type</h2></div>
    <div class="panel-body fields">
      <?= view('admin/_report_type_fields', ['values' => $values, 'errors' => $errors]) ?>
      <div class="form-actions"><button class="btn accent" type="submit"><?= icon('plus') ?> Add type</button></div>
    </div>
  </form>
</div>
