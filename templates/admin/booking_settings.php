<?php /** @var string $retention @var array $errors */ ?>
<div class="page-head"><div><h1>Booking settings</h1><p>How long booking requests are kept. Requests hold personal details, so keep them no longer than you need.</p></div>
  <div class="actions"><a class="btn ghost" href="/admin/bookings"><?= icon('calendar-check') ?> Bookings</a></div></div>
<form class="panel" method="post" action="/admin/settings/bookings" novalidate>
  <?= csrf_field() ?>
  <div class="panel-body fields">
    <?= field_html('retention_months', 'Delete requests this many months after they end', 'number', $retention, $errors['retention_months'] ?? null, ['min' => 0, 'max' => 120, 'hint' => 'Declined and completed requests count from when they were closed, confirmed ones from the appointment, unanswered ones from their last change. 0 keeps them until you delete them. Checked every night.']) ?>
    <p class="hint">The emails customers and admins get are under <a href="/admin/email-templates">Email templates</a> (group Bookings). The form lives at <a href="/book">/book</a>; Book buttons on services link to it.</p>
    <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save settings</button></div>
  </div>
</form>
