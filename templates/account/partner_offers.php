<?php /** @var array $group @var array $offers @var array $values @var array $errors */
$classes = ['pending' => 'warn', 'approved' => 'brand', 'declined' => 'muted'];
$fv = ['values' => array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $values), 'errors' => $errors]; ?>
<?= view('account/_partner_nav', ['current' => 'offers']) ?>
<p class="lede">Add the products and services your organisation offers. An administrator approves each one before it shows on your public page and in our members’ “Partner offers” list.</p>

<section class="dash-card" aria-labelledby="po-mine">
  <div class="dash-card-head"><h2 id="po-mine">Your products and services</h2></div>
  <?php if (!$offers): ?>
    <p class="muted">You have not added any yet.</p>
  <?php else: ?>
    <div class="table-card"><table class="simple-table stack">
      <caption class="sr-only">Your products and services</caption>
      <thead><tr><th scope="col">Item</th><th scope="col">Status</th><th scope="col">Note from us</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
      <?php foreach ($offers as $o): ?>
        <tr>
          <td><a href="/account/partner/offers/<?= (int) $o['id'] ?>"><strong><?= e($o['name']) ?></strong></a></td>
          <td data-label="Status"><?= workflow_badge((string) $o['status'], PARTNER_OFFER_STATUSES, $classes) ?></td>
          <td data-label="Note from us"><?= (string) $o['admin_note'] !== '' ? nl2br(e((string) $o['admin_note']), false) : '<span class="muted">None</span>' ?></td>
          <td class="row-actions"><a class="btn small ghost" href="/account/partner/offers/<?= (int) $o['id'] ?>">Edit<span class="sr-only"> <?= e($o['name']) ?></span></a></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
  <?php endif ?>
</section>

<section class="dash-card" id="new-offer" aria-labelledby="po-new">
  <div class="dash-card-head"><h2 id="po-new">Add a product or service</h2></div>
  <?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?> Please fix the highlighted fields.</div><?php endif ?>
  <form class="form" method="post" action="/account/partner/offers" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <?= view('partials/ffield', ['name' => 'name', 'label' => 'Name', 'required' => true, 'extra' => ' maxlength="160"'] + $fv) ?>
    <?= view('partials/ffield', ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'required' => true, 'hint' => 'What it is and who it is for, in up to 2,000 characters.', 'extra' => ' maxlength="2000"'] + $fv) ?>
    <?= view('partials/ffield', ['name' => 'link', 'label' => 'Link', 'type' => 'url', 'hint' => 'A page about it on your website, starting with https://', 'extra' => ' maxlength="500" placeholder="https://"'] + $fv) ?>
    <div class="field"><label for="po-image">Image <span class="muted">(optional)</span></label>
      <input type="file" id="po-image" name="image" accept="image/jpeg,image/png,image/webp" aria-describedby="po-image-hint<?= isset($errors['image']) ? ' po-image-err' : '' ?>">
      <p class="hint" id="po-image-hint">One photo or picture (JPEG, PNG or WebP). It is shown publicly once the item is approved.</p>
      <?php if (isset($errors['image'])): ?><p class="error" id="po-image-err"><?= e($errors['image']) ?></p><?php endif ?></div>
    <p class="btn-row"><button class="btn accent" type="submit"><?= icon('send') ?> Send for approval</button></p>
  </form>
</section>
