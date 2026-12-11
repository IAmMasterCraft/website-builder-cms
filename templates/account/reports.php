<?php /** @var bool $officer @var array $mine @var array $chapter_reports */
$classes = report_badge_classes(false);
?>
<?php if ($officer): ?>
  <div class="dash-card-head"><p class="lede">As an Officer you send reports for your <?= e(chapter_word(false, true)) ?>: minutes of meetings, activity, project and financial reports. An administrator acknowledges them or asks for changes.</p>
    <a class="btn accent" href="/account/reports/new"><?= icon('plus') ?> Write a report</a></div>
<?php endif ?>

<?php if ($officer || $mine): ?>
<section class="dash-card" aria-labelledby="rep-mine">
  <div class="dash-card-head"><h2 id="rep-mine">My reports</h2></div>
  <?php if (!$mine): ?>
    <p class="muted">You have not sent a report yet.</p>
  <?php else: ?>
    <div class="table-card"><table class="simple-table stack">
      <caption class="sr-only">Reports you sent</caption>
      <thead><tr><th scope="col">Report</th><th scope="col">Type</th><th scope="col">Date</th><th scope="col">Status</th></tr></thead>
      <tbody>
      <?php foreach ($mine as $r): ?>
        <tr>
          <td><a href="/account/reports/<?= (int) $r['id'] ?>"><strong><?= e($r['title']) ?></strong></a></td>
          <td data-label="Type"><?= e($r['type_name']) ?></td>
          <td data-label="Date"><time class="tabular" datetime="<?= e((string) $r['activity_date']) ?>"><?= e(report_date((string) $r['activity_date'])) ?></time></td>
          <td data-label="Status"><?= workflow_badge((string) $r['status'], REPORT_STATUSES, $classes) ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
  <?php endif ?>
</section>
<?php endif ?>

<?php if (reports_members_see()): ?>
<section class="dash-card" aria-labelledby="rep-chapter">
  <div class="dash-card-head"><h2 id="rep-chapter">Reports of your <?= e(chapter_word(false, true)) ?></h2></div>
  <p class="muted">Acknowledged reports of your <?= e(chapter_word(false, true)) ?> and the <?= e(chapter_word(true, true)) ?> above it. They are for members only: please do not share them outside the organisation.</p>
  <?php if (!$chapter_reports): ?>
    <p class="muted">There are no reports to read yet.</p>
  <?php else: ?>
    <div class="table-card"><table class="simple-table stack">
      <caption class="sr-only">Reports of your <?= e(chapter_word(false, true)) ?></caption>
      <thead><tr><th scope="col">Report</th><th scope="col">Type</th><th scope="col"><?= e(chapter_word(false)) ?></th><th scope="col">Date</th></tr></thead>
      <tbody>
      <?php foreach ($chapter_reports as $r): ?>
        <tr>
          <td><a href="/account/reports/<?= (int) $r['id'] ?>"><strong><?= e($r['title']) ?></strong></a></td>
          <td data-label="Type"><?= e($r['type_name']) ?></td>
          <td data-label="<?= e(chapter_word(false)) ?>"><?= e($r['chapter_name'] ?? '') ?></td>
          <td data-label="Date"><time class="tabular" datetime="<?= e((string) $r['activity_date']) ?>"><?= e(report_date((string) $r['activity_date'])) ?></time></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
  <?php endif ?>
</section>
<?php endif ?>
