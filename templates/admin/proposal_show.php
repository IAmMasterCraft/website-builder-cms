<?php /** @var array $x @var array $history @var array $files @var list<string> $moves @var array $values @var array $errors @var bool $can_project @var ?int $project_category @var array $reports */
$classes = proposal_badge_classes(true);
$choice = (string) ($values['status'] ?? '');
$note = (string) ($values['note'] ?? '');
$words = ['submitted' => 'Sent', 'under_review' => 'Under review', 'more_info' => 'More information asked for', 'approved' => 'Approved', 'declined' => 'Declined'];
$moveLabels = ['under_review' => 'Under review', 'more_info' => 'Ask for more information', 'approved' => 'Approve', 'declined' => 'Decline'];
?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/proposals">Proposals</a> /</p><h1><?= e($x['title']) ?></h1>
    <p><?= workflow_badge((string) $x['status'], PROPOSAL_STATUSES, $classes) ?> <span class="muted">from <?= e(proposal_proposer($x)) ?></span></p></div>
  <?php if ($x['project_post_id'] !== null && user_can(current_user(), 'content')): ?><div class="actions"><a class="btn ghost" href="/admin/posts/<?= (int) $x['project_post_id'] ?>/edit"><?= icon('sprout') ?> Its project</a></div><?php endif ?>
</div>
<div class="booking-layout">
  <div class="thread">
    <section class="panel" aria-labelledby="pr-details"><div class="panel-head"><h2 id="pr-details">Proposal</h2></div><div class="panel-body">
      <dl class="booking-facts">
        <dt>From</dt><dd><?= e(proposal_proposer($x)) ?> <span class="muted">(<?= $x['proposer_role'] === 'group' ? 'group account' : 'member' ?><?= ($x['member_number'] ?? $x['group_number'] ?? null) !== null ? ', ' . e((string) ($x['member_number'] ?? $x['group_number'])) : '' ?>)</span></dd>
        <dt>Email</dt><dd><a href="<?= e(mailto_url((string) $x['email'])) ?>"><?= e($x['email']) ?></a></dd>
        <?php if (feature_on('branches')): ?><dt><?= e(chapter_word(false)) ?></dt><dd><?= e($x['chapter_name'] ?? 'None (reviewed by the whole organisation’s admins)') ?></dd><?php endif ?>
        <dt>Where</dt><dd><?= e(proposal_place($x)) ?: '—' ?></dd>
        <dt>People affected</dt><dd><?= e($x['people_affected']) ?></dd>
        <dt>Rough cost</dt><dd class="tabular"><?= $x['cost_minor'] !== null ? e(money((int) $x['cost_minor'], (string) $x['currency'])) : 'Not given' ?></dd>
        <dt>Sent</dt><dd><time datetime="<?= e(iso_date((string) $x['created_at'])) ?>"><?= e(fmt_datetime((string) $x['created_at'])) ?></time></dd>
      </dl>
      <h3 class="h3">The problem or need</h3><p class="message-body"><?= nl2br(e((string) $x['problem']), false) ?></p>
      <h3 class="h3">Expected outcomes</h3><p class="message-body"><?= nl2br(e((string) $x['outcomes']), false) ?></p>
      <h3 class="h3">Files</h3>
      <?= view('partials/attachments_list', ['files' => $files]) ?>
      <?php if ($reports): ?><h3 class="h3">Reports about it</h3><ul><?php foreach ($reports as $rp): ?><li><a href="/admin/reports/<?= (int) $rp['id'] ?>"><?= e($rp['title']) ?></a>: <?= e(REPORT_STATUSES[$rp['status']] ?? $rp['status']) ?></li><?php endforeach ?></ul><?php endif ?>
    </div></section>
    <section class="panel" id="history" aria-labelledby="pr-history"><div class="panel-head"><h2 id="pr-history">History</h2></div><div class="panel-body">
      <ol class="booking-history">
        <?php foreach ($history as $h): ?>
          <li><p><strong><?= e($h['status_from'] === $h['status_to'] ? ((int) $h['owner_visible'] ? 'Updated' : 'Internal note') : ($words[$h['status_to']] ?? $h['status_to'])) ?></strong><?= (int) $h['owner_visible'] ? '' : ' <span class="badge draft">Not shown to the proposer</span>' ?> <span class="muted"><time datetime="<?= e(iso_date((string) $h['created_at'])) ?>"><?= e(fmt_datetime((string) $h['created_at'])) ?></time>, <?= e($h['actor_name'] ?? 'former account') ?></span></p>
            <?php if ((string) $h['note'] !== ''): ?><p class="message-body"><?= nl2br(e((string) $h['note']), false) ?></p><?php endif ?></li>
        <?php endforeach ?>
      </ol>
    </div></section>
  </div>
  <div class="booking-actions">
    <?php if ($moves): ?>
      <form class="panel" id="decide" method="post" action="/admin/proposals/<?= (int) $x['id'] ?>/decide" novalidate>
        <?= csrf_field() ?>
        <div class="panel-head"><h2>Change the status</h2></div>
        <div class="panel-body fields">
          <fieldset class="field"><legend>New status</legend>
            <?php foreach ($moves as $m): ?><label class="check-line"><input type="radio" name="status" value="<?= e($m) ?>"<?= $choice === $m ? ' checked' : '' ?>> <span><?= e($moveLabels[$m] ?? PROPOSAL_STATUSES[$m]) ?></span></label><?php endforeach ?>
          </fieldset>
          <?= field_html('note', 'Note to the proposer', 'textarea', $note, $errors['note'] ?? null, ['rows' => 4, 'max' => WORKFLOW_NOTE_MAX, 'hint' => 'Needed when you ask for more information or decline. The proposer sees it in their account and in the email.']) ?>
          <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save and email the proposer</button></div>
        </div>
      </form>
    <?php else: ?>
      <section class="panel panel-body"><h2>Status</h2><p class="muted"><?= $x['project_post_id'] !== null ? 'A project was made from this proposal, so its status stays Approved.' : 'No other status is possible now.' ?></p></section>
    <?php endif ?>
    <?php if ($x['status'] === 'approved' && $x['project_post_id'] === null): ?>
      <form class="panel panel-body" method="post" action="/admin/proposals/<?= (int) $x['id'] ?>/project">
        <?= csrf_field() ?>
        <h2>Make a project</h2>
        <?php if (!$can_project): ?>
          <p class="muted">Making a project needs the Content permission. Ask an administrator who has it.</p>
        <?php elseif ($project_category === null): ?>
          <p class="muted">There is no category shown in Projects yet. Add one under Content → Categories first.</p>
        <?php else: ?>
          <p class="muted">Creates a draft post in your Projects list<?= $x['chapter_name'] !== null ? ', tagged to ' . e($x['chapter_name']) : '' ?>, from the proposal’s text (not its files). It links back here.</p>
          <button class="btn accent" type="submit"><?= icon('sprout') ?> Make a draft project</button>
        <?php endif ?>
      </form>
    <?php endif ?>
    <form class="panel" id="internal" method="post" action="/admin/proposals/<?= (int) $x['id'] ?>/note" novalidate>
      <?= csrf_field() ?>
      <div class="panel-head"><h2>Internal note</h2></div>
      <div class="panel-body fields">
        <?= field_html('internal_note', 'Note for the reviewers', 'textarea', (string) ($values['internal_note'] ?? ''), $errors['internal_note'] ?? null, ['rows' => 3, 'max' => WORKFLOW_NOTE_MAX, 'hint' => 'Only admins who can see this proposal read it. The proposer never does.']) ?>
        <div class="form-actions"><button class="btn ghost" type="submit"><?= icon('pen') ?> Add note</button></div>
      </div>
    </form>
    <form class="panel panel-body" method="post" action="/admin/proposals/<?= (int) $x['id'] ?>/delete" data-confirm="Delete this proposal and its files? This cannot be undone.">
      <?= csrf_field() ?>
      <h2>Delete</h2>
      <p class="muted">For spam or proposals sent by mistake. The files go too.</p>
      <button class="btn danger-ghost small" type="submit"><?= icon('trash') ?> Delete proposal</button>
    </form>
  </div>
</div>
