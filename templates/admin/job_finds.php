<?php /** @var array $rows @var string $tab @var array $counts @var int $page @var int $pages @var int $sources */
$tabs = [];
foreach (\Admin\JobFinder::TABS as $k => $l) { $tabs[$k] = [$l, $counts[$k]]; }
$intro = ['confirmed' => 'On the employer’s own job list, with nothing suspicious in the advert. Open the advert, then approve.',
    'unconfirmed' => 'Something could not be confirmed. Ask the employer, using a phone number or address from its own website, before you approve.',
    'suspicious' => 'The advert asks for money or bank details, or hides who is behind it. Dismiss these unless you are sure.'][$tab];
?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/jobs">Jobs</a></p><h1>Found jobs</h1><p>Vacancies the job finder found and checked. Nothing goes on the board until you approve it.</p></div>
  <div class="actions"><a class="btn ghost" href="/admin/jobs/sources"><?= icon('settings') ?> Job sources</a></div></div>
<div class="panel">
  <?= tabs_html('/admin/jobs/finder', 'tab', $tab, $tabs) ?>
  <?php if ($sources === 0): ?><p class="empty-row">No job sources yet. <a href="/admin/jobs/sources/new">Add an employer’s job list</a>.</p>
  <?php elseif (!$rows): ?><p class="empty-row">Nothing here.</p>
  <?php else: ?>
  <p class="panel-body small-text muted"><?= e($intro) ?></p>
  <form method="post" action="/admin/jobs/finder">
    <?= csrf_field() ?><input type="hidden" name="tab" value="<?= e($tab) ?>">
    <ul class="mod-list">
      <?php foreach ($rows as $f): $id = (int) $f['id']; ?>
        <li>
          <div class="find-head"><input type="checkbox" id="find-<?= $id ?>" name="ids[]" value="<?= $id ?>">
            <div><label class="h3" for="find-<?= $id ?>"><?= e($f['title']) ?></label>
              <?= meta_html([e($f['organisation']), e($f['location']), e(JOB_TYPES[$f['job_type']]), (int) $f['is_remote'] ? 'remote' : '', $f['posted_on'] ? 'advertised ' . e(fmt_date($f['posted_on'] . ' 12:00:00')) : '', $f['closing_date'] ? 'closes ' . e(fmt_date($f['closing_date'] . ' 12:00:00')) : 'no closing date'], 'meta-row muted small-text', 'p') ?>
              <p class="small-text"><a href="<?= e($f['url']) ?>" target="_blank" rel="noopener noreferrer">Open the advert<span class="sr-only"> for <?= e($f['title']) ?> (opens in a new tab)</span></a></p></div></div>
          <details class="mod-details"<?= $tab !== 'confirmed' ? ' open' : '' ?>><summary>What was checked</summary>
            <ul class="find-checks"><?php foreach (json_decode((string) $f['checks'], true) ?: [] as [$state, $text]): ?>
              <li class="is-<?= e($state) ?>"><strong><?= ['ok' => 'Fine:', 'note' => 'Look at:', 'bad' => 'Warning:'][$state] ?? '' ?></strong> <?= e($text) ?></li>
            <?php endforeach ?></ul></details>
        </li>
      <?php endforeach ?>
    </ul>
    <div class="panel-body fields">
      <?php if ($tab !== 'confirmed'): ?><?= field_html('checked', 'I asked the employer myself, and the ticked jobs are real', 'checkbox', '0', null, ['hint' => 'The board will say “Our team checked this vacancy” with today’s date.']) ?><?php endif ?>
      <div class="btn-row"><button class="btn accent" type="submit" name="do" value="approve"><?= icon('check') ?> Approve ticked jobs</button><button class="btn ghost" type="submit" name="do" value="dismiss">Dismiss ticked jobs</button></div>
    </div>
  </form>
  <?php if ($pages > 1): ?><nav class="panel-body btn-row" aria-label="Pages">
    <?php if ($page > 1): ?><a class="btn ghost small" href="<?= e(url_with('/admin/jobs/finder', ['tab' => $tab], ['page' => $page - 1])) ?>">Newer</a><?php endif ?>
    <span class="muted tabular">Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn ghost small" href="<?= e(url_with('/admin/jobs/finder', ['tab' => $tab], ['page' => $page + 1])) ?>">Older</a><?php endif ?></nav><?php endif ?>
  <?php endif ?>
</div>
