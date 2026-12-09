<?php /** @var array $structures @var array $all @var array $compositions @var array $errors @var string $page_title */
$sprite = asset('assets/img/sections.svg');
$pic = static function (array $s) use ($sprite): string {
    $v = (string) ($s['settings']['variant'] ?? '');
    $id = $s['type'] === 'hero' ? 'pos-' . $v : 'comp-' . (layout_section_variants((string) $s['type'])[$v]['comp'] ?? 'grid');
    return '<svg viewBox="0 0 64 40" aria-hidden="true" focusable="false"><use href="' . e($sprite) . '#' . e($id) . '"></use></svg>';
}; ?>
<div class="page-head"><div>
  <h1>Page structures</h1>
  <p>Build a new page in a whole-page shape, filled from what is already on your site: news, events, photos, services, work and your own about text. The new page is a draft: nothing changes on any existing page, and visitors see it only after you publish it.</p>
</div></div>

<?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?><span><?= e(implode(' ', $errors)) ?></span></div><?php endif ?>

<?php if (!$structures): ?>
  <section class="panel"><div class="panel-body"><p>Your site does not have enough content for a structure yet. Each one needs six or more sections’ worth: add some news, events, photos or services first, and an about text under Header and footer.</p></div></section>
<?php else: ?>
<form method="post" action="/admin/pages/structures" class="structure-form">
  <?= csrf_field() ?>
  <div class="panel"><div class="panel-body fields">
    <div class="field">
      <label for="st-title">Title of the new page</label>
      <input id="st-title" name="title" type="text" maxlength="200" value="<?= e($page_title) ?>" aria-describedby="st-title-hint">
      <p class="hint" id="st-title-hint">Optional. Without one the page is named after its structure; you can change it before publishing.</p>
    </div>
  </div></div>
  <fieldset class="structure-list"<?= isset($errors['structure']) ? ' aria-invalid="true"' : '' ?>>
    <legend class="h3">Choose a structure</legend>
    <?php $first = true; foreach ($structures as $key => $st): ?>
      <label class="structure-card" for="st-<?= e($key) ?>">
        <input type="radio" id="st-<?= e($key) ?>" name="structure" value="<?= e($key) ?>"<?= $first ? ' checked' : '' ?> aria-describedby="st-<?= e($key) ?>-d">
        <span class="structure-name"><?= e($st['name']) ?></span>
        <span class="muted" id="st-<?= e($key) ?>-d"><?= e($st['description']) ?> <?= count($st['sections']) ?> sections.</span>
        <span class="structure-strip"><?php foreach ($st['sections'] as $s): ?><?= $pic($s) ?><?php endforeach ?></span>
        <span class="sr-only">Sections: <?= e(implode(', ', array_map(static fn (array $s): string => (builder_section_class((string) $s['type']))::LABEL, $st['sections']))) ?>.</span>
      </label>
    <?php $first = false; endforeach ?>
  </fieldset>
  <div class="form-actions structure-actions"><button class="btn accent" type="submit"><?= icon('plus') ?> Build the draft page</button></div>
</form>
<?php endif ?>

<?php $missing = array_diff_key($all, $structures); if ($missing): ?>
<section class="panel">
  <div class="panel-head"><h2>Not available yet</h2></div>
  <div class="panel-body"><ul class="structure-missing">
    <?php foreach ($missing as $st): ?><li><strong><?= e($st['name']) ?></strong>: <span class="muted"><?= e($st['description']) ?> It needs content this site does not have yet.</span></li><?php endforeach ?>
  </ul></div>
</section>
<?php endif ?>
