<?php /** @var array $c */ ?>
    <div class="footer-bottom">
      <?= meta_html(['&copy; ' . e($c['year']) . ' ' . e($c['site_name']), $c['charity_number'] !== '' ? e($c['registration_label']) . ' ' . e($c['charity_number']) : ''], 'meta-row', 'p') ?>
      <ul>
        <li><a href="/feed.xml">RSS</a></li>
        <?php if (setting('footer.sitemap_link', true) && !search_hidden()): ?><li><a href="/sitemap.xml">Sitemap</a></li><?php endif ?>
        <li><a href="/search">Search</a></li>
        <?php if (help_member_guide_access() === 'public' || $c['user'] !== null): ?><li><a href="/help">Help</a></li><?php endif ?>
        <?php if ($c['analytics'] !== null && $c['analytics']['cookies']): ?><li><button type="button" class="link-button" data-cookie-settings hidden>Cookie settings</button></li><?php endif ?>
        <li><a class="to-top" href="#main" data-to-top>Back to top</a></li>
      </ul>
    </div>
