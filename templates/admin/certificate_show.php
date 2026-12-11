<?php /** H4. @var array $c @var array $cert @var bool $can_issue @var ?array $newer @var list<array> $older @var ?array $chapter */ ?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/certificates">Certificates</a> /</p><h1><?= e($c['chapter_name']) ?></h1>
    <p><span class="badge <?= $c['status'] === 'current' ? 'ok' : 'draft' ?>"><?= $c['status'] === 'current' ? 'Current' : 'Replaced' ?></span> <span class="muted tabular"><?= e($c['number']) ?></span></p></div>
  <div class="actions">
    <a class="btn accent" href="/admin/certificates/<?= (int) $c['id'] ?>/print" target="_blank" rel="noopener"><?= icon('file') ?> Print or save as PDF</a>
    <?php if ($can_issue && $c['status'] === 'current' && $chapter !== null): ?><a class="btn ghost" href="/admin/certificates/<?= (int) $c['id'] ?>/reissue"><?= icon('history') ?> Reissue</a><?php endif ?>
  </div>
</div>
<?php if ($newer !== null): ?><p class="notice warn">This certificate was replaced on <?= e(fmt_date((string) $c['replaced_at'], 'j F Y')) ?> by <a href="/admin/certificates/<?= (int) $newer['id'] ?>"><?= e($newer['number']) ?></a>. Its QR code now says it was replaced.</p><?php endif ?>
<?php if ($c['chapter_id'] === null): ?><p class="notice warn">The <?= e(chapter_word(false, true)) ?> this certificate was issued to has been deleted. Its QR code now says it is no longer valid.</p><?php endif ?>
<div class="booking-layout">
  <div class="thread">
    <section class="panel" aria-labelledby="ct-preview"><div class="panel-head"><h2 id="ct-preview">Preview</h2></div><div class="panel-body">
      <div class="cert-preview"><?= view('partials/certificate', ['cert' => $cert, 'heading' => 'h2']) ?></div>
      <p class="hint">Shown in the admin’s colours and fonts. The print page uses your site’s theme.</p>
    </div></section>
  </div>
  <aside class="side">
    <section class="panel" aria-labelledby="ct-facts"><div class="panel-head"><h2 id="ct-facts">Details</h2></div><div class="panel-body">
      <dl class="booking-facts">
        <dt><?= e(chapter_word(false)) ?></dt><dd><?php if ($chapter !== null && user_can(current_user(), 'content')): ?><a href="/admin/branches/<?= (int) $chapter['id'] ?>/edit"><?= e($chapter['name']) ?></a><?php else: ?><?= e($c['chapter_name']) ?><?php endif ?></dd>
        <dt>Level</dt><dd><?= e($c['level']) ?></dd>
        <dt>Date of inauguration</dt><dd><?= e(certificate_date_words((string) $c['issued_on'])) ?></dd>
        <dt>Signatories</dt><dd><?php foreach (certificate_signatories($c) as $sg): ?><?= e($sg['name']) ?>, <?= e($sg['title']) ?><?= $sg['media_id'] !== null ? ' (signature image)' : '' ?><br><?php endforeach ?></dd>
        <dt>Issued</dt><dd><time datetime="<?= e(iso_date((string) $c['created_at'])) ?>"><?= e(fmt_datetime((string) $c['created_at'])) ?></time><?= $c['issuer_name'] !== null ? ', ' . e($c['issuer_name']) : '' ?></dd>
        <dt>Check address</dt><dd><a href="<?= e(parse_url($cert['verify_url'], PHP_URL_PATH) ?: '/') ?>" target="_blank" rel="noopener">See what the QR code shows</a></dd>
      </dl>
      <?php foreach ($older as $o): ?><p class="hint">Replaces <a href="/admin/certificates/<?= (int) $o['id'] ?>"><?= e($o['number']) ?></a>.</p><?php endforeach ?>
    </div></section>
  </aside>
</div>
<script type="module" src="<?= e(asset('assets/js/card.js')) ?>"></script>
