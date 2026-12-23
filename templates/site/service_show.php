<?php /** @var array $service @var ?array $cover @var array $team */
$price = service_price_label($service);
$duration = service_duration_label($service['duration_minutes'] !== null ? (int) $service['duration_minutes'] : null);
$book = service_bookable($service);
$own = owner_cta(); ?>
<?= view('partials/page_hero', ['heading' => $service['name'], 'intro' => (string) ($service['summary'] ?? ''), 'crumbs' => ['Services' => '/services', $service['name'] => null]]) ?>
<section class="section">
  <div class="container svc-show">
    <div class="svc-main">
      <?php if ($cover): ?><figure class="svc-cover"><?= img_html($cover, '(min-width: 64rem) 44rem, 100vw', null, '', false, 1600) ?></figure><?php endif ?>
      <?php if (trim(strip_tags((string) ($service['body'] ?? ''))) !== ''): ?><div class="prose"><?= rich((string) $service['body']) ?></div><?php endif ?>
      <?php if ($team): ?>
        <h2 class="h3 svc-team-title">Who offers this</h2>
        <ul class="svc-team">
          <?php foreach ($team as $l): $ph = media_find($l['photo_media_id'] ? (int) $l['photo_media_id'] : null); ?>
            <li>
              <span class="svc-team-photo" aria-hidden="true"><?= $ph ? img_html($ph, '3rem', '', '', true, 400) : e(mb_strtoupper(mb_substr((string) $l['name'], 0, 1))) ?></span>
              <span><a href="/leaders/<?= e($l['group_slug']) ?>/<?= e($l['slug']) ?>"><?= e($l['name']) ?></a><?php if ($l['role_title'] !== ''): ?><span class="muted"><?= e($l['role_title']) ?></span><?php endif ?></span>
            </li>
          <?php endforeach ?>
        </ul>
      <?php endif ?>
    </div>
    <div class="svc-aside">
      <div class="form-card svc-facts">
        <?php if ($price !== ''): ?><p class="svc-facts-price tabular"><?= e($price) ?></p><?php endif ?>
        <?php if ($duration !== ''): ?><p class="muted">Takes about <span class="tabular"><?= e($duration) ?></span></p><?php endif ?>
        <?php if (($service['category'] ?? '') !== ''): ?><p class="muted">Category: <a href="/services?category=<?= e(rawurlencode((string) $service['category'])) ?>"><?= e($service['category']) ?></a></p><?php endif ?>
        <?php if ($book): ?>
          <p><a class="btn accent" href="/book?service=<?= e(rawurlencode((string) $service['slug'])) ?>"><?= icon('calendar-check') ?> Ask to book</a></p>
          <p class="hint muted">You suggest a time, we confirm it by email.</p>
        <?php elseif ($own !== null && link_available($own['href'])): ?>
          <p><a class="btn accent" href="<?= e($own['href']) ?>"><?= e($own['label']) ?></a></p>
        <?php elseif (link_available('/contact')): ?>
          <p><a class="btn ghost" href="/contact">Contact us</a></p>
        <?php endif ?>
      </div>
    </div>
  </div>
</section>
