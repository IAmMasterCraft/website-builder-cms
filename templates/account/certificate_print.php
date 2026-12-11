<?php /** H4: certificates as A4 landscape print pages. @var list<array> $certs */ ?>
<main class="print-main">
<div class="print-toolbar">
  <p>A4 landscape, one certificate per page. Choose “Save as PDF” in the print dialog to keep a copy; print at 100% scale with no margins for the best result.</p>
  <button type="button" class="btn accent" data-print hidden>Print or save as PDF</button>
</div>
<div class="print-pages">
<?php foreach ($certs as $c): ?>
  <div class="cert-page"><?= view('partials/certificate', ['cert' => $c, 'heading' => 'h1']) ?></div>
<?php endforeach ?>
</div>
</main>
