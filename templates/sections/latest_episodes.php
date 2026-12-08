<?php /** @var array $s @var array $d @var string $h @var array $ctx */
$episodes = $d['episodes'];
if ($episodes === []) {
    if (!empty($ctx['preview'])) { ?><div class="container"><p class="blk-empty">Latest episodes: add a show and episodes under Content → Podcast. This section stays hidden from visitors until an episode is published.</p></div><?php }
    return;
}
$sub = $h === 'h1' ? 'h2' : ($h === 'h2' ? 'h3' : 'h4');
$many = count(array_unique(array_column($episodes, 'show_id'))) > 1; ?>
<div class="container">
  <?= view('sections/_head', ['s' => $s, 'h' => $h]) ?>
  <div class="episode-list" data-reveal-group><?php foreach ($episodes as $ep): ?><?= view('partials/episode_row', ['ep' => $ep, 'showName' => $many, 'headingTag' => $sub]) ?><?php endforeach ?></div>
</div>
