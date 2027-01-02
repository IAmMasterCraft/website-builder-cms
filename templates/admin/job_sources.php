<?php /** @var array $rows */ ?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/jobs">Jobs</a> / <a href="/admin/jobs/finder">Found jobs</a></p><h1>Job sources</h1><p>Employers’ own job lists. They are read every six hours; a job the employer takes down leaves the board within a day.</p></div>
  <div class="actions"><a class="btn accent" href="/admin/jobs/sources/new"><?= icon('plus') ?> Add a source</a></div></div>
<div class="panel"><div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Name</th><th scope="col">Confirmed</th><th scope="col">Last read</th><th scope="col">Listed</th><th scope="col">Waiting</th><th scope="col">On the board</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="7" class="empty-row">No sources yet.</td></tr><?php endif ?>
  <?php foreach ($rows as $s): ?>
    <tr><td><a href="/admin/jobs/sources/<?= (int) $s['id'] ?>"><?= e($s['name']) ?></a><br><span class="small-text muted"><?= e(JOB_SOURCE_KINDS[job_source_kind((string) $s['address'])['kind']][0]) ?><?= (int) $s['is_active'] ? '' : ', switched off' ?></span></td>
      <td><?= $s['role'] === 'service' ? 'Not an employer' : e(['' => 'Not yet', 'link' => 'Linked from its website', 'person' => 'By an administrator'][$s['confirmed_how']]) ?></td>
      <td><?= $s['last_run_at'] === null ? 'never' : e(fmt_datetime($s['last_run_at'])) ?><?php if ($s['last_error'] !== ''): ?><br><span class="badge bad">Problem</span> <span class="small-text"><?= e($s['last_error']) ?></span><?php endif ?></td>
      <td class="tabular"><?= (int) $s['last_found'] ?></td><td class="tabular"><?= (int) $s['waiting'] ?></td><td class="tabular"><?= (int) $s['live'] ?></td>
      <td class="actions-cell"><form class="inline-form" method="post" action="/admin/jobs/sources/<?= (int) $s['id'] ?>/read"><?= csrf_field() ?><button class="btn tiny ghost" type="submit">Read now<span class="sr-only">: <?= e($s['name']) ?></span></button></form></td></tr>
  <?php endforeach ?>
  </tbody></table></div></div>
