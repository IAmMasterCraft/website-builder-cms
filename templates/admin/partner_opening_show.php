<?php /** @var array $o */ ?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/partners/openings">Partner openings</a> /</p><h1><?= e($o['title']) ?></h1>
    <p><span class="badge <?= partner_opening_is_open($o) ? 'ok' : 'draft' ?>"><?= e(partner_opening_state($o)) ?></span> <span class="muted"><?= e($o['group_name']) ?></span></p></div>
  <div class="actions"><a class="btn ghost" href="/admin/groups/<?= (int) $o['group_id'] ?>/edit"><?= icon('building') ?> Group</a></div>
</div>
<div class="booking-layout">
  <div class="thread">
    <section class="panel" aria-labelledby="oo-details"><div class="panel-head"><h2 id="oo-details">Opening</h2></div><div class="panel-body">
      <dl class="booking-facts">
        <dt>Group</dt><dd><?= e($o['group_name']) ?><?= $o['group_number'] ? ' <span class="tabular muted">' . e($o['group_number']) . '</span>' : '' ?></dd>
        <dt>Closes</dt><dd class="tabular"><?= e(partner_date_text((string) $o['closes_on'])) ?></dd>
        <dt>Posted</dt><dd><time datetime="<?= e(iso_date((string) $o['created_at'])) ?>"><?= e(fmt_datetime((string) $o['created_at'])) ?></time></dd>
        <dt>Interested members</dt><dd class="tabular"><?= (int) $o['interested'] ?></dd>
      </dl>
      <h3 class="h3">Description</h3><p class="message-body"><?= nl2br(e((string) $o['description']), false) ?></p>
      <p class="hint">The group sees the interested members’ names, emails and messages in its account and contacts them itself.</p>
    </div></section>
  </div>
  <div class="booking-actions">
    <form class="panel panel-body" method="post" action="/admin/partners/openings/<?= (int) $o['id'] ?>/delete" data-confirm="Remove this opening and its list of interested members?">
      <?= csrf_field() ?>
      <h2>Remove</h2>
      <p class="muted">Removes the opening and the list of interested members (for example when it breaks the rules: no bank details, references or guarantors may be asked for).</p>
      <button class="btn danger-ghost small" type="submit"><?= icon('trash') ?> Remove opening</button>
    </form>
  </div>
</div>
