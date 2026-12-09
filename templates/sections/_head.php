<?php
/**
 * Section heading block. @var array $s @var string $h @var ?string $fallbackUrl
 * Layout from $layout or the section's head_layout: stacked, split (heading
 * left, intro and link right) or center.
 */
$heading = trim((string) ($s['heading'] ?? ''));
$linkUrl = safe_url((string) ($s['link_url'] ?? '')) ?: (string) ($fallbackUrl ?? '');
if (!link_available($linkUrl)) {
    $linkUrl = '';
}
$linkLabel = trim((string) ($s['link_label'] ?? ''));
$eyebrow = trim((string) ($s['eyebrow'] ?? ''));
$intro = trim((string) ($s['intro'] ?? ''));
$mode = (string) ($layout ?? ($s['head_layout'] ?? 'stacked'));
if ($heading === '' && $eyebrow === '' && $intro === '' && ($linkLabel === '' || $linkUrl === '')) {
    return;
}
$link = $linkLabel !== '' && $linkUrl !== '' ? '<a class="link-arrow" href="' . e($linkUrl) . '">' . e($linkLabel) . '</a>' : '';
$lead = lead_in_html($eyebrow, $intro);
?>
<?php if ($mode === 'split'): ?>
<div class="blk-head is-split" data-reveal>
  <div>
    <?php if ($heading !== ''): ?><<?= $h ?> class="<?= e(fit_cls((string) $heading)) ?>"><?= fit_in((string) $heading) ?></<?= $h ?>><?php endif ?>
  </div>
  <?php if ($lead !== '' || $link !== ''): ?><div class="head-aside"><?= $lead ?><?= $link ?></div><?php endif ?>
</div>
<?php else: ?>
<div class="blk-head<?= $mode === 'center' ? ' is-center' : '' ?>" data-reveal>
  <div>
    <?php if ($heading !== ''): ?><<?= $h ?> class="<?= e(fit_cls((string) $heading)) ?>"><?= fit_in((string) $heading) ?></<?= $h ?>><?php endif ?>
    <?= $lead ?>
  </div>
  <?= $link ?>
</div>
<?php endif ?>
