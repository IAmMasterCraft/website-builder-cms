<?php /** @var array $post @var bool $locked @var ?array $cover @var array $related @var ?list<array> $authors @var ?array $series @var ?list<array> $series_posts @var ?array $issue @var ?bool $subscribe_box @var ?bool $related_ranked */
$authors ??= [];
$seriesPosts = $series_posts ?? [];
$seriesPos = null;
foreach ($seriesPosts as $i => $sp) {
    if ((int) $sp['id'] === (int) $post['id']) {
        $seriesPos = $i + 1;
    }
} ?>
<article>
  <header class="article-head">
    <div class="container narrow-wide">
      <nav class="breadcrumbs" aria-label="Breadcrumb"><ol><li><a href="/">Home</a></li><li><a href="/<?= e($post['base']) ?>"><?= e($base_label) ?></a></li><li><span aria-current="page"><?= e($post['title']) ?></span></li></ol></nav>
      <?php if ($is_preview): ?><p class="notice warn">Preview: this post is not published yet (<?= e($post['status']) ?>).</p><?php endif ?>
      <h1 class="<?= e(fit_cls((string) $post['title'])) ?>"><?= fit_in((string) $post['title']) ?></h1>
      <?php if ($post['summary']): ?><p class="lede"><?= e($post['summary']) ?></p><?php endif ?>
      <?php if ($authors): ?>
        <p class="byline-line">By <?php foreach ($authors as $i => $a): ?><?= $i > 0 ? ($i === count($authors) - 1 ? ' and ' : ', ') : '' ?><a href="<?= e(author_url($a)) ?>" rel="author"><?= e($a['name']) ?></a><?php endforeach ?></p>
      <?php endif ?>
      <div class="article-meta">
        <?php if ((string) $post['category_name'] !== ''): ?><span class="article-category"><?= e($post['category_name']) ?></span><?php endif ?>
        <span><?= icon('calendar') ?><time datetime="<?= e(iso_date($post['publish_at'])) ?>"><?= e(fmt_date($post['publish_at'], 'j F Y')) ?></time></span>
        <span><?= icon('clock') ?><?= e(reading_label((string) $post['body'])) ?></span>
        <?php if (!empty($issue)): ?><span><?= icon('book-open') ?><a href="<?= e(issue_url($issue)) ?>">Issue <?= (int) $issue['number'] ?></a></span><?php endif ?>
        <?php if ($post['visibility'] === 'members'): ?><span class="lock"><?= icon('lock') ?> <?= e(t('members.only')) ?></span><?php endif ?>
      </div>
    </div>
  </header>
  <?php if ($cover): preload_image($cover, '(min-width: 80rem) 80rem, 100vw'); ?><div class="container"><figure class="article-cover"><?= img_html($cover, '(min-width: 80rem) 80rem, 100vw', '', '', false, 1600) ?></figure></div><?php endif ?>
  <div class="section article-body">
    <div class="container narrow">
      <?php if ($locked): ?>
        <div class="notice"><p><strong><?= e(t('members.only')) ?>.</strong> <?= e(t('members.login_to_view')) ?></p><a class="btn" href="/login?next=<?= e(rawurlencode(post_url($post))) ?>">Log in</a></div>
      <?php else: ?>
        <div class="prose"><?= rich($post['body']) ?></div>
        <?php if (!empty($series) && count($seriesPosts) > 1): ?>
          <aside class="series-box" aria-labelledby="series-title">
            <h2 id="series-title" class="h4"><a href="<?= e(series_url($series)) ?>"><?= e($series['name']) ?></a></h2>
            <?php if ($seriesPos !== null): ?><p class="muted">Part <?= $seriesPos ?> of <?= count($seriesPosts) ?></p><?php endif ?>
            <ol>
              <?php foreach ($seriesPosts as $sp): ?>
                <li><?php if ((int) $sp['id'] === (int) $post['id']): ?><span aria-current="page"><?= e($sp['title']) ?></span><?php else: ?><a href="<?= e(post_url($sp)) ?>"><?= e($sp['title']) ?></a><?php endif ?></li>
              <?php endforeach ?>
            </ol>
          </aside>
        <?php endif ?>
        <?php if ($post['tag_rows']): ?>
          <ul class="tag-list" aria-label="Tags"><?php foreach ($post['tag_rows'] as $tg): ?><li><a class="chip" href="/<?= e($post['base']) ?>?tag=<?= e(rawurlencode($tg['slug'])) ?>">#<?= e($tg['name']) ?></a></li><?php endforeach ?></ul>
        <?php endif ?>
        <?php if ((int) $post['allow_likes'] || (int) $post['allow_comments']): ?><div class="engage-row">
          <?php if ((int) $post['allow_likes']): ?><?= view('partials/like_button', ['type' => 'post', 'id' => (int) $post['id'], 'viewer' => $viewer, 'return' => post_url($post)]) ?><?php endif ?>
          <?php if ((int) $post['allow_comments']): ?><a class="comment-count-link" href="#comments"><?= icon('message') ?> <span class="tabular"><?= e(pluralise(engagement_counts('post', (int) $post['id'])['comments'], 'comment')) ?></span></a><?php endif ?>
        </div><?php endif ?>
        <?= view('site/share', ['url' => $share_url, 'text' => $post['title']]) ?>
        <?php if ($authors): ?>
          <div class="author-boxes">
            <?php foreach ($authors as $a): $photo = media_find($a['photo_media_id'] ? (int) $a['photo_media_id'] : null); ?>
              <div class="author-box">
                <?php if ($photo): ?><?= img_html($photo, '4rem', '', 'avatar', true, 200) ?><?php endif ?>
                <div><p class="author-box-name"><a href="<?= e(author_url($a)) ?>"><?= e($a['name']) ?></a><?php if ((string) $a['role_title'] !== ''): ?> <span class="muted"><?= e($a['role_title']) ?></span><?php endif ?></p>
                  <?php if ((string) $a['bio'] !== ''): ?><p><?= e(excerpt((string) $a['bio'], 220)) ?></p><?php endif ?></div>
              </div>
            <?php endforeach ?>
          </div>
        <?php endif ?>
        <?php if (!empty($subscribe_box)): ?>
          <aside class="subscribe-box" aria-labelledby="post-subscribe-title">
            <h2 id="post-subscribe-title" class="h4">Get new posts by email</h2>
            <?= view('partials/subscribe_form', ['idp' => 'ps', 'source' => 'post: ' . $post['slug'], 'topics' => newsletter_topics(), 'show_name' => false, 'show_topics' => false]) ?>
          </aside>
        <?php endif ?>
        <?php if ((int) $post['allow_comments'] && !$is_preview): ?>
          <?= view('partials/comments', ['type' => 'post', 'id' => (int) $post['id'], 'viewer' => $viewer, 'return' => post_url($post), 'error' => $comment_error, 'thread' => $thread, 'count' => engagement_counts('post', (int) $post['id'])['comments']]) ?>
        <?php endif ?>
      <?php endif ?>
    </div>
  </div>
</article>
<?php if ($related): ?>
<section class="section soft" aria-labelledby="related-title">
  <div class="container">
    <div class="section-head"><div><h2 id="related-title"><?= !empty($related_ranked) ? 'Related reading' : 'More from ' . e($base_label) ?></h2><?= lead_in_html('Keep reading', '') ?></div><a class="link-arrow" href="/<?= e($post['base']) ?>">See all</a></div>
    <div class="grid cols-3" data-reveal-group><?php foreach (array_slice($related, 0, 3) as $r): ?><?= view('partials/post_card', ['post' => $r]) ?><?php endforeach ?></div>
  </div>
</section>
<?php endif ?>
