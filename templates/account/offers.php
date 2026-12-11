<?php /** @var array $offers @var string $q */ ?>
<p class="lede">Products and services offered by our partner organisations, for members. Contact the partner directly through their link or their page.</p>
<form class="partner-search" method="get" action="/account/offers" role="search">
  <label for="po-q">Search the offers</label>
  <span class="btn-row"><input type="search" id="po-q" name="q" value="<?= e($q) ?>" maxlength="100"> <button class="btn small ghost" type="submit"><?= icon('search') ?> Search</button><?php if ($q !== ''): ?> <a class="btn small ghost" href="/account/offers">Clear</a><?php endif ?></span>
</form>
<?php if (!$offers): ?>
  <p class="muted"><?= $q !== '' ? 'No offers match your search.' : 'There are no partner offers yet.' ?></p>
<?php else: ?>
  <p class="muted tabular"><?= e(pluralise(count($offers), 'offer')) ?></p>
  <div class="grid cols-2 partner-offers"><?php foreach ($offers as $o): ?><?= view('partials/partner_offer_card', ['offer' => $o, 'headingTag' => 'h2', 'showGroup' => true]) ?><?php endforeach ?></div>
<?php endif ?>
