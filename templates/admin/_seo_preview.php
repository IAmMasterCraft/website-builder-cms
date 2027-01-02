<?php /** L3: how the item may look in a search result. admin.js keeps it up to date. @var string $site @var string $title @var string $description @var string $url */ ?>
<div class="seo-preview" data-seo-preview data-site="<?= e($site) ?>" data-title-max="<?= SEO_TITLE_LONG ?>" data-description-max="<?= SEO_DESCRIPTION_LONG ?>">
  <p class="hint">How it may look in search results. Search engines sometimes choose other words from the page.</p>
  <div class="seo-result"><span class="seo-url"><?= e($url) ?></span><span class="seo-title" data-seo-title><?= e($title) ?></span><span class="seo-text" data-seo-text><?= e($description) ?></span></div>
  <p class="hint" data-seo-note role="status"></p>
</div>
