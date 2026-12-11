<?php /** @var array $proposals @var array $submitter */
$classes = proposal_badge_classes(false);
?>
<div class="dash-card-head"><p class="lede">Have an idea for a project that would help <?= $submitter['kind'] === 'group' ? 'the communities you work with' : 'your community' ?>? Send a proposal: an administrator reviews it and tells you what happens next.</p>
  <a class="btn accent" href="/account/proposals/new"><?= icon('plus') ?> Send a proposal</a></div>

<section class="dash-card" aria-labelledby="prop-mine">
  <div class="dash-card-head"><h2 id="prop-mine">My proposals</h2></div>
  <?php if (!$proposals): ?>
    <p class="muted">You have not sent a proposal yet.</p>
  <?php else: ?>
    <div class="table-card"><table class="simple-table stack">
      <caption class="sr-only">Your project proposals</caption>
      <thead><tr><th scope="col">Proposal</th><th scope="col">Sent</th><th scope="col">Status</th><th scope="col">Files</th></tr></thead>
      <tbody>
      <?php foreach ($proposals as $x): ?>
        <tr>
          <td><a href="/account/proposals/<?= (int) $x['id'] ?>"><strong><?= e($x['title']) ?></strong></a><?php if ($x['status'] === 'more_info'): ?><br><span class="small-text">We need more information: open it to see our note.</span><?php endif ?></td>
          <td data-label="Sent"><time class="tabular" datetime="<?= e(iso_date((string) $x['created_at'])) ?>"><?= e(fmt_date((string) $x['created_at'])) ?></time></td>
          <td data-label="Status"><?= workflow_badge((string) $x['status'], PROPOSAL_STATUSES, $classes) ?></td>
          <td data-label="Files" class="tabular"><?= (int) $x['files'] ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
  <?php endif ?>
</section>
