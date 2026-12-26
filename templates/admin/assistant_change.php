<?php /** @var array $x @var list<array> $rows @var ?array $task @var ?string $edit @var ?string $preview @var bool $undone @var bool $new @var list<array> $pictures @var bool $about @var ?list<array> $usage */
$id = (int) $x['id'];
// The file itself, to look at or open, on the side it belongs to.
$file = static fn (?array $m, bool $show): string => $m === null ? '' : ($m['kind'] === 'image' && $show ? '<img class="assist-file" src="' . e(media_url($m, 400)) . '" alt="The picture" loading="lazy">' : '') . '<p><a href="' . e(media_original_url($m)) . '" target="_blank" rel="noopener">Open the file<span class="sr-only"> ' . e((string) $m['original_name']) . ' (opens in a new tab)</span></a></p>';
?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/assistant/changes">Proposed changes</a> /</p><h1><?= e(ucfirst((string) $x['summary'])) ?></h1>
    <p class="muted">Asked by <?= e($x['person'] ?? 'a former account') ?>, <time datetime="<?= e(iso_date((string) $x['created_at'])) ?>"><?= e(fmt_datetime((string) $x['created_at'])) ?></time><?php if ($task !== null): ?>, in <a href="/admin/assistant/<?= (int) $task['id'] ?>">this conversation</a><?php endif ?></p></div>
  <?php if ($preview !== null): ?><div class="actions"><a class="btn ghost" href="<?= e($preview) ?>" target="_blank" rel="noopener"><?= icon('eye') ?> Preview the page<span class="sr-only"> (opens in a new tab)</span></a></div><?php endif ?>
</div>
<div class="booking-layout">
  <section class="panel" aria-labelledby="as-diff"><div class="panel-head"><h2 id="as-diff"><?= $new ? 'What will be on the site' : 'Before and after' ?></h2></div>
    <?php if (!$rows): ?><p class="panel-body">There is no difference to show.</p><?php endif ?>
    <div class="assist-diff">
      <?php foreach ($rows as $r): [$was, $will] = $r['open'] ?? [null, null]; $show = empty($r['picture']); ob_start(); ?>
        <div class="assist-pair">
          <?php if (!$new): ?><div class="assist-side"><p class="assist-tag">Before</p><div class="assist-text"><?= $r['before'] !== '' ? Agent\Diff::marked($r['before'], $r['after']) : '<span class="muted">Empty</span>' ?></div><?= $file($was, $show) ?></div><?php endif ?>
          <div class="assist-side is-after"><?php if (!$new): ?><p class="assist-tag">After</p><?php endif ?><div class="assist-text"><?= $r['after'] !== '' ? ($new ? e($r['after']) : Agent\Diff::marked($r['after'], $r['before'])) : '<span class="muted">Empty</span>' ?></div><?= $file($will, $show) ?></div>
        </div>
      <?php $pair = ob_get_clean(); if ($r['code']): ?>
        <details class="assist-row mod-details is-code" open><summary><?= e($r['label']) ?></summary><?= $pair ?></details>
      <?php else: ?>
        <div class="assist-row<?= !empty($r['picture']) ? ' has-pic' : '' ?>"><?php if (!empty($r['picture'])): ?><img src="<?= e(media_url($r['picture'], 400)) ?>" alt="The picture" loading="lazy"><?php endif ?><div><h3><?= e($r['label']) ?></h3><?= $pair ?></div></div>
      <?php endif; endforeach ?>
      <?php if ($usage !== null): ?><div class="assist-row"><h3>Where it is used</h3><?php if ($usage): ?><ul><?php foreach ($usage as [$label, $title, $url]): ?><li><?= e($label) ?>: <a href="<?= e($url) ?>"><?= e($title) ?></a></li><?php endforeach ?></ul><?php else: ?><p class="muted">Not used anywhere yet.</p><?php endif ?><p class="hint">Emails already sent and other websites may still show or link to the old file.</p></div><?php endif ?>
      <?php if ($pictures): ?><div class="assist-row"><h3><?= $about ? 'The picture' : 'Pictures that will appear' ?></h3><ul class="assist-pics"><?php foreach ($pictures as $m): ?><li><img src="<?= e(media_url($m, 400)) ?>" alt="<?= e((string) $m['alt']) ?>" loading="lazy"><span><?= e($m['title'] ?: 'Picture') ?> (number <?= (int) $m['id'] ?>)</span></li><?php endforeach ?></ul></div><?php endif ?>
    </div>
  </section>
  <div class="booking-actions">
    <?php if ($x['status'] === 'waiting'): ?>
      <section class="panel" aria-labelledby="as-decide"><div class="panel-head"><h2 id="as-decide">Your decision</h2></div><div class="panel-body fields">
        <form method="post" action="/admin/assistant/changes/<?= $id ?>/approve"><?= csrf_field() ?><button class="btn accent" type="submit"><?= icon('check') ?> Approve</button><p class="hint">Applied at once, as shown. You can undo it under History.</p></form>
        <form method="post" action="/admin/assistant/changes/<?= $id ?>/reject" class="fields"><?= csrf_field() ?><?= field_html('note', 'Why not (optional)', 'textarea', '', null, ['rows' => 2, 'max' => 500, 'hint' => 'The assistant reads this if you go on with the conversation.']) ?><div><button class="btn ghost" type="submit"><?= icon('x') ?> Reject</button></div></form>
        <?php if ($edit !== null): ?><p class="hint">To word it yourself, reject it and <a href="<?= e($edit) ?>">change it by hand</a>.</p><?php endif ?>
      </div></section>
    <?php else: ?>
      <section class="panel" aria-labelledby="as-decided"><div class="panel-head"><h2 id="as-decided">Decided</h2></div><div class="panel-body">
        <p><?= match ($x['status']) {
            'approved' => 'Approved by ' . e($x['decider'] ?? 'a former account') . ', ' . e(fmt_datetime((string) $x['decided_at'])) . ($undone ? '. Undone since.' : '.'),
            'rejected' => 'Rejected by ' . e($x['decider'] ?? 'a former account') . ', ' . e(fmt_datetime((string) $x['decided_at'])) . '. Nothing was changed.',
            'replaced' => 'The assistant made a newer proposal for the same thing. Nothing was changed.',
            default => 'Not applied.',
        } ?></p>
        <?php if ((string) $x['note'] !== ''): ?><p class="assist-text"><?= e($x['note']) ?></p><?php endif ?>
        <?php if ($x['status'] === 'approved' && !$undone): ?><p><a href="/admin/assistant/history">Undo it under History</a></p><?php endif ?>
      </div></section>
    <?php endif ?>
  </div>
</div>
