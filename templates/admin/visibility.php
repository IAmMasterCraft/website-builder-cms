<?php /** @var array $check @var array $steps @var array $report @var bool $counting @var bool $owner @var bool $llms */
$stops = count(array_filter($check['problems'], static fn (array $p): bool => $p['level'] === 'stop'));
$change = static fn (int $now, int $before): string => $before === 0 && $now === 0 ? 'none before either' : number_format($before) . ' in the 28 days before'; ?>
<div class="page-head"><div><h1>Search and AI</h1><p>How well search engines and AI assistants can find this site, understand it and send people here.</p></div>
  <div class="actions"><?php if (!search_hidden()): ?><a class="btn ghost" href="/sitemap.xml" target="_blank" rel="noopener"><?= icon('external') ?> Sitemap</a><?php endif ?><?php if ($llms): ?><a class="btn ghost" href="/llms.txt" target="_blank" rel="noopener"><?= icon('external') ?> Summary for AI tools</a><?php endif ?><?php if ($owner): ?><a class="btn ghost" href="/admin/settings/visibility"><?= icon('settings') ?> Settings</a><?php endif ?></div></div>
<?php if ($stops > 0): ?><div class="flash error" role="alert"><?= icon('alert') ?><span><?= e($stops === 1 ? 'One thing keeps' : $stops . ' things keep') ?> this site or its home page from being found. Start there.</span></div><?php endif ?>
<section class="panel" aria-labelledby="vis-check"><div class="panel-head"><h2 id="vis-check">Check-up</h2><span class="muted tabular"><?= e(pluralise((int) $check['checked'], 'page')) ?> looked at</span></div>
  <?php if ($check['problems'] === []): ?><div class="panel-body"><p>Nothing to fix. Keep publishing what only you know: your own work, results, prices, dates and answers.</p></div><?php endif ?>
  <ul class="row-list vis-list">
    <?php foreach ($check['problems'] as $p): ?>
      <li><div class="vis-item"><span class="row-title"><?= e($p['title']) ?></span><p class="muted small-text"><?= e($p['why']) ?></p>
        <?php if ($p['items']): ?><details><summary><?= e(count($p['items']) === 1 ? 'Show it' : 'Show all ' . min(50, count($p['items']))) ?></summary><ul class="plain-list"><?php foreach (array_slice($p['items'], 0, 50) as $i): ?><li><a href="<?= e($i['href']) ?>"><?= e($i['label'] !== '' ? $i['label'] : 'Without a name') ?></a></li><?php endforeach ?></ul><?php if (count($p['items']) > 50): ?><p class="hint">And <?= count($p['items']) - 50 ?> more.</p><?php endif ?></details><?php endif ?>
        <?php if ($p['fix'] && ($owner || !str_starts_with($p['fix'][1], '/admin/settings'))): ?><p><a href="<?= e($p['fix'][1]) ?>">Open <?= e($p['fix'][0]) ?></a></p><?php elseif ($p['fix']): ?><p class="hint">A super admin can change this in <?= e($p['fix'][0]) ?>.</p><?php endif ?></div>
        <div class="row-meta"><span class="badge <?= $p['level'] === 'stop' ? 'bad' : 'warn' ?>"><?= $p['level'] === 'stop' ? 'Fix first' : 'Improve' ?></span></div></li>
    <?php endforeach ?>
  </ul>
  <?php if ($check['passed']): ?><details class="panel-body"><summary><?= e(pluralise(count($check['passed']), 'check')) ?> passed</summary><ul class="plain-list"><?php foreach ($check['passed'] as $t): ?><li><?= icon('check') ?> <?= e($t) ?></li><?php endforeach ?></ul></details><?php endif ?>
</section>
<section class="panel" aria-labelledby="vis-steps"><div class="panel-head"><h2 id="vis-steps">Do once</h2></div>
  <ul class="row-list vis-list"><?php foreach ($steps as $s): $out = str_starts_with($s['href'], 'https://'); ?>
    <li><div class="vis-item"><span class="row-title"><?= e($s['title']) ?></span><p class="muted small-text"><?= e($s['why']) ?></p></div>
      <div class="row-meta"><?php if ($s['done']): ?><span class="badge ok">Done</span><?php elseif ($out || $owner): ?><a class="btn small ghost" href="<?= e($s['href']) ?>"<?= $out ? ' target="_blank" rel="noopener"' : '' ?>><?= e($s['link']) ?><?php if ($out): ?><span class="sr-only"> (opens in a new tab)</span><?php endif ?></a><?php endif ?></div></li>
  <?php endforeach ?></ul></section>
<section class="panel vis-tables" aria-labelledby="vis-visits"><div class="panel-head"><h2 id="vis-visits">Visits in the last 28 days</h2></div><div class="panel-body">
  <?php if (!$counting): ?><p class="notice">Counting is switched off<?= $owner ? ' in the <a href="/admin/settings/visibility#counting">settings</a>' : '' ?>.</p><?php endif ?>
  <div class="stat-grid">
    <div class="stat-card"><span class="label"><?= icon('search') ?> From search engines</span><span class="value"><?= number_format($report['search']) ?></span><span class="muted small-text"><?= e($change($report['search'], $report['search_before'])) ?></span></div>
    <div class="stat-card"><span class="label"><?= icon('message') ?> From AI assistants</span><span class="value"><?= number_format($report['ai']) ?></span><span class="muted small-text"><?= e($change($report['ai'], $report['ai_before'])) ?></span></div>
    <div class="stat-card"><span class="label"><?= icon('eye') ?> Pages read by crawlers</span><span class="value"><?= number_format($report['reads']) ?></span><span class="muted small-text">search engines and AI services</span></div>
  </div>
  <p class="hint">Daily totals only: no cookies, no addresses, nothing about the visitor. Some apps hide where a visitor came from, so the real number of visits is higher. Crawlers are counted by the name they give, which can be faked.</p>
</div>
<?php foreach ([['Where visitors came from', $report['sources']], ['Who read the site', $report['readers']]] as [$heading, $rows]): if ($rows): ?>
  <div class="table-wrap"><table class="data"><caption class="sr-only"><?= e($heading) ?></caption><thead><tr><th scope="col"><?= e($heading) ?></th><th scope="col">Last 28 days</th><th scope="col">28 days before</th><th scope="col">Last seen</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr><th scope="row"><?= e($r['source']) ?></th><td class="tabular"><?= number_format($r['now']) ?></td><td class="tabular"><?= number_format($r['before']) ?></td><td class="nowrap"><?= e((new DateTimeImmutable($r['last']))->format('j M Y')) ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif; endforeach ?>
<?php if ($report['pages']): ?>
  <div class="table-wrap"><table class="data"><caption class="sr-only">Pages they arrived on</caption><thead><tr><th scope="col">Pages they arrived on</th><th scope="col">Visits</th></tr></thead>
    <tbody><?php foreach ($report['pages'] as $r): ?><tr><th scope="row" class="wrap-any"><a href="<?= e((string) $r['path']) ?>"><?= e((string) $r['path']) ?></a></th><td class="tabular"><?= number_format((int) $r['hits']) ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif ?>
</section>
