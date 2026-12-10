<?php
/**
 * Addendum G2: every published chapter, grouped by country, with a search box and a country filter.
 * @var string $word @var array $groups @var array $countries @var string $q @var string $country @var array $counts @var int $total @var bool $filtered
 */
$lower = strtolower($word);
?>
<?= view('partials/page_hero', ['heading' => $word, 'intro' => 'Find your nearest ' . chapter_word(false, true) . ', where it meets and who to contact.', 'crumbs' => [$word => null]]) ?>
<section class="section">
  <div class="container">
    <div class="filter-bar">
      <form class="chapter-filters" method="get" action="/chapters" role="search" aria-label="Find a <?= e(chapter_word(false, true)) ?>">
        <label for="chq" class="sr-only">Search <?= e($lower) ?> by name or place</label>
        <input type="search" id="chq" name="q" value="<?= e($q) ?>" placeholder="Search by name or place" maxlength="100">
        <?php if (count($countries) > 1): ?>
          <label for="chc" class="sr-only">Country</label>
          <select id="chc" name="country"><option value="">Every country</option><?php foreach ($countries as $code => $name): ?><option value="<?= e($code) ?>"<?= $country === $code ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?></select>
        <?php endif ?>
        <button class="btn small" type="submit"><?= icon('search') ?> Find</button>
        <?php if ($filtered): ?><a class="btn small ghost" href="/chapters">Show all</a><?php endif ?>
      </form>
    </div>
    <?php if ($filtered): ?><p class="muted tabular" role="status"><?= e($total . ' ' . ($total === 1 ? chapter_word(false, true) : $lower)) ?> found</p><?php endif ?>
    <?php if ($groups): ?>
      <?php foreach ($groups as $code => $g): ?>
        <section class="chapter-country" aria-labelledby="cc-<?= e(strtolower((string) $code) === '~' ? 'other' : strtolower((string) $code)) ?>">
          <h2 id="cc-<?= e((string) $code === '~' ? 'other' : strtolower((string) $code)) ?>"><?= e($g['label']) ?></h2>
          <ul class="dir-list">
            <?php foreach ($g['rows'] as $c): $c = chapter_public($c); $coord = chapter_coordinator($c); $place = chapter_place_label($c); ?>
              <li class="dir-item" id="<?= e($c['slug']) ?>">
                <h3><a href="<?= e(chapter_url($c)) ?>"><?= e($c['name']) ?></a></h3>
                <p class="chapter-tags"><span class="badge"><?= e(CHAPTER_LEVELS[$c['level']] ?? '') ?></span><?php if ($place !== ''): ?> <span class="badge"><?= icon('pin') ?> <?= e($place) ?></span><?php endif ?></p>
                <dl>
                  <?php if ($coord['name'] !== ''): ?><dt>Coordinator</dt><dd><?= e($coord['name']) ?></dd><?php endif ?>
                  <?php if ($c['meeting_venue']): ?><dt>Meets</dt><dd><?= e((string) $c['meeting_venue']) ?></dd><?php endif ?>
                  <?php if ($c['email']): ?><dt>Email</dt><dd><a href="mailto:<?= e((string) $c['email']) ?>"><?= e((string) $c['email']) ?></a></dd><?php endif ?>
                  <?php if ($c['phone']): ?><dt>Phone</dt><dd><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $c['phone'])) ?>"><?= e((string) $c['phone']) ?></a></dd><?php endif ?>
                  <?php if (isset($counts[(int) $c['id']])): ?><dt>Members</dt><dd class="tabular"><?= e(number_format($counts[(int) $c['id']])) ?></dd><?php endif ?>
                </dl>
              </li>
            <?php endforeach ?>
          </ul>
        </section>
      <?php endforeach ?>
    <?php else: ?>
      <?= view('partials/empty', ['message' => $filtered ? 'No ' . $lower . ' match your search.' : 'No ' . $lower . ' listed yet.']) ?>
    <?php endif ?>
  </div>
</section>
