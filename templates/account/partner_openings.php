<?php /** @var array $openings @var array $values @var array $errors */
$fv = ['values' => array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $values), 'errors' => $errors]; ?>
<?= view('account/_partner_nav', ['current' => 'openings']) ?>
<p class="lede">Looking for members to work with you? Post an opening. Members who are interested send you a short message; you see their names, emails and messages, and contact them yourselves.</p>

<section class="dash-card" aria-labelledby="pop-mine">
  <div class="dash-card-head"><h2 id="pop-mine">Your openings</h2></div>
  <?php if (!$openings): ?>
    <p class="muted">You have not posted an opening yet.</p>
  <?php else: ?>
    <div class="table-card"><table class="simple-table stack">
      <caption class="sr-only">Your openings</caption>
      <thead><tr><th scope="col">Opening</th><th scope="col">Closes</th><th scope="col">Status</th><th scope="col">Interested</th></tr></thead>
      <tbody>
      <?php foreach ($openings as $o): ?>
        <tr>
          <td><a href="/account/partner/openings/<?= (int) $o['id'] ?>"><strong><?= e($o['title']) ?></strong></a></td>
          <td data-label="Closes" class="tabular"><?= e(partner_date_text((string) $o['closes_on'])) ?></td>
          <td data-label="Status"><span class="badge <?= partner_opening_is_open($o) ? 'brand' : 'muted' ?>"><?= e(partner_opening_state($o)) ?></span></td>
          <td data-label="Interested" class="tabular"><?= (int) $o['interested'] ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
  <?php endif ?>
</section>

<section class="dash-card" id="new-opening" aria-labelledby="pop-new">
  <div class="dash-card-head"><h2 id="pop-new">Post an opening</h2></div>
  <?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?> Please fix the highlighted fields.</div><?php endif ?>
  <form class="form" method="post" action="/account/partner/openings" novalidate>
    <?= csrf_field() ?>
    <?= view('partials/ffield', ['name' => 'title', 'label' => 'Title', 'required' => true, 'hint' => 'For example: Volunteer driver for our food deliveries.', 'extra' => ' maxlength="160"'] + $fv) ?>
    <?= view('partials/ffield', ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'required' => true, 'hint' => 'What the work is, where and when, and who you are looking for.', 'extra' => ' maxlength="4000"'] + $fv) ?>
    <?= view('partials/ffield', ['name' => 'closes_on', 'label' => 'Closing date', 'type' => 'date', 'required' => true, 'hint' => 'Members can express interest until the end of this day.'] + $fv) ?>
    <p class="hint muted">Members only send their interest and a short message. Never ask them for bank details, references or guarantors here.</p>
    <p class="btn-row"><button class="btn accent" type="submit"><?= icon('send') ?> Post the opening</button></p>
  </form>
</section>
