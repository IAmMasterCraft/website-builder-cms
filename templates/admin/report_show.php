<?php /** @var array $r @var array $history @var array $files @var list<string> $moves @var array $values @var array $errors @var bool $own @var bool $can_proposals */
$classes = report_badge_classes(true);
$choice = (string) ($values['status'] ?? '');
$words = ['submitted' => 'Sent', 'acknowledged' => 'Acknowledged', 'returned' => 'Returned for changes'];
$moveLabels = ['acknowledged' => 'Acknowledge', 'returned' => 'Return for changes'];
?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/reports">Reports</a> /</p><h1><?= e($r['title']) ?></h1>
    <p><?= workflow_badge((string) $r['status'], REPORT_STATUSES, $classes) ?> <span class="muted"><?= e($r['type_name']) ?></span></p></div>
  <?php if ($own): ?><div class="actions"><a class="btn ghost" href="/admin/reports/mine/<?= (int) $r['id'] ?>"><?= icon('pen') ?> Edit my report</a></div><?php endif ?>
</div>
<div class="booking-layout">
  <div class="thread">
    <section class="panel" aria-labelledby="rp-details"><div class="panel-head"><h2 id="rp-details">Report</h2></div><div class="panel-body">
      <dl class="booking-facts">
        <dt>Written by</dt><dd><?= e($r['author_name'] !== '' ? $r['author_name'] : 'Former account') ?><?= $r['author_role'] === 'member' ? ' <span class="badge members">Officer</span>' : '' ?></dd>
        <?php if (feature_on('branches')): ?><dt><?= e(chapter_word(false)) ?></dt><dd><?= e($r['chapter_name'] ?? 'Whole organisation') ?></dd><?php endif ?>
        <dt>Date</dt><dd><?= e(report_date((string) $r['activity_date'])) ?></dd>
        <?php if ($r['project_title'] !== null): ?><dt>Project</dt><dd><a href="/admin/posts/<?= (int) $r['project_post_id'] ?>/edit"><?= e($r['project_title']) ?></a></dd><?php endif ?>
        <?php if ($r['proposal_title'] !== null): ?><dt>Proposal</dt><dd><?= $can_proposals ? '<a href="/admin/proposals/' . (int) $r['proposal_id'] . '">' . e($r['proposal_title']) . '</a>' : e($r['proposal_title']) ?></dd><?php endif ?>
        <dt>Sent</dt><dd><time datetime="<?= e(iso_date((string) $r['created_at'])) ?>"><?= e(fmt_datetime((string) $r['created_at'])) ?></time></dd>
      </dl>
      <div class="prose report-body"><?= rich((string) $r['body']) ?></div>
      <h3 class="h3">Files</h3>
      <?= view('partials/attachments_list', ['files' => $files]) ?>
    </div></section>
    <section class="panel" aria-labelledby="rp-history"><div class="panel-head"><h2 id="rp-history">History</h2></div><div class="panel-body">
      <ol class="booking-history">
        <?php foreach ($history as $h): ?>
          <li><p><strong><?= e($h['status_from'] === $h['status_to'] ? 'Updated' : ($words[$h['status_to']] ?? $h['status_to'])) ?></strong> <span class="muted"><time datetime="<?= e(iso_date((string) $h['created_at'])) ?>"><?= e(fmt_datetime((string) $h['created_at'])) ?></time>, <?= e($h['actor_name'] ?? 'former account') ?></span></p>
            <?php if ((string) $h['note'] !== ''): ?><p class="message-body"><?= nl2br(e((string) $h['note']), false) ?></p><?php endif ?></li>
        <?php endforeach ?>
      </ol>
    </div></section>
  </div>
  <div class="booking-actions">
    <?php if ($moves && $own): ?>
      <p class="panel panel-body muted" id="decide">You wrote this report, so another admin acknowledges or returns it.</p>
    <?php elseif ($moves): ?>
      <form class="panel" id="decide" method="post" action="/admin/reports/<?= (int) $r['id'] ?>/decide" novalidate>
        <?= csrf_field() ?>
        <div class="panel-head"><h2>Decision</h2></div>
        <div class="panel-body fields">
          <fieldset class="field"><legend>Decision</legend>
            <?php foreach ($moves as $m): ?><label class="check-line"><input type="radio" name="status" value="<?= e($m) ?>"<?= $choice === $m ? ' checked' : '' ?>> <span><?= e($moveLabels[$m]) ?></span></label><?php endforeach ?>
          </fieldset>
          <?= field_html('note', 'Note to the writer', 'textarea', (string) ($values['note'] ?? ''), $errors['note'] ?? null, ['rows' => 4, 'max' => WORKFLOW_NOTE_MAX, 'hint' => 'Needed when you return the report: say what should change. The writer sees it and gets an email.']) ?>
          <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save</button></div>
        </div>
      </form>
    <?php endif ?>
    <form class="panel panel-body" method="post" action="/admin/reports/<?= (int) $r['id'] ?>/delete" data-confirm="Delete this report and its files? This cannot be undone.">
      <?= csrf_field() ?>
      <h2>Delete</h2>
      <p class="muted">Removes the report, its history and its files.</p>
      <button class="btn danger-ghost small" type="submit"><?= icon('trash') ?> Delete report</button>
    </form>
  </div>
</div>
