<?php /** @var array $s @var array $d @var string $h @var array $ctx */
$form = $d['form'];
if ($form === null) {
    if (!empty($ctx['preview'])) { echo '<div class="container narrow">' . view('partials/empty', ['message' => 'Choose a form in the settings of this section.']) . '</div>'; }
    return;
}
$heading = trim((string) $s['heading']) !== '' ? (string) $s['heading'] : (string) $form['title'];
$intro = trim((string) $s['intro']) !== '' ? (string) $s['intro'] : (string) $form['intro']; ?>
<div class="container<?= ($s['variant'] ?? '') === 'split' ? '' : ' narrow' ?>">
  <div class="blk-head"><div>
    <<?= $h ?> class="<?= e(fit_cls($heading)) ?>"><?= fit_in($heading) ?></<?= $h ?>>
    <?php if ($intro !== ''): ?><p class="lede"><?= nl2br(e($intro)) ?></p><?php endif ?>
  </div></div>
  <?= view('partials/form_builder_form', ['form' => $form, 'preview' => !empty($ctx['preview']), 'sub' => $h === 'h1' ? 'h2' : 'h3']) ?>
</div>
