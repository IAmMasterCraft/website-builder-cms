<?php /** @var array $rows */ ?>
<div class="page-head"><div><h1>Forms</h1><p>Your own forms: sign-ups, surveys, applications. Show one on a page with the “Form” section, or share its address.</p></div>
  <div class="actions"><a class="btn accent" href="/admin/forms/new"><?= icon('plus') ?> New form</a></div></div>
<div class="panel"><div class="table-wrap"><table class="data">
  <thead><tr><th scope="col">Form</th><th scope="col">State</th><th scope="col">Answers</th><th scope="col">Last answer</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="5" class="empty-row">No forms yet. <a href="/admin/forms/new">Make the first one</a>.</td></tr><?php endif ?>
  <?php foreach ($rows as $f): $shut = form_closed_to($f, null) === 'closed'; ?>
    <tr>
      <td class="title-cell"><a href="/admin/forms/<?= (int) $f['id'] ?>"><?= e($f['title']) ?></a><br><a class="muted small-text" href="<?= e(form_url($f)) ?>" target="_blank" rel="noopener"><?= e(form_url($f)) ?><span class="sr-only"> (opens in a new tab)</span></a></td>
      <td><?= $shut ? '<span class="badge">closed</span>' : '<span class="badge ok">open</span>' ?><?= $f['access'] === 'members' ? ' <span class="badge members">members</span>' : '' ?></td>
      <td class="tabular"><a href="/admin/forms/<?= (int) $f['id'] ?>/answers"><?= e(pluralise((int) $f['answers'], 'answer')) ?></a><?= (int) $f['unread'] > 0 ? ' <span class="badge warn">' . (int) $f['unread'] . ' unread</span>' : '' ?></td>
      <td class="tabular nowrap"><?= $f['last_at'] !== null ? e(fmt_datetime((string) $f['last_at'])) : '<span class="muted">none</span>' ?></td>
      <td class="actions-cell"><a class="btn tiny ghost" href="/admin/forms/<?= (int) $f['id'] ?>">Edit<span class="sr-only"> <?= e($f['title']) ?></span></a></td>
    </tr>
  <?php endforeach ?>
  </tbody></table></div></div>
