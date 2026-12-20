<?php /** @var array $s @var array $d @var string $h */ ?>
<div class="container split<?= $s['image_position'] === 'left' ? ' media-left' : '' ?><?= $d['media'] ? '' : ' no-media' ?>">
  <div class="split-copy" data-reveal>
    <?php if ($s['heading'] !== ''): ?><<?= $h ?> class="<?= e(fit_cls((string) $s['heading'])) ?>"><?= fit_in((string) $s['heading']) ?></<?= $h ?>><?php endif ?>
    <?= lead_in_html((string) $s['eyebrow'], '') ?>
    <div class="prose"><?= rich($s['body']) ?></div>
    <?php if ($s['button_label'] !== '' && safe_url($s['button_url']) !== '' && link_available(safe_url($s['button_url']))): ?><p class="split-action"><a class="btn accent" href="<?= e(safe_url($s['button_url'])) ?>"><?= e($s['button_label']) ?></a></p><?php endif ?>
  </div>
  <?php if ($d['media']): ?><figure class="split-media<?= ($s['image_fit'] ?? 'fill') === 'whole' ? ' fit-whole' : '' ?>" data-reveal="zoom"><?= img_html($d['media'], '(min-width: 56rem) 40rem, 100vw', null, '', true, 1600) ?></figure><?php endif ?>
</div>
