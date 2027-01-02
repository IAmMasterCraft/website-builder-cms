<?php
/** @var array $chrome @var string $content @var string $title */
$c = $chrome;
// L1: pages of a list, filtered lists, and what may be listed.
$seoHead = seo_head(get_defined_vars());
['title' => $title, 'canonical' => $canonical, 'noindex' => $noindex] = $seoHead;
// L6: only pages that may be listed are counted, under their own address. A path can hold a secret (a reset link), so the requested one is never kept.
page_flag('counted_path', $canonical !== null && !$noindex ? (string) parse_url($canonical, PHP_URL_PATH) : null);
// A title that already names the site (an owner's SEO title such as “Courses | Acme”) is used as it is.
$pageTitle = ($title ?? '') !== '' ? (str_contains(mb_strtolower($title), mb_strtolower($c['site_name'])) ? $title : $title . ' · ' . $c['site_name']) : $c['site_name'] . ($c['tagline'] !== '' ? ' · ' . $c['tagline'] : '');
$description = $meta_description ?? $c['tagline'];
if ($canonical === '/' && trim((string) $description) === '') {
    $description = org_about();
}
$socialLabels = ['facebook' => 'Facebook', 'x' => 'X', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn'];
$initial = mb_strtoupper(mb_substr($c['site_name'], 0, 1));
?>
<!doctype html>
<html lang="en" class="no-js"<?= $c['layout']['motion'] !== 'classic' ? ' data-motion="' . e($c['layout']['motion']) . '"' : '' ?><?= $c['layout']['density'] !== 'classic' ? ' data-density="' . e($c['layout']['density']) . '"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e(excerpt((string) $description, 300)) ?>">
<?php if (!empty($canonical) && !$noindex): ?><link rel="canonical" href="<?= e(base_url($canonical)) ?>"><?php endif ?>
<meta property="og:title" content="<?= e(($title ?? '') !== '' ? $title : $c['site_name']) ?>">
<meta property="og:site_name" content="<?= e($c['site_name']) ?>">
<meta property="og:description" content="<?= e(excerpt((string) $description, 300)) ?>">
<meta property="og:type" content="<?= isset($og_article) ? 'article' : 'website' ?>">
<?php if (isset($og_article)): ?><meta property="article:published_time" content="<?= e($og_article['published']) ?>"><meta property="article:modified_time" content="<?= e($og_article['modified']) ?>"><?php endif ?>
<?php if (!empty($canonical)): ?><meta property="og:url" content="<?= e(base_url($canonical)) ?>"><?php endif ?>
<?php $shareImage = !empty($og_image) ? (string) $og_image : share_image_default_url(); ?>
<?php if ($shareImage !== null): ?><meta property="og:image" content="<?= e(base_url($shareImage)) ?>"><?php if (($shareFacts = share_image_facts($shareImage)) !== null): ?><meta property="og:image:width" content="<?= (int) $shareFacts['width'] ?>"><meta property="og:image:height" content="<?= (int) $shareFacts['height'] ?>"><?php if ($shareFacts['alt'] !== ''): ?><meta property="og:image:alt" content="<?= e($shareFacts['alt']) ?>"><?php endif ?><?php endif ?><meta name="twitter:card" content="summary_large_image"><?php endif ?>
<?php if (search_hidden()): ?><meta name="robots" content="noindex, nofollow"><?php elseif ($noindex): ?><meta name="robots" content="noindex"><?php else: ?><meta name="robots" content="max-image-preview:large"><?php endif ?>

<?php if ($canonical === '/'): ?><?= verification_tags() /* L4 */ ?><?php endif ?>
<meta name="theme-color" content="<?= e(design_effective()['brand']) ?>">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<?= favicon_head_tags() ?>
<link rel="alternate" type="application/rss+xml" title="<?= e($c['site_name']) ?> news" href="/feed.xml">
<?php foreach ($feeds ?? [] as $feedTitle => $feedHref): ?><link rel="alternate" type="application/rss+xml" title="<?= e((string) $feedTitle) ?>" href="<?= e((string) $feedHref) ?>">
<?php endforeach ?>
<?php foreach (design_preload_fonts() as $font): ?><link rel="preload" href="<?= e($font) ?>" as="font" type="<?= str_ends_with($font, '.ttf') ? 'font/ttf' : 'font/woff2' ?>" crossorigin>
<?php endforeach ?><?php foreach (head_preloads() as $tag): ?><?= $tag ?>
<?php endforeach ?><link rel="stylesheet" href="<?= e($c['theme_css']) ?>">
<link rel="stylesheet" href="<?= e(asset('assets/css/site.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('assets/css/layout.css')) ?>">
<?php foreach ($extra_css ?? [] as $css): ?><link rel="stylesheet" href="<?= e(asset($css)) ?>">
<?php endforeach ?><script src="<?= e(asset('assets/js/boot.js')) ?>"></script>
<script type="module" src="<?= e(asset('assets/js/site.js')) ?>"></script>
<?php if ($c['analytics'] !== null): ?><script type="module" src="<?= e(asset('assets/js/analytics.js')) ?>"></script>
<meta name="analytics" content="<?= e(json_attr(['provider' => $c['analytics']['provider'], 'id' => $c['analytics']['id'], 'script' => $c['analytics']['script'], 'consent' => $c['analytics']['cookies']])) ?>">
<?php endif ?>
<?= jsonld_html(seo_graph(get_defined_vars(), $seoHead, $content, $pageTitle, (string) $description, $shareImage)) /* L2 */ ?>
</head>
<?php $hs = $c['header_style']; $overlay = (bool) page_flag('overlay_header') && !$c['flash'] && in_array($hs, ['edge', 'masthead', 'search', 'pill'], true); $bodyClasses = trim(($body_class ?? '') . ($c['topbar'] ? ' has-topbar' : '') . ($overlay ? ' has-overlay-header' : '') . ($hs === 'rail' ? ' hdr-rail-on' : '') . (is_impersonating() ? ' is-impersonating' : '')); ?>
<body class="<?= e($bodyClasses) ?>">
<a class="skip-link" href="#main">Skip to content</a>
<?= view('partials/impersonation_banner') ?>
<?php if ($c['topbar']): ?>
<div class="topbar" role="region" aria-label="Contact details and account links">
  <div class="container">
    <ul class="topbar-info">
      <?php if ($c['phone'] !== ''): ?><li><?= icon('phone') ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $c['phone'])) ?>"><?= e($c['phone']) ?></a></li><?php endif ?>
      <?php if ($c['email'] !== ''): ?><li class="hide-sm"><?= icon('mail') ?><a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a></li><?php endif ?>
      <?php if ($c['charity_number'] !== ''): ?><li class="hide-sm"><?= icon('shield-check') ?><?= e($c['registration_label']) ?> <?= e($c['charity_number']) ?></li><?php endif ?>
    </ul>
    <ul class="topbar-links">
      <?php foreach ($c['topbar_menu'] as $item): ?>
        <li><a href="<?= e($item['href']) ?>"<?= $item['new_tab'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($item['label']) ?></a></li>
      <?php endforeach ?>
      <?php if ($c['show_auth']): ?>
        <?php if ($c['user'] !== null): ?>
          <li><a href="<?= e(home_for($c['user'])) ?>"><?= is_staff($c['user']) ? 'Admin' : 'My account' ?></a></li>
        <?php elseif ($c['show_login']): ?>
          <li><a href="/login">Log in</a></li>
        <?php endif ?>
      <?php endif ?>
      <?php if ($c['social']): ?>
      <li><ul class="social" aria-label="Social media">
        <?php foreach ($c['social'] as $network => $url): ?>
          <li><a href="<?= e($url) ?>" rel="noopener" target="_blank"><?= icon($network) ?><span class="sr-only"><?= e($socialLabels[$network] ?? $network) ?> (opens in a new tab)</span></a></li>
        <?php endforeach ?>
      </ul></li>
      <?php endif ?>
    </ul>
  </div>
</div>
<?php endif ?>
<?php if ($hs === 'banner'): ?>
<div class="site-banner">
  <div class="container">
    <a class="banner-name" href="/"><?php if ($c['logo']): ?><?= img_html($c['logo'], '400px', $c['site_name'], '', false, 800) ?><?php else: ?><?= e($c['site_name']) ?><?php endif ?></a>
    <?php if ($c['tagline'] !== ''): ?><p class="banner-tagline"><?= e($c['tagline']) ?></p><?php endif ?>
  </div>
</div>
<?php endif ?>
<header class="site-header<?= $c['sticky'] ? ' sticky' : '' ?><?= $overlay ? ' is-overlay' : '' ?> hdr-<?= e($hs) ?>">
  <div class="container">
    <a class="brand" href="/">
      <?php if ($c['logo']): ?>
        <?= img_html($c['logo'], '200px', $c['site_name'], '', false, 400) ?>
      <?php else: ?>
        <span class="brand-mark" aria-hidden="true"><?= e($initial) ?></span>
        <span class="brand-name"><?= e($c['site_name']) ?></span>
      <?php endif ?>
    </a>
    <nav class="site-nav" id="site-nav" aria-label="Main">
      <ul>
        <?php foreach ($c['main_menu'] as $i => $item): ?>
          <?php if ($item['children']): ?>
            <li class="has-sub<?= $item['active'] ? ' is-active' : '' ?>">
              <button type="button" class="sub-toggle" aria-expanded="false" aria-controls="sub-<?= (int) $i ?>"><?= e($item['label']) ?> <?= icon('chevron-down') ?></button>
              <ul class="submenu<?= count($item['children']) > 5 ? ' is-mega' : '' ?>" id="sub-<?= (int) $i ?>">
                <?php foreach ($item['children'] as $child): ?>
                  <li><a href="<?= e($child['href']) ?>"<?= $child['active'] ? ' aria-current="page"' : '' ?><?= $child['new_tab'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($child['label']) ?></a></li>
                <?php endforeach ?>
              </ul>
            </li>
          <?php else: ?>
            <li<?= $item['active'] ? ' class="is-active"' : '' ?>><a href="<?= e($item['href']) ?>"<?= $item['active'] ? ' aria-current="page"' : '' ?><?= $item['new_tab'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($item['label']) ?></a></li>
          <?php endif ?>
        <?php endforeach ?>
      </ul>
      <div class="nav-extra">
        <?php if ($c['user'] === null): ?><?php if ($c['cta']): ?><a class="btn accent large block" href="<?= e($c['cta']['href']) ?>"><?= e($c['cta']['label']) ?></a><?php endif ?><?php if ($c['show_auth'] && $c['show_login']): ?><a class="btn ghost block" href="/login">Log in</a><?php endif ?>
        <?php else: ?><a class="btn ghost block" href="<?= e(home_for($c['user'])) ?>"><?= is_staff($c['user']) ? 'Admin' : 'My account' ?></a><?php endif ?>
        <?php if ($c['country'] !== null): ?><?= view('partials/country_form', ['cc' => $c['country'], 'id' => 'nav-country', 'class' => 'country-nav']) ?><?php endif ?>
        <?php if ($c['phone'] !== '' || $c['email'] !== ''): ?><?= meta_html([$c['phone'] !== '' ? e($c['phone']) : '', $c['email'] !== '' ? e($c['email']) : ''], 'meta-row muted small-text', 'p') ?><?php endif ?>
      </div>
    </nav>
    <div class="header-actions">
      <?php if ($c['listen_live']): ?><a class="btn small ghost listen-live" href="/radio"><?= icon('radio') ?> <span class="ll-text">Listen live</span></a><?php endif ?>
      <?php if ($c['country'] !== null): $cc = $c['country']; ?>
      <details class="country-pick" data-country-pick>
        <summary class="country-toggle"><?= icon('globe') ?><?php if ($cc['current'] !== null): ?><span class="country-code" aria-hidden="true"><?= e($cc['current']) ?></span><?php endif ?><span class="sr-only">Choose your country<?= $cc['current'] !== null ? ' (now ' . e((string) $cc['current_name']) . ')' : '' ?></span></summary>
        <?= view('partials/country_form', ['cc' => $cc, 'id' => 'hdr-country', 'class' => 'country-panel']) ?>
      </details>
      <?php endif ?>
      <?php if ($hs === 'search'): ?>
      <form class="header-search" role="search" method="get" action="/search"><label class="sr-only" for="hdr-q">Search this site</label><input type="search" id="hdr-q" name="q" maxlength="100" placeholder="Search"><button class="search-link" type="submit"><?= icon('search') ?><span class="sr-only">Search</span></button></form>
      <?php else: ?>
      <a class="search-link" href="/search"><?= icon('search') ?><span class="sr-only">Search</span></a>
      <?php endif ?>
      <?php if ($c['user'] === null && $c['cta']): ?><a class="btn small accent header-cta" href="<?= e($c['cta']['href']) ?>"><?= e($c['cta']['label']) ?></a><?php endif ?>
      <button type="button" class="nav-toggle" aria-expanded="false" aria-controls="site-nav"><?= icon('menu', 'icon when-closed') ?><?= icon('close', 'icon when-open') ?> <span class="nav-toggle-label">Menu</span></button>
    </div>
  </div>
</header>
<?php if ($c['flash']): ?>
  <div class="container"><div class="flash <?= e($c['flash']['type']) ?>" role="status"><?= icon($c['flash']['type'] === 'error' ? 'alert' : 'check') ?><?= e($c['flash']['message']) ?></div></div>
<?php endif ?>
<main id="main" tabindex="-1">
<?= $content ?>
</main>
<?php $fc = $c['footer_cta']; $word = mb_strlen($c['site_name']) > 14 ? (preg_split('/\s+/', $c['site_name'])[0] ?? $c['site_name']) : $c['site_name']; ?>
<?php if ($c['footer_style'] !== 'columns'): ?>
<?= view('partials/site_footer_alt', ['c' => $c, 'fc' => $fc, 'style' => $c['footer_style'], 'socialLabels' => $socialLabels]) ?>
<?php else: ?>
<footer class="site-footer">
  <div class="container">
    <?php if ($fc['footer_cta'] && $fc['footer_cta_heading'] !== ''): ?>
    <div class="footer-cta">
      <div>
        <h2><?= e($fc['footer_cta_heading']) ?></h2>
        <?php if ($fc['footer_cta_text'] !== ''): ?><p><?= e($fc['footer_cta_text']) ?></p><?php endif ?>
      </div>
      <div class="btn-row">
        <?php if ($c['user'] === null && $c['cta']): ?><a class="btn highlight large" href="<?= e($c['cta']['href']) ?>"><?= e($c['cta']['long']) ?></a><?php endif ?>
        <?php if ($c['donate_links']): $dl = $c['donate_links'][0]; ?><a class="btn on-dark large" href="<?= e($dl['url']) ?>" target="_blank" rel="noopener"><?= icon('heart') ?> <?= e($dl['label']) ?><span class="sr-only"> (opens in a new tab)</span></a>
        <?php elseif (feature_on('events')): ?><a class="btn on-dark large" href="/events">See what’s on</a><?php endif ?>
      </div>
    </div>
    <?php endif ?>
    <?= view('partials/footer_grid', ['c' => $c, 'initial' => $initial, 'socialLabels' => $socialLabels]) ?>
    <?= view('partials/footer_bottom', ['c' => $c]) ?>
  </div>
  <?php if ($fc['footer_word']): ?><p class="footer-word" aria-hidden="true"><?= e($word) ?></p><?php endif ?>
</footer>
<?php endif ?>
<?php if ($c['analytics'] !== null && $c['analytics']['cookies']): ?>
<section class="cookie-banner" data-cookie-banner hidden aria-labelledby="cookie-title">
  <div class="container cookie-inner">
    <div><h2 id="cookie-title" class="cookie-title">Cookies</h2><p><?= e($c['analytics']['banner']) ?></p></div>
    <div class="btn-row"><button type="button" class="btn accent small" data-consent="yes">Accept analytics</button><button type="button" class="btn small" data-consent="no">No thanks</button></div>
  </div>
</section>
<?php endif ?>
</body>
</html>
