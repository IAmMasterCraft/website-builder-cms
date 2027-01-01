<?php /** @var array $b @var array $events @var ?array $service @var array $user @var array $values @var array $errors @var string $suggest_start @var mixed $suggest_minutes */
$err = static fn (string $k): ?string => $errors[$k] ?? null;
$badge = ['new' => 'warn', 'replied' => 'scheduled', 'confirmed' => 'ok', 'declined' => 'cancelled', 'completed' => 'draft'];
$open = in_array($b['status'], ['new', 'replied', 'confirmed'], true);
$what = $b['kind'] === 'enquiry' ? 'Question' : 'Booking request';
$eventText = ['received' => 'Request received', 'reply' => 'Reply sent', 'confirmed' => 'Confirmed by email with a calendar file', 'declined' => 'Declined by email', 'completed' => 'Marked as completed', 'reopened' => 'Reopened', 'note' => 'Note'];
?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/bookings">Bookings</a></p><h1><?= e($what) ?> from <?= e($b['name']) ?></h1>
    <p><span class="badge <?= e($badge[$b['status']]) ?>"><?= e(BOOKING_STATUSES[$b['status']]) ?></span> <span class="tabular muted"><?= e($b['ref']) ?></span></p></div>
  <div class="actions">
    <?php if ($open && Admin\Assistant::offered()): ?><a class="btn ghost" href="/admin/assistant?about=booking&amp;id=<?= (int) $b['id'] ?>"><?= icon('sparkles') ?> Ask the assistant</a><?php endif ?>
    <?php if ($b['status'] === 'confirmed' || $b['status'] === 'replied'): ?>
      <form method="post" action="/admin/bookings/<?= (int) $b['id'] ?>/complete"><?= csrf_field() ?><button class="btn ghost" type="submit"><?= icon('check') ?> Mark completed</button></form>
    <?php elseif (!$open): ?>
      <form method="post" action="/admin/bookings/<?= (int) $b['id'] ?>/reopen"><?= csrf_field() ?><button class="btn ghost" type="submit">Reopen</button></form>
    <?php endif ?>
    <form method="post" action="/admin/bookings/<?= (int) $b['id'] ?>/delete" data-confirm="Delete this request and its history? This cannot be undone."><?= csrf_field() ?><button class="btn danger-ghost" type="submit"><?= icon('trash') ?> Delete</button></form>
  </div>
</div>
<div class="booking-layout">
  <div class="thread">
    <section class="panel" aria-labelledby="bk-details"><div class="panel-head"><h2 id="bk-details">Request</h2></div><div class="panel-body">
      <dl class="booking-facts">
        <dt>Name</dt><dd><?= e($b['name']) ?></dd>
        <dt>Email</dt><dd><a href="<?= e(mailto_url((string) $b['email'])) ?>"><?= e($b['email']) ?></a></dd>
        <?php if ($b['phone'] !== ''): ?><dt>Phone</dt><dd><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $b['phone'])) ?>"><?= e($b['phone']) ?></a></dd><?php endif ?>
        <dt>Service</dt><dd><?= $b['service_name'] !== '' ? e($b['service_name']) . ($service !== null ? ' <span class="muted">(' . e(implode(', ', array_filter([service_price_label($service), service_duration_label($service['duration_minutes'] !== null ? (int) $service['duration_minutes'] : null)]))) . ')</span>' : '') : '<span class="muted">Not chosen</span>' ?></dd>
        <dt>Days that suit</dt><dd><?= e(booking_preferred_text($b['preferred']) ?: 'None given') ?></dd>
        <?php if ($b['status'] === 'confirmed' && $b['confirmed_start']): ?><dt>Confirmed for</dt><dd><strong><?= e(fmt_datetime($b['confirmed_start'])) ?></strong>, <?= e(service_duration_label((int) $b['confirmed_minutes'])) ?></dd><?php endif ?>
        <dt>Received</dt><dd><time datetime="<?= e(iso_date($b['created_at'])) ?>"><?= e(fmt_datetime($b['created_at'])) ?></time></dd>
        <dt>Consent</dt><dd>Agreed to the use of their details for this request on <?= e(fmt_datetime($b['consent_at'])) ?></dd>
      </dl>
      <?php if ((string) $b['message'] !== ''): ?><h3 class="h3">Message</h3><p class="message-body"><?= nl2br(e($b['message'])) ?></p><?php endif ?>
    </div></section>
    <section class="panel" aria-labelledby="bk-history"><div class="panel-head"><h2 id="bk-history">History</h2></div><div class="panel-body">
      <ol class="booking-history">
        <?php foreach ($events as $ev): ?>
          <li><p><strong><?= e($eventText[$ev['event_type']] ?? $ev['event_type']) ?></strong> <span class="muted"><time datetime="<?= e(iso_date($ev['created_at'])) ?>"><?= e(fmt_datetime($ev['created_at'])) ?></time><?= $ev['user_id'] !== null || $ev['display_name'] !== null ? ', ' . e($ev['display_name'] ?? 'former admin') : '' ?></span></p>
            <?php if ($ev['subject'] !== ''): ?><p class="small-text muted">Subject: <?= e($ev['subject']) ?></p><?php endif ?>
            <?php if ((string) $ev['body'] !== ''): ?><p class="message-body"><?= nl2br(e($ev['body'])) ?></p><?php endif ?></li>
        <?php endforeach ?>
      </ol>
    </div></section>
    <form class="panel" id="notes" method="post" action="/admin/bookings/<?= (int) $b['id'] ?>/notes">
      <?= csrf_field() ?>
      <div class="panel-head"><h2>Notes</h2></div>
      <div class="panel-body fields">
        <?= field_html('notes', 'Notes for the team', 'textarea', (string) ($b['notes'] ?? ''), null, ['rows' => 3, 'max' => 5000, 'hint' => 'Only admins see these.']) ?>
        <div class="form-actions"><button class="btn ghost" type="submit">Save notes</button></div>
      </div>
    </form>
  </div>
  <div class="booking-actions">
    <?php if ($open): ?>
      <form class="panel" id="confirm" method="post" action="/admin/bookings/<?= (int) $b['id'] ?>/confirm" novalidate>
        <?= csrf_field() ?>
        <div class="panel-head"><h2><?= $b['status'] === 'confirmed' ? 'Change the time' : 'Confirm a time' ?></h2></div>
        <div class="panel-body fields">
          <?= field_html('start', 'Date and time', 'datetime-local', $values['start'] ?? $suggest_start, $err('start'), ['required' => true, 'hint' => 'Site time (' . site_tz()->getName() . ').']) ?>
          <?= field_html('minutes', 'Duration in minutes', 'number', (string) ($values['minutes'] ?? $suggest_minutes), $err('minutes'), ['min' => 5, 'max' => 1440, 'required' => true]) ?>
          <?= field_html('message', 'Note to the customer', 'textarea', $values['confirm_message'] ?? '', null, ['rows' => 3, 'max' => 10000, 'prefix' => 'cf', 'hint' => 'Optional. Template “Booking confirmed”; a calendar file is attached.']) ?>
          <div class="form-actions"><button class="btn accent" type="submit"><?= icon('calendar-check') ?> <?= $b['status'] === 'confirmed' ? 'Send the new time' : 'Confirm and email' ?></button></div>
        </div>
      </form>
      <form class="panel" id="reply" method="post" action="/admin/bookings/<?= (int) $b['id'] ?>/reply" novalidate>
        <?= csrf_field() ?>
        <div class="panel-head"><h2>Reply by email</h2></div>
        <div class="panel-body fields">
          <?= field_html('subject', 'Subject', 'text', $values['subject'] ?? 'Re: your request ' . $b['ref'], $err('subject'), ['max' => 200, 'prefix' => 'rp']) ?>
          <?= field_html('message', 'Your reply', 'textarea', $values['message'] ?? '', $err('message'), ['rows' => 6, 'max' => 10000, 'prefix' => 'rp', 'hint' => 'To ask a question or offer other times. Template “Reply from the bookings inbox”.']) ?>
          <div class="form-actions"><button class="btn ghost" type="submit"><?= icon('mail') ?> Send reply</button></div>
        </div>
      </form>
      <details class="panel panel-body">
        <summary>Decline the request</summary>
        <form method="post" action="/admin/bookings/<?= (int) $b['id'] ?>/decline" class="fields">
          <?= csrf_field() ?>
          <?= field_html('message', 'Reason or another suggestion', 'textarea', '', null, ['rows' => 3, 'max' => 10000, 'prefix' => 'dc', 'hint' => 'Optional. Template “Booking declined”.']) ?>
          <div class="form-actions"><button class="btn danger-ghost" type="submit">Decline and email</button></div>
        </form>
      </details>
    <?php else: ?>
      <div class="panel panel-body"><p>This request is <?= e(strtolower(BOOKING_STATUSES[$b['status']])) ?>. Reopen it to reply or confirm a time.</p></div>
    <?php endif ?>
  </div>
</div>
