<?php /** @var array $report @var bool $own @var bool $editable @var array $files @var array $history @var array $values @var array $errors @var array $types @var array $chapters @var array $links */
$r = $report;
$words = ['submitted' => 'Sent', 'acknowledged' => 'Acknowledged', 'returned' => 'Returned for changes'];
?>
<p><a href="/account/reports"><?= icon('chevron-left') ?> Reports</a></p>
<section class="dash-card" aria-labelledby="rep-view">
  <div class="dash-card-head"><h2 id="rep-view"><?= e($r['title']) ?></h2><?php if ($own): ?><?= workflow_badge((string) $r['status'], REPORT_STATUSES, report_badge_classes(false)) ?><?php endif ?></div>
  <?php if ($own && (string) $r['admin_note'] !== ''): ?>
    <div class="notice <?= $r['status'] === 'returned' ? 'warn' : 'info' ?>"><p><strong>A note from us:</strong></p><p class="message-body"><?= nl2br(e((string) $r['admin_note']), false) ?></p></div>
  <?php endif ?>
  <dl class="facts">
    <dt>Type</dt><dd><?= e($r['type_name']) ?></dd>
    <?php if ($r['chapter_name'] !== null): ?><dt><?= e(chapter_word(false)) ?></dt><dd><?= e($r['chapter_name']) ?></dd><?php endif ?>
    <dt>Date</dt><dd><?= e(report_date((string) $r['activity_date'])) ?></dd>
    <dt>Written by</dt><dd><?= e($r['author_name']) ?></dd>
    <?php if ($r['project_title'] !== null): ?><dt>Project</dt><dd><?= $r['project_status'] === 'published' ? '<a href="/projects/' . e((string) $r['project_slug']) . '">' . e($r['project_title']) . '</a>' : e($r['project_title']) ?></dd><?php endif ?>
    <?php if ($r['proposal_title'] !== null): ?><dt>Proposal</dt><dd><?= e($r['proposal_title']) ?></dd><?php endif ?>
  </dl>
  <div class="prose report-body"><?= rich((string) $r['body']) ?></div>
  <h3 class="h3">Files</h3>
  <?= view('partials/attachments_list', ['files' => $files]) ?>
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
  <section class="dash-card" id="report-form" aria-labelledby="rep-edit">
    <div class="dash-card-head"><h2 id="rep-edit"><?= $r['status'] === 'returned' ? 'Make the changes' : 'Change the report' ?></h2></div>
    <?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?> Please fix the highlighted fields. If you chose files, choose them again.</div><?php endif ?>
    <form class="form" method="post" action="/account/reports/<?= (int) $r['id'] ?>" enctype="multipart/form-data" novalidate>
      <?= csrf_field() ?>
      <?= view('account/_report_fields', ['values' => $values, 'errors' => $errors, 'types' => $types, 'chapters' => $chapters, 'links' => $links, 'files' => $files, 'prefix' => 'rep', 'officer_form' => true]) ?>
      <p class="btn-row"><button class="btn accent" type="submit"><?= icon('check') ?> <?= $r['status'] === 'returned' ? 'Save and send again' : 'Save changes' ?></button></p>
    </form>
  </section>
  <script type="module" src="<?= e(asset('assets/js/account-rt.js')) ?>"></script>
<?php endif ?>
