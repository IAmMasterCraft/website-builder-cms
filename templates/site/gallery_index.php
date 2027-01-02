<?= view('partials/page_hero', ['heading' => 'Gallery', 'intro' => 'Photos from our events and projects, organised into albums.', 'crumbs' => ['Gallery' => null]]) ?>
<section class="section">
  <div class="container">
    <?php if ($albums): ?>
      <nav class="filters" aria-label="Jump to an album">
        <span class="filters-label">Albums:</span>
        <a class="chip" href="/gallery" aria-current="true">All</a>
        <?php foreach ($albums as $a): ?><a class="chip" href="/gallery/<?= e($a['slug']) ?>"><?= e($a['title']) ?></a><?php endforeach ?>
      </nav>
      <?php // The large tile goes to the first album whose cover is big enough to fill it.
      $covers = array_map(static fn (array $a): ?array => media_find($a['cover_media_id'] ? (int) $a['cover_media_id'] : null), $albums);
      $widths = array_map(static fn (?array $m): int => $m === null ? 0 : (int) $m['width'], $covers);
      $large = array_keys(array_filter($widths, static fn (int $w): bool => $w >= 800));
      $feature = $large[0] ?? (reset($widths) === 0 ? array_key_first($albums) : null);
      $small = array_filter($widths, static fn (int $w): bool => $w > 0 && $w < 640) !== []; ?>
      <div class="grid cols-3 albums<?= $small ? ' has-small' : '' ?>" data-reveal-group>
        <?php foreach ($albums as $i => $a): $cover = $covers[$i]; ?>
          <article class="album-tile<?= $i === $feature ? ' is-feature' : '' ?>" data-reveal>
            <?= $cover ? img_html($cover, $i === $feature ? '(min-width: 64rem) 52rem, 100vw' : '(min-width: 64rem) 26rem, (min-width: 40rem) 45vw, 100vw', '', '', $i !== $feature, $i === $feature ? 1600 : 800) : '' ?>
            <div class="album-info">
              <div class="card-meta">
                <span class="badge glass"><?= icon('images') ?><?= e(pluralise((int) $a['photo_count'], 'photo')) ?></span>
                <?php if ($a['visibility'] === 'members'): ?><span class="badge glass"><?= icon('lock') ?> <?= e(t('members.only')) ?></span><?php endif ?>
              </div>
              <h2><a href="/gallery/<?= e($a['slug']) ?>"><?= e($a['title']) ?></a></h2>
              <?php if ($a['album_date']): ?><p><time datetime="<?= e(substr((string) $a['album_date'], 0, 7)) ?>"><?= e((new DateTimeImmutable($a['album_date']))->format('F Y')) ?></time></p><?php endif ?><p><?= e(excerpt($a['summary'] ?: $a['body'], 90)) ?></p>
            </div>
            <span class="card-go" aria-hidden="true"><?= icon('arrow-up-right') ?></span>
          </article>
        <?php endforeach ?>
      </div>
    <?php else: ?>
      <?= view('partials/empty', ['message' => 'No albums yet.']) ?>
    <?php endif ?>
  </div>
</section>
