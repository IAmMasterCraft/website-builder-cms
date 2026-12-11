<?php /** @var array $areas @var array $values @var array $errors */ ?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/volunteers">Volunteers</a> /</p><h1>Volunteering areas</h1><p>The areas members can apply to volunteer in. One list for the whole site.</p></div></div>
<div class="form-layout">
  <div class="panel">
    <div class="table-wrap">
      <table class="data">
        <caption class="sr-only">Volunteering areas</caption>
        <thead><tr><th scope="col">Area</th><th scope="col">Status</th><th scope="col">Applications</th><th scope="col">Approved</th><th scope="col">Order</th></tr></thead>
        <tbody>
        <?php if (!$areas): ?><tr><td colspan="5" class="empty-row">No areas yet. Add the first one with the form.</td></tr><?php endif ?>
        <?php foreach ($areas as $a): ?>
          <tr>
            <td class="title-cell"><a href="/admin/volunteers/areas/<?= (int) $a['id'] ?>"><?= e($a['name']) ?></a><?php if ((string) $a['description'] !== ''): ?><br><span class="muted"><?= e(excerpt((string) $a['description'], 90)) ?></span><?php endif ?></td>
            <td><span class="badge <?= (int) $a['is_open'] ? 'ok' : 'draft' ?>"><?= (int) $a['is_open'] ? 'Open' : 'Closed' ?></span></td>
            <td class="tabular"><a href="/admin/volunteers?status=all&amp;area=<?= (int) $a['id'] ?>"><?= (int) $a['applications'] ?><span class="sr-only"> applications for <?= e($a['name']) ?></span></a></td>
            <td class="tabular"><?= (int) $a['approved'] ?></td>
            <td class="tabular"><?= (int) $a['sort'] ?></td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table>
    </div>
  </div>
  <form class="panel" id="new-area" method="post" action="/admin/volunteers/areas" novalidate>
    <?= csrf_field() ?>
    <div class="panel-head"><h2>Add an area</h2></div>
    <div class="panel-body fields">
      <?= view('admin/_volunteer_area_fields', ['values' => $values, 'errors' => $errors, 'prefix' => 'va']) ?>
      <div class="form-actions"><button class="btn accent" type="submit"><?= icon('plus') ?> Add area</button></div>
    </div>
  </form>
</div>
