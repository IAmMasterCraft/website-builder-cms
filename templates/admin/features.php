<?php /** @var array $kinds @var string $kind @var array $features @var array $switches @var array $defaults */
$reg = feature_registry();
?>
<div class="page-head"><div><h1>Site kind and features</h1><p>The kind of site sets sensible defaults. Switch any feature on or off: a feature that is off disappears from the website, the menus, this admin and the emails, and its content is kept until you switch it back on.</p></div></div>

<form class="panel" method="post" action="/admin/settings/kind" aria-labelledby="kind-title">
  <?= csrf_field() ?>
  <div class="panel-head"><h2 id="kind-title">Kind of site</h2></div>
  <div class="panel-body fields">
    <fieldset class="field"><legend class="sr-only">Kind of site</legend>
      <?php foreach ($kinds as $k => $info): ?>
        <label class="check-line"><input type="radio" name="kind" value="<?= e($k) ?>"<?= $k === $kind ? ' checked' : '' ?>> <span><strong><?= e($info['label']) ?></strong><br><span class="muted"><?= e($info['summary']) ?></span></span></label>
      <?php endforeach ?>
    </fieldset>
    <label class="check-line"><input type="checkbox" name="apply_defaults" value="1" checked> <span><strong>Also switch the features to this kind’s defaults</strong><br><span class="muted">Untick to keep your current feature switches. Nothing is deleted either way.</span></span></label>
    <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save kind of site</button></div>
  </div>
</form>

<form class="panel" method="post" action="/admin/settings/features" aria-labelledby="features-title">
  <?= csrf_field() ?>
  <div class="panel-head"><h2 id="features-title">Features</h2></div>
  <div class="panel-body fields">
    <fieldset class="field feature-list"><legend class="sr-only">Features</legend>
      <?php foreach ($features as $k => $f):
          $needs = array_map(static fn (string $d): string => $reg[$d]['label'], $f['requires'] ?? []);
          $waiting = $switches[$k] && !feature_on($k);
          $hintId = 'feat-' . e($k) . '-hint'; ?>
        <label class="check-line"><input type="checkbox" name="features[]" value="<?= e($k) ?>"<?= $switches[$k] ? ' checked' : '' ?> aria-describedby="<?= $hintId ?>"> <span><strong><?= e($f['label']) ?></strong><?php if ($defaults[$k] !== $switches[$k]): ?> <span class="badge"><?= $defaults[$k] ? 'Off; on by default' : 'On; off by default' ?></span><?php endif ?><br>
          <span class="muted" id="<?= $hintId ?>"><?= e($f['help']) ?><?php if ($needs): ?> Needs <?= e(implode(' and ', $needs)) ?>.<?php endif ?><?php if ($waiting): ?> <strong>Hidden until <?= e(implode(' and ', $needs)) ?> is on.</strong><?php endif ?></span></span></label>
      <?php endforeach ?>
    </fieldset>
    <p class="hint">Services, bookings, portfolio, publishing and the podcast arrive in a later update and will appear here then. FAQs, testimonials, pages, posts and the media library are always on.</p>
    <div class="form-actions">
      <button class="btn accent" type="submit"><?= icon('check') ?> Save features</button>
      <button class="btn ghost" type="submit" name="reset" value="1">Reset to this kind’s defaults</button>
    </div>
  </div>
</form>
