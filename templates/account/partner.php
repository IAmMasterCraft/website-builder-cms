<?php /** @var array $group @var string $share_url @var array $programmes @var array $offer_counts @var int $open_openings @var int $referrals */ ?>
<?= view('account/_partner_nav', ['current' => 'overview']) ?>
<p class="lede">Show what <?= e($group['name']) ?> offers to our members, look for members to work with you, and invite other organisations to register.</p>

<div class="partner-summary">
  <section class="dash-card" aria-labelledby="pt-offers">
    <div class="dash-card-head"><h2 id="pt-offers">Products and services</h2></div>
    <p><span class="tabular"><?= (int) ($offer_counts['approved'] ?? 0) ?></span> approved, <span class="tabular"><?= (int) ($offer_counts['pending'] ?? 0) ?></span> waiting for approval<?= !empty($offer_counts['declined']) ? ', <span class="tabular">' . (int) $offer_counts['declined'] . '</span> declined' : '' ?>.</p>
    <p><a class="btn small ghost" href="/account/partner/offers"><?= icon('tag') ?> Manage products and services</a></p>
  </section>
  <section class="dash-card" aria-labelledby="pt-openings">
    <div class="dash-card-head"><h2 id="pt-openings">Openings</h2></div>
    <p><?= $open_openings === 0 ? 'No openings are open at the moment.' : e(pluralise($open_openings, 'opening')) . ' open to members.' ?></p>
    <p><a class="btn small ghost" href="/account/partner/openings"><?= icon('briefcase') ?> Manage openings</a></p>
  </section>
</div>

<section class="dash-card" aria-labelledby="pt-share">
  <div class="dash-card-head"><h2 id="pt-share">Share: invite another organisation</h2></div>
  <p>Pass this link on to organisations you work with. When one registers through it, we know you referred it. We never send emails to anyone for you.</p>
  <div class="field"><label for="pt-share-link">Your share link</label>
    <input type="text" id="pt-share-link" value="<?= e($share_url) ?>" readonly aria-describedby="pt-share-hint">
    <p class="hint" id="pt-share-hint">Select the link and copy it into your own email, message or website.</p></div>
  <p class="muted">Organisations registered through your link: <strong class="tabular"><?= (int) $referrals ?></strong> (counted once they confirm their email address).</p>
</section>

<section class="dash-card" aria-labelledby="pt-programmes">
  <div class="dash-card-head"><h2 id="pt-programmes">Programmes you take part in</h2></div>
  <?php if (!$programmes): ?>
    <p class="muted">None yet. Our administrators add partner groups to programmes.</p>
  <?php else: ?>
    <ul class="partner-programmes"><?php foreach ($programmes as $pr): ?><li><a href="/programmes/<?= e(rawurlencode((string) $pr['slug'])) ?>"><?= e($pr['name']) ?></a></li><?php endforeach ?></ul>
  <?php endif ?>
</section>
<?php if ($group['status'] === 'active'): ?><p class="muted">Your public page: <a href="/groups/<?= e(rawurlencode((string) $group['slug'])) ?>"><?= e(base_url('/groups/' . $group['slug'])) ?></a></p>
<?php else: ?><p class="muted">Your group is not listed in the directory at the moment, so your products and services are not shown to anyone yet.</p><?php endif ?>
