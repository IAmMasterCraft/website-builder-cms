<?php /** @var array $openings @var array $values @var array $errors */
$failed = (string) ($values['opening'] ?? ''); ?>
<p class="lede">Partner organisations looking for members to work with them. Express your interest with a short message: the partner sees your name, email address and message, and contacts you. Nothing else is shared.</p>
<?php if (!$openings): ?>
  <p class="muted">There are no open openings at the moment. Please check again later.</p>
<?php endif ?>
<?php foreach ($openings as $o): $open = partner_opening_is_open($o); $id = (int) $o['id']; ?>
  <section class="dash-card partner-opening" id="opening-<?= $id ?>" aria-labelledby="op-<?= $id ?>">
    <div class="dash-card-head"><h2 id="op-<?= $id ?>"><?= e($o['title']) ?></h2></div>
    <p class="muted">From <a href="/groups/<?= e(rawurlencode((string) $o['group_slug'])) ?>"><?= e($o['group_name']) ?></a> · <?= $open ? 'closes ' : '' ?><span class="tabular"><?= $open ? e(partner_date_text((string) $o['closes_on'])) : e(partner_opening_state($o)) ?></span></p>
    <p class="partner-opening-text"><?= nl2br(e((string) $o['description']), false) ?></p>
    <?php if ($o['interest_id'] !== null): ?>
      <div class="notice"><p><strong>You expressed interest</strong> on <?= e(fmt_date((string) $o['interest_at'])) ?>. Your message: <?= nl2br(e((string) $o['my_message']), false) ?></p></div>
      <form method="post" action="/account/openings/<?= $id ?>/withdraw" data-confirm="Withdraw your interest? The partner will no longer see your name or message.">
        <?= csrf_field() ?><button class="btn small ghost" type="submit">Withdraw my interest<span class="sr-only"> in <?= e($o['title']) ?></span></button>
      </form>
    <?php elseif ($open): $err = $failed === (string) $id ? ($errors['message'] ?? null) : null; ?>
      <form class="form" method="post" action="/account/openings/<?= $id ?>/interest" novalidate>
        <?= csrf_field() ?>
        <div class="field"><label for="op-msg-<?= $id ?>">Your message to <?= e($o['group_name']) ?></label>
          <textarea id="op-msg-<?= $id ?>" name="message" rows="3" maxlength="<?= PARTNER_MESSAGE_MAX ?>" required aria-describedby="op-hint-<?= $id ?><?= $err ? ' op-err-' . $id : '' ?>"<?= $err ? ' aria-invalid="true"' : '' ?>><?= e($failed === (string) $id ? (string) ($values['message'] ?? '') : '') ?></textarea>
          <p class="hint" id="op-hint-<?= $id ?>">Why you are interested and what you can offer, in a few lines.</p>
          <?php if ($err): ?><p class="error" id="op-err-<?= $id ?>"><?= e($err) ?></p><?php endif ?></div>
        <p class="btn-row"><button class="btn accent small" type="submit"><?= icon('send') ?> I am interested<span class="sr-only"> in <?= e($o['title']) ?></span></button></p>
      </form>
    <?php endif ?>
  </section>
<?php endforeach ?>
