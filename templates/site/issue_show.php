<?php /** @var array $issue @var ?array $cover @var list<array> $rows @var bool $is_preview @var ?array $older @var ?array $newer */ ?>
<article>
  <header class="article-head">
    <div class="container narrow-wide">
      <nav class="breadcrumbs" aria-label="Breadcrumb"><ol><li><a href="/">Home</a></li><li><a href="/issues">Issues</a></li><li><span aria-current="page">No. <?= (int) $issue['number'] ?></span></li></ol></nav>
      <?php if ($is_preview): ?><p class="notice warn">Preview: this issue is not published yet.</p><?php endif ?>
      <p class="issue-number tabular">No. <?= (int) $issue['number'] ?><?php if ($issue['issue_date'] !== null): ?>, <time datetime="<?= e((string) $issue['issue_date']) ?>"><?= e(issue_date_label((string) $issue['issue_date'])) ?></time><?php endif ?></p>
      <h1 class="<?= e(fit_cls((string) $issue['title'])) ?>"><?= fit_in((string) $issue['title']) ?></h1>
    </div>
  </header>
  <div class="section">
    <div class="container narrow-wide issue-layout">
      <?php if ($cover): ?><figure class="issue-cover"><?= img_html($cover, '(min-width: 56rem) 16rem, 100vw', '', '', false, 900) ?></figure><?php endif ?>
      <div>
        <?php if (trim(strip_tags((string) $issue['editor_note'])) !== ''): ?>
          <section class="editor-note" aria-labelledby="note-title"><h2 id="note-title" class="h4">From the editor</h2><div class="prose"><?= rich((string) $issue['editor_note']) ?></div></section>
        <?php endif ?>
        <section aria-labelledby="contents-title">
          <h2 id="contents-title" class="h3">In this issue</h2>
          <?php if ($rows): ?>
            <ol class="contents-list">
              <?php foreach ($rows as $i => $r): ?>
                <li>
                  <span class="contents-num tabular" aria-hidden="true"><?= $i + 1 ?></span>
                  <div>
                    <h3 class="h4"><a href="<?= e(post_url($r)) ?>"><?= e($r['title']) ?></a></h3>
                    <p class="muted"><?php if ($r['byline'] !== ''): ?>By <?= e($r['byline']) ?>. <?php endif ?><?= e(reading_label((string) $r['body'])) ?>.</p>
                    <?php if (($r['summary'] ?? '') !== ''): ?><p><?= e(excerpt((string) $r['summary'], 200)) ?></p><?php endif ?>
                  </div>
                </li>
              <?php endforeach ?>
            </ol>
          <?php else: ?><?= view('partials/empty', ['message' => 'Nothing has been placed in this issue yet.']) ?><?php endif ?>
        </section>
      </div>
    </div>
  </div>
  <?php if ($older || $newer): ?>
    <nav class="container narrow-wide project-nav" aria-label="Other issues">
      <?php if ($older): ?><a class="link-arrow" href="<?= e(issue_url($older)) ?>" rel="prev"><?= icon('chevron-left') ?> Issue No. <?= (int) $older['number'] ?></a><?php else: ?><span></span><?php endif ?>
      <?php if ($newer): ?><a class="link-arrow" href="<?= e(issue_url($newer)) ?>" rel="next">Issue No. <?= (int) $newer['number'] ?> <?= icon('arrow-right') ?></a><?php endif ?>
    </nav>
  <?php endif ?>
</article>
