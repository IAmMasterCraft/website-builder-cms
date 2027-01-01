<?php /** @var array $form */ ?>
<?= view('partials/page_hero', ['heading' => $form['title'], 'intro' => null, 'crumbs' => [(string) $form['title'] => null]]) ?>
<div class="section">
  <div class="container narrow">
    <?php if ((string) $form['intro'] !== ''): ?><p class="lede"><?= nl2br(e($form['intro'])) ?></p><?php endif ?>
    <?= view('partials/form_builder_form', ['form' => $form, 'preview' => false, 'sub' => 'h2']) ?>
  </div>
</div>
