<?php /** @var list<array{label:string,count:int}> $rows @var int $total @var ?string $kind @var int $settings */ ?>
<div class="page-head"><div><h1>Demo content</h1><p>Demo content is fictional. It shows how the site fits together and is marked as a sample in the admin lists. Remove it when you are ready to add your own.</p></div></div>

<?php if ($total === 0): ?>
  <div class="panel"><div class="panel-body"><p>There is no demo content on this site. Anything you add yourself is never treated as demo content.</p></div></div>
<?php else: ?>
  <section class="panel" aria-labelledby="demo-what">
    <div class="panel-head"><h2 id="demo-what"><?= e($kind ?? 'Demo') ?> demo</h2></div>
    <div class="table-wrap">
      <table class="data">
        <caption class="sr-only">Demo content still on the site</caption>
        <thead><tr><th scope="col">What</th><th scope="col" class="num">Records</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?><tr><td><?= e($r['label']) ?></td><td class="num tabular"><?= (int) $r['count'] ?></td></tr><?php endforeach ?>
        </tbody>
      </table>
    </div>
    <div class="panel-body"><p class="hint">The demo also changed <?= e(pluralise($settings, 'setting')) ?> (such as the site name and contact details). Each goes back to what it was before, unless you have changed it since.</p></div>
  </section>

  <form class="panel" method="post" action="/admin/settings/demo/remove" aria-labelledby="demo-remove">
    <?= csrf_field() ?>
    <div class="panel-head"><h2 id="demo-remove">Remove all demo content</h2></div>
    <div class="panel-body fields">
      <p>This deletes every record and file the demo created: its pages, posts, menus, photos and the rest listed above. Your own content is not touched. A demo record your content still uses (a photo on one of your pages, a category of one of your posts) is kept and stays marked as a sample.</p>
      <label class="check-line"><input type="checkbox" name="confirm" value="1" required> <span><strong>I understand that the demo content is deleted for good</strong><br><span class="muted">Take a backup first if you might want it back.</span></span></label>
      <div class="form-actions"><button class="btn danger" type="submit"><?= icon('trash') ?> Remove all demo content</button></div>
    </div>
  </form>
<?php endif ?>
