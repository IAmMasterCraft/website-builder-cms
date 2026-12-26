<?php /** @var ?string $problem @var list<array> $files @var string $notes @var ?array $plan @var string $mark @var ?array $busy @var list<array> $recent @var array $missing @var bool $built @var bool $cron */
$state = $plan['status'] ?? 'none';
$approved = $state === 'approved';
$checked = (array) setting('agent.checked', []);
$start = static function (string $kind, string $label, string $class = 'accent') use ($problem, $busy): string {
    $off = $problem !== null || $busy !== null;
    return '<form class="assist-start" method="post" action="/admin/assistant/run/' . $kind . '">' . csrf_field() . field_html('limit', 'Spend at most ($)', 'text', Admin\Studio::budget(), null, ['max' => 6, 'prefix' => $kind])
        . '<button class="btn ' . $class . '" type="submit"' . ($off ? ' disabled' : '') . '>' . e($label) . '</button></form>';
};
?>
<div class="page-head"><div><h1>Build this site</h1><p>This is a local draft site. Give the client’s brief, approve the plan, then let the assistant build it. Nothing here is on the internet.</p></div></div>
<?php if ($problem !== null): ?><?= view('admin/_assistant_problem', ['problem' => $problem, 'owner' => true]) ?><?php endif ?>
<?php if (!$cron): ?><div class="notice-box"><p>Nothing is running that does the work. In a terminal, in this site’s folder, run <code>php bin/agent work</code> and leave it open.</p></div><?php endif ?>
<?php if ($busy !== null): ?><div class="notice"><p>Working on: <a href="/admin/assistant/<?= (int) $busy['id'] ?>"><?= e($busy['title']) ?></a></p></div><?php endif ?>

<section class="panel" id="brief" aria-labelledby="st-brief"><div class="panel-head"><h2 id="st-brief">1. Brief</h2><?php if ($files): ?><span class="badge ok"><?= e(pluralise(count($files), 'file')) ?></span><?php endif ?></div><div class="panel-body fields">
  <form class="fields" method="post" action="/admin/assistant/brief" enctype="multipart/form-data"><?= csrf_field() ?>
    <?= field_html('notes', 'What the client told you', 'textarea', $notes, null, ['rows' => 10, 'hint' => 'Who they are, what they do, services, prices, opening hours, contact details, what the site is for. Only what is written here or in the files can appear as a fact on the site.']) ?>
    <div class="field"><label for="st-files">Files and pictures</label><input type="file" id="st-files" name="files[]" multiple accept=".md,.txt,.csv,.html,.htm,.jpg,.jpeg,.png,.webp,.gif" aria-describedby="st-files-hint"><p class="hint" id="st-files-hint">Text (.md, .txt, .csv, .html) and pictures. No passwords and no lists of people: such files are refused.</p></div>
    <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save brief</button></div>
  </form>
  <?php if ($files): ?><ul class="tag-rows"><?php foreach ($files as $f): ?><li><span><?= e($f['file']) ?><?= $f['kind'] === 'other' ? ' <span class="muted">(cannot be read)</span>' : '' ?></span><form method="post" action="/admin/assistant/brief/remove"><?= csrf_field() ?><input type="hidden" name="file" value="<?= e($f['file']) ?>"><button class="btn danger-ghost small" type="submit">Remove<span class="sr-only"> <?= e($f['file']) ?></span></button></form></li><?php endforeach ?></ul><?php endif ?>
</div></section>

<section class="panel" id="plan" aria-labelledby="st-plan"><div class="panel-head"><h2 id="st-plan">2. Plan</h2><?php if ($plan !== null): ?><span class="badge <?= $approved ? 'ok' : 'warn' ?>"><?= $approved ? 'Approved' : 'Read and approve' ?></span><?php endif ?></div><div class="panel-body fields">
  <?php if ($plan === null || !isset($plan['summary'])): ?>
    <p>The assistant reads the brief and proposes the pages, features and themes. You approve the plan before anything is built.</p>
    <?= $files ? $start('plan', 'Propose a plan') : '<p class="muted">Add the brief first.</p>' ?>
  <?php else: ?>
    <p class="assist-text"><?= e($plan['summary']) ?></p>
    <dl class="booking-facts"><dt>Kind of site</dt><dd><?= e(site_kinds()[$plan['site_kind']]['label'] ?? $plan['site_kind']) ?></dd><dt>Features</dt><dd><?= e(implode(', ', array_map(static fn (string $k): string => feature_registry()[$k]['label'] ?? $k, $plan['features_on']))) ?: 'None' ?></dd><dt>Menu</dt><dd><?= e(implode(', ', $plan['menu'])) ?></dd></dl>
    <?php foreach (['themes' => 'Themes', 'questions' => 'Questions for you', 'missing' => 'Missing from the client'] as $k => $label): if (empty($plan[$k])) { continue; } ?>
      <h3><?= $label ?></h3><ul><?php foreach ($plan[$k] as $t): ?><li><?= is_array($t) ? '<strong>' . e($t['key']) . '</strong>: ' . e($t['why']) : e($t) ?></li><?php endforeach ?></ul>
    <?php endforeach ?>
    <h3>Pages</h3>
    <?php foreach ($plan['pages'] as $pg): ?><details class="mod-details"><summary><?= e($pg['title']) ?></summary><p><?= e($pg['purpose']) ?></p><ul><?php foreach ($pg['sections'] as $s): ?><li><?= e($s) ?></li><?php endforeach ?></ul></details><?php endforeach ?>
    <?php if (!$approved): ?>
      <form class="fields" method="post" action="/admin/assistant/plan/approve"><?= csrf_field() ?><input type="hidden" name="mark" value="<?= e($mark) ?>">
        <?= field_html('answers', 'Your answers and wishes (optional)', 'textarea', '', null, ['rows' => 4, 'max' => 8000, 'hint' => 'Answer the questions above, choose a theme, or say what to do differently.']) ?>
        <div class="form-actions"><button class="btn accent" type="submit"<?= $busy !== null ? ' disabled' : '' ?>><?= icon('check') ?> Approve this plan</button></div></form>
      <p class="muted">Not what you want? Change the brief and ask for a new plan.</p><?= $start('plan', 'Propose a new plan', 'ghost') ?>
    <?php endif ?>
  <?php endif ?>
</div></section>

<section class="panel" id="build" aria-labelledby="st-build"><div class="panel-head"><h2 id="st-build">3. Build</h2><?php if ($built): ?><span class="badge ok">Built</span><?php endif ?></div><div class="panel-body fields">
  <p>Builds every page of the plan, then opens each page to look for faults and repairs them.</p>
  <?= $approved ? $start('build', $built ? 'Go on building' : 'Build the site', $built ? 'ghost' : 'accent') : '<p class="muted">Approve the plan first.</p>' ?>
  <?php if ($built): ?>
    <form class="fields" method="post" action="/admin/assistant"><?= csrf_field() ?><?= field_html('message', 'Ask for a change', 'textarea', '', null, ['rows' => 3, 'max' => 8000]) ?><div><button class="btn accent" type="submit"<?= $problem !== null || $busy !== null ? ' disabled' : '' ?>><?= icon('send') ?> Send</button></div></form>
    <h3>A second opinion</h3><p>Another look at the finished site, without changing it.</p><?= $start('review', 'Review the site', 'ghost') ?>
  <?php endif ?>
</div></section>

<section class="panel" id="check" aria-labelledby="st-check"><div class="panel-head"><h2 id="st-check">4. Check and what is missing</h2></div><div class="panel-body fields">
  <form method="post" action="/admin/assistant/check"><?= csrf_field() ?><button class="btn ghost" type="submit"><?= icon('activity') ?> Check every page</button><p class="hint">Free: no AI is used.</p></form>
  <?php if (isset($checked['at'])): ?><p>Last check <?= e(fmt_datetime((string) $checked['at'])) ?>: <?= (int) $checked['pages'] ?> pages, <?= (int) $checked['links'] ?> links, <?= e(pluralise(count($checked['problems']), 'problem')) ?>.</p>
    <?php if ($checked['problems']): ?><ul><?php foreach (array_slice($checked['problems'], 0, 50) as $x): ?><li><?= e($x['where']) ?>: <?= e($x['problem']) ?></li><?php endforeach ?></ul><?php endif ?><?php endif ?>
  <h3>The client still has to supply</h3>
  <?php if (!$missing['on_the_site'] && !$missing['noted']): ?><p class="muted">Nothing noted.</p><?php else: ?><ul><?php foreach ($missing['on_the_site'] as $m): ?><li><?= e($m['missing']) ?> <span class="muted">(<?= e($m['where']) ?>)</span></li><?php endforeach ?><?php foreach ($missing['noted'] as $m): ?><li><?= e($m['label']) ?><?= $m['detail'] !== '' ? ': ' . e($m['detail']) : '' ?></li><?php endforeach ?></ul><?php endif ?>
</div></section>
<?= view('admin/_assistant_recent', ['recent' => $recent]) ?>
