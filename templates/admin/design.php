<?php
/** @var array $themes @var array $gallery @var array $genres @var string $genre @var string $search @var array $suggested @var ?array $previous
 *  @var string $active @var string $theme @var array $pages @var string $page @var array $values @var array $errors @var array $fonts
 *  @var array $radii @var array $buttons @var array $report @var array $config */
$err = static fn (string $k): string => isset($errors[$k]) ? '<p class="error" id="d-' . e($k) . '-err">' . e($errors[$k]) . '</p>' : '';
$aria = static fn (string $k): string => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="d-' . e($k) . '-err"' : '';
$keep = array_filter(['genre' => $genre, 'q' => $search, 'page' => $page !== '/' ? $page : '']);
$tryUrl = static fn (string $key): string => '/admin/design?' . http_build_query(['try' => $key] + $keep) . '#preview';
$name = $themes[$theme]['name'];
$card = static function (string $key, array $t, string $idPrefix) use ($active, $theme, $tryUrl): string {
    ob_start(); ?>
    <li class="theme-card<?= $key === $active ? ' is-current' : '' ?><?= $key === $theme && $key !== $active ? ' is-trying' : '' ?>" data-theme-card data-genre="<?= e(($t['source'] ?? '') === 'hallmark' ? (string) ($t['genre'] ?? '') : 'gather') ?>" data-search="<?= e(mb_strtolower($key . ' ' . $t['name'] . ' ' . $t['description'] . ' ' . implode(' ', (array) ($t['keywords'] ?? [])) . ' ' . theme_genre_label($t))) ?>">
      <span class="theme-thumb">
        <?php if ($t['has_preview']): ?><img src="/theme-preview/<?= e($key) ?>.webp" alt="" width="480" height="300" loading="lazy" decoding="async">
        <?php else: ?><svg viewBox="0 0 4 1" preserveAspectRatio="none" aria-hidden="true" focusable="false"><?php foreach (array_slice((array) $t['swatches'], 0, 4) as $i => $sw): ?><rect x="<?= $i ?>" y="0" width="1" height="1" fill="<?= e(hex_valid((string) $sw) ? $sw : '#cccccc') ?>"/><?php endforeach ?></svg><?php endif ?>
      </span>
      <?php if ($t['has_preview']): ?><svg class="theme-swatches" viewBox="0 0 46 10" aria-hidden="true" focusable="false"><?php foreach (array_slice((array) $t['swatches'], 0, 4) as $i => $sw): ?><circle cx="<?= 5 + $i * 12 ?>" cy="5" r="4.5" fill="<?= e(hex_valid((string) $sw) ? $sw : '#cccccc') ?>" stroke="currentColor" stroke-opacity="0.25" stroke-width="0.6"/><?php endforeach ?></svg><?php endif ?>
      <h3 class="theme-name" id="<?= e($idPrefix . $key) ?>"><?= e($t['name']) ?></h3>
      <p class="muted theme-desc"><?= e($t['summary']) ?></p>
      <p class="theme-meta"><span class="badge"><?= e(theme_genre_label($t)) ?></span><?php if ($key === $active): ?> <span class="badge ok">Current theme</span><?php elseif ($key === $theme): ?> <span class="badge brand">In the preview</span><?php endif ?></p>
      <div class="theme-actions">
        <a class="btn small ghost" href="<?= e($tryUrl($key)) ?>" aria-describedby="<?= e($idPrefix . $key) ?>">Preview</a>
        <?php if ($key !== $active): ?>
        <form method="post" action="/admin/design/apply">
          <?= csrf_field() ?><input type="hidden" name="theme" value="<?= e($key) ?>">
          <button class="btn small accent" type="submit" aria-describedby="<?= e($idPrefix . $key) ?>">Apply</button>
        </form>
        <?php endif ?>
      </div>
    </li>
    <?php return (string) ob_get_clean();
};
$fontGroups = ['sans' => 'Sans serif', 'serif' => 'Serif', 'display' => 'Display', 'mono' => 'Monospace'];
$systemFonts = array_filter($fonts, static fn (array $f): bool => $f['files'] === null);
?>
<div class="page-head">
  <div><h1>Design</h1><p>Choose a theme from the gallery, try it on your own pages, then fine-tune colours, fonts and shapes. Nothing changes for visitors until you apply or save. Fifty of the themes come from <a href="https://github.com/nutlope/hallmark" rel="noopener">Hallmark</a> (MIT licence), and every font is served from this website.</p></div>
</div>
<?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?><span>Please fix the highlighted fields.</span></div><?php endif ?>

<?php if ($previous !== null): ?>
<form class="panel panel-body revert-bar" method="post" action="/admin/design/revert">
  <?= csrf_field() ?>
  <p>The site used the <strong><?= e($themes[$previous['theme']]['name']) ?></strong> theme before <strong><?= e($themes[$active]['name']) ?></strong>.</p>
  <button class="btn small ghost" type="submit"><?= icon('history') ?> Revert to <?= e($themes[$previous['theme']]['name']) ?></button>
</form>
<?php endif ?>

<section class="panel" aria-labelledby="suggest-title">
  <div class="panel-head"><h2 id="suggest-title">Suggested for this site</h2></div>
  <div class="panel-body">
    <p class="hint">Picked from the kind of site and the words in its name, tagline and footer text. Your current theme is never suggested.</p>
    <ul class="theme-grid" role="list">
      <?php foreach ($suggested as $key): ?><?= $card($key, $themes[$key], 'sg-') ?><?php endforeach ?>
    </ul>
  </div>
</section>

<section class="panel" aria-labelledby="gallery-title">
  <div class="panel-head"><h2 id="gallery-title">Theme gallery</h2></div>
  <div class="panel-body">
    <form class="gallery-filter" method="get" action="/admin/design" role="search" aria-label="Themes" data-gallery-filter>
      <?php if ($theme !== $active): ?><input type="hidden" name="try" value="<?= e($theme) ?>"><?php endif ?>
      <?php if ($page !== '/'): ?><input type="hidden" name="page" value="<?= e($page) ?>"><?php endif ?>
      <fieldset class="field"><legend>Genre</legend>
        <div class="segmented wrap">
          <label><input type="radio" name="genre" value=""<?= $genre === '' ? ' checked' : '' ?>><span>All</span></label>
          <?php foreach ($genres as $gk => $gl): ?><label><input type="radio" name="genre" value="<?= e($gk) ?>"<?= $genre === $gk ? ' checked' : '' ?>><span><?= e($gl) ?></span></label><?php endforeach ?>
        </div>
      </fieldset>
      <div class="field"><label for="g-q">Search themes</label>
        <input type="search" id="g-q" name="q" value="<?= e($search) ?>" maxlength="80" placeholder="paper, serif, dark, studio…" aria-describedby="g-count"></div>
      <div class="form-actions"><button class="btn ghost" type="submit"><?= icon('search') ?> Show themes</button></div>
    </form>
    <p class="muted" id="g-count" aria-live="polite" data-gallery-count>Showing <?= count($gallery) ?> of <?= count($themes) ?> themes.</p>
    <?php if ($gallery === []): ?><p>No theme matches. Try another word or choose All.</p><?php endif ?>
    <ul class="theme-grid" role="list" data-gallery>
      <?php foreach ($gallery as $key => $t): ?><?= $card($key, $t, 'tg-') ?><?php endforeach ?>
    </ul>
  </div>
</section>

<div class="design-layout" id="preview">
  <form method="post" action="/admin/design" class="design-controls" data-design>
    <?= csrf_field() ?>
    <input type="hidden" name="theme" value="<?= e($theme) ?>">
    <script type="application/json" id="design-config"><?= json_encode($config + ['theme' => $theme], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <div class="panel"><div class="panel-head"><h2>Customise <?= e($name) ?></h2></div><div class="panel-body">
      <p class="hint"><?= $theme === $active ? 'This is the site’s theme. Your changes sit on top of it.' : 'You are trying ' . e($name) . ', which visitors do not see yet. Saving applies it with these settings.' ?></p>
      <?= $err('theme') ?>
    </div></div>

    <section class="panel"><div class="panel-head"><h2>Colours</h2></div><div class="panel-body fields">
      <?php foreach (['brand' => ['Brand colour', 'Header bands, buttons, footer.'], 'accent' => ['Accent colour', 'Links, highlights and secondary buttons.']] as $k => [$label, $hint]): ?>
        <div class="field">
          <label for="d-<?= $k ?>"><?= e($label) ?></label>
          <div class="color-field">
            <input type="color" data-color-for="d-<?= $k ?>" value="<?= e($values[$k]) ?>" aria-label="<?= e($label) ?> picker" hidden>
            <input type="text" id="d-<?= $k ?>" name="<?= $k ?>" value="<?= e($values[$k]) ?>" pattern="#[0-9a-fA-F]{6}" maxlength="7" spellcheck="false" autocomplete="off" class="mono"<?= $aria($k) ?> aria-describedby="d-<?= $k ?>-hint">
          </div>
          <p class="hint" id="d-<?= $k ?>-hint"><?= e($hint) ?></p>
          <?= $err($k) ?>
        </div>
      <?php endforeach ?>
      <div class="contrast" aria-live="polite">
        <h3>Contrast check <span class="muted">(WCAG AA needs 4.5:1)</span></h3>
        <ul class="contrast-list">
          <?php foreach ($report as $i => $r): ?>
            <li data-check="<?= $i ?>" class="<?= $r['ok'] ? 'pass' : 'fail' ?>">
              <span class="contrast-sample" aria-hidden="true"><svg viewBox="0 0 2 1" focusable="false"><rect width="2" height="1" fill="<?= e($r['bg']) ?>"/><text x="1" y="0.72" text-anchor="middle" font-size="0.6" font-weight="700" fill="<?= e($r['fg']) ?>">Aa</text></svg></span>
              <span class="contrast-label"><?= e($r['label']) ?></span>
              <span class="contrast-ratio tabular"><?= e(number_format($r['ratio'], 2)) ?>:1</span>
              <span class="badge <?= $r['ok'] ? 'ok' : 'bad' ?>"><?= $r['ok'] ? 'Pass' : 'Too low' ?></span>
            </li>
          <?php endforeach ?>
        </ul>
      </div>
    </div></section>

    <section class="panel"><div class="panel-head"><h2>Type and shape</h2></div><div class="panel-body fields">
      <div class="field-row">
        <?php foreach (['heading_font' => 'Heading font', 'body_font' => 'Body font'] as $k => $label): ?>
          <div class="field"><label for="d-<?= $k ?>"><?= e($label) ?></label>
            <select id="d-<?= $k ?>" name="<?= $k ?>"<?= $aria($k) ?>>
              <?php foreach ($fontGroups as $gk => $gl): ?><optgroup label="<?= e($gl) ?>"><?php foreach ($fonts as $fk => $f): if ($f['files'] === null || $f['kind'] !== $gk) { continue; } ?><option value="<?= e($fk) ?>"<?= $values[$k] === $fk ? ' selected' : '' ?>><?= e($f['label']) ?></option><?php endforeach ?></optgroup><?php endforeach ?>
              <optgroup label="No download"><?php foreach ($systemFonts as $fk => $f): ?><option value="<?= e($fk) ?>"<?= $values[$k] === $fk ? ' selected' : '' ?>><?= e($f['label']) ?></option><?php endforeach ?></optgroup>
            </select>
            <?= $err($k) ?></div>
        <?php endforeach ?>
      </div>
      <p class="hint">Fonts are served from this website (no third-party requests), and visitors download only the ones your design uses. “No download” options use fonts already on visitors’ devices.</p>
      <fieldset class="field"><legend>Corner radius</legend>
        <div class="segmented"><?php foreach ($radii as $rk => $r): ?><label><input type="radio" name="radius" value="<?= e($rk) ?>"<?= $values['radius'] === $rk ? ' checked' : '' ?>><span><?= e($r['label']) ?></span></label><?php endforeach ?></div><?= $err('radius') ?>
      </fieldset>
      <fieldset class="field"><legend>Button style</legend>
        <div class="segmented"><?php foreach ($buttons as $bk => $bl): ?><label><input type="radio" name="button" value="<?= e($bk) ?>"<?= $values['button'] === $bk ? ' checked' : '' ?>><span><?= e($bl) ?></span></label><?php endforeach ?></div><?= $err('button') ?>
      </fieldset>
    </div></section>

    <div class="panel panel-body design-actions">
      <button class="btn accent" type="submit"><?= icon('check') ?> <?= $theme === $active ? 'Save design' : 'Apply ' . e($name) . ' with these settings' ?></button>
      <button class="btn ghost" type="submit" name="reset" value="1" data-confirm-click="Reset colours, fonts and shapes to the <?= e($name) ?> theme’s defaults?">Reset to theme defaults</button>
    </div>
  </form>

  <div class="design-preview">
    <div class="preview-bar">
      <form class="preview-page" method="get" action="/admin/design#preview" data-preview-page>
        <?php foreach (['try' => $theme !== $active ? $theme : '', 'genre' => $genre, 'q' => $search] as $hk => $hv): if ($hv === '') { continue; } ?><input type="hidden" name="<?= e($hk) ?>" value="<?= e($hv) ?>"><?php endforeach ?>
        <label for="p-page">Preview page</label>
        <select id="p-page" name="page"><?php foreach ($pages as $pp => $pl): ?><option value="<?= e($pp) ?>"<?= $pp === $page ? ' selected' : '' ?>><?= e($pl) ?></option><?php endforeach ?></select>
        <button class="btn small ghost" type="submit" data-no-js-only>Show</button>
      </form>
      <div class="segmented small" role="group" aria-label="Preview width">
        <button type="button" data-width="100%" aria-pressed="true" hidden>Desktop</button>
        <button type="button" data-width="390px" aria-pressed="false" hidden>Mobile</button>
      </div>
    </div>
    <div class="preview-frame-wrap"><iframe src="<?= e(theme_preview_url($page, $theme)) ?>" title="Preview of <?= e($pages[$page]) ?> in the <?= e($name) ?> theme" data-preview-frame data-theme="<?= e($theme) ?>"></iframe></div>
  </div>
</div>
<script type="module" src="<?= e(asset('assets/js/design.js')) ?>"></script>
