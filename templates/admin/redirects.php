<?php /** @var array $rows @var string $q @var int $total @var int $page @var int $pages @var array $values @var array $errors */
$v = static fn (string $k): string => is_scalar($values[$k] ?? null) ? (string) $values[$k] : '';
?>
<div class="page-head"><div><h1>Redirects</h1><p>Send visitors from an old address to the right page. When you change the address of something published, Gather adds one for you.</p></div></div>
<?= form_errors_html($errors) ?>
<div class="form-layout">
  <section class="panel"><div class="panel-head wrap"><h2><?= e(pluralise($total, 'redirect')) ?></h2>
      <form method="get" action="/admin/redirects" role="search" class="btn-row"><label class="sr-only" for="r-q">Search redirects</label><input type="search" id="r-q" name="q" value="<?= e($q) ?>" placeholder="Search addresses"><button class="btn ghost small" type="submit">Search</button></form></div>
    <div class="table-wrap"><table class="data">
      <thead><tr><th scope="col">Old address</th><th scope="col">Goes to</th><th scope="col">Used</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="4" class="empty-row"><?= $q !== '' ? 'Nothing matches your search.' : 'No redirects yet.' ?></td></tr><?php endif ?>
      <?php foreach ($rows as $r): ?>
        <tr><td class="wrap-any"><code><?= e($r['from_path']) ?></code><?php if ((int) $r['is_auto'] === 1): ?> <span class="badge">automatic</span><?php endif ?><?php if ((int) $r['code'] === 302): ?> <span class="badge">temporary</span><?php endif ?></td>
          <td class="wrap-any"><a href="<?= e($r['to_path']) ?>"><?= e($r['to_path']) ?></a></td>
          <td class="tabular nowrap"><?= (int) $r['hits'] === 0 ? 'never' : e(pluralise((int) $r['hits'], 'time')) . ', last ' . e(fmt_date((string) $r['last_hit_at'])) ?></td>
          <td class="actions-cell"><form class="inline-form" method="post" action="/admin/redirects/<?= (int) $r['id'] ?>/delete" data-confirm="Delete the redirect from <?= e($r['from_path']) ?>?"><?= csrf_field() ?><button class="btn tiny danger-ghost" type="submit">Delete<span class="sr-only"> the redirect from <?= e($r['from_path']) ?></span></button></form></td></tr>
      <?php endforeach ?>
      </tbody></table></div>
    <?php if ($pages > 1): ?><nav class="panel-body btn-row" aria-label="Pages">
      <?php if ($page > 1): ?><a class="btn ghost small" href="<?= e(url_with('/admin/redirects', ['q' => $q ?: null], ['page' => $page - 1])) ?>">Newer</a><?php endif ?>
      <span class="muted tabular">Page <?= $page ?> of <?= $pages ?></span>
      <?php if ($page < $pages): ?><a class="btn ghost small" href="<?= e(url_with('/admin/redirects', ['q' => $q ?: null], ['page' => $page + 1])) ?>">Older</a><?php endif ?></nav><?php endif ?>
  </section>
  <div class="side">
    <form class="panel" id="add" method="post" action="/admin/redirects" novalidate>
      <?= csrf_field() ?>
      <div class="panel-head"><h2>Add a redirect</h2></div>
      <div class="panel-body fields">
        <?= field_html('from', 'Old address', 'text', $v('from'), $errors['from'] ?? null, ['required' => true, 'max' => 400, 'prefix' => 'r', 'hint' => 'The part after your domain, for example /about.html or /news.php?id=3']) ?>
        <?= field_html('to', 'Goes to', 'text', $v('to'), $errors['to'] ?? null, ['required' => true, 'max' => 500, 'prefix' => 'r', 'hint' => 'A page here, such as /about, or a full https:// address.']) ?>
        <?= field_html('code', 'Kind', 'select', $v('code') ?: '301', null, ['prefix' => 'r', 'options' => ['301' => 'Permanent', '302' => 'Temporary']]) ?>
        <button class="btn accent" type="submit"><?= icon('check') ?> Add</button>
      </div>
    </form>
    <form class="panel" id="many" method="post" action="/admin/redirects/import" novalidate>
      <?= csrf_field() ?>
      <div class="panel-head"><h2>Add many</h2></div>
      <div class="panel-body fields">
        <?= field_html('lines', 'One per line: old address, a space, new address', 'textarea', $v('lines'), $errors['lines'] ?? null, ['prefix' => 'r', 'rows' => 6, 'placeholder' => '/old-page /new-page']) ?>
        <button class="btn" type="submit">Add them</button>
      </div>
    </form>
  </div>
</div>
