<?php /** @var array $s @var array $d @var string $h @var array $ctx */
$locations = $d['locations'];
if ($locations === []) {
    if (!empty($ctx['preview'])) { ?><div class="container"><p class="blk-empty">Hours and location: add a location and its opening hours under Bookings and services → Opening hours.</p></div><?php }
    return;
}
$sub = $h === 'h2' ? 'h3' : 'h4';
$many = count($locations) > 1; ?>
<div class="container">
  <?= view('sections/_head', ['s' => $s, 'h' => $h]) ?>
  <div class="hours-grid">
    <?php foreach ($locations as $x): $l = $x['location']; $map = safe_url((string) $l['map_url']); ?>
      <article class="hours-card" data-reveal>
        <?php if ($many): ?><<?= $sub ?> class="h3"><?= e($l['name']) ?></<?= $sub ?>><?php endif ?>
        <?php if ($x['status'] !== null): ?><p class="hours-status<?= $x['status']['open'] ? ' is-open' : '' ?>"><span class="hours-dot" aria-hidden="true"></span><?= e($x['status']['text']) ?></p><?php endif ?>
        <table class="hours-table">
          <caption class="sr-only">Opening hours<?= $many ? ', ' . e($l['name']) : '' ?></caption>
          <tbody>
            <?php foreach ($x['week'] as $r): ?>
              <tr<?= $r['weekday'] === $d['today'] ? ' class="is-today"' : '' ?>><th scope="row"><?= e($r['day']) ?><?= $r['weekday'] === $d['today'] ? '<span class="sr-only"> (today)</span>' : '' ?></th><td class="tabular"><?= e($r['text']) ?></td></tr>
            <?php endforeach ?>
          </tbody>
        </table>
        <?php if ($x['exceptions']): ?>
          <div class="hours-exc">
            <p class="hours-exc-title"><strong>Holidays and special hours</strong></p>
            <ul>
              <?php foreach ($x['exceptions'] as $ex): ?><li><span class="tabular"><?= e($ex['dates']) ?></span><?= $ex['label'] !== '' ? ' ' . e($ex['label']) : '' ?>: <span class="tabular"><?= e($ex['text']) ?></span></li><?php endforeach ?>
            </ul>
          </div>
        <?php endif ?>
        <?php if ($l['address'] !== '' || $l['phone'] !== '' || $l['email'] !== '' || $map !== ''): ?>
          <address class="hours-addr">
            <?php if ($l['address'] !== ''): ?><p><?= icon('pin') ?><span><?= nl2br(e($l['address'])) ?></span></p><?php endif ?>
            <?php if ($l['phone'] !== ''): ?><p><?= icon('phone') ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $l['phone'])) ?>"><?= e($l['phone']) ?></a></p><?php endif ?>
            <?php if ($l['email'] !== ''): ?><p><?= icon('mail') ?><a href="mailto:<?= e($l['email']) ?>"><?= e($l['email']) ?></a></p><?php endif ?>
            <?php if ($map !== ''): ?><p><?= icon('map') ?><a href="<?= e($map) ?>" rel="noopener">Open in a map<span class="sr-only">: <?= e($l['name']) ?></span></a></p><?php endif ?>
          </address>
        <?php endif ?>
      </article>
    <?php endforeach ?>
  </div>
</div>
