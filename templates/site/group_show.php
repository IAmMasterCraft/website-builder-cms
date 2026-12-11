<?php /** @var array $g @var ?array $logo @var array $offers @var array $programmes */
$website = partner_link((string) ($g['website'] ?? '')); ?>
<?= view('partials/page_hero', ['heading' => $g['name'], 'intro' => $g['group_number'] ? 'Group ID ' . $g['group_number'] : null, 'crumbs' => ['Groups' => '/groups', $g['name'] => null]]) ?>
<section class="section">
  <div class="container svc-show group-show">
    <div class="svc-main">
      <?php if ($logo): ?><figure class="group-show-logo"><?= img_html($logo, '8rem', (string) $g['name'] . ' logo', '', false, 400) ?></figure><?php endif ?>
      <?php if (trim(strip_tags((string) ($g['description'] ?? ''))) !== ''): ?><div class="prose"><?= rich((string) $g['description']) ?></div><?php endif ?>
      <?php if ($offers): ?>
        <h2 class="group-show-title">Products and services</h2>
        <div class="grid cols-2 partner-offers" data-reveal-group><?php foreach ($offers as $o): ?><?= view('partials/partner_offer_card', ['offer' => $o, 'headingTag' => 'h3']) ?><?php endforeach ?></div>
      <?php endif ?>
      <?php if ($programmes): ?>
        <h2 class="group-show-title">Programmes</h2>
        <ul class="group-programmes">
          <?php foreach ($programmes as $pr): ?><li><a href="/programmes/<?= e(rawurlencode((string) $pr['slug'])) ?>"><?= e($pr['name']) ?></a></li><?php endforeach ?>
        </ul>
      <?php endif ?>
    </div>
    <aside class="svc-aside" aria-label="Contact details">
      <div class="form-card svc-facts">
        <dl class="group-facts">
          <?php if ($g['contact_person'] !== ''): ?><dt>Contact</dt><dd><?= e($g['contact_person']) ?></dd><?php endif ?>
          <?php if ($g['email']): ?><dt>Email</dt><dd><a href="mailto:<?= e($g['email']) ?>"><?= e($g['email']) ?></a></dd><?php endif ?>
          <?php if ($g['country']): ?><dt>Country</dt><dd><?= e($g['country']) ?></dd><?php endif ?>
          <?php if ($website !== null && $website !== ''): ?><dt>Website</dt><dd><a href="<?= e($website) ?>" rel="noopener"><?= e(preg_replace('#^https?://(www\.)?#', '', rtrim($website, '/')) ?? $website) ?></a></dd><?php endif ?>
        </dl>
        <p><a class="btn ghost small" href="/groups"><?= icon('chevron-left') ?> All groups</a></p>
      </div>
    </aside>
  </div>
</section>
