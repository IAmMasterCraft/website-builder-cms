<?php /** @var string $current overview|offers|openings */
$tabs = ['overview' => ['/account/partner', 'Overview'], 'offers' => ['/account/partner/offers', 'Products and services'], 'openings' => ['/account/partner/openings', 'Openings']]; ?>
<nav class="partner-tabs" aria-label="Partner tools">
  <ul><?php foreach ($tabs as $k => [$href, $label]): ?><li><a href="<?= e($href) ?>"<?= $current === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li><?php endforeach ?></ul>
</nav>
