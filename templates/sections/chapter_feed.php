<?php /** @var array $s @var array $d @var string $h */
$sub = $h === 'h1' ? 'h2' : 'h3';
$c = $d['chapter'];
$fallback = $c !== null ? chapter_url($c) : '/chapters';
$showNews = $s['show'] !== 'events';
$showEvents = $s['show'] !== 'news';
$q = $c !== null ? '?chapter=' . rawurlencode((string) $c['slug']) : ''; ?>
<div class="container">
  <?= view('sections/_head', ['s' => $s, 'h' => $h, 'fallbackUrl' => $fallback]) ?>
  <div class="chapter-feed<?= $s['layout'] === 'split' && $showNews && $showEvents ? ' is-split' : '' ?>">
    <?php if ($showEvents): ?>
      <div class="chapter-feed-col">
        <<?= $sub ?>>Upcoming events</<?= $sub ?>>
        <?php if ($d['events']): ?>
          <ul class="post-list">
            <?php foreach ($d['events'] as $ev): ?>
              <li data-reveal><time class="muted tabular small-text" datetime="<?= e(iso_date($ev['start_at'])) ?>"><?= e(fmt_datetime($ev['start_at'])) ?></time>
                <p class="h3"><a href="<?= e(event_url($ev)) ?>"><?= e($ev['title']) ?></a></p>
                <?php if (isset($d['names'][(int) $ev['chapter_id']])): ?><p class="muted small-text"><?= icon('pin') ?> <?= e($d['names'][(int) $ev['chapter_id']]) ?></p><?php endif ?></li>
            <?php endforeach ?>
          </ul>
          <p><a class="link-arrow" href="/events<?= e($q) ?>">All events</a></p>
        <?php else: ?><p class="muted">No upcoming events right now.</p><?php endif ?>
      </div>
    <?php endif ?>
    <?php if ($showNews): ?>
      <div class="chapter-feed-col">
        <<?= $sub ?>>Latest news</<?= $sub ?>>
        <?php if ($d['posts']): ?>
          <ul class="post-list">
            <?php foreach ($d['posts'] as $p): ?>
              <li data-reveal><time class="muted tabular small-text" datetime="<?= e(iso_date($p['publish_at'])) ?>"><?= e(fmt_date($p['publish_at'])) ?></time>
                <p class="h3"><a href="<?= e(post_url($p)) ?>"><?= e($p['title']) ?></a></p>
                <?php if (isset($d['names'][(int) $p['chapter_id']])): ?><p class="muted small-text"><?= icon('pin') ?> <?= e($d['names'][(int) $p['chapter_id']]) ?></p><?php endif ?></li>
            <?php endforeach ?>
          </ul>
          <p><a class="link-arrow" href="/news<?= e($q) ?>">All news</a></p>
        <?php else: ?><p class="muted">No news yet.</p><?php endif ?>
      </div>
    <?php endif ?>
  </div>
</div>
