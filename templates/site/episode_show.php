<?php /** @var array $show @var array $episode @var ?array $cover @var ?array $audio @var list<array> $more @var bool $is_preview */
$ep = $episode;
$num = array_filter([$ep['season'] !== null ? 'Season ' . (int) $ep['season'] : '', $ep['episode_number'] !== null ? 'Episode ' . (int) $ep['episode_number'] : '', $ep['episode_type'] !== 'full' ? ucfirst((string) $ep['episode_type']) : '']); ?>
<article>
  <header class="article-head">
    <div class="container narrow-wide">
      <nav class="breadcrumbs" aria-label="Breadcrumb"><ol><li><a href="/">Home</a></li><li><a href="<?= e(podcast_show_url($show)) ?>"><?= e($show['title']) ?></a></li><li><span aria-current="page"><?= e($ep['title']) ?></span></li></ol></nav>
      <?php if ($is_preview): ?><p class="notice warn">Preview: this episode is not published yet.</p><?php endif ?>
      <div class="episode-head">
        <?php if ($cover): ?><?= img_html($cover, '10rem', '', 'show-cover', false, 600) ?><?php endif ?>
        <div>
          <?php if ($num): ?><p class="episode-kicker"><?= e(implode(', ', $num)) ?></p><?php endif ?>
          <h1 class="<?= e(fit_cls((string) $ep['title'])) ?>"><?= fit_in((string) $ep['title']) ?></h1>
          <div class="article-meta">
            <span><?= icon('mic') ?><a href="<?= e(podcast_show_url($show)) ?>"><?= e($show['title']) ?></a></span>
            <span><?= icon('calendar') ?><time datetime="<?= e(iso_date((string) ($ep['publish_at'] ?: $ep['created_at']))) ?>"><?= e(fmt_date((string) ($ep['publish_at'] ?: $ep['created_at']), 'j F Y')) ?></time></span>
            <?php if ($ep['duration_seconds'] !== null): ?><span><?= icon('clock') ?><?= e(trim(podcast_duration_words((int) $ep['duration_seconds']))) ?></span><?php endif ?>
            <?php if ((int) $ep['explicit'] === 1): ?><span class="badge">Explicit</span><?php endif ?>
          </div>
        </div>
      </div>
      <?php if ($audio !== null): ?>
        <div class="episode-player">
          <audio controls preload="none" src="<?= e($audio['url']) ?>" aria-label="Play <?= e($ep['title']) ?>"></audio>
          <p class="hint"><a href="<?= e($audio['url']) ?>" download><?= icon('download') ?> Download the audio</a></p>
        </div>
      <?php else: ?>
        <p class="notice">The audio for this episode is not available yet.</p>
      <?php endif ?>
    </div>
  </header>
  <div class="section article-body">
    <div class="container narrow">
      <?php if (($ep['summary'] ?? '') !== ''): ?><p class="lede"><?= e($ep['summary']) ?></p><?php endif ?>
      <?php if (trim(strip_tags((string) $ep['show_notes'])) !== ''): ?>
        <h2 class="h3">Show notes</h2>
        <div class="prose"><?= rich((string) $ep['show_notes']) ?></div>
      <?php endif ?>
      <?php if (trim((string) $ep['transcript']) !== ''): ?>
        <details class="transcript">
          <summary>Read the transcript</summary>
          <div class="transcript-body"><?php foreach (preg_split('/\R{2,}/u', trim((string) $ep['transcript'])) ?: [] as $para): ?><p><?= nl2br(e($para)) ?></p><?php endforeach ?></div>
        </details>
      <?php endif ?>
    </div>
  </div>
</article>
<?php if ($more): ?>
<section class="section soft" aria-labelledby="more-episodes">
  <div class="container narrow-wide">
    <div class="section-head"><div><h2 id="more-episodes">More episodes</h2></div><a class="link-arrow" href="<?= e(podcast_show_url($show)) ?>">All episodes</a></div>
    <div class="episode-list"><?php foreach ($more as $m): ?><?= view('partials/episode_row', ['ep' => $m]) ?><?php endforeach ?></div>
  </div>
</section>
<?php endif ?>
