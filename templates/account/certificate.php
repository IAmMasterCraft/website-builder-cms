<?php /** H4: the member's membership certificate. @var array $cert @var array $card */ ?>
<p class="lede">Your membership certificate. Print it, or save it as a PDF from the print page. Anyone can scan the QR code to check that it is genuine and that your membership is current.</p>
<?php if ($card['expired']): ?><p class="notice warn">Your membership expired on <?= e((new DateTimeImmutable($card['valid_until_iso']))->format('j F Y')) ?>, so the certificate check will say it has expired. Please contact us to renew.</p><?php endif ?>
<div class="cert-preview"><?= view('partials/certificate', ['cert' => $cert, 'heading' => 'h2']) ?></div>
<div class="cert-actions">
  <a class="btn accent" href="/account/certificate/print" target="_blank" rel="noopener"><?= icon('file') ?> Print or save as PDF</a>
  <a class="btn ghost" href="<?= e(parse_url($cert['verify_url'], PHP_URL_PATH) ?: '/') ?>" target="_blank" rel="noopener"><?= icon('check') ?> See what the QR code shows</a>
  <a class="btn ghost" href="/account/card"><?= icon('id-card') ?> Member card</a>
</div>
<p class="hint muted">The print page is A4 landscape. If your name or details are wrong, update your profile or contact us; the certificate always shows your current details.</p>
<script type="module" src="<?= e(asset('assets/js/card.js')) ?>"></script>
