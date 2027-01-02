<?php /** H4: one certificate (A4 landscape proportions; sizes scale with its width). @var array $cert from certificate_member_data() / certificate_inauguration_data() @var string $heading h1|h2 */
$heading = ($heading ?? 'h2') === 'h1' ? 'h1' : 'h2';
if ($cert['artwork'] !== null): ?>
<article class="cert cert-artwork" aria-label="<?= e($cert['title'] . ': ' . $cert['holder']) ?>">
  <<?= $heading ?> class="sr-only"><?= e($cert['title']) ?></<?= $heading ?>>
  <?= view('partials/artwork', ['art' => $cert['artwork'], 'replaced' => $cert['replaced']]) ?>
</article>
<?php return; endif ?>
<article class="cert cert-border-<?= e($cert['border']) ?><?= $cert['replaced'] ? ' is-replaced' : '' ?>" aria-label="<?= e($cert['title'] . ': ' . $cert['holder']) ?>">
  <div class="cert-frame">
    <?php if ($cert['replaced']): ?><p class="cert-void" aria-hidden="true">Replaced</p><?php endif ?>
    <header class="cert-head">
      <?php if ($cert['seal']): ?><img class="cert-seal" src="<?= e($cert['seal']) ?>" alt=""><?php else: ?><span class="cert-seal cert-seal-mark" aria-hidden="true"><?= e($cert['initial']) ?></span><?php endif ?>
      <p class="cert-org"><?= e($cert['org']) ?></p>
    </header>
    <<?= $heading ?> class="cert-title"><?= e($cert['title']) ?></<?= $heading ?>>
    <div class="cert-body">
      <?php foreach ($cert['lines'] as $line): ?><p class="<?= $line['feature'] ? 'cert-feature' : 'cert-line' ?>"><?= $line['html'] ?></p><?php endforeach ?>
    </div>
    <dl class="cert-details">
      <?php foreach ($cert['details'] as [$label, $value]): if ((string) $value === '') { continue; } ?><div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div><?php endforeach ?>
      <div><dt>Certificate no.</dt><dd class="cert-number"><?= e($cert['number']) ?></dd></div>
    </dl>
    <footer class="cert-foot">
      <div class="cert-signs">
        <?php foreach ($cert['signatories'] as $sg): ?>
          <div class="cert-sign">
            <?php if ($sg['image']): ?><img class="cert-signature" src="<?= e($sg['image']) ?>" alt="Signature<?= $sg['name'] !== '' ? ' of ' . e($sg['name']) : '' ?>"><?php else: ?><span class="cert-sig-space" aria-hidden="true"></span><?php endif ?>
            <span class="cert-sig-rule" aria-hidden="true"></span>
            <?php if ($sg['name'] !== ''): ?><span class="cert-sig-name"><?= e($sg['name']) ?></span><?php endif ?>
            <span class="cert-sig-title"><?= e($sg['title']) ?></span>
          </div>
        <?php endforeach ?>
      </div>
      <div class="cert-check">
        <div class="qr" data-qr="<?= e($cert['verify_url']) ?>" role="img" aria-label="QR code to check this certificate"></div>
        <span>Scan to check this certificate</span>
      </div>
    </footer>
  </div>
</article>
