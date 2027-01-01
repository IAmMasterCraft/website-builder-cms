<?php /** @var array $installed @var array $pending @var ?string $blocked @var bool $has_key @var ?array $staged @var ?array $plan @var ?string $problem @var ?array $last @var ?array $latest @var array $errors @var int $max_upload @var bool $curl @var bool $two_step */
$confirm = static function (string $button) use ($errors, $two_step): string {
    return field_html('up_password', 'Your password', 'password', '', $errors['up_password'] ?? null, ['required' => true, 'prefix' => 'up', 'autocomplete' => 'current-password'])
        . ($two_step ? field_html('up_code', 'Code from your app', 'text', '', $errors['up_code'] ?? null, ['required' => true, 'max' => 20, 'prefix' => 'up', 'autocomplete' => 'one-time-code']) : '')
        . '<div class="form-actions"><button class="btn accent" type="submit">' . e($button) . '</button></div>';
};
?>
<div class="page-head"><div><h1>Updates</h1><p>Installed: <strong><?= $installed['version'] !== '' ? e($installed['version']) : 'version not recorded' ?></strong><?= $installed['date'] !== '' ? ' of ' . e(fmt_date(gmdate('Y-m-d H:i:s', (int) strtotime($installed['date'])))) : '' ?>. Your content, settings, uploads and <code>config.php</code> are never replaced.</p></div></div>
<?= form_errors_html($errors) ?>
<?php if ($last !== null): ?>
<section class="panel" aria-labelledby="last-h"><div class="panel-head"><h2 id="last-h">Last update</h2><span class="badge <?= $last['ok'] ? 'ok' : 'bad' ?>"><?= $last['ok'] ? 'Done' : 'Failed' ?></span></div>
  <div class="panel-body"><p><?= e(fmt_datetime(gmdate('Y-m-d H:i:s', (int) $last['at']))) ?>:
    <?php if ($last['ok']): ?><?= $last['to'] !== '' ? 'Gather ' . e($last['to']) . ' was installed' : 'the database was updated' ?>, with <?= e(pluralise((int) $last['migrations'], 'database change')) ?>.
    <?php else: ?>the update did not go through. <?= $last['undone'] ? 'The old version was put back.' : 'Nothing was changed.' ?> Reason: <?= e($last['error']) ?><?php endif ?></p>
    <?php if ($last['ok'] && $last['kept']): ?><p class="notice-box">Kept as they are on this server: <?php foreach ($last['kept'] as $k): ?><code><?= e($k) ?></code> <?php endforeach ?>. If something works differently from before, compare them with the ones in the package.</p><?php endif ?>
    <?php if ($last['backup'] !== ''): ?><p class="muted">The database was backed up first: <a href="/admin/backups"><?= e($last['backup']) ?></a>.</p><?php endif ?></div></section>
<?php endif ?>

<?php if ($pending): ?>
<form class="panel" id="<?= $staged ? 'database' : 'install' ?>" method="post" action="/admin/updates/install" novalidate aria-labelledby="fin-h">
  <?= csrf_field() ?><input type="hidden" name="database_only" value="1">
  <div class="panel-head"><h2 id="fin-h">Finish the update</h2><span class="badge warn"><?= e(pluralise(count($pending), 'database change')) ?></span></div>
  <div class="panel-body fields"><p>New files are in place, but the database has not caught up. This backs up the database, then runs the changes. Visitors see a short “being updated” page meanwhile.</p><?= $confirm('Finish the update') ?></div>
</form>
<?php endif ?>

<?php if ($staged !== null): ?>
<section class="panel" id="<?= $pending ? 'package' : 'install' ?>" aria-labelledby="st-h">
  <div class="panel-head"><h2 id="st-h">Gather <?= e($staged['version']) ?> is ready</h2><span class="badge ok">Signature checked</span></div>
  <div class="panel-body fields">
  <?php if ($problem !== null): ?><p class="notice-box"><?= e($problem) ?></p>
  <?php elseif ($plan !== null): ?>
    <p><?= e(pluralise(count($plan['replace']), 'file')) ?> to add or replace, <?= count($plan['remove']) ?> to remove. The database is backed up first. If anything fails, the old version is put back.</p>
    <?php if ($plan['kept']): ?><p>Changed on this server, so kept: <?php foreach ($plan['kept'] as $k): ?><code><?= e($k) ?></code> <?php endforeach ?></p><?php endif ?>
    <?php if ($plan['edited']): ?><p class="notice-box"><strong><?= e(pluralise(count($plan['edited']), 'program file')) ?> changed on this server will be replaced:</strong> <?php foreach (array_slice($plan['edited'], 0, 10) as $k): ?><code><?= e($k) ?></code> <?php endforeach ?><?= count($plan['edited']) > 10 ? 'and more.' : '' ?></p><?php endif ?>
    <?php if ($plan['unwritable']): ?><p class="notice-box">PHP may not write to: <?= e(implode(', ', array_slice($plan['unwritable'], 0, 8))) ?>. Ask your host to give the site’s files to the user PHP runs as.</p>
    <?php elseif ($pending): ?><p class="notice-box">Finish the earlier update first (above).</p>
    <?php else: ?><form class="fields" method="post" action="/admin/updates/install" novalidate><?= csrf_field() ?><?= $confirm('Install it') ?></form><?php endif ?>
  <?php endif ?>
    <form method="post" action="/admin/updates/discard"><?= csrf_field() ?><button class="btn ghost small" type="submit">Remove this package</button></form>
  </div>
</section>
<?php endif ?>

<?php if ($blocked !== null): ?>
<p class="notice-box"><?= e($blocked) ?></p>
<?php elseif (!$has_key): ?>
<p class="notice-box">This copy of Gather has no release key yet, so it cannot check packages. Update it by hand once, with a version that has the key.</p>
<?php else: ?>
<div class="form-layout">
  <section class="panel" aria-labelledby="gh-h"><div class="panel-head"><h2 id="gh-h">From GitHub</h2></div>
    <div class="panel-body fields">
    <?php if (!$curl): ?><p class="notice-box">The PHP extension curl is missing, so this server cannot download updates. Upload the package instead.</p>
    <?php else: ?>
      <?php if ($latest !== null): ?><p>Newest release: <strong><?= e($latest['version']) ?></strong><?= $latest['published'] !== '' ? ', ' . e(fmt_date(gmdate('Y-m-d H:i:s', (int) strtotime($latest['published'])))) : '' ?>. <a href="<?= e($latest['notes_url']) ?>" target="_blank" rel="noopener">What changed</a></p>
        <?php if ($latest['zip'] === null): ?><p class="notice-box">This release has no package attached yet.</p>
        <?php else: ?><form method="post" action="/admin/updates/download"><?= csrf_field() ?><button class="btn accent" type="submit"><?= icon('download') ?> Download it (<?= e(human_bytes((int) $latest['size'])) ?>)</button></form><?php endif ?>
      <?php else: ?><p>Gather asks GitHub only when you press the button. Nothing about your site is sent.</p><?php endif ?>
      <form method="post" action="/admin/updates/check"><?= csrf_field() ?><button class="btn<?= $latest !== null ? ' ghost small' : ' accent' ?>" type="submit">Check for updates</button></form>
    <?php endif ?>
    </div></section>
  <form class="panel side" method="post" action="/admin/updates/upload" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <div class="panel-head"><h2>Upload a package</h2></div>
    <div class="panel-body fields"><div class="field"><label for="up-package">The release’s .zip file</label><input type="file" id="up-package" name="package" accept=".zip,application/zip" required aria-describedby="up-package-hint">
      <p class="hint" id="up-package-hint">Named gather-….zip. Up to <?= e(human_bytes($max_upload)) ?> on this server.</p></div>
      <button class="btn accent" type="submit"><?= icon('upload') ?> Upload and check</button></div>
  </form>
</div>
<?php endif ?>
