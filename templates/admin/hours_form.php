<?php /** @var ?array $l @var array $values @var array $errors @var array $week @var array $exceptions */
$err = static fn (string $k): ?string => $errors[$k] ?? null;
$posted = isset($values['_week_posted']);
$v = static fn (string $k, string $default = ''): string => (string) ($values[$k] ?? ($l[$k] ?? $default));
$time = static fn (?string $t): string => $t !== null ? substr($t, 0, 5) : '';
$fmtDay = static fn (string $d): string => (new DateTimeImmutable($d))->format('D j M Y');
$action = $l ? '/admin/hours/' . (int) $l['id'] : '/admin/hours';
?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/hours">Opening hours</a></p><h1><?= $l ? e($l['name']) : 'New location' ?></h1></div>
  <?php if ($l): ?><div class="actions"><form method="post" action="/admin/hours/<?= (int) $l['id'] ?>/delete" data-confirm="Delete this location with its hours?"><?= csrf_field() ?><button class="btn danger-ghost" type="submit"><?= icon('trash') ?> Delete</button></form></div><?php endif ?></div>
<form class="panel" method="post" action="<?= e($action) ?>" novalidate>
  <?= csrf_field() ?>
  <div class="panel-head"><h2>Details</h2></div>
  <div class="panel-body fields">
    <?= field_html('name', 'Name', 'text', $v('name'), $err('name'), ['required' => true, 'max' => 160, 'hint' => 'Shown when you have more than one location, e.g. “High Street shop”.']) ?>
    <?= field_html('address', 'Address', 'textarea', $v('address'), $err('address'), ['rows' => 3, 'max' => 300]) ?>
    <div class="form-row">
      <?= field_html('phone', 'Phone', 'tel', $v('phone'), $err('phone'), ['max' => 40]) ?>
      <?= field_html('email', 'Email', 'email', $v('email'), $err('email'), ['max' => 190]) ?>
    </div>
    <?= field_html('map_url', 'Map link', 'url', $v('map_url'), $err('map_url'), ['max' => 500, 'hint' => 'A https:// link to the place on a map service. Visitors get an “Open in a map” link.']) ?>
    <?= field_html('sort', 'Order', 'number', $v('sort', '0'), null, ['min' => -999999, 'max' => 999999]) ?>
  </div>
  <div class="panel-head"><h2>Weekly hours</h2></div>
  <div class="panel-body">
    <p class="hint">Up to two opening periods a day, for example 9:00 to 12:30 and 13:30 to 17:00. A period that closes after midnight (18:00 to 02:00) runs into the next day. Times are in the site time zone (<?= e(site_tz()->getName()) ?>).</p>
    <div class="hours-week">
      <?php foreach (WEEKDAYS as $wd => $day):
          $periods = $week[$wd] ?? [];
          $closed = $posted ? ($values['closed_' . $wd] ?? '') === '1' : ($l !== null && $periods === []);
          $e = $err('hours_' . $wd); ?>
        <fieldset class="hours-day"<?= $e ? ' aria-describedby="hours-' . $wd . '-err"' : '' ?>>
          <legend class="sr-only"><?= e($day) ?></legend>
          <strong aria-hidden="true"><?= e($day) ?></strong>
          <div class="hours-periods">
            <label class="check-line"><input type="checkbox" name="closed_<?= $wd ?>" value="1"<?= $closed ? ' checked' : '' ?>> <span>Closed</span></label>
            <?php foreach ([1, 2] as $n):
                $o = $posted ? (string) ($values['opens_' . $wd . '_' . $n] ?? '') : $time($periods[$n - 1][0] ?? null);
                $c = $posted ? (string) ($values['closes_' . $wd . '_' . $n] ?? '') : $time($periods[$n - 1][1] ?? null); ?>
              <span class="hours-period">
                <label class="sr-only" for="o-<?= $wd ?>-<?= $n ?>"><?= e($day) ?>, period <?= $n ?>, opens</label><input type="time" id="o-<?= $wd ?>-<?= $n ?>" name="opens_<?= $wd ?>_<?= $n ?>" value="<?= e($o) ?>"<?= $e ? ' aria-invalid="true"' : '' ?>>
                <span aria-hidden="true">to</span>
                <label class="sr-only" for="c-<?= $wd ?>-<?= $n ?>"><?= e($day) ?>, period <?= $n ?>, closes</label><input type="time" id="c-<?= $wd ?>-<?= $n ?>" name="closes_<?= $wd ?>_<?= $n ?>" value="<?= e($c) ?>"<?= $e ? ' aria-invalid="true"' : '' ?>>
              </span>
            <?php endforeach ?>
          </div>
          <?php if ($e): ?><p class="error" id="hours-<?= $wd ?>-err"><?= e($e) ?></p><?php endif ?>
        </fieldset>
      <?php endforeach ?>
    </div>
    <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> <?= $l ? 'Save' : 'Add location' ?></button></div>
  </div>
</form>
<?php if ($l): $closedX = ($values['closed'] ?? '1') !== '0'; ?>
  <section class="panel" id="exceptions" aria-labelledby="exc-h">
    <div class="panel-head"><h2 id="exc-h">Holidays and special hours</h2></div>
    <div class="panel-body">
      <?php if ($exceptions): ?>
        <ul class="exc-list">
          <?php foreach ($exceptions as $x): ?>
            <li><span><strong class="tabular"><?= e($x['start_date'] === $x['end_date'] ? $fmtDay((string) $x['start_date']) : $fmtDay((string) $x['start_date']) . ' to ' . $fmtDay((string) $x['end_date'])) ?></strong>
              <?= $x['label'] !== '' ? e($x['label']) . ': ' : '' ?><?= (int) $x['closed'] === 1 ? 'closed' : e(hours_time((string) $x['opens']) . ' to ' . hours_time((string) $x['closes'])) ?></span>
              <form method="post" action="/admin/hours/<?= (int) $l['id'] ?>/exceptions/<?= (int) $x['id'] ?>/delete"><?= csrf_field() ?><button class="btn small danger-ghost" type="submit">Remove<span class="sr-only"> <?= e($x['start_date']) ?></span></button></form></li>
          <?php endforeach ?>
        </ul>
      <?php else: ?><p class="muted">None coming up.</p><?php endif ?>
      <form method="post" action="/admin/hours/<?= (int) $l['id'] ?>/exceptions" class="fields" novalidate>
        <?= csrf_field() ?>
        <h3 class="h3">Add</h3>
        <div class="form-row">
          <?= field_html('start_date', 'First day', 'date', $values['start_date'] ?? '', $err('start_date'), ['required' => true]) ?>
          <?= field_html('end_date', 'Last day', 'date', $values['end_date'] ?? '', $err('end_date'), ['hint' => 'Leave empty for one day.']) ?>
        </div>
        <?= field_html('label', 'Label', 'text', $values['label'] ?? '', $err('label'), ['max' => 120, 'placeholder' => 'e.g. Bank holiday']) ?>
        <fieldset class="field"><legend>Hours on these days</legend>
          <label class="check-line"><input type="radio" name="closed" value="1"<?= $closedX ? ' checked' : '' ?>> <span>Closed</span></label>
          <label class="check-line"><input type="radio" name="closed" value="0"<?= !$closedX ? ' checked' : '' ?>> <span>Open at special times</span></label>
          <span class="hours-period">
            <label class="sr-only" for="f-exc_opens">Special hours open</label><input type="time" id="f-exc_opens" name="exc_opens" value="<?= e($values['exc_opens'] ?? '') ?>"<?= $err('exc_opens') ? ' aria-invalid="true" aria-describedby="exc-err"' : '' ?>>
            <span aria-hidden="true">to</span>
            <label class="sr-only" for="f-exc_closes">Special hours close</label><input type="time" id="f-exc_closes" name="exc_closes" value="<?= e($values['exc_closes'] ?? '') ?>">
          </span>
          <?php if ($err('exc_opens')): ?><p class="error" id="exc-err"><?= e($err('exc_opens')) ?></p><?php endif ?>
        </fieldset>
        <div class="form-actions"><button class="btn ghost" type="submit"><?= icon('plus') ?> Add</button></div>
      </form>
    </div>
  </section>
<?php endif ?>
