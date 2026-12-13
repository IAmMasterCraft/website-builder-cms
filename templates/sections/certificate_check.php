<?php /** @var array $s @var array $d @var string $h @var array $ctx */
use Sections\CertificateCheck;

$c = $d['cert'];
$status = $c['status'] ?? '';
$current = $status === 'valid';
$statusText = match ($status) {
    'valid' => 'Valid',
    'expired' => 'Expired',
    'revoked' => 'Revoked',
    'suspended' => 'Suspended',
    '' => 'Not given',
    default => ucfirst($status),
};
$rows = array_filter([
    'Awarded to' => $c['student_name'] ?? '',
    'Course' => $c['course_title'] ?? '',
    'Level' => $c['level'] ?? '',
    'Issued' => isset($c['issue_date']) ? CertificateCheck::date($c['issue_date']) : '',
    'Expires' => isset($c['expiry_date']) ? CertificateCheck::date($c['expiry_date']) : '',
    'Issued by' => $c['issued_by'] ?? '',
], static fn (string $v): bool => $v !== '');
$example = trim((string) $s['id_example']);
$message = match ($d['state']) {
    'not_found' => ['No certificate found', 'We have no certificate with the ID ' . $d['id'] . '. Check the ID, including the dashes, and try again.'],
    'invalid' => ['Not a certificate ID', $d['error']],
    'limited' => ['Too many checks', 'Too many checks from your connection. Please wait a few minutes and try again.'],
    'unavailable' => ['Check not available', (string) $s['fallback']],
    'preview' => ['Preview', 'Certificates are not looked up in the page preview.'],
    default => null,
}; ?>
<div class="container<?= ($s['variant'] ?? '') === 'split' ? '' : ' narrow' ?>">
  <?php if ($s['heading'] !== '' || $s['intro'] !== '' || $s['eyebrow'] !== ''): ?>
    <div class="blk-head"><div>
      <?php if ($s['heading'] !== ''): ?><<?= $h ?> class="<?= e(fit_cls((string) $s['heading'])) ?>"><?= fit_in((string) $s['heading']) ?></<?= $h ?>><?php endif ?>
      <?= lead_in_html((string) $s['eyebrow'], (string) $s['intro'], ' class="lede"') ?>
    </div></div>
  <?php endif ?>
  <div class="form-card" id="certificate-check">
    <?php if ($d['state'] === 'found'): ?>
      <section class="member-check-result<?= $current ? ' is-found' : '' ?>" aria-labelledby="cc-result-title" role="status">
        <h3 id="cc-result-title"><?= $current ? 'Valid certificate' : e($statusText) . ' certificate' ?></h3>
        <dl class="member-check-facts">
          <div><dt>Certificate ID</dt><dd class="tabular"><?= e($c['certificate_id'] ?? $d['id']) ?></dd></div>
          <div><dt>Status</dt><dd><?= icon($current ? 'badge-check' : 'alert') ?> <?= e($statusText) ?></dd></div>
          <?php foreach ($rows as $k => $v): ?><div><dt><?= e($k) ?></dt><dd><?= e($v) ?></dd></div><?php endforeach ?>
        </dl>
      </section>
    <?php elseif ($message !== null): ?>
      <section class="member-check-result" aria-labelledby="cc-result-title" role="status">
        <h3 id="cc-result-title"><?= e($message[0]) ?></h3>
        <p><?= e($message[1]) ?></p>
      </section>
    <?php endif ?>
    <form class="form" method="get" action="#certificate-check">
      <div class="field">
        <label for="cc-id">Certificate ID</label>
        <input type="text" id="cc-id" name="certificate" class="tabular" value="<?= e($d['id']) ?>" maxlength="60" required autocomplete="off" autocapitalize="characters" spellcheck="false"<?= $example !== '' ? ' aria-describedby="cc-hint"' : '' ?>>
        <?php if ($example !== ''): ?><p class="hint muted" id="cc-hint">For example <?= e($example) ?></p><?php endif ?>
      </div>
      <button type="submit" class="btn accent">Check certificate</button>
    </form>
  </div>
</div>
