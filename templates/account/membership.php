<?php /** @var array $member @var array $choices @var ?array $pending @var array $requests @var array $values @var array $errors @var bool $payments_on */
$classes = workflow_badge_classes(false);
$fv = ['values' => array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $values), 'errors' => $errors];
?>
<section class="dash-card" aria-labelledby="tier-now">
  <div class="dash-card-head"><h2 id="tier-now">Your membership type</h2></div>
  <p class="lede"><strong><?= e((string) $member['membership_type']) ?></strong></p>
  <?php if ($payments_on): ?><p class="muted">Dues follow your membership type. After a change, dues for the new type apply from the next dues we send out; anything you already owe stays as it is.</p><?php endif ?>
</section>

<section class="dash-card" id="change" aria-labelledby="tier-change">
  <div class="dash-card-head"><h2 id="tier-change">Ask to change your type</h2></div>
  <?php if ($pending !== null): ?>
    <p>You asked to move to <strong><?= e((string) $pending['to_type']) ?></strong> on <?= e(fmt_date((string) $pending['created_at'])) ?>. <?= workflow_badge('pending', TIER_STATUSES, $classes) ?></p>
    <p class="muted">An administrator will review it and email you. You can send another request once this one is decided or withdrawn.</p>
    <form method="post" action="/account/membership/<?= (int) $pending['id'] ?>/withdraw" data-confirm="Withdraw your request to move to <?= e((string) $pending['to_type']) ?>?"><?= csrf_field() ?><button class="btn small ghost" type="submit">Withdraw my request</button></form>
  <?php elseif (!$choices): ?>
    <p class="muted">There is no other membership type to choose at the moment.</p>
  <?php else: ?>
    <?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?> Please fix the highlighted fields.</div><?php endif ?>
    <form class="form" method="post" action="/account/membership" novalidate>
      <?= csrf_field() ?>
      <?= view('partials/ffield', ['name' => 'to_type', 'label' => 'The type you would like', 'type' => 'select', 'required' => true, 'options' => array_combine($choices, $choices)] + $fv) ?>
      <?= view('partials/ffield', ['name' => 'reason', 'label' => 'Anything we should know', 'type' => 'textarea', 'hint' => 'Up to 1,000 characters.'] + $fv) ?>
      <p class="hint muted">An administrator approves or declines your request; you will get an email either way.</p>
      <p class="btn-row"><button class="btn accent" type="submit"><?= icon('send') ?> Send my request</button></p>
    </form>
  <?php endif ?>
</section>

<?php if ($requests): ?>
<section class="dash-card" aria-labelledby="tier-history">
  <div class="dash-card-head"><h2 id="tier-history">Your requests</h2></div>
  <div class="table-card"><table class="simple-table stack">
    <caption class="sr-only">Your membership type requests</caption>
    <thead><tr><th scope="col">Asked for</th><th scope="col">Sent</th><th scope="col">Status</th><th scope="col">Note from us</th></tr></thead>
    <tbody>
    <?php foreach ($requests as $r): ?>
      <tr>
        <td><strong><?= e((string) $r['to_type']) ?></strong><?php if ((string) $r['from_type'] !== ''): ?><br><span class="muted small-text">from <?= e((string) $r['from_type']) ?></span><?php endif ?></td>
        <td data-label="Sent"><time class="tabular" datetime="<?= e(iso_date((string) $r['created_at'])) ?>"><?= e(fmt_date((string) $r['created_at'])) ?></time></td>
        <td data-label="Status"><?= workflow_badge((string) $r['status'], TIER_STATUSES, $classes) ?></td>
        <td data-label="Note from us"><?= (string) $r['admin_note'] !== '' ? nl2br(e((string) $r['admin_note']), false) : '<span class="muted">None</span>' ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table></div>
</section>
<?php endif ?>
