<?php /** @var array $x @var array $history @var array $others @var array $values @var array $errors @var bool $can_members */
$classes = workflow_badge_classes(true);
$decided = in_array($x['status'], ['approved', 'declined'], true);
$choice = (string) ($values['decision'] ?? ($decided ? $x['status'] : ''));
$note = (string) ($values['note'] ?? $x['admin_note']);
$words = ['pending' => 'Applied', 'approved' => 'Approved', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn by the member'];
?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/volunteers">Volunteers</a> /</p><h1><?= e(member_full_name($x)) ?>: <?= e($x['area_name']) ?></h1>
    <p><?= workflow_badge((string) $x['status'], VOLUNTEER_STATUSES, $classes) ?> <span class="tabular muted"><?= e($x['member_number'] ?? '') ?></span></p></div>
  <?php if ($can_members): ?><div class="actions"><a class="btn ghost" href="/admin/members/<?= (int) $x['member_id'] ?>"><?= icon('user') ?> Member’s page</a></div><?php endif ?>
</div>
<div class="booking-layout">
  <div class="thread">
    <section class="panel" aria-labelledby="vol-details"><div class="panel-head"><h2 id="vol-details">Application</h2></div><div class="panel-body">
      <dl class="booking-facts">
        <dt>Member</dt><dd><?= e(member_full_name($x)) ?><?= $x['member_number'] ? ' <span class="tabular muted">' . e($x['member_number']) . '</span>' : '' ?></dd>
        <dt>Email</dt><dd><a href="<?= e(mailto_url((string) $x['email'])) ?>"><?= e($x['email']) ?></a></dd>
        <?php if (feature_on('branches')): ?><dt><?= e(chapter_word(false)) ?></dt><dd><?= e($x['chapter_name'] ?? 'None') ?></dd><?php endif ?>
        <dt>Area</dt><dd><?= e($x['area_name']) ?></dd>
        <dt>Sent</dt><dd><time datetime="<?= e(iso_date((string) $x['created_at'])) ?>"><?= e(fmt_datetime((string) $x['created_at'])) ?></time></dd>
      </dl>
      <h3 class="h3">Skills and experience</h3><p class="message-body"><?= nl2br(e((string) $x['skills']), false) ?></p>
      <h3 class="h3">Availability</h3><p class="message-body"><?= nl2br(e((string) $x['availability']), false) ?></p>
      <?php if ($others): ?><h3 class="h3">Other applications from this member</h3>
        <ul><?php foreach ($others as $o): ?><li><a href="/admin/volunteers/<?= (int) $o['id'] ?>"><?= e($o['area_name']) ?></a>: <?= e(VOLUNTEER_STATUSES[$o['status']] ?? $o['status']) ?></li><?php endforeach ?></ul>
      <?php endif ?>
    </div></section>
    <section class="panel" aria-labelledby="vol-history"><div class="panel-head"><h2 id="vol-history">History</h2></div><div class="panel-body">
      <ol class="booking-history">
        <?php foreach ($history as $h): ?>
          <li><p><strong><?= e($h['status_from'] === $h['status_to'] ? 'Note changed' : ($words[$h['status_to']] ?? $h['status_to'])) ?></strong> <span class="muted"><time datetime="<?= e(iso_date((string) $h['created_at'])) ?>"><?= e(fmt_datetime((string) $h['created_at'])) ?></time>, <?= e($h['actor_name'] ?? 'former account') ?></span></p>
            <?php if ((string) $h['note'] !== ''): ?><p class="message-body"><?= nl2br(e((string) $h['note']), false) ?></p><?php endif ?></li>
        <?php endforeach ?>
      </ol>
    </div></section>
  </div>
  <div class="booking-actions">
    <?php if ($x['status'] === 'withdrawn'): ?>
      <section class="panel panel-body"><h2>Withdrawn</h2><p class="muted">The member withdrew this application, so it cannot be decided. They can apply again for this area.</p></section>
    <?php else: ?>
      <form class="panel" method="post" action="/admin/volunteers/<?= (int) $x['id'] ?>/decide" novalidate>
        <?= csrf_field() ?>
        <div class="panel-head"><h2><?= $decided ? 'Change the decision' : 'Decision' ?></h2></div>
        <div class="panel-body fields">
          <?php if (isset($errors['decision'])): ?><p class="error" id="vd-err"><?= e($errors['decision']) ?></p><?php endif ?>
          <fieldset class="field"<?= isset($errors['decision']) ? ' aria-describedby="vd-err"' : '' ?>><legend>Decision</legend>
            <label class="check-line"><input type="radio" name="decision" value="approved"<?= $choice === 'approved' ? ' checked' : '' ?>> <span>Approve</span></label>
            <label class="check-line"><input type="radio" name="decision" value="declined"<?= $choice === 'declined' ? ' checked' : '' ?>> <span>Decline</span></label>
          </fieldset>
          <?= field_html('note', 'Note for the member', 'textarea', $note, $errors['note'] ?? null, ['rows' => 4, 'max' => WORKFLOW_NOTE_MAX, 'hint' => 'Optional. The member sees it in their account and in the email.']) ?>
          <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save decision</button></div>
          <p class="hint">The member gets an email when the decision changes. Keeping the same decision with a new note only updates the note.</p>
        </div>
      </form>
    <?php endif ?>
  </div>
</div>
