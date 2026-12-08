<?php /** @var array $s @var array $d @var string $h @var array $ctx */
$projects = $d['projects'];
if ($projects === []) {
    if (!empty($ctx['preview'])) { ?><div class="container"><p class="blk-empty">Portfolio: add projects under Content → Portfolio. This section stays hidden from visitors until one is published.</p></div><?php }
    return;
}
$sub = $h === 'h1' ? 'h2' : ($h === 'h2' ? 'h3' : 'h4'); ?>
<div class="container">
  <?= view('sections/_head', ['s' => $s, 'h' => $h]) ?>
  <div class="grid cols-3" data-reveal-group><?php foreach ($projects as $pr): ?><?= view('partials/project_card', ['project' => $pr, 'headingTag' => $sub]) ?><?php endforeach ?></div>
</div>
