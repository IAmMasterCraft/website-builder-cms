<?php /** @var array $settings @var array $state @var bool $pending @var int $members_total @var int $members_with @var int $members_override */
$plural = chapter_word();
$lower = chapter_word(true, true);
?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/branches"><?= e($plural) ?></a> /</p><h1><?= e($plural) ?> settings</h1><p>How the website names your <?= e($lower) ?> and what their pages show. Members get the deepest <?= e(chapter_word(false, true)) ?> that matches where they live.</p></div></div>

<form class="panel" method="post" action="/admin/settings/chapters" aria-labelledby="ch-word-title">
  <?= csrf_field() ?>
  <div class="panel-head"><h2 id="ch-word-title">Wording and pages</h2></div>
  <div class="panel-body fields">
    <fieldset class="field"><legend>What the website calls them</legend>
      <?php foreach (CHAPTER_WORDS as $k => [$one, $many]): ?>
        <label class="check-line"><input type="radio" name="word" value="<?= e($k) ?>"<?= $settings['word'] === $k ? ' checked' : '' ?>> <span><strong><?= e($many) ?></strong> <span class="muted">(“Join this <?= e(strtolower($one)) ?>”)</span></span></label>
      <?php endforeach ?>
      <p class="hint">Used in page headings, the menus Gather creates, the sections and this admin. The address stays /chapters.</p>
    </fieldset>
    <label class="check-line"><input type="checkbox" name="member_count" value="1"<?= $settings['member_count'] ? ' checked' : '' ?> aria-describedby="ch-count-hint"> <span><strong>Show how many members each has</strong><br><span class="muted" id="ch-count-hint">Counted from your active members (a <?= e(chapter_word(false, true)) ?> includes the members of its local <?= e($lower) ?>).</span></span></label>
    <label class="check-line"><input type="checkbox" name="global_content" value="1"<?= $settings['global_content'] ? ' checked' : '' ?> aria-describedby="ch-global-hint"> <span><strong>Fill their pages with the organisation’s news and events too</strong><br><span class="muted" id="ch-global-hint">A <?= e(chapter_word(false, true)) ?> page always lists its own news and events first; with this on, news and events without a <?= e(chapter_word(false, true)) ?> follow.</span></span></label>
    <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save settings</button></div>
  </div>
</form>

<section class="panel" aria-labelledby="ch-recalc-title">
  <div class="panel-head"><h2 id="ch-recalc-title">Members’ <?= e($lower) ?></h2></div>
  <div class="panel-body fields">
    <p class="tabular"><?= e(number_format($members_with)) ?> of <?= e(pluralise($members_total, 'member')) ?> have a <?= e(chapter_word(false, true)) ?><?= $members_override > 0 ? '; ' . e(number_format($members_override)) . ' set by hand' : '' ?>.</p>
    <?php if ($pending): ?>
      <p class="notice" role="status">Recalculating in the background<?= $state['cursor'] > 0 ? ': members up to number ' . e((string) $state['cursor']) . ' done' : '' ?>. This continues every minute until all members are done.</p>
    <?php elseif ($state['finished_at'] !== null): ?>
      <p class="muted">Last recalculated <?= e(fmt_datetime($state['finished_at'])) ?>.</p>
    <?php endif ?>
    <p class="hint">This happens by itself whenever a <?= e(chapter_word(false, true)) ?> is added, moved, published or removed, and a member’s own address change is applied at once. Choices you made on a member’s page are kept.</p>
    <form method="post" action="/admin/settings/chapters/recalculate"><?= csrf_field() ?><button class="btn ghost" type="submit"><?= icon('history') ?> Recalculate now</button></form>
  </div>
</section>
