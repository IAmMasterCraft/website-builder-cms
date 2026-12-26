<?php /** @var list<Core\Mail\Message> $mails */ $most = 5; ?>
<?php if (!$mails): ?><div class="assist-row"><h3>Email</h3><p>No email goes out with this. Either nobody is told about a decision like this, or this person cannot receive email.</p></div><?php endif ?>
<?php foreach (array_slice($mails, 0, $most) as $m): ?>
  <div class="assist-row"><h3>Email that will be sent</h3>
    <dl class="booking-facts"><dt>To</dt><dd><?= e($m->toName !== '' ? "$m->toName <$m->toEmail>" : $m->toEmail) ?></dd><dt>Subject</dt><dd><?= e($m->subject) ?></dd><?php if ($m->attachments): ?><dt>Attached</dt><dd><?= e(implode(', ', array_column($m->attachments, 'name'))) ?></dd><?php endif ?></dl>
    <div class="assist-side is-after"><div class="assist-text"><?= e($m->text) ?></div></div></div>
<?php endforeach ?>
<?php if (count($mails) > $most): ?><div class="assist-row"><p><?= e(pluralise(count($mails) - $most, 'more email')) ?> like these, to other people.</p></div><?php endif ?>
