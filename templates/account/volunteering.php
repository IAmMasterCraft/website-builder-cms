<?php /** @var array $applications @var array $areas @var array $values @var array $errors */
$classes = workflow_badge_classes(false);
$chosen = array_map('strval', is_array($values['areas'] ?? null) ? $values['areas'] : []);
$fv = ['values' => array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $values), 'errors' => $errors];
?>
<p class="lede">Offer your time in the areas the organisation needs. Choose one or more areas, tell us what you are good at and when you are free, and an administrator will reply.</p>

<section class="dash-card" aria-labelledby="vol-mine">
  <div class="dash-card-head"><h2 id="vol-mine">My applications</h2></div>
  <?php if (!$applications): ?>
    <p class="muted">You have not applied to volunteer yet.</p>
  <?php else: ?>
    <div class="table-card"><table class="simple-table stack">
      <caption class="sr-only">Your volunteering applications</caption>
      <thead><tr><th scope="col">Area</th><th scope="col">Sent</th><th scope="col">Status</th><th scope="col">Note from us</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
      <?php foreach ($applications as $x): ?>
        <tr>
          <td><strong><?= e($x['area_name']) ?></strong></td>
          <td data-label="Sent"><time class="tabular" datetime="<?= e(iso_date((string) $x['created_at'])) ?>"><?= e(fmt_date((string) $x['created_at'])) ?></time></td>
          <td data-label="Status"><?= workflow_badge((string) $x['status'], VOLUNTEER_STATUSES, $classes) ?><?php if ($x['decided_at'] !== null && in_array($x['status'], ['approved', 'declined'], true)): ?><br><span class="muted small-text">on <?= e(fmt_date((string) $x['decided_at'])) ?></span><?php endif ?></td>
          <td data-label="Note from us"><?= (string) $x['admin_note'] !== '' ? nl2br(e((string) $x['admin_note']), false) : '<span class="muted">None</span>' ?></td>
          <td class="row-actions"><?php if (in_array($x['status'], VOLUNTEER_OPEN, true)): ?>
            <form method="post" action="/account/volunteering/<?= (int) $x['id'] ?>/withdraw" data-confirm="Withdraw your application for “<?= e($x['area_name']) ?>”?"><?= csrf_field() ?><button class="btn small ghost" type="submit">Withdraw<span class="sr-only"> application for <?= e($x['area_name']) ?></span></button></form>
          <?php endif ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
  <?php endif ?>
</section>

<section class="dash-card" id="apply" aria-labelledby="vol-apply">
  <div class="dash-card-head"><h2 id="vol-apply">Apply to volunteer</h2></div>
  <?php if (!$areas): ?>
    <p class="muted"><?= $applications ? 'You have applied for every open area. Thank you!' : 'There are no open volunteering areas at the moment. Please check again later.' ?></p>
  <?php else: ?>
    <?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?> Please fix the highlighted fields.</div><?php endif ?>
    <form class="form" method="post" action="/account/volunteering" novalidate>
      <?= csrf_field() ?>
      <fieldset class="field"<?= isset($errors['areas']) ? ' aria-describedby="vol-areas-err"' : '' ?>><legend>Areas <span class="muted">(choose one or more)</span></legend>
        <?php foreach ($areas as $a): ?>
          <label class="check-line"><input type="checkbox" name="areas[]" value="<?= (int) $a['id'] ?>"<?= in_array((string) $a['id'], $chosen, true) ? ' checked' : '' ?>> <span><strong><?= e($a['name']) ?></strong><?php if ((string) $a['description'] !== ''): ?><br><span class="muted"><?= e($a['description']) ?></span><?php endif ?></span></label>
        <?php endforeach ?>
        <?php if (isset($errors['areas'])): ?><p class="error" id="vol-areas-err"><?= e($errors['areas']) ?></p><?php endif ?>
      </fieldset>
      <?= view('partials/ffield', ['name' => 'skills', 'label' => 'Your skills and experience', 'type' => 'textarea', 'required' => true, 'hint' => 'For example: languages, first aid, driving, design, organising events.'] + $fv) ?>
      <?= view('partials/ffield', ['name' => 'availability', 'label' => 'When you are available', 'type' => 'textarea', 'required' => true, 'hint' => 'For example: weekday evenings, two Saturdays a month.'] + $fv) ?>
      <p class="hint muted">Each area you choose becomes its own application. You will get an email when an administrator decides, and you can withdraw at any time.</p>
      <p class="btn-row"><button class="btn accent" type="submit"><?= icon('send') ?> Send my application</button></p>
    </form>
  <?php endif ?>
</section>
