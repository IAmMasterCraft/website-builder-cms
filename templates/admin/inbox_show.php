<?php /** @var ?array $staff @var ?array $history (K1: only for enquiries while the pipeline is on) @var array $m @var array $replies @var array $values @var array $errors @var array $user */
$err = static fn (string $k): ?string => $errors[$k] ?? null;
$subject = $values['subject'] ?? ('Re: ' . preg_replace('/^(Re:\s*)+/i', '', (string) $m['subject']));
?>
<div class="page-head">
  <div><p class="crumbs"><a href="/admin/inbox">Inbox</a></p><h1><?= e($m['subject']) ?></h1>
    <?php if ($m['kind'] === 'concern'): ?><p><span class="badge warn">Confidential concern</span> Only super admins can see this. Share it only with the people who need to act on it.</p><?php endif ?>
    <?= meta_html([($m['name'] !== '' ? 'From <strong>' . e($m['name']) . '</strong>' : 'From <strong>someone who did not give a name</strong>') . ($m['email'] !== '' ? ' &lt;<a href="' . e(mailto_url((string) $m['email'])) . '">' . e($m['email']) . '</a>&gt;' : ' (no email given)'), $m['phone'] !== '' ? e($m['phone']) : '', '<time datetime="' . e(iso_date($m['created_at'])) . '">' . e(fmt_datetime($m['created_at'])) . '</time>'], 'meta-row', 'p') ?></div>
  <div class="actions">
    <?php if ($m['kind'] === 'message' && $m['email'] !== '' && Admin\Assistant::offered()): ?><a class="btn ghost" href="/admin/assistant?about=enquiry&amp;id=<?= (int) $m['id'] ?>"><?= icon('sparkles') ?> Ask the assistant</a><?php endif ?>
    <?php if ($m['read_at'] === null): ?>
      <form method="post" action="/admin/inbox/<?= (int) $m['id'] ?>/read" data-auto-read><?= csrf_field() ?><button class="btn ghost" type="submit"><?= icon('check') ?> Mark as read</button></form>
    <?php else: ?>
      <form method="post" action="/admin/inbox/<?= (int) $m['id'] ?>/read"><?= csrf_field() ?><input type="hidden" name="unread" value="1"><button class="btn ghost" type="submit">Mark as unread</button></form>
    <?php endif ?>
    <form method="post" action="/admin/inbox/<?= (int) $m['id'] ?>/delete" data-confirm="Delete this message and its replies?"><?= csrf_field() ?><button class="btn danger-ghost" type="submit"><?= icon('trash') ?> Delete</button></form>
  </div>
</div>
<?php $worked = isset($staff); if ($worked): ?><div class="form-layout enquiry-layout"><?php endif ?>
<div class="thread">
  <article class="panel message"><div class="panel-body"><p class="message-body"><?= nl2br(e($m['body'])) ?></p></div></article>
  <?php foreach ($replies as $r): ?>
    <article class="panel message reply"><div class="panel-body">
      <p class="muted small-text"><strong><?= e($r['display_name'] ?? 'Former admin') ?></strong> replied <time datetime="<?= e(iso_date($r['created_at'])) ?>"><?= e(fmt_datetime($r['created_at'])) ?></time><?= (int) $r['sent_ok'] ? '' : ' <span class="badge warn">queued for retry</span>' ?></p>
      <p class="message-body"><?= nl2br(e($r['body'])) ?></p>
    </div></article>
  <?php endforeach ?>
  <?php if ($m['email'] === ''): ?>
  <p class="muted" id="reply">This was sent without an email address, so it cannot be answered from here.</p>
  <?php else: ?>
  <form class="panel" id="reply" method="post" action="/admin/inbox/<?= (int) $m['id'] ?>/reply" novalidate>
    <?= csrf_field() ?>
    <div class="panel-head"><h2>Reply by email</h2></div>
    <div class="panel-body fields">
      <?= field_html('subject', 'Subject', 'text', $subject, $err('subject'), ['max' => 200]) ?>
      <?= field_html('body', 'Your reply', 'textarea', $values['body'] ?? '', $err('body'), ['rows' => 8, 'max' => 10000, 'hint' => 'Sent to ' . $m['email'] . ' with your name and their original message (template “Reply from the inbox”). Replies to it go to the organisation’s contact address.']) ?>
      <div class="form-actions"><button class="btn accent" type="submit"><?= icon('mail') ?> Send reply</button></div>
    </div>
  </form>
  <?php endif ?>
</div>
<?php if ($worked):
    $owner = isset($staff[(int) $m['owner_id']]) ? (string) (int) $m['owner_id'] : '';
    $facts = array_filter([
        'Organisation' => $m['organisation'] !== '' ? e($m['organisation']) : '', 'Phone' => $m['phone'] !== '' ? '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', (string) $m['phone'])) . '">' . e($m['phone']) . '</a>' : '',
        'Business or product' => e($m['listing_name']), 'Topic' => e($m['topic']), 'Sent from' => e($m['page_title']), 'Number' => (string) (int) $m['id'],
    ], static fn (string $v): bool => $v !== '');
    $people = ['' => 'Nobody'];
    foreach ($staff as $sid => $u) {
        $people[$sid] = (string) $u['display_name'];
    } ?>
<div class="side stack">
  <form class="panel" id="work" method="post" action="/admin/inbox/<?= (int) $m['id'] ?>/work" novalidate>
    <?= csrf_field() ?>
    <?php foreach (['stage' => (string) $m['stage'], 'owner' => $owner, 'follow_up' => (string) $m['follow_up_on']] as $k => $v): ?><input type="hidden" name="seen_<?= e($k) ?>" value="<?= e($values['seen_' . $k] ?? $v) ?>"><?php endforeach ?>

    <div class="panel-head"><h2>Progress</h2><?= workflow_badge((string) $m['stage'], ENQUIRY_STAGES, ENQUIRY_STAGE_BADGES) ?></div>
    <div class="panel-body fields">
      <?= field_html('stage', 'Stage', 'select', $values['stage'] ?? $m['stage'], $err('stage'), ['options' => ENQUIRY_STAGES, 'hint' => 'Sending a reply moves it to Contacted.']) ?>
      <?= field_html('owner', 'Responsible person', 'select', $values['owner'] ?? $owner, $err('owner'), ['options' => $people]) ?>
      <?= field_html('follow_up', 'Follow up on', 'date', $values['follow_up'] ?? (string) $m['follow_up_on'], $err('follow_up'), ['hint' => 'A reminder goes out that morning. Empty: none.']) ?>
      <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save</button></div>
    </div>
  </form>
  <section class="panel" aria-labelledby="enq-facts"><div class="panel-head"><h2 id="enq-facts">Details</h2></div><div class="panel-body">
    <dl class="enquiry-facts"><?php foreach ($facts as $k => $v): ?><div><dt><?= e($k) ?></dt><dd><?= $v ?></dd></div><?php endforeach ?></dl>
  </div></section>
  <section class="panel" id="notes" aria-labelledby="enq-notes"><div class="panel-head"><h2 id="enq-notes">Notes and history</h2></div><div class="panel-body">
    <form class="fields" method="post" action="/admin/inbox/<?= (int) $m['id'] ?>/note" novalidate>
      <?= csrf_field() ?>
      <?= field_html('note', 'Internal note', 'textarea', $values['note'] ?? '', $err('note'), ['rows' => 3, 'max' => WORKFLOW_NOTE_MAX, 'hint' => 'For colleagues only. The sender never sees it, and it cannot be changed later.']) ?>
      <div class="form-actions"><button class="btn small" type="submit"><?= icon('plus') ?> Add note</button></div>
    </form>
    <?php if ($history): ?><ol class="booking-history">
      <?php foreach (array_reverse($history) as $x): $isStage = isset(ENQUIRY_STAGES[$x['status_to']]); ?>
        <li><p class="muted small-text"><strong><?= e($x['actor_name'] ?? ($x['actor_id'] === null && $x['status_to'] === 'owner' ? 'Automatic' : 'Former admin')) ?></strong> <time datetime="<?= e(iso_date($x['created_at'])) ?>"><?= e(fmt_datetime($x['created_at'])) ?></time></p>
          <p><?= $isStage ? e((ENQUIRY_STAGES[$x['status_from']] ?? '') . ' → ' . ENQUIRY_STAGES[$x['status_to']]) : nl2br(e($x['note'])) ?></p></li>
      <?php endforeach ?>
    </ol><?php endif ?>
  </div></section>
</div>
</div>
<?php endif ?>
