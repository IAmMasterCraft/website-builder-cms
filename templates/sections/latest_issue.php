<?php /** @var array $s @var array $d @var string $h @var array $ctx */
$issue = $d['issue'];
if ($issue === null) {
    if (!empty($ctx['preview'])) { ?><div class="container"><p class="blk-empty">Latest issue: publish an issue under Portfolio and publishing → Issues. This section stays hidden from visitors until then.</p></div><?php }
    return;
}
$sub = $h === 'h1' ? 'h2' : ($h === 'h2' ? 'h3' : 'h4');
$note = excerpt((string) $issue['editor_note'], 260); ?>
<div class="container">
  <?= view('sections/_head', ['s' => $s, 'h' => $h]) ?>
  <div class="latest-issue">
    <?php if ($d['cover']): ?><a class="latest-issue-cover" href="<?= e(issue_url($issue)) ?>" tabindex="-1" aria-hidden="true"><?= img_html($d['cover'], '(min-width: 56rem) 18rem, 100vw', '', '', false, 900) ?></a><?php endif ?>
    <div class="latest-issue-body">
      <p class="issue-number tabular">No. <?= (int) $issue['number'] ?><?php if ($issue['issue_date'] !== null): ?>, <time datetime="<?= e((string) $issue['issue_date']) ?>"><?= e(issue_date_label((string) $issue['issue_date'])) ?></time><?php endif ?></p>
      <<?= $sub ?> class="latest-issue-title"><a href="<?= e(issue_url($issue)) ?>"><?= e($issue['title']) ?></a></<?= $sub ?>>
      <?php if ($note !== ''): ?><p class="lead"><?= e($note) ?></p><?php endif ?>
      <?php if ($d['rows']): ?>
        <ol class="contents-list compact">
          <?php foreach ($d['rows'] as $i => $r): ?>
            <li><span class="contents-num tabular" aria-hidden="true"><?= $i + 1 ?></span><div><a href="<?= e(post_url($r)) ?>"><?= e($r['title']) ?></a><?php if ($r['byline'] !== ''): ?><span class="muted"> by <?= e($r['byline']) ?></span><?php endif ?></div></li>
          <?php endforeach ?>
        </ol>
      <?php endif ?>
      <a class="btn" href="<?= e(issue_url($issue)) ?>">Read issue <?= (int) $issue['number'] ?></a>
    </div>
  </div>
</div>
