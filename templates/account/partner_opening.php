<?php /** @var array $opening @var array $interests @var array $values @var array $errors */
$fv = ['values' => array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $values), 'errors' => $errors];
$open = partner_opening_is_open($opening); ?>
<?= view('account/_partner_nav', ['current' => 'openings']) ?>
<p><span class="badge <?= $open ? 'brand' : 'muted' ?>"><?= e(partner_opening_state($opening)) ?></span> <span class="muted">Closes <?= e(partner_date_text((string) $opening['closes_on'])) ?></span></p>

<section class="dash-card" aria-labelledby="pi-list">
  <div class="dash-card-head"><h2 id="pi-list">Interested members</h2></div>
  <?php if (!$interests): ?>
    <p class="muted"><?= $open ? 'Nobody has expressed interest yet.' : 'Nobody expressed interest.' ?></p>
  <?php else: ?>
    <p class="muted">Contact them yourselves by email. They shared their name, email address and message with you for this opening only.</p>
    <div class="table-card"><table class="simple-table stack">
      <caption class="sr-only">Members interested in this opening</caption>
      <thead><tr><th scope="col">Member</th><th scope="col">Email</th><th scope="col">Message</th><th scope="col">Sent</th></tr></thead>
      <tbody>
      <?php foreach ($interests as $i): ?>
        <tr>
          <td><strong><?= e(member_full_name($i)) ?></strong></td>
          <td data-label="Email"><a href="mailto:<?= e($i['email']) ?>"><?= e($i['email']) ?></a></td>
          <td data-label="Message"><?= nl2br(e((string) $i['message']), false) ?></td>
          <td data-label="Sent"><time class="tabular" datetime="<?= e(iso_date((string) $i['created_at'])) ?>"><?= e(fmt_date((string) $i['created_at'])) ?></time></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
  <?php endif ?>
</section>

<section class="dash-card" id="edit" aria-labelledby="pop-edit">
  <div class="dash-card-head"><h2 id="pop-edit">Edit the opening</h2></div>
  <?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?> Please fix the highlighted fields.</div><?php endif ?>
  <form class="form" method="post" action="/account/partner/openings/<?= (int) $opening['id'] ?>" novalidate>
    <?= csrf_field() ?>
    <?= view('partials/ffield', ['name' => 'title', 'label' => 'Title', 'required' => true, 'extra' => ' maxlength="160"'] + $fv) ?>
    <?= view('partials/ffield', ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'required' => true, 'extra' => ' maxlength="4000"'] + $fv) ?>
    <?= view('partials/ffield', ['name' => 'closes_on', 'label' => 'Closing date', 'type' => 'date', 'required' => true] + $fv) ?>
    <?= view('partials/ffield', ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'required' => true, 'options' => PARTNER_OPENING_STATUSES, 'hint' => 'A closed opening takes no new interest; the members who already expressed interest stay listed.'] + $fv) ?>
    <p class="btn-row"><button class="btn accent" type="submit"><?= icon('check') ?> Save</button></p>
  </form>
</section>

<section class="dash-card" aria-labelledby="pop-del">
  <div class="dash-card-head"><h2 id="pop-del">Delete</h2></div>
  <form method="post" action="/account/partner/openings/<?= (int) $opening['id'] ?>/delete" data-confirm="Delete this opening and its list of interested members? This cannot be undone.">
    <?= csrf_field() ?><p class="muted">Deleting the opening also deletes the list of interested members.</p>
    <button class="btn small danger-ghost" type="submit"><?= icon('trash') ?> Delete this opening</button>
  </form>
</section>
