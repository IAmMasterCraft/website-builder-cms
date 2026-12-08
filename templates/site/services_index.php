<?php /** @var array $services @var array $categories @var string $category */ ?>
<?= view('partials/page_hero', ['heading' => 'Services', 'intro' => feature_on('bookings') ? 'What we offer, with prices. Choose Book to ask for a time.' : 'What we offer, with prices.', 'crumbs' => ['Services' => null]]) ?>
<section class="section">
  <div class="container">
    <?php if (count($categories) > 1): ?><?= view('partials/filters', ['label' => 'Category', 'param' => 'category', 'options' => $categories, 'current' => $category, 'path' => '/services', 'query' => $category !== '' ? ['category' => $category] : []]) ?><?php endif ?>
    <?php if ($services): ?>
      <div class="grid cols-3" data-reveal-group><?php foreach ($services as $sv): ?><?= view('partials/service_card', ['service' => $sv, 'headingTag' => 'h2']) ?><?php endforeach ?></div>
    <?php else: ?>
      <?= view('partials/empty', ['message' => 'No services are listed yet.']) ?>
    <?php endif ?>
  </div>
</section>
