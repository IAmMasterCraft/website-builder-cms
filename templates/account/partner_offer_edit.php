<?php /** @var array $offer @var ?array $image @var array $values @var array $errors */
$classes = ['pending' => 'warn', 'approved' => 'brand', 'declined' => 'muted'];
$fv = ['values' => array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $values), 'errors' => $errors]; ?>
<?= view('account/_partner_nav', ['current' => 'offers']) ?>
<p><?= workflow_badge((string) $offer['status'], PARTNER_OFFER_STATUSES, $classes) ?></p>
<?php if ((string) $offer['admin_note'] !== ''): ?><div class="notice"><p><strong>Note from us:</strong> <?= nl2br(e((string) $offer['admin_note']), false) ?></p></div><?php endif ?>
<?php if ($offer['status'] !== 'pending'): ?><p class="muted">Saving a change sends the item back for approval: it is hidden from your page and from members until an administrator approves it again.</p><?php endif ?>

<section class="dash-card" aria-labelledby="po-edit">
  <div class="dash-card-head"><h2 id="po-edit">Edit</h2></div>
  <?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?> Please fix the highlighted fields.</div><?php endif ?>
  <form class="form" method="post" action="/account/partner/offers/<?= (int) $offer['id'] ?>" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <?= view('partials/ffield', ['name' => 'name', 'label' => 'Name', 'required' => true, 'extra' => ' maxlength="160"'] + $fv) ?>
    <?= view('partials/ffield', ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'required' => true, 'extra' => ' maxlength="2000"'] + $fv) ?>
    <?= view('partials/ffield', ['name' => 'link', 'label' => 'Link', 'type' => 'url', 'hint' => 'Starting with https://', 'extra' => ' maxlength="500"'] + $fv) ?>
    <div class="field"><label for="po-image">Image <span class="muted">(optional)</span></label>
      <?php if ($image): ?><p class="partner-thumb"><?= img_html($image, '12rem', 'Current image', '', false, 400) ?></p><?php endif ?>
      <input type="file" id="po-image" name="image" accept="image/jpeg,image/png,image/webp" aria-describedby="po-image-hint<?= isset($errors['image']) ? ' po-image-err' : '' ?>">
      <p class="hint" id="po-image-hint"><?= $image ? 'Choose a file to replace the current image.' : 'One photo or picture (JPEG, PNG or WebP).' ?></p>
      <?php if (isset($errors['image'])): ?><p class="error" id="po-image-err"><?= e($errors['image']) ?></p><?php endif ?></div>
    <?php if ($image): ?><div class="field"><label class="check-line"><input type="checkbox" name="remove_image" value="1"> <span>Remove the image</span></label></div><?php endif ?>
    <p class="btn-row"><button class="btn accent" type="submit"><?= icon('check') ?> Save</button> <a class="btn ghost" href="/account/partner/offers">Cancel</a></p>
  </form>
</section>

<section class="dash-card" aria-labelledby="po-del">
  <div class="dash-card-head"><h2 id="po-del">Delete</h2></div>
  <form method="post" action="/account/partner/offers/<?= (int) $offer['id'] ?>/delete" data-confirm="Delete “<?= e($offer['name']) ?>”? This cannot be undone.">
    <?= csrf_field() ?><p class="muted">No longer offered? Delete it: it disappears from your page and from members’ list.</p>
    <button class="btn small danger-ghost" type="submit"><?= icon('trash') ?> Delete this item</button>
  </form>
</section>
