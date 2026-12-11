<?php /** @var array $o @var ?array $image @var array $history @var array $values @var array $errors */
$classes = workflow_badge_classes(true);
$choice = (string) ($values['decision'] ?? ($o['status'] !== 'pending' ? $o['status'] : ''));
$note = (string) ($values['note'] ?? $o['admin_note']);
$words = ['pending' => 'Sent for approval', 'approved' => 'Approved', 'declined' => 'Declined'];
$link = partner_link((string) $o['link']);
?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/partners">Partner offers</a> /</p><h1><?= e($o['name']) ?></h1>
    <p><?= workflow_badge((string) $o['status'], PARTNER_OFFER_STATUSES, $classes) ?> <span class="muted"><?= e($o['group_name']) ?></span></p></div>
  <div class="actions"><a class="btn ghost" href="/admin/groups/<?= (int) $o['group_id'] ?>/edit"><?= icon('building') ?> Group</a></div>
</div>
<div class="booking-layout">
  <div class="thread">
    <section class="panel" aria-labelledby="po-details"><div class="panel-head"><h2 id="po-details">Item</h2></div><div class="panel-body">
      <dl class="booking-facts">
        <dt>Group</dt><dd><?= e($o['group_name']) ?><?= $o['group_number'] ? ' <span class="tabular muted">' . e($o['group_number']) . '</span>' : '' ?><?= $o['group_status'] !== 'active' ? ' <span class="badge draft">' . e($o['group_status']) . '</span>' : '' ?></dd>
        <dt>Link</dt><dd><?= $link !== null && $link !== '' ? '<a href="' . e($link) . '" rel="noopener nofollow ugc">' . e($link) . '</a>' : '<span class="muted">None</span>' ?></dd>
        <dt>Sent</dt><dd><time datetime="<?= e(iso_date((string) $o['created_at'])) ?>"><?= e(fmt_datetime((string) $o['created_at'])) ?></time></dd>
      </dl>
      <?php if ($image): ?><p class="partner-thumb"><?= img_html($image, '20rem', 'Image of ' . (string) $o['name'], '', false, 800) ?></p><?php endif ?>
      <h3 class="h3">Description</h3><p class="message-body"><?= nl2br(e((string) $o['description']), false) ?></p>
    </div></section>
    <section class="panel" aria-labelledby="po-history"><div class="panel-head"><h2 id="po-history">History</h2></div><div class="panel-body">
      <ol class="booking-history">
        <?php foreach ($history as $h): ?>
          <li><p><strong><?= e($h['status_from'] === $h['status_to'] ? 'Note changed' : ($words[$h['status_to']] ?? $h['status_to'])) ?></strong> <span class="muted"><time datetime="<?= e(iso_date((string) $h['created_at'])) ?>"><?= e(fmt_datetime((string) $h['created_at'])) ?></time>, <?= e($h['actor_name'] ?? 'former account') ?></span></p>
            <?php if ((string) $h['note'] !== ''): ?><p class="message-body"><?= nl2br(e((string) $h['note']), false) ?></p><?php endif ?></li>
        <?php endforeach ?>
      </ol>
    </div></section>
  </div>
  <div class="booking-actions">
    <form class="panel" id="decide" method="post" action="/admin/partners/<?= (int) $o['id'] ?>/decide" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="seen" value="<?= e((string) ($seen ?? '')) ?>">
      <div class="panel-head"><h2><?= $o['status'] === 'pending' ? 'Decision' : 'Change the decision' ?></h2></div>
      <div class="panel-body fields">
        <?php if (isset($errors['decision'])): ?><p class="error" id="pd-err"><?= e($errors['decision']) ?></p><?php endif ?>
        <fieldset class="field"<?= isset($errors['decision']) ? ' aria-describedby="pd-err"' : '' ?>><legend>Decision</legend>
          <label class="check-line"><input type="radio" name="decision" value="approved"<?= $choice === 'approved' ? ' checked' : '' ?>> <span>Approve: show it</span></label>
          <label class="check-line"><input type="radio" name="decision" value="declined"<?= $choice === 'declined' ? ' checked' : '' ?>> <span>Decline</span></label>
        </fieldset>
        <?= field_html('note', 'Note for the group', 'textarea', $note, $errors['note'] ?? null, ['rows' => 4, 'max' => WORKFLOW_NOTE_MAX, 'hint' => 'Needed to decline. The group sees it in its account and in the email.']) ?>
        <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save decision</button></div>
      </div>
    </form>
    <form class="panel panel-body" method="post" action="/admin/partners/<?= (int) $o['id'] ?>/delete" data-confirm="Remove this item? The group can add it again.">
      <?= csrf_field() ?>
      <h2>Remove</h2>
      <p class="muted">Removes the item for good (for example spam). To hide it, decline it instead.</p>
      <button class="btn danger-ghost small" type="submit"><?= icon('trash') ?> Remove item</button>
    </form>
  </div>
</div>
