<?php /** @var array $c @var string $initial @var array $socialLabels */ ?>
    <div class="footer-grid">
      <?php foreach ($c['footer_blocks'] as $i => $b): $headingId = 'footer-col-' . $i; ?>
        <?php if ($b['widget'] === 'about'): ?>
          <div class="footer-about">
            <a class="brand" href="/"><span class="brand-mark" aria-hidden="true"><?= e($initial) ?></span><span><?= e($c['site_name']) ?></span></a>
            <?php if ($b['text'] !== ''): ?><p><?= e($b['text']) ?></p><?php endif ?>
            <?php if ($c['social']): ?>
            <ul class="social" aria-label="Social media">
              <?php foreach ($c['social'] as $network => $url): ?>
                <li><a href="<?= e($url) ?>" rel="noopener" target="_blank"><?= icon($network) ?><span class="sr-only"><?= e($socialLabels[$network] ?? $network) ?> (opens in a new tab)</span></a></li>
              <?php endforeach ?>
            </ul>
            <?php endif ?>
          </div>
        <?php elseif ($b['widget'] === 'menu'): ?>
          <nav aria-labelledby="<?= $headingId ?>">
            <h2 id="<?= $headingId ?>"><?= e($b['title']) ?></h2>
            <ul><?php foreach ($b['items'] as $item): ?><li><a href="<?= e($item['href']) ?>"<?= $item['new_tab'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($item['label']) ?></a></li><?php endforeach ?></ul>
          </nav>
        <?php else: ?>
          <div>
            <h2><?= e($b['title']) ?></h2>
            <?php if ($b['widget'] === 'latest_posts'): ?>
              <ul><?php foreach ($b['posts'] as $p): ?><li><a href="<?= e(post_url($p)) ?>"><?= e($p['title']) ?></a></li><?php endforeach ?></ul>
            <?php elseif ($b['widget'] === 'contact'): ?>
              <ul class="footer-contact">
                <?php if ($c['address'] !== ''): ?><li><?= icon('pin') ?><span><?= e($c['address']) ?></span></li><?php endif ?>
                <?php if ($c['phone'] !== ''): ?><li><?= icon('phone') ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $c['phone'])) ?>"><?= e($c['phone']) ?></a></li><?php endif ?>
                <?php if ($c['email'] !== ''): ?><li><?= icon('mail') ?><a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a></li><?php endif ?>
              </ul>
            <?php elseif ($b['widget'] === 'social'): ?>
              <ul class="footer-social"><?php foreach ($c['social'] as $network => $url): ?><li><a href="<?= e($url) ?>" rel="noopener" target="_blank"><?= icon($network) ?> <?= e($socialLabels[$network] ?? $network) ?><span class="sr-only"> (opens in a new tab)</span></a></li><?php endforeach ?></ul>
            <?php elseif ($b['widget'] === 'donate'): ?>
              <p><?= e($b['text']) ?></p>
              <?php foreach ($b['links'] as $l): ?><p><a class="btn small highlight" href="<?= e($l['url']) ?>" target="_blank" rel="noopener"><?= icon('heart') ?> <?= e($l['label']) ?><span class="sr-only"> (opens in a new tab)</span></a></p><?php endforeach ?>
            <?php elseif ($b['widget'] === 'join'): ?>
              <p><?= e($b['text']) ?></p>
              <p><a class="btn small highlight" href="/join">Join us</a></p>
            <?php endif ?>
          </div>
        <?php endif ?>
      <?php endforeach ?>
    </div>
