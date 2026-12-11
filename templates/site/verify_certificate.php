<?php /** H4 certificate check. @var string $state @var ?array $cert @var ?array $member @var ?string $newer_date */
$isMember = $cert !== null && $cert['kind'] === 'membership';
$labels = [
    'valid' => ['Valid certificate', $isMember ? 'This certificate is genuine and the membership is current.' : 'This certificate is genuine and still valid.', 'check'],
    'expired' => ['Membership expired', 'This certificate is genuine, but the membership has expired.', 'clock'],
    'replaced' => ['Certificate replaced', 'This certificate was genuine, but it has been replaced by a newer one' . ($newer_date ? ' issued on ' . fmt_date($newer_date, 'j F Y') : '') . '. It is no longer valid: ask for the current certificate.', 'alert'],
    'withdrawn' => ['No longer valid', 'This certificate was genuine, but the ' . chapter_word(false, true) . ' it was issued to has closed.', 'alert'],
    'invalid' => ['Not a valid certificate', 'We could not match this certificate. It may have been cancelled, or the code is wrong.', 'alert'],
];
[$heading, $text, $ic] = $labels[$state];
$cls = $state === 'valid' ? 'valid' : ($state === 'expired' ? 'expired' : 'invalid'); ?>
<section class="section">
  <div class="verify-card state-<?= e($cls) ?>">
    <div class="verify-status" role="status"><span class="verify-badge" aria-hidden="true"><?= icon($ic) ?></span><div><h1 class="<?= e(fit_cls((string) $heading)) ?>"><?= fit_in((string) $heading) ?></h1><p><?= e($text) ?></p></div></div>
    <?php if ($cert !== null && $member !== null): ?>
      <div class="verify-holder"><div>
        <p class="muted">Membership certificate <?= e($cert['number']) ?></p>
        <p class="verify-name"><?= e(member_full_name($member)) ?></p>
        <?= meta_html([e($member['member_number']), $member['card_valid_until'] ? ($state === 'expired' ? 'expired' : 'valid until') . ' ' . e((new DateTimeImmutable((string) $member['card_valid_until']))->format('j F Y')) : ''], 'meta-row tabular muted', 'p') ?>
      </div></div>
    <?php elseif ($cert !== null): ?>
      <div class="verify-holder"><div>
        <p class="muted">Inauguration certificate <?= e($cert['number']) ?></p>
        <p class="verify-name"><?= e($cert['chapter_name']) ?></p>
        <?= meta_html([e($cert['level']), e(certificate_date_words((string) $cert['issued_on']))], 'meta-row tabular muted', 'p') ?>
      </div></div>
    <?php endif ?>
    <p class="verify-org">Checked by <?= e(setting('site.name')) ?> on <?= e((new DateTimeImmutable('now', site_tz()))->format('j F Y, H:i')) ?></p>
  </div>
</section>
