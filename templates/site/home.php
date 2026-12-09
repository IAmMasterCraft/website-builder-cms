<?php /** @var array $events @var array $posts @var array $albums @var ?array $hero_image @var array $stats */ ?>
<section class="hero" aria-labelledby="hero-title">
  <div class="container">
    <div>
      <h1 id="hero-title" class="<?= e(fit_cls((string) setting('site.name'))) ?>"><?= fit_in((string) setting('site.name')) ?></h1>
      <?= lead_in_html('Welcome', (string) setting('site.tagline'), ' class="lede"') ?>
      <div class="hero-actions">
        <?php if (feature_on('events')): ?><a class="btn highlight" href="/events">See what’s on</a><?php endif ?>
        <?php if (feature_on('membership')): ?><a class="btn on-dark" href="/join">Become a member</a><?php endif ?>
      </div>
    </div>
    <?php if ($hero_image): ?>
      <div class="hero-media"><?= img_html($hero_image, '(min-width: 56rem) 34rem, 100vw', '', '', false, 1600) ?></div>
    <?php endif ?>
  </div>
</section>

<section class="section tight soft" aria-label="At a glance">
  <div class="container stats">
    <?php if (feature_on('events')): ?><div class="stat"><strong><?= (int) $stats['events'] ?></strong><span>events organised</span></div><?php endif ?>
    <?php if (feature_on('branches')): ?><div class="stat"><strong><?= (int) $stats['branches'] ?></strong><span>local <?= e(chapter_word(true, true)) ?></span></div>
    <div class="stat"><strong><?= (int) $stats['groups'] ?></strong><span>affiliated groups</span></div><?php endif ?>
    <?php if (feature_on('gallery')): ?><div class="stat"><strong><?= (int) $stats['photos'] ?></strong><span>photos shared</span></div><?php endif ?>
  </div>
</section>

<?php if (feature_on('events')): ?>
<section class="section" aria-labelledby="events-title">
  <div class="container">
    <div class="section-head">
      <div><h2 id="events-title">Upcoming events</h2><?= lead_in_html('Get together', '') ?></div>
      <a class="link-arrow" href="/events/calendar">Open the calendar</a>
    </div>
    <?php if ($events): ?>
      <ul class="event-list"><?php foreach ($events as $event): ?><?= view('partials/event_row', ['event' => $event]) ?><?php endforeach ?></ul>
    <?php else: ?>
      <?= view('partials/empty', ['message' => 'No upcoming events right now. New dates are added regularly.']) ?>
    <?php endif ?>
  </div>
</section>
<?php endif ?>

<section class="section soft" aria-labelledby="news-title">
  <div class="container">
    <div class="section-head">
      <div><h2 id="news-title">News and stories</h2><?= lead_in_html('Latest', '') ?></div>
      <a class="link-arrow" href="/news">All news</a>
    </div>
    <?php if ($posts): ?>
      <div class="grid"><?php foreach ($posts as $post): ?><?= view('partials/post_card', ['post' => $post]) ?><?php endforeach ?></div>
    <?php else: ?>
      <?= view('partials/empty') ?>
    <?php endif ?>
  </div>
</section>

<?php if ($albums && feature_on('gallery')): ?>
<section class="section" aria-labelledby="gallery-title">
  <div class="container">
    <div class="section-head">
      <div><h2 id="gallery-title">From the gallery</h2><?= lead_in_html('Moments', '') ?></div>
      <a class="link-arrow" href="/gallery">View all albums</a>
    </div>
    <div class="grid">
      <?php foreach ($albums as $a): ?>
        <article class="card album-card">
          <div class="card-media"><?= img_html(media_find($a['cover_media_id'] ? (int) $a['cover_media_id'] : null), '(min-width: 72rem) 22rem, (min-width: 40rem) 45vw, 100vw', '') ?></div>
          <div class="card-body"><h3><a href="/gallery/<?= e($a['slug']) ?>"><?= e($a['title']) ?></a></h3><p><?= e(excerpt($a['summary'], 100)) ?></p></div>
        </article>
      <?php endforeach ?>
    </div>
  </div>
</section>
<?php endif ?>

<?php if (feature_on('membership')): ?>
<section class="section tight">
  <div class="container">
    <div class="cta-band">
      <div><h2>Be part of it</h2><p>Membership connects you with events, news and neighbours who care about the same place you do.</p></div>
      <a class="btn highlight" href="/join">Join us today</a>
    </div>
  </div>
</section>
<?php endif ?>
