<?php /** @var array $proposal @var bool $editable @var array $files @var array $history @var ?array $project @var array $values @var array $errors @var array $submitter */
$x = $proposal;
$words = ['submitted' => 'Sent', 'under_review' => 'Under review', 'more_info' => 'More information needed', 'approved' => 'Approved', 'declined' => 'Declined'];
?>
<p><a href="/account/proposals"><?= icon('chevron-left') ?> My proposals</a></p>
<section class="dash-card" aria-labelledby="prop-status">
  <div class="dash-card-head"><h2 id="prop-status">Status</h2><?= workflow_badge((string) $x['status'], PROPOSAL_STATUSES, proposal_badge_classes(false)) ?></div>
  <?php if ((string) $x['admin_note'] !== '' && in_array($x['status'], ['more_info', 'approved', 'declined', 'under_review'], true)): ?>
    <div class="notice <?= $x['status'] === 'more_info' ? 'warn' : 'info' ?>"><p><strong>A note from us:</strong></p><p class="message-body"><?= nl2br(e((string) $x['admin_note']), false) ?></p></div>
  <?php endif ?>
  <p><?= match ((string) $x['status']) {
      'submitted' => 'We have your proposal. You can still change it below until we start reviewing it.',
      'under_review' => 'We are reviewing your proposal. We will email you when its status changes.',
      'more_info' => 'Please add what we asked for in the form below and save it: it then comes back to us.',
      'approved' => 'Your proposal was approved. Thank you!',
      default => 'Thank you for taking the time to send this proposal.',
  } ?></p>
  <?php if ($project !== null && $project['status'] === 'published'): ?><p><?= icon('sprout') ?> It is now a project: <a href="/<?= e((string) $project['base']) ?>/<?= e((string) $project['slug']) ?>"><?= e($project['title']) ?></a>.</p><?php endif ?>
  <?php if ($history): ?>
    <h3 class="h3">History</h3>
    <ol class="history-list">
      <?php foreach ($history as $h): ?>
        <li><strong><?= e($h['status_from'] === $h['status_to'] ? 'Updated' : ($words[$h['status_to']] ?? $h['status_to'])) ?></strong> <span class="muted"><time datetime="<?= e(iso_date($h['created_at'])) ?>"><?= e(fmt_datetime($h['created_at'])) ?></time>, <?= e($h['by']) ?></span>
          <?php if ($h['note'] !== ''): ?><br><span class="message-body"><?= nl2br(e($h['note']), false) ?></span><?php endif ?></li>
      <?php endforeach ?>
    </ol>
  <?php endif ?>
</section>

<?php if ($editable): ?>
  <section class="dash-card" id="proposal-form" aria-labelledby="prop-edit">
    <div class="dash-card-head"><h2 id="prop-edit">Change your proposal</h2></div>
    <?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?> Please fix the highlighted fields. If you chose files, choose them again.</div><?php endif ?>
    <form class="form" method="post" action="/account/proposals/<?= (int) $x['id'] ?>" enctype="multipart/form-data" novalidate>
      <?= csrf_field() ?>
      <?= view('account/_proposal_fields', ['values' => $values, 'errors' => $errors, 'files' => $files, 'currency' => $submitter['kind'] === 'member' || !feature_on('branches') ? (string) $x['currency'] : null, 'is_group' => $submitter['kind'] === 'group']) ?>
      <p class="btn-row"><button class="btn accent" type="submit"><?= icon('check') ?> <?= $x['status'] === 'more_info' ? 'Save and send back' : 'Save changes' ?></button></p>
    </form>
  </section>
<?php else: ?>
  <section class="dash-card" aria-labelledby="prop-view">
    <div class="dash-card-head"><h2 id="prop-view"><?= e($x['title']) ?></h2></div>
    <dl class="facts">
      <dt>Where</dt><dd><?= e(proposal_place($x)) ?: '—' ?></dd>
      <dt>People affected</dt><dd><?= e($x['people_affected']) ?></dd>
      <dt>Rough cost</dt><dd><?= $x['cost_minor'] !== null ? e(money((int) $x['cost_minor'], (string) $x['currency'])) : 'Not given' ?></dd>
      <dt>Sent</dt><dd><?= e(fmt_date((string) $x['created_at'])) ?></dd>
    </dl>
    <h3 class="h3">The problem or need</h3><p class="message-body"><?= nl2br(e((string) $x['problem']), false) ?></p>
    <h3 class="h3">Expected outcomes</h3><p class="message-body"><?= nl2br(e((string) $x['outcomes']), false) ?></p>
    <h3 class="h3">Files</h3>
    <?= view('partials/attachments_list', ['files' => $files]) ?>
  </section>
<?php endif ?>
