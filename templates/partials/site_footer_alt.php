<?php
/**
 * Addendum F1: the footer styles other than index columns (mast, statement,
 * colophon, newsletter first, letter close). @var array $c @var array $fc
 * @var string $style @var array $socialLabels
 */
$initial = mb_strtoupper(mb_substr($c['site_name'], 0, 1));
$links = footer_links_flat($c['footer_blocks']);
$cta = $c['show_auth'] && $c['user'] === null && $c['cta'] ? $c['cta'] : null;
$heading = $fc['footer_cta_heading'] !== '' ? $fc['footer_cta_heading'] : footer_cta_defaults()[0];
$about = trim((string) $c['footer_about']);
$linkList = static function (array $links, string $extraClass = ''): string {
    if ($links === []) {
        return '';
    }
    $html = '<ul class="ftr-links' . $extraClass . '">';
    foreach ($links as $l) {
        $html .= '<li><a href="' . e($l['href']) . '"' . ($l['new_tab'] ? ' target="_blank" rel="noopener"' : '') . '>' . e($l['label']) . '</a></li>';
    }
    return $html . '</ul>';
};
?>
<footer class="site-footer ftr-<?= e($style) ?>">
  <div class="container">
    <?php if ($style === 'mast'): ?>
      <p class="ftr-mast-word <?= e(fit_cls((string) $c['site_name'])) ?>"><?= fit_in((string) $c['site_name']) ?></p>
      <?= view('partials/footer_grid', ['c' => $c, 'initial' => $initial, 'socialLabels' => $socialLabels]) ?>
    <?php elseif ($style === 'statement'): ?>
      <h2 class="ftr-statement-line <?= e(fit_cls((string) $heading)) ?>"><?= fit_in((string) $heading) ?></h2>
      <?php if ($cta || ($fc['footer_cta_text'] ?? '') !== ''): ?>
        <div class="btn-row">
          <?php if ($cta): ?><a class="btn highlight large" href="<?= e($cta['href']) ?>"><?= e($cta['long']) ?></a><?php endif ?>
          <?php if ($c['donate_links']): $dl = $c['donate_links'][0]; ?><a class="btn on-dark large" href="<?= e($dl['url']) ?>" target="_blank" rel="noopener"><?= icon('heart') ?> <?= e($dl['label']) ?><span class="sr-only"> (opens in a new tab)</span></a><?php endif ?>
        </div>
      <?php endif ?>
      <nav aria-label="Footer"><?= $linkList($links) ?></nav>
    <?php elseif ($style === 'colophon'): ?>
      <p class="ftr-colophon-text"><?= e($c['site_name']) ?>.<?= $about !== '' ? ' ' . e($about) : '' ?><?php if ($c['address'] !== ''): ?> <?= e($c['address']) ?>.<?php endif ?><?php if ($c['phone'] !== ''): ?> Telephone <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $c['phone'])) ?>"><?= e($c['phone']) ?></a>.<?php endif ?><?php if ($c['email'] !== ''): ?> Email <a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a>.<?php endif ?></p>
      <nav aria-label="Footer"><?= $linkList($links) ?></nav>
    <?php elseif ($style === 'newsletter'): ?>
      <div class="ftr-newsletter-lead">
        <h2>Get the newsletter</h2>
        <?= view('partials/subscribe_form', ['idp' => 'ftr-sub', 'source' => 'footer', 'topics' => [], 'show_name' => false, 'show_topics' => false]) ?>
      </div>
      <?= view('partials/footer_grid', ['c' => $c, 'initial' => $initial, 'socialLabels' => $socialLabels]) ?>
    <?php else: /* letter */ $updated = site_last_updated(); ?>
      <?php if ($about !== ''): ?><p class="ftr-letter-body"><?= e($about) ?></p><?php endif ?>
      <p class="ftr-letter-sign"><?= e($c['site_name']) ?></p>
      <?php if ($updated !== null): ?><p class="ftr-letter-date">Last updated <time datetime="<?= e(iso_date($updated)) ?>"><?= e(fmt_date($updated)) ?></time></p><?php endif ?>
      <nav aria-label="Footer"><?= $linkList($links) ?></nav>
    <?php endif ?>
    <?= view('partials/footer_bottom', ['c' => $c]) ?>
  </div>
</footer>
