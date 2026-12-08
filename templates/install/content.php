<?php /** @var array{label:string, description:string} $demo */ ?>
<?= view('install/_steps', ['step' => $step]) ?>
<h1>Start with demo content?</h1>
<p class="muted">Demo content for your kind of site: <?= e($demo['description']) ?> It is fictional, so you can see how everything fits together. Quotes and partner names are marked as samples in the admin, and System → Demo content removes all of it in one step.</p>
<form class="panel panel-body fields" method="post" action="/install/content">
  <?= csrf_field() ?>
  <label class="check"><input type="radio" name="demo" value="1" checked> Yes, load the <?= e(strtolower($demo['label'])) ?> demo</label>
  <label class="check"><input type="radio" name="demo" value="0"> No, start with an empty site</label>
  <div class="form-actions"><button class="btn accent" type="submit">Finish installation</button></div>
  <p class="hint">Loading demo content takes a few seconds while the photos are prepared.</p>
</form>
