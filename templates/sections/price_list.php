<?php /** @var array $s @var array $d @var string $h @var array $ctx */
$groups = $d['groups'];
if ($groups === []) {
    if (!empty($ctx['preview'])) { ?><div class="container"><p class="blk-empty">Price list: add services with prices under Content → Services. This section stays hidden from visitors until one is published.</p></div><?php }
    return;
}
$sub = $h === 'h2' ? 'h3' : 'h4';
$note = trim((string) ($s['note'] ?? '')); ?>
<div class="container narrow">
  <?= view('sections/_head', ['s' => $s, 'h' => $h]) ?>
  <?php foreach ($groups as $cat => $rows): ?>
    <div class="price-group" data-reveal>
      <?php if (count($groups) > 1): ?><<?= $sub ?> class="price-cat"><?= e($cat !== '' ? $cat : 'Other services') ?></<?= $sub ?>><?php endif ?>
      <dl class="price-list">
        <?php foreach ($rows as $sv): $price = service_price_label($sv); $dur = service_duration_label($sv['duration_minutes'] !== null ? (int) $sv['duration_minutes'] : null); ?>
          <div class="price-row">
            <dt><a href="/services/<?= e(rawurlencode((string) $sv['slug'])) ?>"><?= e($sv['name']) ?></a><?php if ($dur !== ''): ?> <span class="muted tabular"><?= e($dur) ?></span><?php endif ?>
              <?php if (!empty($s['show_summary']) && ($sv['summary'] ?? '') !== ''): ?><span class="price-summary"><?= e(excerpt((string) $sv['summary'], 160)) ?></span><?php endif ?></dt>
            <dd class="tabular"><?= e($price !== '' ? $price : 'Ask us') ?></dd>
          </div>
        <?php endforeach ?>
      </dl>
    </div>
  <?php endforeach ?>
  <?php if ($note !== ''): ?><p class="price-note muted"><?= nl2br(e($note)) ?></p><?php endif ?>
  <?php $lu = safe_url((string) ($s['link_url'] ?? '')); if (trim((string) ($s['link_label'] ?? '')) !== '' && $lu !== '' && link_available($lu)): ?><p><a class="link-arrow" href="<?= e($lu) ?>"><?= e($s['link_label']) ?></a></p><?php endif ?>
</div>
