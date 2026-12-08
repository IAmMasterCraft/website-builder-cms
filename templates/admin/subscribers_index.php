<?php /** @var list<array> $rows @var int $total @var int $page @var int $per @var string $status @var int $topic @var string $q @var array $counts @var list<array> $topics @var array<string,string> $suppressed */
$pages = (int) ceil($total / $per);
$tabs = ['' => ['All', array_sum($counts)], 'active' => ['Subscribed', $counts['active']], 'pending' => ['Waiting for confirmation', $counts['pending']], 'unsubscribed' => ['Unsubscribed', $counts['unsubscribed']]];
$labels = ['active' => 'subscribed', 'pending' => 'waiting', 'unsubscribed' => 'unsubscribed'];
$badge = ['active' => 'ok', 'pending' => 'warn', 'unsubscribed' => 'draft'];
$keep = array_filter(['status' => $status, 'topic' => $topic > 0 ? (string) $topic : '', 'q' => $q]);
?>
<div class="page-head"><div><h1>Subscribers</h1><p>People who signed up for the newsletter with their email only. They are not members. Each one confirmed with the link in their email (double opt-in); send them news with a campaign to “Newsletter subscribers”.</p></div>
  <div class="actions"><a class="btn ghost" href="/admin/newsletter-topics"><?= icon('tag') ?> Topics</a><a class="btn ghost" href="<?= e(url_with('/admin/subscribers.csv', array_filter(['status' => $status, 'topic' => $topic > 0 ? (string) $topic : '']), [])) ?>"><?= icon('download') ?> Export CSV</a></div></div>
<div class="panel">
  <?= tabs_html('/admin/subscribers', 'status', $status, $tabs, array_filter(['topic' => $topic > 0 ? (string) $topic : '', 'q' => $q])) ?>
  <form class="toolbar" method="get" action="/admin/subscribers" role="search">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif ?>
    <label for="sq" class="sr-only">Search subscribers</label><input type="search" id="sq" name="q" value="<?= e($q) ?>" placeholder="Email or first name" maxlength="100">
    <?php if ($topics): ?><label for="st" class="sr-only">Topic</label><select id="st" name="topic"><option value="">All topics</option><?php foreach ($topics as $t): ?><option value="<?= (int) $t['id'] ?>"<?= $topic === (int) $t['id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach ?></select><?php endif ?>
    <button class="btn small ghost" type="submit">Filter</button>
    <?php if ($keep): ?><a class="btn small ghost" href="/admin/subscribers">Clear</a><?php endif ?>
  </form>
  <div class="table-wrap" tabindex="0" role="region" aria-label="Subscribers">
    <table class="data">
      <thead><tr><th scope="col">Email</th><th scope="col">Name</th><th scope="col">Topics</th><th scope="col">Status</th><th scope="col">Signed up</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
        <?php if (!$rows): ?><tr><td colspan="6" class="empty-row">No subscribers here yet. Add a Subscribe section to a page, or rely on the box at the end of posts.</td></tr><?php endif ?>
        <?php foreach ($rows as $r): $sid = (int) $r['id']; ?>
          <tr>
            <td><?= e($r['email']) ?><?php if (demo_row('subscribers', (int) $r['id'])): ?> <span class="badge sample">Sample</span><?php endif ?><?php if (isset($suppressed[$r['email']])): ?><br><span class="muted small-text">Not mailed: <?= e($suppressed[$r['email']]) ?></span><?php endif ?></td>
            <td><?= e($r['first_name']) ?></td>
            <td><?= e((string) ($r['topic_names'] ?? '')) ?></td>
            <td><span class="badge <?= e($badge[$r['status']]) ?>"><?= e($labels[$r['status']]) ?></span></td>
            <td class="tabular"><?= e(fmt_date($r['created_at'])) ?></td>
            <td class="actions-cell">
              <a class="btn tiny ghost" href="/admin/subscribers/<?= $sid ?>/export">Data<span class="sr-only"> of <?= e($r['email']) ?></span></a>
              <?php if ($r['status'] !== 'unsubscribed'): ?><form class="inline-form" method="post" action="/admin/subscribers/<?= $sid ?>/unsubscribe" data-confirm="Unsubscribe <?= e($r['email']) ?>?"><?= csrf_field() ?><button class="btn tiny ghost" type="submit">Unsubscribe<span class="sr-only"> <?= e($r['email']) ?></span></button></form><?php endif ?>
              <form class="inline-form" method="post" action="/admin/subscribers/<?= $sid ?>/delete" data-confirm="Delete everything stored about <?= e($r['email']) ?>?"><?= csrf_field() ?><button class="btn tiny danger-ghost" type="submit">Delete<span class="sr-only"> <?= e($r['email']) ?></span></button></form>
            </td>
          </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?><div class="pager"><span class="tabular">Page <?= (int) $page ?> of <?= $pages ?></span><span class="btn-row">
    <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(url_with('/admin/subscribers', $keep, ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
    <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(url_with('/admin/subscribers', $keep, ['page' => $page + 1])) ?>">Next</a><?php endif ?>
  </span></div><?php endif ?>
  <div class="panel-body"><p class="hint">Sign-ups that are never confirmed are removed after <?= NEWSLETTER_CONFIRM_DAYS + 1 ?> days. Bounces and complaints are handled for subscribers as for everyone: see the <a href="/admin/email-suppressions">suppression list</a>.</p></div>
</div>
