<?= view('install/_steps', ['step' => $step]) ?>
<h1>What kind of site is this?</h1>
<p class="muted">It sets which features start switched on, a few words on the site and the themes we suggest next. You can change it, and switch any feature on or off, later under Site kind and features. Nothing you add is ever deleted by a change.</p>
<form method="post" action="/install/kind">
  <?= csrf_field() ?>
  <fieldset class="kind-choices"<?= isset($errors['kind']) ? ' aria-describedby="kind-err"' : '' ?>><legend class="sr-only">Kind of site</legend>
    <?php foreach ($kinds as $key => $k): ?>
      <label class="check-line"><input type="radio" name="kind" value="<?= e($key) ?>"<?= $key === $current ? ' checked' : '' ?>> <span><strong><?= e($k['label']) ?></strong><br><span class="muted"><?= e($k['summary']) ?></span></span></label>
    <?php endforeach ?>
  </fieldset>
  <?php if (isset($errors['kind'])): ?><p class="error" id="kind-err"><?= e($errors['kind']) ?></p><?php endif ?>
  <div class="form-actions"><button class="btn accent" type="submit">Continue</button></div>
</form>
