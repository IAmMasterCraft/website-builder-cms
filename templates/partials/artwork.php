<?php /** The owner's artwork with its text, photo and QR code. @var array $art from artwork_fill() @var bool $replaced */
$uid = 'art' . bin2hex(random_bytes(4)); ?>
<svg class="artwork" viewBox="0 0 <?= (int) $art['w'] ?> <?= e((string) $art['h']) ?>" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
  <image href="<?= e($art['url']) ?>" x="0" y="0" width="<?= (int) $art['w'] ?>" height="<?= e((string) $art['h']) ?>" preserveAspectRatio="none" aria-hidden="true"/>
  <?php foreach ($art['items'] as $n => $i): ?>
    <?php if ($i['kind'] === 'photo'): ?>
      <svg x="<?= e((string) $i['x']) ?>" y="<?= e((string) $i['y']) ?>" width="<?= e((string) $i['w']) ?>" height="<?= e((string) $i['w']) ?>" viewBox="0 0 100 100"><clipPath id="<?= $uid . $n ?>"><rect width="100" height="100" rx="4"/></clipPath><image href="<?= e($i['src']) ?>" width="100" height="100" preserveAspectRatio="xMidYMid slice" clip-path="url(#<?= $uid . $n ?>)" role="img" aria-label="Photo"/></svg>
    <?php elseif ($i['kind'] === 'qr'): ?>
      <rect x="<?= e((string) $i['x']) ?>" y="<?= e((string) $i['y']) ?>" width="<?= e((string) $i['w']) ?>" height="<?= e((string) $i['w']) ?>" fill="#fff"/>
      <svg x="<?= e((string) ($i['x'] + $i['w'] * 0.06)) ?>" y="<?= e((string) ($i['y'] + $i['w'] * 0.06)) ?>" width="<?= e((string) ($i['w'] * 0.88)) ?>" height="<?= e((string) ($i['w'] * 0.88)) ?>" data-qr="<?= e($i['src']) ?>" role="img" aria-label="QR code to check this"></svg>
    <?php else: ?>
      <text class="art-<?= e($i['colour']) ?>" x="<?= e((string) $i['x']) ?>" y="<?= e((string) $i['y']) ?>" font-size="<?= e((string) $i['size']) ?>" font-weight="<?= $i['bold'] ? 700 : 400 ?>" text-anchor="<?= e($i['anchor']) ?>"><?= e($i['text']) ?></text>
    <?php endif ?>
  <?php endforeach ?>
  <?php if ($replaced ?? false): ?><text class="art-void" x="500" y="<?= e((string) ($art['h'] / 2 + 42)) ?>" font-size="120" font-weight="800" text-anchor="middle" aria-hidden="true">REPLACED</text><?php endif ?>
</svg>
