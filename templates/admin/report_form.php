<?php /** @var ?array $report @var array $files @var bool $editable @var array $values @var array $errors @var array $types @var array $chapters @var array $links @var array $history */
$r = $report;
$words = ['submitted' => 'Sent', 'acknowledged' => 'Acknowledged', 'returned' => 'Returned for changes'];
?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/reports/mine">My reports</a> /</p><h1><?= $r ? e($r['title']) : 'Write a report' ?></h1>
    <?php if ($r): ?><p><?= workflow_badge((string) $r['status'], REPORT_STATUSES, report_badge_classes(true)) ?></p><?php endif ?></div>
</div>
<?php if ($r && (string) $r['admin_note'] !== ''): ?><div class="notice <?= $r['status'] === 'returned' ? 'warn' : 'info' ?>"><p><strong>Note from the reviewer:</strong> <?= nl2br(e((string) $r['admin_note']), false) ?></p></div><?php endif ?>
<div class="form-layout">
  <?php if ($editable): ?>
    <form class="panel" method="post" action="<?= $r ? '/admin/reports/mine/' . (int) $r['id'] : '/admin/reports/new' ?>" enctype="multipart/form-data" novalidate>
      <?= csrf_field() ?>
      <div class="panel-body fields">
        <?php if ($errors): ?><p class="error" role="alert">Please fix the highlighted fields. If you chose files, choose them again.</p><?php endif ?>
        <?= view('account/_report_fields', ['values' => $values, 'errors' => $errors, 'types' => $types, 'chapters' => $chapters, 'links' => $links, 'files' => $files, 'prefix' => 'rep']) ?>
        <div class="form-actions"><button class="btn accent" type="submit"><?= icon($r ? 'check' : 'send') ?> <?= $r ? ($r['status'] === 'returned' ? 'Save and send again' : 'Save changes') : 'Send the report' ?></button><a class="btn ghost" href="/admin/reports/mine">Cancel</a></div>
      </div>
    </form>
  <?php else: ?>
    <section class="panel"><div class="panel-body">
      <dl class="booking-facts">
        <dt>Type</dt><dd><?= e($r['type_name']) ?></dd>
        <?php if ($r['chapter_name'] !== null): ?><dt><?= e(chapter_word(false)) ?></dt><dd><?= e($r['chapter_name']) ?></dd><?php endif ?>
        <dt>Date</dt><dd><?= e(report_date((string) $r['activity_date'])) ?></dd>
      </dl>
      <div class="prose report-body"><?= rich((string) $r['body']) ?></div>
      <h3 class="h3">Files</h3>
      <?= view('partials/attachments_list', ['files' => $files]) ?>
      <p class="muted">This report was acknowledged, so it can no longer be changed.</p>
    </div></section>
  <?php endif ?>
  <?php if ($history): ?>
    <div class="side"><section class="panel"><div class="panel-head"><h2>History</h2></div><div class="panel-body">
      <ol class="booking-history">
        <?php foreach ($history as $h): ?>
          <li><p><strong><?= e($h['status_from'] === $h['status_to'] ? 'Updated' : ($words[$h['status_to']] ?? $h['status_to'])) ?></strong> <span class="muted"><time datetime="<?= e(iso_date($h['created_at'])) ?>"><?= e(fmt_datetime($h['created_at'])) ?></time></span></p>
            <?php if ($h['note'] !== ''): ?><p class="message-body"><?= nl2br(e($h['note']), false) ?></p><?php endif ?></li>
        <?php endforeach ?>
      </ol>
    </div></section></div>
  <?php endif ?>
</div>
