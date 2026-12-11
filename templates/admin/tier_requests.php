<?php /** @var array $rows @var int $total @var int $page @var int $per @var array $filters @var array $counts @var array $errors @var array $values @var bool $payments_on */
$pages = (int) ceil($total / $per);
$classes = workflow_badge_classes(true);
$keep = $filters['q'] !== '' ? ['q' => $filters['q']] : [];
$tabs = [];
foreach (TIER_STATUSES as $k => $label) {
    $tabs[$k] = [$k === 'pending' ? 'Waiting' : $label, $counts[$k]];
}
$tabs['all'] = ['All', array_sum($counts)];
$query = $keep + ($filters['status'] !== 'pending' ? ['status' => $filters['status']] : []);
$errorFor = (string) ($values['id'] ?? '');
?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/members">Members</a> /</p><h1>Membership type requests</h1><p>Members asking to move to another membership type. Approving changes their type at once<?= $payments_on ? '; dues for the new type apply from the next dues item, and charges they already have stay as they are' : '' ?>.</p></div>
  <div class="actions"><a class="btn ghost" href="<?= e(url_with('/admin/members/tier-requests.csv', $query, [])) ?>"><?= icon('download') ?> Export CSV</a></div></div>
<div class="panel">
  <?= tabs_html('/admin/members/tier-requests', 'status', $filters['status'], $tabs, $keep) ?>
  <form class="toolbar" method="get" action="/admin/members/tier-requests" role="search">
    <?php if ($filters['status'] !== 'pending'): ?><input type="hidden" name="status" value="<?= e($filters['status']) ?>"><?php endif ?>
    <label for="tq" class="sr-only">Search requests</label>
    <input type="search" id="tq" name="q" value="<?= e($filters['q']) ?>" placeholder="Name, email or member number" maxlength="100">
    <button class="btn small ghost" type="submit">Search</button>
  </form>
  <?php if (!$rows): ?><p class="empty-row">No requests here.</p><?php endif ?>
  <ul class="mod-list">
    <?php foreach ($rows as $r): $rid = (int) $r['id']; ?>
      <li id="request-<?= $rid ?>">
        <div class="mod-head">
          <div><h2 class="h3"><a href="/admin/members/<?= (int) $r['member_id'] ?>"><?= e(member_full_name($r)) ?></a>: <?= e($r['from_type'] !== '' ? $r['from_type'] : '(no type)') ?> to <?= e($r['to_type']) ?></h2>
            <?= meta_html([e($r['member_number'] ?? $r['email']), $r['chapter_name'] !== null ? e($r['chapter_name']) : '', 'asked ' . e(fmt_date((string) $r['created_at'])), $r['current_type'] !== $r['from_type'] ? 'type now ' . e($r['current_type']) : ''], 'meta-row muted small-text', 'p') ?></div>
          <?= workflow_badge((string) $r['status'], TIER_STATUSES, $classes) ?>
        </div>
        <?php if ((string) $r['reason'] !== ''): ?><p class="message-body"><?= nl2br(e((string) $r['reason']), false) ?></p><?php endif ?>
        <?php if ((string) $r['admin_note'] !== ''): ?><p class="small-text">Note to the member: <?= e((string) $r['admin_note']) ?><?= $r['decided_by_name'] !== null ? ' <span class="muted">(' . e($r['decided_by_name']) . ', ' . e(fmt_date((string) $r['decided_at'])) . ')</span>' : '' ?></p><?php endif ?>
        <?php if ($r['status'] === 'pending'): $err = $errorFor === (string) $rid ? ($errors['note'] ?? null) : null; ?>
          <form method="post" action="/admin/members/tier-requests/<?= $rid ?>/decide" class="fields" novalidate>
            <?= csrf_field() ?>
            <?= field_html('note', 'Note for the member (needed to decline)', 'textarea', $errorFor === (string) $rid ? (string) ($values['note'] ?? '') : '', $err, ['rows' => 2, 'max' => WORKFLOW_NOTE_MAX, 'prefix' => 'tr' . $rid]) ?>
            <div class="btn-row">
              <button class="btn small accent" type="submit" name="decision" value="approved"><?= icon('check') ?> Approve<span class="sr-only"> <?= e(member_full_name($r)) ?> as <?= e($r['to_type']) ?></span></button>
              <button class="btn small danger-ghost" type="submit" name="decision" value="declined">Decline<span class="sr-only"> the request of <?= e(member_full_name($r)) ?></span></button>
            </div>
          </form>
        <?php endif ?>
      </li>
    <?php endforeach ?>
  </ul>
  <div class="pager">
    <?= meta_html([e(pluralise($total, 'request')), $pages > 1 ? 'page ' . $page . ' of ' . $pages : ''], 'meta-inline tabular') ?>
    <span class="btn-row">
      <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(url_with('/admin/members/tier-requests', $query, ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
      <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(url_with('/admin/members/tier-requests', $query, ['page' => $page + 1])) ?>">Next</a><?php endif ?>
    </span>
  </div>
</div>
