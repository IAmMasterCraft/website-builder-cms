<?php /** @var array $rows @var string $status @var string $q @var int $total @var array $counts @var array $upcoming @var int $page @var int $per @var bool $emails_on @var int $retention */
$pages = (int) ceil($total / $per);
$badge = ['new' => 'warn', 'replied' => 'scheduled', 'confirmed' => 'ok', 'declined' => 'cancelled', 'completed' => 'draft'];
$tabs = ['' => ['All', array_sum($counts)]];
foreach (BOOKING_STATUSES as $k => $label) {
    $tabs[$k] = [$label, $counts[$k]];
}
?>
<div class="page-head"><div><h1>Bookings</h1><p>Booking requests and questions sent with the form at <a href="/book">/book</a>. Nothing is booked until you confirm a time.</p></div>
  <div class="actions"><a class="btn ghost" href="<?= e(url_with('/admin/bookings.csv', $status !== '' ? ['status' => $status] : [], [])) ?>"><?= icon('download') ?> Export CSV</a></div></div>
<?php if ($upcoming): ?>
  <section class="panel" aria-labelledby="bk-upcoming">
    <div class="panel-head"><h2 id="bk-upcoming">Coming up</h2></div>
    <ul class="inbox-list">
      <?php foreach ($upcoming as $b): ?>
        <li><a href="/admin/bookings/<?= (int) $b['id'] ?>">
          <span class="inbox-from"><?= e($b['name']) ?></span>
          <span class="inbox-subject"><?= e($b['service_name'] !== '' ? $b['service_name'] : 'Booking') ?></span>
          <span class="inbox-meta"><time class="tabular" datetime="<?= e(iso_date($b['confirmed_start'])) ?>"><?= e(fmt_datetime($b['confirmed_start'])) ?></time></span>
        </a></li>
      <?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
<div class="panel">
  <?= tabs_html('/admin/bookings', 'status', $status, $tabs, ['q' => $q]) ?>
  <form class="toolbar" method="get" action="/admin/bookings" role="search">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif ?>
    <label for="bq" class="sr-only">Search requests</label><input type="search" id="bq" name="q" value="<?= e($q) ?>" placeholder="Reference, name, email or text" maxlength="100">
    <button class="btn small ghost" type="submit">Search</button>
  </form>
  <ul class="inbox-list">
    <?php if (!$rows): ?><li class="empty-row">No requests here.</li><?php endif ?>
    <?php foreach ($rows as $b): $pref = booking_preferred_text($b['preferred']); ?>
      <li class="<?= $b['status'] === 'new' ? 'unread' : '' ?>">
        <a href="/admin/bookings/<?= (int) $b['id'] ?>">
          <span class="inbox-from"><?php if ($b['status'] === 'new'): ?><span class="unread-dot" aria-hidden="true"></span><?php endif ?><?= e($b['name']) ?></span>
          <span class="inbox-subject"><?= e($b['kind'] === 'enquiry' ? 'Question' : 'Booking') ?><?= $b['service_name'] !== '' ? ': ' . e($b['service_name']) : '' ?>
            <span class="muted"><?= e($b['status'] === 'confirmed' && $b['confirmed_start'] ? 'for ' . fmt_datetime($b['confirmed_start']) : ($pref !== '' ? 'prefers ' . excerpt($pref, 70) : excerpt((string) $b['message'], 70))) ?></span></span>
          <span class="inbox-meta"><?php if (demo_row('bookings', (int) $b['id'])): ?><span class="badge sample">Sample</span> <?php endif ?><span class="badge <?= e($badge[$b['status']]) ?>"><?= e(BOOKING_STATUSES[$b['status']]) ?></span> <span class="tabular muted"><?= e($b['ref']) ?></span> <time class="tabular" datetime="<?= e(iso_date($b['created_at'])) ?>"><?= e(fmt_date($b['created_at'], 'j M, H:i')) ?></time></span>
        </a>
      </li>
    <?php endforeach ?>
  </ul>
  <?php if ($pages > 1): ?><div class="pager"><span class="tabular">Page <?= (int) $page ?> of <?= $pages ?></span><span class="btn-row">
    <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(url_with('/admin/bookings', ['status' => $status, 'q' => $q], ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
    <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(url_with('/admin/bookings', ['status' => $status, 'q' => $q], ['page' => $page + 1])) ?>">Next</a><?php endif ?>
  </span></div><?php endif ?>
</div>
<form class="panel panel-body pref-form" method="post" action="/admin/bookings/preferences" id="booking-emails">
  <?= csrf_field() ?>
  <?= field_html('booking_emails', 'Email me about new requests', 'checkbox', $emails_on ? '1' : '0', null, ['hint' => 'At most one email every 15 minutes, listing the new requests.']) ?>
  <button class="btn small ghost" type="submit"><?= icon('check') ?> Save</button>
  <p class="hint"><?= $retention > 0 ? 'Requests are deleted ' . e(pluralise($retention, 'month')) . ' after they end.' : 'Requests are kept until you delete them.' ?><?php if (user_can(current_user(), 'super_admin')): ?> Change this in <a href="/admin/settings/bookings">Booking settings</a>.<?php endif ?></p>
</form>
