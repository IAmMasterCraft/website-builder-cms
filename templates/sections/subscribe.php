<?php /** @var array $s @var array $d @var string $h @var array $ctx */
if (!$d['on']) {
    if (!empty($ctx['preview'])) { ?><div class="container"><p class="blk-empty">Subscribe: switch on Campaigns and newsletter under Settings → Features. Until then this section is hidden from visitors.</p></div><?php }
    return;
}
$page = $ctx['page'] ?? null;
$idp = 'sub-' . substr(md5((string) ($s['heading'] ?? '') . (string) ($ctx['index'] ?? '')), 0, 6); ?>
<div class="container">
  <div class="subscribe-band<?= $s['layout'] === 'center' ? ' is-center' : '' ?>">
    <div class="subscribe-copy">
      <?php if ($s['heading'] !== ''): ?><<?= $h ?> class="<?= e(fit_cls((string) $s['heading'])) ?>"><?= fit_in((string) $s['heading']) ?></<?= $h ?>><?php endif ?>
      <?php if ($s['intro'] !== '' || $s['eyebrow'] !== ''): ?><?= lead_in_html((string) $s['eyebrow'], (string) $s['intro']) ?><?php endif ?>
    </div>
    <div class="subscribe-form-wrap">
      <?= view('partials/subscribe_form', ['idp' => $idp, 'source' => $page ? 'page: ' . $page['slug'] : 'home page', 'topics' => $d['topics'], 'show_name' => !empty($s['show_name']), 'show_topics' => !empty($s['show_topics']), 'button' => (string) $s['button_label'] !== '' ? (string) $s['button_label'] : 'Subscribe']) ?>
    </div>
  </div>
</div>
