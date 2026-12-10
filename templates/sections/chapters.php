<?php /** @var array $s @var array $d @var string $h */
$sub = $h === 'h1' ? 'h2' : 'h3';
$rows = array_merge(...array_values(array_map(static fn (array $g): array => $g['rows'], $d['groups'])) ?: [[]]);
$searchId = 'chs-' . substr(md5((string) json_encode($s)), 0, 6); ?>
<div class="container">
  <?= view('sections/_head', ['s' => $s, 'h' => $h, 'fallbackUrl' => '/chapters']) ?>
  <?php if (!empty($s['show_search'])): ?>
    <form class="chapter-filters blk-search" method="get" action="/chapters" role="search" aria-label="Find a <?= e($d['single']) ?>">
      <label for="<?= e($searchId) ?>" class="sr-only">Search <?= e(strtolower($d['word'])) ?> by name or place</label>
      <input type="search" id="<?= e($searchId) ?>" name="q" placeholder="Search by name or place" maxlength="100">
      <button class="btn small" type="submit"><?= icon('search') ?> Find</button>
    </form>
  <?php endif ?>
  <?php if (!$rows): ?>
    <?= view('partials/empty', ['message' => 'No ' . strtolower($d['word']) . ' listed yet.']) ?>
  <?php elseif ($s['layout'] === 'grouped'): ?>
    <div class="chapter-index">
      <?php foreach ($d['groups'] as $g): ?>
        <div class="chapter-index-group">
          <<?= $sub ?> class="chapter-index-country"><?= e($g['label']) ?></<?= $sub ?>>
          <ul><?php foreach ($g['rows'] as $c): ?><li><a href="<?= e(chapter_url($c)) ?>"><?= e($c['name']) ?></a></li><?php endforeach ?></ul>
        </div>
      <?php endforeach ?>
    </div>
  <?php elseif ($s['layout'] === 'rows'): ?>
    <ul class="people-list">
      <?php foreach ($rows as $c): $c = chapter_public($c); $coord = chapter_coordinator($c); ?><li><a href="<?= e(chapter_url($c)) ?>"><strong><?= e($c['name']) ?></strong></a><?= meta_html([e(chapter_place_label($c)), e($coord['name'])], 'meta-row muted') ?></li><?php endforeach ?>
    </ul>
  <?php else: ?>
    <ul class="dir-list">
      <?php foreach ($rows as $c): $c = chapter_public($c); $coord = chapter_coordinator($c); $place = chapter_place_label($c); ?>
        <li class="dir-item">
          <<?= $sub ?>><a href="<?= e(chapter_url($c)) ?>"><?= e($c['name']) ?></a></<?= $sub ?>>
          <?php if ($place !== ''): ?><span class="badge"><?= icon('pin') ?> <?= e($place) ?></span><?php endif ?>
          <dl>
            <?php if ($coord['name'] !== ''): ?><dt>Coordinator</dt><dd><?= e($coord['name']) ?></dd><?php endif ?>
            <?php if ($c['meeting_venue']): ?><dt>Meets</dt><dd><?= e((string) $c['meeting_venue']) ?></dd><?php endif ?>
          </dl>
        </li>
      <?php endforeach ?>
    </ul>
  <?php endif ?>
</div>
