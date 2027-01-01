<?php /** @var array $groups @var array $summary */
$label = ['ok' => 'OK', 'warn' => 'Check', 'bad' => 'Problem'];
$badge = ['ok' => 'ok', 'warn' => 'warn', 'bad' => 'bad'];
?>
<div class="page-head"><div><h1>System health</h1>
  <?= meta_html([(int) $summary['ok'] . ' OK', (int) $summary['warn'] . ' to check', (int) $summary['bad'] . ' problem' . ($summary['bad'] === 1 ? '' : 's')], 'meta-row tabular', 'p') ?></div>
  <div class="actions"><a class="btn ghost" href="/admin/settings/email#test"><?= icon('mail') ?> Send a test email</a><a class="btn ghost" href="/admin/backups"><?= icon('download') ?> Backups</a></div></div>
<?php if ($summary['bad'] > 0): ?><div class="flash error" role="alert"><?= icon('alert') ?><span>Some checks failed. Fix the items marked “Problem”.</span></div><?php endif ?>
<div class="health-grid">
<?php foreach ($groups as $title => $items): ?>
  <section class="panel"><div class="panel-head"><h2><?= e($title) ?></h2></div>
    <ul class="row-list health-list">
      <?php foreach ($items as $i): ?>
        <li><div><span class="row-title"><?= e($i['label']) ?></span><?php if (!empty($i['code'])): ?><p class="small-text"><code class="health-code"><?= e($i['detail']) ?></code></p><?php else: ?><p class="muted small-text"><?= e($i['detail']) ?></p><?php endif ?></div>
          <div class="row-meta"><span class="badge <?= e($badge[$i['status']]) ?>"><?= e($label[$i['status']]) ?></span></div></li>
      <?php endforeach ?>
    </ul>
  </section>
<?php endforeach ?>
</div>
<form class="panel" id="alerts" method="post" action="/admin/health/alerts" novalidate aria-labelledby="alerts-h">
  <?= csrf_field() ?>
  <div class="panel-head"><h2 id="alerts-h">Alerts</h2></div>
  <div class="panel-body fields">
    <p>Gather checks backups, email, scheduled jobs and disk space every 15 minutes, and writes to you when something breaks and when it works again. Goes to: <?= e(implode(', ', $recipients)) ?>.</p>
    <?= field_html('enabled', 'Email super admins about problems', 'checkbox', !empty($alerts['enabled']) ? '1' : '', null, ['prefix' => 'al']) ?>
    <?= field_html('ping', 'Monitor address (optional)', 'url', (string) $alerts['ping'], $errors['ping'] ?? null, ['prefix' => 'al', 'max' => 300, 'hint' => 'A site that is down cannot email you. A monitoring service such as Healthchecks.io or Cronitor gives you an address; Gather calls it every 5 minutes, and the service warns you when the calls stop.']) ?>
    <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save alerts</button></div>
  </div>
</form>
